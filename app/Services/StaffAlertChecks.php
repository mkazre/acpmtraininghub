<?php

namespace App\Services;

use App\Models\Assignment;
use App\Models\Comment;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Order;
use App\Models\QuizAttempt;
use App\Models\Review;
use App\Models\Setting;
use App\Models\TokenBatch;
use App\Services\GlueUp\GlueUpImport;
use App\Support\PendingMigrations;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Things nobody does, so nothing announces them: work left waiting, tokens about to expire, tasks that stopped. */
class StaffAlertChecks
{
    public function __construct(private StaffAlerts $alerts) {}

    /** Once a day, just before the daily summary goes out. */
    public function daily(): void
    {
        rescue(fn () => app(Memberships::class)->refresh());
        GlueUpImport::forgetOldFiles();

        $waiting = array_filter([
            'assignments to review' => Assignment::where('status', 'pending')->count(),
            'quizzes to mark' => QuizAttempt::where('status', 'pending_review')->count(),
            'EFT orders to check against the bank' => Order::where('status', 'pending')->where('gateway', 'eft')->where('created_at', '>', now()->subDays(60))->count(),
            'corporate accounts to check' => Company::where('status', 'pending')->count(),
            'company staff requests older than 3 days' => CompanyMember::where('status', 'requested')->where('updated_at', '<', now()->subDays(3))->count(),
            'programme reviews to approve' => Review::where('is_approved', false)->count(),
            'lesson comments to approve' => Comment::where('is_approved', false)->count(),
        ]);
        if ($waiting) {
            $this->alerts->raise('todo', 'Waiting for ACPM', [collect($waiting)->map(fn ($n, $what) => ucfirst($what).': '.$n)->implode("\n")], url('/admin'), ['dedupe' => 'todo']);
        }

        foreach (TokenBatch::with('company')->whereNull('voided_at')->whereBetween('expires_at', [now(), now()->addDays(30)])->get() as $batch) {
            if ($batch->company && ($left = $batch->available()) > 0) {
                $this->alerts->raise('tokens_expiring', $left.' '.Str::plural('token', $left).' of '.$batch->company->name.' will expire on '.$batch->expires_at->format('j F Y'), [
                    'These tokens have not been given to anyone yet. You may want to remind '.($batch->company->contact_name ?: 'the main contact').'.',
                ], app(CompanyService::class)->adminUrl($batch->company), ['dedupe' => 'batch'.$batch->id, 'hours' => 24 * 45]);
            }
        }
    }

    /** From page visits, because these tell about the scheduled tasks themselves and about new versions. */
    public function watch(): void
    {
        $seen = Setting::get('scheduler_seen_at');
        if ($seen && Carbon::parse($seen)->lt(now()->subHour())) {
            $this->alerts->raise('cron_stopped', 'The scheduled tasks have stopped', [
                'They last ran on '.Carbon::parse($seen)->timezone(config('app.timezone'))->format('j F Y, H:i').'. Reminders, backups, Glue Up updates and marketing emails wait until they run again.',
                'Please check the cron job in cPanel, or ask the hosting company.',
            ], null, ['dedupe' => 'cron', 'hours' => 72]);
        }

        $version = trim((string) @file_get_contents(base_path('VERSION')));
        $before = Setting::get('staff_alert_version');
        if ($version !== '' && $version !== $before && ! is_file(PendingMigrations::flag())) {
            Setting::put('staff_alert_version', $version);
            $this->alerts->raise('update_installed', 'Website update installed: version '.$version, [$before ? 'The previous version was '.$before.'.' : null]);
        }
    }
}
