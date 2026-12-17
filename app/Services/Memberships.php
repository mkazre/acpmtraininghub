<?php

namespace App\Services;

use App\Models\Company;
use App\Models\GlueUpMember;
use App\Models\Lead;
use App\Models\User;
use App\Notifications\LmsNotification;
use App\Support\AlertHooks;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** Who is an ACPM member, until when, and how a lead becomes one. */
class Memberships
{
    /** Copied from a lead to the member record and, as far as they are empty, from later Glue Up data. */
    public const PERSON = [
        'first_name', 'last_name', 'phone', 'company', 'company_id', 'title', 'position', 'gender', 'date_of_birth', 'address', 'city', 'province', 'country', 'postal_code',
        'lists', 'events_registered', 'is_speaker', 'owner', 'details', 'glueup_contact_id', 'glueup_created_at', 'consent', 'consent_at', 'consent_source', 'consent_requested_at',
    ];

    /** @return array{grace: ?int, reminders: bool, reminder_days: int[], id_on_cpd: bool} grace null = memberships only end by hand */
    public static function rules(): array
    {
        $saved = (array) setting('membership_rules', []);

        return [
            'grace' => ($saved['auto'] ?? true) ? (int) ($saved['grace'] ?? 30) : null,
            'reminders' => (bool) ($saved['reminders'] ?? false),
            'reminder_days' => collect($saved['reminder_days'] ?? [30, 7])->map(fn ($d) => (int) $d)->filter(fn ($d) => $d > 0)->unique()->sort()->values()->all(),
            'id_on_cpd' => (bool) ($saved['id_on_cpd'] ?? false),
        ];
    }

    /** active until the end of the last day, then due while the grace period runs, then lapsed. */
    public static function statusFor(?Carbon $expires, ?Carbon $left = null): string
    {
        $end = collect([$expires, $left])->filter()->min();
        if (! $end || $end->copy()->endOfDay()->isFuture()) {
            return 'active';
        }
        $grace = self::rules()['grace'];

        return $grace === null || $end->copy()->endOfDay()->addDays($grace)->isFuture() ? 'due' : 'lapsed';
    }

    /** Once ACPM has a register, typing a member number at sign-up no longer gives member prices. */
    public static function hasRegister(): bool
    {
        return setting('glueup_sync_members', false) || (bool) rescue(fn () => GlueUpMember::exists(), false, false);
    }

    /** Brings an account in line with the register. Only for a proven email address. Returns whether the person is a member now. */
    public function link(User $user): bool
    {
        if (! $user->hasVerifiedEmail()) {
            return false;
        }
        GlueUpMember::where('email', strtolower($user->email))->whereNull('user_id')->update(['user_id' => $user->id]);
        Lead::where('email', strtolower($user->email))->whereNull('user_id')->update(['user_id' => $user->id]);

        return $this->apply($user);
    }

    private function apply(User $user): bool
    {
        $member = $user->memberRecord()->first();
        if (! $member) {
            return false;
        }
        $user->fill([
            'is_member' => $member->is_active,
            'membership_status' => $member->status,
            'membership_grade' => $member->membership_type ?: $member->membership_class ?: $user->membership_grade,
            'member_no' => $member->member_no ?: $user->member_no,
            'company' => $user->company ?: $member->company,
            'phone' => $user->phone ?: $member->phone,
        ]);
        if ($user->isDirty()) {
            $user->save();
        }

        return $member->is_active;
    }

    /** Every account whose verified address is on the register. @return int accounts that are members now */
    public function linkAll(): int
    {
        $members = 0;
        User::whereNotNull('email_verified_at')
            ->where(fn ($q) => $q->whereIn('email', GlueUpMember::whereNotNull('email')->select('email'))->orWhereIn('id', GlueUpMember::whereNotNull('user_id')->select('user_id')))
            ->eachById(function (User $user) use (&$members) {
                $members += (int) $this->link($user);
            });

        return $members;
    }

    /** Moves members and companies along as dates pass. Runs daily and after a change to the rules. */
    public function refresh(): void
    {
        $moved = ['due' => [], 'lapsed' => []];
        GlueUpMember::where(fn ($q) => $q->whereNotNull('expires_at')->orWhereNotNull('left_at')->orWhere('ended', true))->eachById(function (GlueUpMember $m) use (&$moved) {
            $before = $m->status;
            if ($m->currentStatus() === $before) {
                return;
            }
            $m->save();
            if (isset($moved[$m->status])) {
                $moved[$m->status][] = $m->name.($m->membership_type ? ', '.$m->membership_type : '');
            }
            if ($user = $m->user) {
                $this->apply($user);
            }
        });
        Company::whereNotNull('membership_status')->where(fn ($q) => $q->whereNotNull('membership_expires_at')->orWhereNotNull('membership_left_at'))->eachById(function (Company $c) use (&$moved) {
            $before = $c->membership_status;
            $c->membership_status = self::statusFor($c->membership_expires_at, $c->membership_left_at);
            if ($c->membership_status !== $before) {
                $c->save();
                if (isset($moved[$c->membership_status])) {
                    $moved[$c->membership_status][] = $c->name.' (corporate member)';
                }
            }
        });
        $list = fn (array $names) => [implode("\n", array_slice($names, 0, 50)).(count($names) > 50 ? "\nand ".(count($names) - 50).' more' : '')];
        if ($moved['due']) {
            AlertHooks::raise('member_due', count($moved['due']).' memberships are due for renewal', $list($moved['due']), url('/admin/acpm-members?tab=due'));
        }
        if ($moved['lapsed']) {
            AlertHooks::raise('member_lapsed', count($moved['lapsed']).' memberships have lapsed', [...$list($moved['lapsed']), 'Member prices have stopped for them.'], url('/admin/acpm-members?tab=lapsed'));
        }
    }

    /**
     * Makes a member of a lead who paid. The person leaves the list of leads; their details, consent and history go along.
     *
     * @param  array<string, mixed>  $membership  fields of the member record: type, number, dates, payment reference, source
     */
    public function convert(Lead $lead, array $membership, ?string $by = null): GlueUpMember
    {
        $member = DB::transaction(function () use ($lead, $membership, $by) {
            $member = GlueUpMember::where('email', $lead->email)->first()
                ?? ($lead->glueup_contact_id ? GlueUpMember::where('glueup_contact_id', $lead->glueup_contact_id)->first() : null)
                ?? new GlueUpMember(['email' => $lead->email, 'source' => 'Converted lead']);
            $this->fillBlanks($member, $lead->only(self::PERSON));
            $member->user_id ??= $lead->user_id;
            $member->notes = implode("\n\n", array_unique(array_filter([$member->notes, $lead->notes]))) ?: null;
            $member->fill(array_filter($membership, fn ($v) => $v !== null && $v !== '') + ['ended' => false, 'left_at' => null]);
            $member->member_since ??= now();
            $member->save();
            $lead->update(['converted_at' => now(), 'converted_by' => $by, 'member_id' => $member->id, 'ask_queued' => false]);

            return $member;
        });
        $user = User::where('email', $member->email)->whereNotNull('email_verified_at')->first();
        $user && $this->link($user);

        return $member->refresh();
    }

    /** Undoes a conversion made by mistake: the person is a lead again. Only for members that came from a lead. */
    public function revert(GlueUpMember $member): bool
    {
        $lead = Lead::where('member_id', $member->id)->whereNotNull('converted_at')->first();
        if (! $lead || $member->member_id) { // Glue Up lists this person as a member
            return false;
        }
        $user = $member->user;
        DB::transaction(function () use ($lead, $member) {
            $lead->update(['converted_at' => null, 'converted_by' => null, 'member_id' => null, 'consent' => $member->consent, 'consent_at' => $member->consent_at, 'consent_source' => $member->consent_source]);
            $member->delete();
        });
        if ($user && ! $this->apply($user->refresh())) {
            $user->update(['is_member' => false, 'membership_status' => null, 'membership_grade' => null, 'member_no' => null]);
        }

        return true;
    }

    /** Renewed and paid: a new last day, and everything that said otherwise is cleared. */
    public function renew(GlueUpMember $member, Carbon $until, ?string $reference = null): void
    {
        $member->fill(['expires_at' => $until, 'ended' => false, 'left_at' => null] + ($reference ? ['payment_reference' => $reference] : []))->save();
        $member->user && $this->apply($member->user);
    }

    public function end(GlueUpMember $member): void
    {
        $member->update(['ended' => true]);
        $member->user && $this->apply($member->user);
    }

    /** After somebody edited a member by hand. */
    public function changed(GlueUpMember $member): void
    {
        $user = $member->user ?? User::where('email', $member->email)->first();
        $user && $this->link($user);
    }

    /** Fills what is still empty and leaves everything ACPM already has. */
    public function fillBlanks(GlueUpMember|Lead|Company $record, array $values): void
    {
        foreach ($values as $key => $value) {
            if ($value === null || $value === '' || $value === []) {
                continue;
            }
            if ($key === 'consent') {
                $record->consent === 'unknown' && $record->consent = $value;
            } elseif (in_array($key, ['lists', 'details', 'glueup_aliases'])) {
                $record->{$key} = array_is_list((array) $value) ? array_values(array_unique([...(array) $record->{$key}, ...$value])) : (array) $record->{$key} + $value;
            } elseif ($key === 'events_registered') {
                $record->events_registered = max((int) $record->events_registered, (int) $value);
            } elseif (is_bool($value)) {
                $record->{$key} = $record->{$key} || $value;
            } elseif (blank($record->{$key})) {
                $record->{$key} = $value;
            }
        }
    }

    /** Sends the next few renewal reminders, if ACPM switched them on. Once per person for each number of days. */
    public function remind(int $limit = 15): int
    {
        $rules = self::rules();
        if (! $rules['reminders'] || ! $rules['reminder_days']) {
            return 0;
        }
        $sent = 0;
        foreach ($rules['reminder_days'] as $days) { // the shortest first, so nobody gets an older reminder afterwards
            $due = GlueUpMember::active()->whereNotNull('email')->where('ended', false)->whereNull('left_at')
                ->whereDate('expires_at', '>=', today())->whereDate('expires_at', '<=', today()->addDays($days))->orderBy('id')->get()
                ->reject(fn (GlueUpMember $m) => $this->reminded($m, $days));
            foreach ($due->take($limit - $sent) as $m) {
                $m->update(['renewal_notice' => $m->expires_at->toDateString().':'.$days]); // first, so a problem never sends it twice
                try {
                    Notification::route('mail', $m->email)->notify(new LmsNotification('membership_renewal', [
                        'subject' => 'Your ACPM membership is valid until '.$m->expires_at->format('j F Y'),
                        'heading' => 'Hello'.($m->first_name ? ' '.$m->first_name : ''),
                        'lines' => [
                            'Your ACPM membership'.($m->membership_type ? ' ('.$m->membership_type.')' : '').' is valid until '.$m->expires_at->format('j F Y').'.',
                            'Please renew in time to keep your membership and your member prices on the ACPM Training Hub. If you have already paid, you do not need to do anything.',
                        ],
                        'action' => ['Renew my membership', route('membership.renew')],
                    ]));
                } catch (\Throwable $e) {
                    report($e);
                }
                $sent++;
            }
            if ($sent >= $limit) {
                break;
            }
        }

        return $sent;
    }

    private function reminded(GlueUpMember $m, int $days): bool
    {
        [$date, $for] = array_pad(explode(':', (string) $m->renewal_notice), 2, null);

        return $date === $m->expires_at->toDateString() && (int) $for <= $days;
    }
}
