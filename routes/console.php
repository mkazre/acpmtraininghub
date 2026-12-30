<?php

use App\Models\Setting;
use App\Services\Bunny\FileMover;
use App\Services\Bunny\VideoFetcher;
use App\Services\Candidacy\CandidacyService;
use App\Services\Memberships;
use App\Services\StaffAlerts;
use Illuminate\Support\Facades\Schedule;

/*
| Scheduled jobs. On the server, one cron entry runs them all:
|   * * * * * cd /path/to/acpm-lms && php artisan schedule:run >> /dev/null 2>&1
*/

Schedule::command('acpm:drip-notify')->dailyAt('07:00')->withoutOverlapping();
Schedule::command('acpm:access-expiry')->dailyAt('07:15')->withoutOverlapping();
Schedule::command('acpm:nudge-inactive')->weeklyOn(2, '09:00')->withoutOverlapping(); // Tuesdays
Schedule::command('acpm:cart-reminders')->hourly()->withoutOverlapping();

Schedule::command('acpm:glueup-sync')->hourlyAt(20)->withoutOverlapping();

// ACPM membership renewal reminders, when switched on: a few at a time because of the hosting company's hourly limit
Schedule::call(fn () => app(Memberships::class)->remind())->name('membership-reminders')->everyFiveMinutes()->between('07:00', '19:00')->withoutOverlapping();

// Shows the admin panel that the cron job works, and sends campaign emails in small batches
Schedule::call(fn () => Setting::put('scheduler_seen_at', now()->toIso8601String()))->name('scheduler-seen')->everyMinute();
Schedule::command('acpm:send-campaigns')->everyMinute()->withoutOverlapping(10);

// Emails to ACPM staff: the daily summary and messages that could not be sent before
Schedule::call(fn () => app(StaffAlerts::class)->tick())->name('staff-alerts')->everyFiveMinutes();

// Finishes work at Bunny that could not be done at the time
Schedule::call(fn () => app(FileMover::class)->tidy())->name('bunny-files')->everyTenMinutes()->withoutOverlapping(15);
Schedule::call(fn () => app(VideoFetcher::class)->tick())->name('bunny-video-fetches')->everyFiveMinutes()->withoutOverlapping(10);

// Structured Candidacy: reminders about due and overdue actions, once a day
Schedule::call(fn () => app(CandidacyService::class)->dailyReminders())->name('candidacy-reminders')->hourly();

Schedule::command('backup:clean')->dailyAt('01:30');
Schedule::command('backup:run')->dailyAt('02:00')->withoutOverlapping();
Schedule::command('backup:monitor')->dailyAt('03:00');
Schedule::command('model:prune')->daily();

// Queued work (certificates, emails, webhooks). Shared hosting has no long-running worker,
// so the scheduler starts one each minute that exits once the queue is empty.
Schedule::command('queue:work --stop-when-empty --max-time=55 --tries=3')->everyMinute()->withoutOverlapping()->runInBackground();
