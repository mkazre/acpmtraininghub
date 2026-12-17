<?php

namespace App\Console\Commands;

use App\Models\Enrolment;
use App\Notifications\LmsNotification;
use App\Support\AlertHooks;
use Illuminate\Console\Command;

/** Emails learners whose programme access ends within N days (once per enrolment). */
class NotifyExpiringAccess extends Command
{
    protected $signature = 'acpm:access-expiry {--days=7 : Warn this many days before access ends}';

    protected $description = 'Warn learners whose programme access is about to expire';

    public function handle(): int
    {
        $sent = 0;
        Enrolment::with(['user', 'course'])
            ->whereNull('completed_at')
            ->whereNull('expiry_notified_at')
            ->whereNotNull('expires_at')
            ->whereBetween('expires_at', [now(), now()->addDays((int) $this->option('days'))])
            ->chunkById(200, function ($enrolments) use (&$sent) {
                foreach ($enrolments as $e) {
                    if (! $e->user || ! $e->course) {
                        continue;
                    }
                    $e->user->notify(new LmsNotification('access_expiring', [
                        'subject' => 'Your access to '.$e->course->title.' ends soon',
                        'lines' => [
                            'Your access to '.$e->course->title.' ends on '.$e->expires_at->format('j F Y').'.',
                            'You are '.$e->progress_percent.'% of the way through. Finish now to earn your CPD credits and PrivySeal certificate.',
                        ],
                        'action' => ['Continue learning', route('courses.show', $e->course)],
                        'meta' => ['enrolment_id' => $e->id],
                    ]));
                    $e->forceFill(['expiry_notified_at' => now()])->saveQuietly();
                    AlertHooks::raise('access_expiring', 'Access of '.$e->user->name.' to '.$e->course->title.' ends on '.$e->expires_at->format('j F Y'), [$e->user->email.', '.$e->progress_percent.'% done'], url('/admin/users/'.$e->user_id.'/edit'));
                    $sent++;
                }
            });

        $this->info("Expiry warnings sent: $sent");

        return self::SUCCESS;
    }
}
