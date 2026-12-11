<?php

namespace App\Services;

use App\Jobs\IssueCertificate;
use App\Models\CpdEntry;
use App\Models\Enrolment;
use App\Models\LiveSession;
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

        if ($course->cpd_credits > 0) {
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
    }

    /** Award CPD for live-session attendance. */
    public function awardAttendance(LiveSession $session, User $user, int $minutes = 0): ?CpdEntry
    {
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
