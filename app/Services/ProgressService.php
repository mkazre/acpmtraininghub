<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Enrolment;
use App\Models\Lesson;
use App\Models\Progress;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Topic;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class ProgressService
{
    public function __construct(protected CompletionService $completion) {}

    /** Map of "type:id" => Progress for an enrolment. */
    public function progressMap(?Enrolment $enrolment): Collection
    {
        if (! $enrolment) {
            return collect();
        }

        return $enrolment->progress()->get()->keyBy(fn (Progress $p) => $this->typeFor($p->progressable_type).':'.$p->progressable_id);
    }

    public function typeFor(string $class): string
    {
        return match ($class) {
            Lesson::class => 'lesson',
            Topic::class => 'topic',
            Quiz::class => 'quiz',
            default => $class,
        };
    }

    public function isComplete(Collection $map, Model $step): bool
    {
        return (bool) optional($map->get($step->stepKey()))->completed_at;
    }

    /**
     * Status of every step for the outline: done|current|todo|locked + reason.
     */
    public function outline(Course $course, ?Enrolment $enrolment, ?Model $current = null): Collection
    {
        $map = $this->progressMap($enrolment);
        $steps = $course->steps();
        $prevDone = true;

        return $steps->map(function ($step) use ($map, $enrolment, $course, $current, &$prevDone) {
            $done = $this->isComplete($map, $step);
            $lock = $this->lockReason($course, $enrolment, $step, $prevDone);
            $status = $done ? 'done' : ($lock ? 'locked' : 'todo');
            if ($current && $current->stepKey() === $step->stepKey()) {
                $status = $done ? 'done-current' : 'current';
            }
            // linear: everything after an incomplete *required* step is locked
            $required = ! ($step instanceof Quiz) || $step->required_for_completion;
            $prevDone = $prevDone && ($done || ! $required);

            return ['step' => $step, 'status' => $status, 'lock' => $lock, 'done' => $done];
        });
    }

    /** Returns a human reason if the step is locked, null if accessible. */
    public function lockReason(Course $course, ?Enrolment $enrolment, Model $step, ?bool $previousDone = null): ?string
    {
        if (! $enrolment) {
            if ($course->access_mode === 'open' || ($step instanceof Lesson && $step->is_preview)) {
                return null;
            }

            return 'Enrol to unlock';
        }
        if (! $enrolment->isActive()) {
            return 'Your access expired on '.$enrolment->expires_at->format('j M Y');
        }

        // Drip (lessons, topics inherit from their lesson)
        $lesson = $step instanceof Lesson ? $step : ($step instanceof Topic ? $step->lesson : $step->lesson);
        if ($lesson && ($available = $this->availableAt($lesson, $enrolment)) && $available->isFuture()) {
            return 'Available '.$available->format('j M Y');
        }

        if ($course->linear_progression) {
            if ($previousDone === null) {
                $previousDone = $this->previousStepsDone($course, $enrolment, $step);
            }
            if (! $previousDone) {
                return 'Complete the previous step first';
            }
        }

        return null;
    }

    public function availableAt(Lesson $lesson, Enrolment $enrolment): ?Carbon
    {
        return match ($lesson->drip_type) {
            'days' => $enrolment->enrolled_at->clone()->startOfDay()->addDays((int) $lesson->drip_value),
            'date' => $lesson->drip_value ? Carbon::parse($lesson->drip_value) : null,
            default => null,
        };
    }

    public function previousStepsDone(Course $course, Enrolment $enrolment, Model $step): bool
    {
        $map = $this->progressMap($enrolment);
        foreach ($course->steps() as $s) {
            if ($s->stepKey() === $step->stepKey()) {
                return true;
            }
            $required = ! ($s instanceof Quiz) || $s->required_for_completion;
            if ($required && ! $this->isComplete($map, $s)) {
                return false;
            }
        }

        return true;
    }

    public function touch(Enrolment $enrolment, Model $step): Progress
    {
        $p = Progress::firstOrCreate(
            ['enrolment_id' => $enrolment->id, 'progressable_type' => $step::class, 'progressable_id' => $step->id],
            ['started_at' => now()]
        );
        $enrolment->forceFill(['last_step_type' => $step->stepType(), 'last_step_id' => $step->id])->save();

        return $p;
    }

    public function saveVideoPosition(Enrolment $enrolment, Model $step, int $seconds, bool $ended = false): Progress
    {
        $p = $this->touch($enrolment, $step);
        $p->last_position_seconds = max($p->last_position_seconds, $seconds);
        if ($ended) {
            $p->video_completed = true;
        }
        $p->save();

        return $p;
    }

    /**
     * Why a step cannot be marked complete yet (timer, video, assignment, quiz), or null.
     */
    public function completionBlocker(Enrolment $enrolment, Model $step): ?string
    {
        $p = Progress::where(['enrolment_id' => $enrolment->id, 'progressable_type' => $step::class, 'progressable_id' => $step->id])->first();

        if (! empty($step->timer_seconds)) {
            $elapsed = $p?->started_at ? (int) $p->started_at->diffInSeconds(now()) : 0;
            if ($elapsed < $step->timer_seconds) {
                $left = $step->timer_seconds - $elapsed;

                return 'You can mark this complete in '.gmdate($left >= 3600 ? 'G:i:s' : 'i:s', $left).'.';
            }
        }
        if (! empty($step->video_completion_required) && $step->video_url && ! $p?->video_completed) {
            return 'Watch the video to the end to complete this step.';
        }
        if ($step instanceof Lesson && $step->assignment_enabled) {
            $approved = $step->assignments()->where('user_id', $enrolment->user_id)->where('status', 'approved')->exists();
            if (! $approved) {
                return 'Your assignment must be submitted and approved first.';
            }
        }
        if ($step instanceof Lesson) {
            // Topics must be done before the parent lesson
            $map = $this->progressMap($enrolment);
            foreach ($step->topics as $t) {
                if (! $this->isComplete($map, $t)) {
                    return 'Complete all topics in this lesson first.';
                }
            }
        }

        return null;
    }

    public function markComplete(Enrolment $enrolment, Model $step, bool $force = false): array
    {
        $course = $enrolment->course;
        if (! $force) {
            if ($reason = $this->lockReason($course, $enrolment, $step)) {
                return ['ok' => false, 'message' => $reason];
            }
            if ($reason = $this->completionBlocker($enrolment, $step)) {
                return ['ok' => false, 'message' => $reason];
            }
        }
        $p = $this->touch($enrolment, $step);
        if (! $p->completed_at) {
            $p->completed_at = now();
            $p->save();
            \App\Models\LearningActivity::record($enrolment->user_id, 1);
        }

        // Auto-complete a lesson when its last topic is completed and the lesson has no other gate
        if ($step instanceof Topic) {
            $lesson = $step->lesson;
            if (! $this->completionBlocker($enrolment, $lesson) && ! $lesson->timer_seconds && ! $lesson->video_completion_required) {
                $lp = $this->touch($enrolment, $lesson);
                $lp->completed_at ??= now();
                $lp->save();
            }
        }

        $this->recalculate($enrolment);
        rescue(fn () => app(\App\Services\BadgeService::class)->evaluate($enrolment->user), null, false);

        return ['ok' => true, 'message' => 'Marked as complete'];
    }

    public function markIncomplete(Enrolment $enrolment, Model $step): void
    {
        Progress::where(['enrolment_id' => $enrolment->id, 'progressable_type' => $step::class, 'progressable_id' => $step->id])
            ->update(['completed_at' => null]);
        $this->recalculate($enrolment);
    }

    public function recalculate(Enrolment $enrolment): Enrolment
    {
        $course = $enrolment->course;
        $course->flushSteps();
        $steps = $course->steps();
        $map = $this->progressMap($enrolment);

        $required = $steps->filter(fn ($s) => ! ($s instanceof Quiz) || $s->required_for_completion);
        $total = max(1, $required->count());
        $done = $required->filter(fn ($s) => $this->isComplete($map, $s))->count();
        $pct = $steps->isEmpty() ? 0 : (int) floor($done / $total * 100);

        $enrolment->progress_percent = $pct;
        $enrolment->save();

        if ($steps->isNotEmpty() && $done >= $required->count() && ! $enrolment->completed_at) {
            $this->completion->complete($enrolment);
        }

        return $enrolment;
    }

    /** First incomplete accessible step (resume point). */
    public function resumeStep(Course $course, ?Enrolment $enrolment): ?Model
    {
        $steps = $course->steps();
        if ($steps->isEmpty()) {
            return null;
        }
        if ($enrolment && $enrolment->last_step_type) {
            $last = $steps->first(fn ($s) => $s->stepType() === $enrolment->last_step_type && $s->id == $enrolment->last_step_id);
            $map = $this->progressMap($enrolment);
            if ($last && ! $this->isComplete($map, $last)) {
                return $last;
            }
        }
        $map = $this->progressMap($enrolment);

        return $steps->first(fn ($s) => ! $this->isComplete($map, $s)) ?? $steps->first();
    }

    public function quizPassed(User $user, Quiz $quiz): bool
    {
        return QuizAttempt::where('user_id', $user->id)->where('quiz_id', $quiz->id)->where('passed', true)->exists();
    }
}
