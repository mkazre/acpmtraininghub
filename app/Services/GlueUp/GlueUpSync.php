<?php

namespace App\Services\GlueUp;

use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\GlueUpEvent;
use App\Models\GlueUpMember;
use App\Models\Lead;
use App\Models\Setting;
use App\Models\User;
use App\Services\CompanyService;
use App\Services\Memberships;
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

    /**
     * Glue Up's directory holds current members only and no expiry dates. People ACPM already has are recognised and
     * keep their details; only their membership is brought up to date. New people are added, and a lead who joined is converted.
     *
     * @return array{total: int, linked: int, new: int, converted: int}
     */
    public function members(): array
    {
        $started = now()->startOfSecond();
        $rows = $this->client->all('/membershipDirectory/members', ['projection' => [], 'filter' => [], 'order' => ['familyName' => 'asc']]);
        $memberships = app(Memberships::class);

        $first = ! GlueUpMember::exists(); // the first copy is not news
        $seen = $done = $new = $back = $converted = [];
        foreach ($rows as $row) {
            $person = $row['individualMember'] ?? Arr::first($row, fn ($v) => is_array($v) && isset($v['emailAddress'])) ?? $row;
            if (empty($person['id'])) {
                continue;
            }
            $seen[$person['id']] = true;
            $membership = $row['membership'] ?? $row;
            $email = $this->email(Arr::get($person, 'emailAddress.value'));
            $lastName = $this->text($person['familyName'] ?? '') ?: null;
            $since = $membership['startDate'] ?? null;
            $since = is_numeric($since) ? Carbon::createFromTimestampMs($since, config('app.timezone')) : null;
            $type = $this->text(Arr::get($membership, 'membershipType.title')) ?: null;
            $details = [
                'first_name' => $this->text($person['givenName'] ?? '') ?: null,
                'last_name' => $lastName,
                'company' => Str::limit($this->text($person['companyName'] ?? ''), 250) ?: null,
                'phone' => Arr::get($person, 'phone.value') ?: null,
                'member_since' => $since,
            ];

            $member = $this->known((int) $person['id'], $email, $lastName);
            if ($member && isset($done[$member->id])) {
                continue; // one person with two memberships, for example their own and their company's
            }
            $lead = ! $member && $email ? Lead::open()->where('email', $email)->first() : null;
            if ($lead) {
                $member = $memberships->convert($lead, ['member_since' => $since, 'source' => 'Glue Up'], 'Glue Up');
                $converted[] = $member->name;
            } elseif (! $member) {
                $member = new GlueUpMember(['source' => 'Glue Up']);
                $new[] = trim($details['first_name'].' '.$lastName) ?: (string) $email;
            } elseif (! $member->is_active) {
                $back[] = $member->name;
            }

            $memberships->fillBlanks($member, $details);
            if ($type && $type !== $member->membership_class) {
                // A different type in Glue Up is news (an upgrade, say). The first time, the fuller name from the export stays.
                $member->membership_type = $member->membership_class || ! $member->membership_type ? $type : $member->membership_type;
                $member->membership_class = $type;
            }
            $member->fill([
                'member_id' => $member->member_id && $member->member_id != $person['id'] && GlueUpMember::where('member_id', $person['id'])->exists() ? $member->member_id : $person['id'],
                'membership_id' => $row['membership']['id'] ?? $person['membershipId'] ?? null,
                'email' => $email ?? $member->email,
                'ended' => false, 'left_at' => null, 'synced_at' => $started,
            ])->save();
            $done[$member->id] = true;
        }
        $tell = fn (string $event, array $names, string $what) => $names && ! $first && AlertHooks::raise($event, count($names).' '.$what, [implode(', ', array_slice($names, 0, 50)).(count($names) > 50 ? ' and more' : '')], url('/admin/acpm-members'));
        $tell('member_new', $new, 'new in the ACPM member list of Glue Up');
        $tell('member_new', $back, 'back as ACPM members in Glue Up');
        $tell('lead_converted', $converted, 'leads became members in Glue Up');

        // An empty answer is far more likely to be a permission problem than ACPM having no members
        if ($seen) {
            GlueUpMember::whereNotNull('member_id')->where('synced_at', '<', $started)->whereNull('left_at')->update(['left_at' => today()]);
        }
        $memberships->refresh();

        return ['total' => count($seen), 'linked' => $memberships->linkAll(), 'new' => count($new), 'converted' => count($converted)];
    }

    /** The Glue Up number first, then the address. The numbers in the exports may come from another list, so there the name must match too. */
    private function known(int $id, ?string $email, ?string $lastName): ?GlueUpMember
    {
        $same = fn (GlueUpMember $m) => ! $lastName || ! $m->last_name || mb_strtolower($m->last_name) === mb_strtolower($lastName);

        return GlueUpMember::where('member_id', $id)->first()
            ?? ($email ? GlueUpMember::where('email', $email)->orderBy('member_id')->get()->first(fn ($m) => ! $m->member_id || $same($m)) : null)
            ?? GlueUpMember::where('glueup_contact_id', $id)->whereNull('member_id')->whereNotNull('last_name')->get()->first($same);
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
                ?? Company::whereNull('glueup_id')->whereNotNull('glueup_company_id')->where('search_name', Company::normalise($name))->orderByRaw('membership_status is null')->first()
                ?? new Company(['source' => 'glueup']);
            $since = $row['startDate'] ?? null;
            $company->fill([
                'glueup_id' => $row['id'],
                'glueup_membership_id' => $row['membershipId'] ?? null,
                'name' => $company->name ?: $name,
                'membership_type' => $this->text(Arr::get($row, 'membershipType.title')) ?: $company->membership_type,
                'membership_status' => 'active',
                'membership_left_at' => null,
                'member_since' => is_numeric($since) ? Carbon::createFromTimestampMs($since, config('app.timezone')) : $company->member_since,
                'phone' => $company->phone ?: (Str::limit((string) Arr::get($admin, 'phoneNumber.value'), 60, '') ?: null),
                'synced_at' => $started,
            ]);
            if (! $company->contact_user_id && $adminEmail) {
                $company->fill(['contact_email' => $adminEmail, 'contact_name' => trim($this->text($admin['givenName'] ?? '').' '.$this->text($admin['familyName'] ?? '')) ?: null]);
            }
            if ($company->membership_expires_at?->copy()->endOfDay()->isPast()) {
                $company->membership_expires_at = null; // still listed, so it was renewed; Glue Up does not say until when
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
            Company::whereNotNull('glueup_id')->where('synced_at', '<', $started)->whereNull('membership_left_at')->where('membership_status', '!=', 'lapsed')->update(['membership_left_at' => today()]);
            app(Memberships::class)->refresh();
            // People who left before ever using the Training Hub; anyone with an account is for the main contact to remove
            CompanyMember::where('source', 'glueup')->where('status', 'listed')->whereNull('user_id')->where('synced_at', '<', $started)->delete();
        }

        User::whereNotNull('email_verified_at')
            ->where(fn ($q) => $q->whereIn('email', CompanyMember::where('status', 'listed')->select('email'))
                ->orWhereIn('email', Company::whereNull('contact_user_id')->whereNotNull('contact_email')->select('contact_email')))
            ->eachById(fn (User $user) => app(CompanyService::class)->linkUser($user));

        return ['total' => $total, 'people' => $people];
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
