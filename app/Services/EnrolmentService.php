<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Enrolment;
use App\Models\Group;
use App\Models\User;
use App\Notifications\LmsNotification;
use Illuminate\Support\Collection;

class EnrolmentService
{
    public function enrol(User $user, Course $course, string $source = 'free', array $extra = []): Enrolment
    {
        $enrolment = Enrolment::firstOrNew(['user_id' => $user->id, 'course_id' => $course->id]);
        $isNew = ! $enrolment->exists;

        $enrolment->fill(array_merge([
            'source' => $isNew ? $source : $enrolment->source,
            'enrolled_at' => $enrolment->enrolled_at ?? now(),
        ], $extra));

        // (Re)purchase extends or resets expiry
        if ($course->access_days && ! array_key_exists('expires_at', $extra) && ($isNew || in_array($source, ['purchase', 'admin']))) {
            $enrolment->expires_at = now()->addDays($course->access_days);
        }
        $enrolment->save();

        // Bundles grant every child course
        if ($course->format === 'bundle') {
            foreach ($course->bundledCourses as $child) {
                $this->enrol($user, $child, 'bundle', array_intersect_key($extra, array_flip(['order_id', 'group_id', 'expires_at'])));
            }
            // programmes finished before the bundle was taken up count too
            app(CompletionService::class)->completeBundles($user, $course);
        }

        if ($isNew) {
            $user->notify(new LmsNotification('enrolled', [
                'subject' => 'You are enrolled: '.$course->title,
                'heading' => 'Welcome to '.$course->title,
                'lines' => [
                    'You now have access to this programme on the ACPM Training Hub.',
                    $enrolment->expires_at ? 'Your access runs until '.$enrolment->expires_at->format('j F Y').'.' : null,
                ],
                'action' => ['Start learning', route('courses.show', $course)],
            ]));
        }

        return $enrolment;
    }

    public function unenrol(User $user, Course $course): void
    {
        Enrolment::where('user_id', $user->id)->where('course_id', $course->id)->delete();
    }

    public function enrolment(?User $user, Course $course): ?Enrolment
    {
        if (! $user) {
            return null;
        }

        return Enrolment::where('user_id', $user->id)->where('course_id', $course->id)->first();
    }

    /** Can the user open the course content at all? */
    public function canAccess(?User $user, Course $course): bool
    {
        if ($course->access_mode === 'open') {
            return true;
        }
        if (! $user) {
            return false;
        }
        if ($user->hasAnyRole(['admin', 'editor', 'facilitator'])) {
            return true;
        }
        $e = $this->enrolment($user, $course);

        return $e && $e->isActive();
    }

    /** Prerequisite courses the user has not yet completed. */
    public function missingPrerequisites(?User $user, Course $course): Collection
    {
        $pre = $course->prerequisites;
        if ($pre->isEmpty()) {
            return collect();
        }
        if (! $user) {
            return $pre;
        }
        $done = Enrolment::where('user_id', $user->id)->whereNotNull('completed_at')->pluck('course_id')->all();

        return $pre->reject(fn ($c) => in_array($c->id, $done))->values();
    }

    /** Self-enrolment for free/open courses. */
    public function canSelfEnrol(?User $user, Course $course): bool
    {
        return $user
            && in_array($course->access_mode, ['open', 'free'])
            && $this->missingPrerequisites($user, $course)->isEmpty();
    }

    public function enrolGroup(Group $group, Course $course): int
    {
        $n = 0;
        foreach ($group->members as $member) {
            $this->enrol($member, $course, 'group', ['group_id' => $group->id]);
            $n++;
        }

        return $n;
    }
}
