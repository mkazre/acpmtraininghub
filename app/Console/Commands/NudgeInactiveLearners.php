<?php

namespace App\Console\Commands;

use App\Models\Enrolment;
use App\Models\LearningActivity;
use App\Models\NotificationLog;
use App\Models\User;
use App\Notifications\LmsNotification;
use Illuminate\Console\Command;

/** One friendly reminder to learners with unfinished programmes who haven't learned for N days. */
class NudgeInactiveLearners extends Command
{
    protected $signature = 'acpm:nudge-inactive {--days=14 : Days without learning activity}';

    protected $description = 'Remind inactive learners to continue their programmes';

    public function handle(): int
    {
        $days = (int) $this->option('days');
        $cutoff = now()->subDays($days);
        $sent = 0;

        $userIds = Enrolment::whereNull('completed_at')->where('enrolled_at', '<=', $cutoff)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->distinct()->pluck('user_id');

        foreach (User::whereIn('id', $userIds)->cursor() as $user) {
            $active = LearningActivity::where('user_id', $user->id)->whereDate('day', '>=', $cutoff->toDateString())->exists();
            // At most one nudge per inactivity window.
            $nudged = NotificationLog::where('user_id', $user->id)->where('type', 'inactivity_nudge')->where('created_at', '>=', $cutoff)->exists();
            if ($active || $nudged) {
                continue;
            }
            $open = Enrolment::with('course')->where('user_id', $user->id)->whereNull('completed_at')
                ->orderByDesc('progress_percent')->limit(3)->get()->filter(fn ($e) => $e->course);
            if ($open->isEmpty()) {
                continue;
            }
            $lines = ['It has been a while since your last visit. Here is where you left off:'];
            foreach ($open as $e) {
                $lines[] = '• '.$e->course->title.': '.$e->progress_percent.'% complete';
            }
            $user->notify(new LmsNotification('inactivity_nudge', [
                'subject' => 'Pick up where you left off',
                'lines' => $lines,
                'action' => ['Continue learning', route('my-learning')],
            ]));
            $sent++;
        }

        $this->info("Inactivity reminders sent: $sent");

        return self::SUCCESS;
    }
}
