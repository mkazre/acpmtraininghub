<?php

namespace App\Services;

use App\Models\Badge;
use App\Models\LearningActivity;
use App\Models\Progress;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Support\AlertHooks;

class BadgeService
{
    /** Award any newly earned badges; returns the newly awarded ones. */
    public function evaluate(User $user): array
    {
        $owned = $user->badges()->pluck('badges.id')->all();
        $new = [];

        foreach (Badge::whereNotIn('id', $owned)->get() as $badge) {
            $value = match ($badge->rule) {
                'first_lesson' => Progress::whereHas('enrolment', fn ($q) => $q->where('user_id', $user->id))->whereNotNull('completed_at')->count(),
                'courses_completed' => $user->enrolments()->whereNotNull('completed_at')->count(),
                'cpd_credits' => $user->cpdForCycle(),
                'streak_days' => LearningActivity::streak($user->id),
                'quiz_perfect' => QuizAttempt::where('user_id', $user->id)->where('percent', '>=', 100)->count(),
                'reviews' => $user->reviews()->count(),
                default => 0,
            };
            if ($value >= max(1, $badge->threshold)) {
                $user->badges()->attach($badge->id, ['awarded_at' => now()]);
                $new[] = $badge;
                AlertHooks::raise('badge', $user->name.' earned the badge '.$badge->name, [$user->email]);
            }
        }

        return $new;
    }
}
