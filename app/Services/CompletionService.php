<?php

namespace App\Services;

use App\Jobs\IssueCertificate;
use App\Models\Course;
use App\Models\CpdEntry;
use App\Models\Enrolment;
use App\Models\LiveSession;
use App\Models\SessionAttendance;
use App\Models\User;
use App\Notifications\LmsNotification;

class CompletionService
{
    public function complete(Enrolment $enrolment): void
    {
        if ($enrolment->completed_at) {
            return;
        }
        $enrolment->completed_at = now();
        $enrolment->progress_percent = 100;
        $enrolment->save();

        $course = $enrolment->course;
        $user = $enrolment->user;

        // a bundle's CPD hours are already on record through its programmes
        if ($course->cpd_credits > 0 && $course->format !== 'bundle') {
            CpdEntry::firstOrCreate(
                ['user_id' => $user->id, 'course_id' => $course->id, 'source' => 'course'],
                [
                    'credits' => $course->cpd_credits,
                    'cycle_year' => now()->year,
                    'description' => $course->title,
                    'awarded_at' => now(),
                ]
            );
        }

        $user->notify(new LmsNotification('course_completed', [
            'subject' => 'Programme completed: '.$course->title,
            'heading' => 'Congratulations, '.$user->first_name.'!',
            'lines' => [
                'You have completed '.$course->title.'.',
                $course->cpd_credits > 0 ? $course->cpd_label.' have been added to your CPD record.' : null,
                $course->certificate_enabled ? 'Your PrivySeal certificate is being issued and will be emailed to you shortly.' : null,
            ],
            'action' => ['View my learning', route('my-learning')],
        ]));

        if ($course->certificate_enabled) {
            IssueCertificate::dispatch($enrolment->id);
        }

        $this->completeBundles($user, $course);
    }

    /** Completes the bundles this learner took up once every programme in them is completed. */
    public function completeBundles(User $user, Course $course): void
    {
        $bundles = $course->format === 'bundle' ? collect([$course]) : $course->bundles()->where('format', 'bundle')->get();
        foreach ($bundles as $bundle) {
            $enrolment = Enrolment::where('user_id', $user->id)->where('course_id', $bundle->id)->whereNull('completed_at')->first();
            $children = $bundle->bundledCourses()->pluck('courses.id');
            if (! $enrolment || $children->isEmpty()) {
                continue;
            }
            $done = Enrolment::where('user_id', $user->id)->whereIn('course_id', $children)->whereNotNull('completed_at')->count();
            if ($done === $children->count()) {
                $this->complete($enrolment);
            }
        }
    }

    /** Award CPD for live-session attendance. */
    public function awardAttendance(LiveSession $session, User $user, int $minutes = 0): ?CpdEntry
    {
        // the register comes first: everyone marked present is on it, whether or not CPD is earned
        SessionAttendance::updateOrCreate(['live_session_id' => $session->id, 'user_id' => $user->id], ['minutes' => $minutes, 'attended' => true, 'marked_at' => now()]);
        if ($session->min_attendance_minutes && $minutes < $session->min_attendance_minutes) {
            return null;
        }
        if ($session->cpd_credits <= 0) {
            return null;
        }

        return CpdEntry::firstOrCreate(
            ['user_id' => $user->id, 'live_session_id' => $session->id, 'source' => 'live_session'],
            [
                'course_id' => $session->course_id,
                'credits' => $session->cpd_credits,
                'cycle_year' => $session->starts_at->year,
                'description' => $session->title,
                'awarded_at' => now(),
            ]
        );
    }
}
