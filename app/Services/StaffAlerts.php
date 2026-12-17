<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\StaffAlert;
use App\Models\User;
use App\Notifications\StaffAlertMail;
use App\Support\AlertEvents;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Tells ACPM staff what happens on the Training Hub. Admins choose the addresses and the timing per
 * event under System, Notifications. Every message is stored first (Notification history), then sent
 * after the visitor has received their page, and tried again later when sending failed.
 */
class StaffAlerts
{
    public const DEFAULTS = ['emails' => [], 'all_admins' => false, 'facilitators' => true, 'digest_time' => '07:00', 'groups' => [], 'events' => []];

    private const COMBINE_FROM = 6; // this many messages at once for the same people become one email

    private const PER_HOUR = 40; // more than this in an hour (an attack, a big import) is combined every few minutes

    private const MAX_ATTEMPTS = 5;

    /** @var int[] waiting for the end of this request */
    private array $pending = [];

    private bool $busy = false;

    public function settings(): array
    {
        return array_merge(self::DEFAULTS, array_filter((array) Setting::get('staff_alerts', []), fn ($v) => $v !== null));
    }

    public function save(array $settings): void
    {
        Setting::put('staff_alerts', $settings);
    }

    public function mode(string $event): string
    {
        return $this->settings()['events'][$event]['mode'] ?? AlertEvents::find($event)[1] ?? 'off';
    }

    /** The addresses of the event itself, else of its group, else the main list. */
    public function recipients(string $event): array
    {
        $s = $this->settings();
        $own = ($s['events'][$event]['emails'] ?? []) ?: ($s['groups'][AlertEvents::groupOf($event)] ?? []);
        $to = collect($own ?: $this->mainList());
        if ($s['facilitators'] && in_array($event, ['assignment_new', 'quiz_marking'])) {
            $to = $to->merge(User::role('facilitator')->pluck('email'));
        }

        return self::clean($to);
    }

    public function mainList(): array
    {
        $s = $this->settings();
        $to = collect($s['emails'])->when($s['all_admins'], fn ($c) => $c->merge(User::role('admin')->pluck('email')));

        return self::clean($to) ?: self::clean(collect([setting('contact_email', 'admin@acpm.co.za')]));
    }

    /**
     * @param  array  $lines  short sentences; empty ones are left out
     * @param  array{reply_to?: ?string, dedupe?: ?string, hours?: int, except?: array}  $options
     *                                                                                             dedupe: the same thing is told once in this many hours, and counted
     *                                                                                             except: addresses that already received this in another way
     */
    public function raise(string $event, string $subject, array $lines = [], ?string $url = null, array $options = []): void
    {
        if ($this->busy) {
            return; // a problem while sending these messages must not create new ones
        }
        $this->safely(function () use ($event, $subject, $lines, $url, $options) {
            $mode = $this->mode($event);
            if ($mode === 'off') {
                return;
            }
            $to = array_values(array_diff($this->recipients($event), self::clean(collect($options['except'] ?? []))));
            $dedupe = isset($options['dedupe']) ? sha1($event.'|'.$options['dedupe']) : null;
            $values = [
                'event' => $event,
                'subject' => Str::limit(trim(preg_replace('/\s+/', ' ', $subject)), 250),
                'lines' => array_values(array_map(fn ($l) => Str::limit((string) $l, 3000), array_filter($lines, fn ($l) => filled($l)))),
                'url' => $url && strlen($url) <= 500 ? $url : null,
                'reply_to' => $options['reply_to'] ?? null,
                'mode' => $mode, 'recipients' => $to, 'unsent' => $to, 'dedupe' => $dedupe,
            ];
            DB::afterCommit(fn () => $this->safely(function () use ($values, $options, $to, $mode) {
                if (! $to) {
                    return;
                }
                if ($values['dedupe']) {
                    $same = StaffAlert::where('dedupe', $values['dedupe'])->where('created_at', '>', now()->subHours($options['hours'] ?? 24))
                        // A summary that has gone out cannot be counted up any more
                        ->when($mode === 'daily' && ! isset($options['hours']), fn ($q) => $q->where('status', 'queued'))->latest('id')->first();
                    if ($same) {
                        $same->increment('times');

                        return;
                    }
                }
                $alert = StaffAlert::create($values);
                if ($mode === 'now') {
                    $this->pending[] = $alert->id;
                }
            }));
        });
    }

    /** Runs at the end of each request and command, after the visitor has received their page. */
    public function flush(): void
    {
        $ids = $this->pending;
        $this->pending = [];
        if (! $ids) {
            return;
        }
        $this->safely(function () use ($ids) {
            if (StaffAlert::where('mode', 'now')->where('sent_at', '>', now()->subHour())->count() < self::PER_HOUR) {
                $this->deliver(StaffAlert::whereIn('id', $ids)->orderBy('id')->get());
            }
        });
    }

    /** Every few minutes, from the scheduled tasks or, when those do not run, from a page visit. */
    public function tick(): void
    {
        if (! Cache::add('staff-alerts-busy', 1, 300)) {
            return;
        }
        try {
            $this->safely(function () {
                StaffAlert::where('status', 'sending')->where('updated_at', '<', now()->subMinutes(30))->update(['status' => 'queued']);
                $waiting = StaffAlert::where('mode', 'now')->where('updated_at', '<', now()->subMinutes(5))->where('attempts', '<', self::MAX_ATTEMPTS)
                    ->whereIn('status', ['queued', 'failed'])->where('created_at', '>', now()->subDays(3))->orderBy('id')->limit(200)->get();
                $this->deliver($waiting, 2);
                $this->digest();
            });
        } finally {
            Cache::forget('staff-alerts-busy');
        }
    }

    /** The daily summary: one email per address with everything since the previous one. */
    public function digest(bool $force = false): int
    {
        $due = today()->setTimeFromTimeString($this->settings()['digest_time'] ?: '07:00');
        if (! $force && (now()->lt($due) || Setting::get('staff_digest_date') === today()->toDateString())) {
            return 0;
        }
        Setting::put('staff_digest_date', today()->toDateString());
        app(StaffAlertChecks::class)->daily();

        $alerts = $this->claim(StaffAlert::where('mode', 'daily')->whereIn('status', ['queued', 'failed'])->where('attempts', '<', self::MAX_ATTEMPTS)->orderBy('id')->limit(2000)->get());
        $left = [];
        $errors = [];
        $sent = 0;
        foreach ($alerts->flatMap(fn ($a) => $a->unsent ?? [])->unique() as $email) {
            $mine = $alerts->filter(fn ($a) => in_array($email, $a->unsent ?? []));
            $error = $this->mail($email, $this->digestMail($mine));
            $sent += (int) ($error === null);
            foreach ($error === null ? [] : $mine as $a) {
                $left[$a->id][] = $email;
                $errors[$a->id] = $error;
            }
        }
        $alerts->each(fn ($a) => $this->settle($a, $left[$a->id] ?? [], $errors[$a->id] ?? null));

        return $sent;
    }

    private function digestMail(Collection $alerts): StaffAlertMail
    {
        $blocks = [];
        foreach (AlertEvents::GROUPS as [, $events]) {
            foreach ($events as $event => [$label]) {
                $rows = $alerts->where('event', $event);
                if ($rows->isEmpty()) {
                    continue;
                }
                $lines = $rows->take(25)->map(function ($a) {
                    $details = implode("\n", $a->lines ?? []);

                    return '• '.$a->created_at->format('D H:i').'  '.$a->subject.($a->times > 1 ? ' ('.$a->times.' times)' : '').($details !== '' ? "\n".Str::limit($details, 400) : '');
                });
                if ($rows->count() > 25) {
                    $lines->push('… and '.($rows->count() - 25).' more. See Notification history in the admin panel.');
                }
                $blocks[] = ['title' => $label.' ('.$rows->count().')', 'lines' => $lines->values()->all(), 'url' => null];
            }
        }

        return new StaffAlertMail('Daily summary of the Training Hub: '.$alerts->count().' '.Str::plural('update', $alerts->count()), $blocks);
    }

    /** Sends to each address on its own, so one bad address does not stop the others. */
    private function deliver(Collection $alerts, int $combineFrom = self::COMBINE_FROM): void
    {
        $alerts = $this->claim($alerts);
        foreach ($alerts->groupBy(fn ($a) => implode(',', $a->unsent ?? [])) as $same) {
            foreach ($same->count() >= $combineFrom ? [$same] : $same->map(fn ($a) => collect([$a])) as $batch) {
                $left = [];
                $error = null;
                foreach ($batch->first()->unsent ?? [] as $email) {
                    $problem = $this->mail($email, $this->alertMail($batch));
                    if ($problem !== null) {
                        $left[] = $email;
                        $error = $problem;
                    }
                }
                $batch->each(fn ($a) => $this->settle($a, $left, $error));
            }
        }
    }

    private function alertMail(Collection $batch): StaffAlertMail
    {
        $blocks = $batch->map(fn ($a) => ['title' => $a->subject, 'lines' => $a->lines ?? [], 'url' => $a->url])->values()->all();

        return $batch->count() === 1
            ? new StaffAlertMail($batch->first()->subject, $blocks, $batch->first()->reply_to)
            : new StaffAlertMail($batch->count().' updates from the Training Hub', $blocks);
    }

    /** Two requests never send the same message: only the one that changes the status goes on. */
    private function claim(Collection $alerts): Collection
    {
        return $alerts->filter(fn ($a) => StaffAlert::whereKey($a->id)->whereIn('status', ['queued', 'failed'])->update(['status' => 'sending', 'updated_at' => now()]) === 1)->values();
    }

    private function settle(StaffAlert $alert, array $left, ?string $error): void
    {
        $alert->forceFill([
            'status' => $left ? 'failed' : 'sent', 'unsent' => $left, 'error' => $error ? Str::limit($error, 480) : null,
            'attempts' => $alert->attempts + 1, 'sent_at' => $left ? null : now(),
        ])->save();
    }

    /** @return string|null what went wrong */
    private function mail(string $email, StaffAlertMail $mail): ?string
    {
        $before = $this->busy;
        $this->busy = true;
        try {
            Notification::route('mail', $email)->notifyNow($mail);

            return null;
        } catch (\Throwable $e) {
            Log::warning('Staff notification not sent: '.$e->getMessage());

            return $e->getMessage() ?: class_basename($e);
        } finally {
            $this->busy = $before;
        }
    }

    /** Used by the test button. @return array<string, ?string> address => what went wrong */
    public function test(): array
    {
        return collect($this->mainList())->mapWithKeys(fn ($to) => [$to => $this->mail($to, new StaffAlertMail('Test message from the Training Hub', [
            ['title' => null, 'lines' => ['Notifications for ACPM staff are working for this address.'], 'url' => null],
        ]))])->all();
    }

    /** A notification must never break a sign-up or a payment. */
    private function safely(callable $do): void
    {
        try {
            $do();
        } catch (\Throwable $e) {
            if (app()->runningUnitTests()) {
                throw $e;
            }
            Log::warning('Staff notification problem: '.$e->getMessage());
        }
    }

    private static function clean(iterable $emails): array
    {
        return collect($emails)->map(fn ($e) => strtolower(trim((string) $e)))->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->unique()->values()->all();
    }
}
