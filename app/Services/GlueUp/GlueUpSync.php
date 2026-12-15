<?php

namespace App\Services\GlueUp;

use App\Models\GlueUpEvent;
use App\Models\GlueUpMember;
use App\Models\Setting;
use App\Models\User;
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
        foreach (['events' => 'glueup_sync_events', 'members' => 'glueup_sync_members'] as $part => $setting) {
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

        $seen = [];
        foreach ($rows as $row) {
            $person = $row['individualMember'] ?? Arr::first($row, fn ($v) => is_array($v) && isset($v['emailAddress'])) ?? $row;
            if (empty($person['id'])) {
                continue;
            }
            $membership = $row['membership'] ?? $row;
            $since = $membership['startDate'] ?? null;
            GlueUpMember::updateOrCreate(['member_id' => $person['id']], [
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
        }

        // An empty answer is far more likely to be a permission problem than ACPM having no members
        if ($seen) {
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

    private function text(mixed $value): string
    {
        return is_string($value) ? trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5)) : '';
    }
}
