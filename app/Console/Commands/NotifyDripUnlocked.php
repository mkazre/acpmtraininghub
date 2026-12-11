<?php

namespace App\Console\Commands;

use App\Models\Enrolment;
use App\Models\Lesson;
use App\Models\NotificationLog;
use App\Notifications\LmsNotification;
use App\Services\ProgressService;
use Illuminate\Console\Command;

/** Emails learners when a drip-fed lesson becomes available (once per lesson per learner). */
class NotifyDripUnlocked extends Command
{
    protected $signature = 'acpm:drip-notify';

    protected $description = 'Tell learners when drip-fed lessons unlock';

    public function handle(ProgressService $progress): int
    {
        $lessons = Lesson::with('course')->whereIn('drip_type', ['days', 'date'])->get()->groupBy('course_id');
        $sent = 0;

        foreach ($lessons as $courseId => $courseLessons) {
            Enrolment::with('user')->where('course_id', $courseId)->whereNull('completed_at')
                ->chunkById(200, function ($enrolments) use ($courseLessons, $progress, &$sent) {
                    foreach ($enrolments as $e) {
                        if (! $e->user || ! $e->isActive()) {
                            continue;
                        }
                        foreach ($courseLessons as $lesson) {
                            $at = $progress->availableAt($lesson, $e);
                            // Unlocked within the last day, so a missed run doesn't email weeks-old unlocks.
                            if (! $at || $at->isFuture() || $at->lt(now()->subDay())) {
                                continue;
                            }
                            $already = NotificationLog::where('user_id', $e->user_id)->where('type', 'drip_unlocked')
                                ->where('meta->lesson_id', $lesson->id)->exists();
                            if ($already) {
                                continue;
                            }
                            $e->user->notify(new LmsNotification('drip_unlocked', [
                                'subject' => 'New lesson available: '.$lesson->title,
                                'lines' => ['A new lesson is now open in '.$lesson->course->title.': '.$lesson->title.'.'],
                                'action' => ['Start the lesson', route('lessons.show', [$lesson->course, $lesson])],
                                'meta' => ['lesson_id' => $lesson->id],
                            ]));
                            $sent++;
                        }
                    }
                });
        }

        $this->info("Drip notifications sent: $sent");

        return self::SUCCESS;
    }
}
