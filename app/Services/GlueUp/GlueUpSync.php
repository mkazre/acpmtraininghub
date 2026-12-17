<?php

namespace App\Services\GlueUp;

use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\GlueUpEvent;
use App\Models\GlueUpMember;
use App\Models\Setting;
use App\Models\User;
use App\Services\CompanyService;
use App\Support\AlertHooks;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Copies members and events from Glue Up. Nothing is ever changed in Glue Up. */
class GlueUpSync
{
    public function __construct(private GlueUpClient $client) {}

    /** Runs the parts that are switched on and remembers the outcome for the admin page. */
    public function run(): array
    {
        $result = ['at' => now()->toIso8601String(), 'errors' => []];
        foreach (['events' => 'glueup_sync_events', 'members' => 'glueup_sync_members', 'companies' => 'glueup_sync_companies'] as $part => $setting) {
            if (! setting($setting, false)) {
                continue;
            }
            try {
                $result[$part] = $this->{$part}();
            } catch (\Throwable $e) {
                $known = $e instanceof GlueUpException;
                $known ?: report($e);
                $result['errors'][] = ucfirst($part).': '.($known ? $e->getMessage() : 'something went wrong, see the log.');
            }
        }
        Setting::put('glueup_last_sync', $result);
        if ($result['errors']) {
            AlertHooks::raise('glueup_failed', 'The update from Glue Up had a problem', $result['errors'], url('/admin/glue-up'), ['dedupe' => implode($result['errors'])]);
        }

        return $result;
    }

    public function events(): int
    {
        $started = now()->startOfSecond();
        $rows = $this->client->all('/event/list', [
            'projection' => ['id', 'title', 'subTitle', 'summary', 'startDateTime', 'endDateTime', 'venueInfo', 'published'],
            'filter' => [
                ['projection' => 'published', 'operator' => 'eq', 'values' => [true]],
                ['projection' => 'openToPublic', 'operator' => 'eq', 'values' => [true]],
            ],
            'order' => ['startDateTime' => 'desc'],
            'language' => ['code' => 'en'],
        ]);

        $seen = [];
        foreach ($rows as $row) {
            if (empty($row['id']) || $this->text($row['title'] ?? '') === '') {
                continue;
            }
            GlueUpEvent::updateOrCreate(['event_id' => $row['id']], [
                'title' => Str::limit($this->text($row['title']), 250),
                'subtitle' => Str::limit($this->text($row['subTitle'] ?? ''), 250) ?: null,
                'summary' => $this->text($row['summary'] ?? '') ?: null,
                'venue' => $this->text(Arr::get($row, 'venueInfo.name')) ?: null,
                'city' => $this->text(Arr::get($row, 'venueInfo.cityName')) ?: null,
                'starts_at' => self::time($row['startDateTime'] ?? null),
                'ends_at' => self::time($row['endDateTime'] ?? null),
                'is_active' => true,
                'synced_at' => $started,
            ]);
            $seen[$row['id']] = true;
        }
        // Reaching this line means the whole list was read, so anything missing was unpublished
        GlueUpEvent::where('synced_at', '<', $started)->update(['is_active' => false]);

        return count($seen);
    }

    /** @return array{total: int, linked: int} */
    public function members(): array
    {
        $started = now()->startOfSecond();
        $rows = $this->client->all('/membershipDirectory/members', ['projection' => [], 'filter' => [], 'order' => ['familyName' => 'asc']]);

        $first = ! GlueUpMember::exists(); // the first copy is not news
        $seen = $new = [];
        foreach ($rows as $row) {
            $person = $row['individualMember'] ?? Arr::first($row, fn ($v) => is_array($v) && isset($v['emailAddress'])) ?? $row;
            if (empty($person['id'])) {
                continue;
            }
            $membership = $row['membership'] ?? $row;
            $since = $membership['startDate'] ?? null;
            $member = GlueUpMember::updateOrCreate(['member_id' => $person['id']], [
                'membership_id' => $row['membership']['id'] ?? $person['membershipId'] ?? null,
                'email' => strtolower(trim((string) Arr::get($person, 'emailAddress.value'))) ?: null,
                'first_name' => $this->text($person['givenName'] ?? '') ?: null,
                'last_name' => $this->text($person['familyName'] ?? '') ?: null,
                'company' => Str::limit($this->text($person['companyName'] ?? ''), 250) ?: null,
                'phone' => Arr::get($person, 'phone.value') ?: null,
                'membership_type' => $this->text(Arr::get($membership, 'membershipType.title')) ?: null,
                'member_since' => is_numeric($since) ? Carbon::createFromTimestampMs($since, config('app.timezone')) : null,
                'is_active' => true,
                'synced_at' => $started,
            ]);
            $seen[$person['id']] = true;
            if ($member->wasRecentlyCreated) {
                $new[] = trim($member->first_name.' '.$member->last_name) ?: (string) $member->email;
            }
        }
        $tell = fn (string $event, array $names, string $what) => $names && ! $first && AlertHooks::raise($event, count($names).' '.$what, [implode(', ', array_slice($names, 0, 50)).(count($names) > 50 ? ' and more' : '')], url('/admin/acpm-members'));
        $tell('member_new', $new, 'new in the ACPM member list of Glue Up');

        // An empty answer is far more likely to be a permission problem than ACPM having no members
        if ($seen) {
            $tell('member_lapsed', GlueUpMember::where('synced_at', '<', $started)->where('is_active', true)->get()->map(fn ($m) => trim($m->first_name.' '.$m->last_name) ?: (string) $m->email)->all(), 'no longer in the ACPM member list of Glue Up');
            GlueUpMember::where('synced_at', '<', $started)->update(['is_active' => false]);
        }

        $linked = 0;
        User::whereNotNull('email_verified_at')
            ->whereIn('email', GlueUpMember::where('is_active', true)->whereNotNull('email')->select('email'))
            ->eachById(function (User $user) use (&$linked) {
                $linked += (int) $this->link($user);
            });

        if ($seen && setting('glueup_remove_lapsed', false)) {
            $active = GlueUpMember::where('is_active', true)->whereNotNull('user_id')->pluck('user_id');
            $lapsed = GlueUpMember::where('is_active', false)->whereNotNull('user_id')->whereNotIn('user_id', $active)->pluck('user_id');
            User::whereIn('id', $lapsed)->where('is_member', true)->get()
                ->each(fn (User $user) => $user->update(['is_member' => false, 'membership_status' => 'lapsed']));
        }

        return ['total' => count($seen), 'linked' => $linked];
    }

    /**
     * Corporate members, their administrator and their people. A company that signed up here itself is only
     * matched when its main contact is the same person as in Glue Up; otherwise ACPM merges the two by hand.
     *
     * @return array{total: int, people: int}
     */
    public function companies(): array
    {
        $started = now()->startOfSecond();
        $rows = $this->client->all('/membershipDirectory/corporateMemberships', ['projection' => [], 'filter' => [], 'order' => ['name' => 'asc']]);

        $total = $people = 0;
        foreach ($rows as $row) {
            $name = Str::limit($this->text($row['name'] ?? ''), 250, '');
            if (empty($row['id']) || $name === '') {
                continue;
            }
            $admin = (array) ($row['adminContact'] ?? []);
            $adminEmail = $this->email(Arr::get($admin, 'emailAddress.value'));
            $company = Company::where('glueup_id', $row['id'])->first()
                ?? ($adminEmail ? Company::whereNull('glueup_id')->where('search_name', Company::normalise($name))->where('contact_email', $adminEmail)->first() : null)
                ?? new Company(['source' => 'glueup']);
            $since = $row['startDate'] ?? null;
            $company->fill([
                'glueup_id' => $row['id'],
                'glueup_membership_id' => $row['membershipId'] ?? null,
                'name' => $company->name ?: $name,
                'membership_type' => $this->text(Arr::get($row, 'membershipType.title')) ?: null,
                'membership_status' => 'active',
                'member_since' => is_numeric($since) ? Carbon::createFromTimestampMs($since, config('app.timezone')) : null,
                'phone' => $company->phone ?: (Str::limit((string) Arr::get($admin, 'phoneNumber.value'), 60, '') ?: null),
                'synced_at' => $started,
            ]);
            if (! $company->contact_user_id && $adminEmail) {
                $company->fill(['contact_email' => $adminEmail, 'contact_name' => trim($this->text($admin['givenName'] ?? '').' '.$this->text($admin['familyName'] ?? '')) ?: null]);
            }
            $company->save();
            $total++;

            foreach ((array) ($row['members'] ?? []) as $person) {
                $email = $this->email(Arr::get($person, 'emailAddress.value'));
                if (! $email) {
                    continue;
                }
                $member = CompanyMember::firstOrNew(['company_id' => $company->id, 'email' => $email], ['status' => 'listed', 'source' => 'glueup']);
                $member->fill([
                    'first_name' => $this->text($person['givenName'] ?? '') ?: $member->first_name,
                    'last_name' => $this->text($person['familyName'] ?? '') ?: $member->last_name,
                    'synced_at' => $started,
                ])->save();
                $people++;
            }
        }

        if ($total) {
            Company::whereNotNull('glueup_id')->where('synced_at', '<', $started)->update(['membership_status' => 'lapsed']);
            // People who left before ever using the Training Hub; anyone with an account is for the main contact to remove
            CompanyMember::where('source', 'glueup')->where('status', 'listed')->whereNull('user_id')->where('synced_at', '<', $started)->delete();
        }

        User::whereNotNull('email_verified_at')
            ->where(fn ($q) => $q->whereIn('email', CompanyMember::where('status', 'listed')->select('email'))
                ->orWhereIn('email', Company::whereNull('contact_user_id')->whereNotNull('contact_email')->select('contact_email')))
            ->eachById(fn (User $user) => app(CompanyService::class)->linkUser($user));

        return ['total' => $total, 'people' => $people];
    }

    /** Gives a learner member status if their verified email address belongs to an active Glue Up member. */
    public function link(User $user): bool
    {
        if (! $user->hasVerifiedEmail()) {
            return false;
        }
        $member = GlueUpMember::where('is_active', true)->where('email', strtolower($user->email))->latest('member_since')->first();
        if (! $member) {
            return false;
        }
        $member->update(['user_id' => $user->id]);
        $user->fill(array_filter([
            'is_member' => true,
            'membership_status' => 'active',
            'membership_grade' => $member->membership_type,
            'company' => $user->company ?: $member->company,
            'phone' => $user->phone ?: $member->phone,
        ]));
        if ($user->isDirty()) {
            $user->save();
        }

        return true;
    }

    /**
     * Glue Up documents event times as "in the timezone UTC+08:00, regardless of the timezone in venueInfo":
     * read the clock time there and treat it as the time at the venue. The setting allows the plain
     * reading instead, should ACPM's events turn out to be stored that way.
     */
    public static function time(mixed $ms): ?Carbon
    {
        if (! is_numeric($ms)) {
            return null;
        }
        $zone = config('app.timezone');

        return setting('glueup_time_mode', 'clock') === 'instant'
            ? Carbon::createFromTimestampMs($ms, $zone)
            : Carbon::createFromTimestampMs($ms, '+08:00')->shiftTimezone($zone);
    }

    private function email(mixed $value): ?string
    {
        $email = strtolower(trim(is_string($value) ? $value : ''));

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5)) : '';
    }
}
