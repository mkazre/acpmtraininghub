<?php

namespace App\Services;

use App\Models\AccessGrant;
use App\Models\Course;
use App\Models\Enrolment;
use App\Models\User;
use App\Notifications\LmsNotification;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Lets learners start programmes they were given access to: by ACPM, or with a token from their company. */
class AccessService
{
    public function __construct(private EnrolmentService $enrolments) {}

    /** Grants with something left to choose. Unlimited ones first, then whichever runs out soonest. */
    public function grantsFor(User $user): Collection
    {
        return AccessGrant::usable()->where('user_id', $user->id)->with('company')->withCount('uses')->get()
            ->filter(fn (AccessGrant $g) => $g->remaining() !== 0)
            ->sortBy(fn (AccessGrant $g) => [$g->quantity === null ? 0 : 1, $g->scope === 'courses' ? 0 : 1, $g->use_by?->timestamp ?? PHP_INT_MAX])
            ->values();
    }

    public function grantFor(?User $user, Course $course): ?AccessGrant
    {
        return $user ? $this->grantsFor($user)->first(fn (AccessGrant $g) => $g->covers($course)) : null;
    }

    /** Starts a programme with a grant. Throws DomainException with a message fit for the screen. */
    public function start(User $user, Course $course, AccessGrant $grant): Enrolment
    {
        return DB::transaction(function () use ($user, $course, $grant) {
            $grant = AccessGrant::usable()->where('user_id', $user->id)->lockForUpdate()->find($grant->id);
            if (! $grant || $grant->remaining() === 0 || ! $grant->covers($course)) {
                throw new DomainException('Your access does not cover this programme any more.');
            }
            if ($grant->company_id && ! $user->hasVerifiedEmail()) {
                throw new DomainException('Please verify your email address first. Your company gave this access to the person who owns it.');
            }
            $current = $this->enrolments->enrolment($user, $course);
            if ($current?->isActive()) {
                return $current; // nothing is used up
            }
            if ($missing = $this->enrolments->missingPrerequisites($user, $course)->first()) {
                throw new DomainException('“'.$missing->title.'” must be completed before this programme can start.');
            }

            $enrolment = $this->enrolments->enrol($user, $course, $grant->company_id ? 'company' : 'access', [
                'expires_at' => $this->expiry($course, $grant->access_until),
            ]);
            $grant->uses()->create(['enrolment_id' => $enrolment->id, 'course_id' => $course->id]);

            return $enrolment;
        });
    }

    /** Takes a grant back. Programmes already begun stay open and stay spent. */
    public function revoke(AccessGrant $grant): void
    {
        DB::transaction(function () use ($grant) {
            $grant = AccessGrant::lockForUpdate()->findOrFail($grant->id);
            foreach ($grant->uses()->with(['enrolment', 'course'])->get() as $use) {
                $e = $use->enrolment;
                if ($e && ! $e->completed_at && ! $e->progress()->exists() && $use->created_at->gt(now()->subDays(14)) && $use->course?->format !== 'bundle') {
                    $e->delete(); // removes the use as well
                }
            }
            $grant->update(['revoked_at' => now()]);
        });
    }

    /**
     * Access given by ACPM staff. "Specific programmes" enrols straight away; everything else leaves the choice to the learner.
     *
     * @param  array  $data  the form in App\Filament\Support\AccessForm
     */
    public function give(User $user, array $data, ?User $by = null): ?AccessGrant
    {
        $until = filled($data['access_until'] ?? null) ? Carbon::parse($data['access_until'])->endOfDay() : null;
        if ($data['access'] === 'courses_all') {
            foreach (Course::whereIn('id', $data['course_ids'])->get() as $course) {
                $this->enrolments->enrol($user, $course, 'admin', $until ? ['expires_at' => $until] : []);
            }

            return null;
        }

        $grant = AccessGrant::create(self::rules($data) + [
            'user_id' => $user->id,
            'use_by' => filled($data['use_by'] ?? null) ? Carbon::parse($data['use_by'])->endOfDay() : null,
            'access_until' => $until,
            'note' => $data['note'] ?? null,
            'granted_by' => $by?->id,
        ]);
        $this->announce($grant, 'ACPM');

        return $grant;
    }

    /** Turns the form's answer into the columns shared by grants and token batches. */
    public static function rules(array $data): array
    {
        $access = $data['access'];
        $scope = str_starts_with($access, 'courses') ? 'courses' : (str_starts_with($access, 'category') ? 'category' : 'all');

        return [
            'scope' => $scope,
            'course_ids' => $scope === 'courses' ? array_map('intval', array_values($data['course_ids'] ?? [])) : null,
            'category_ids' => $scope === 'category' ? array_map('intval', array_values($data['category_ids'] ?? [])) : null,
            'quantity' => str_ends_with($access, '_n') ? (int) $data['quantity'] : null,
            'include_closed' => (bool) ($data['include_closed'] ?? true),
        ];
    }

    public function announce(AccessGrant $grant, string $from): void
    {
        $grant->user->notify(new LmsNotification('access_granted', [
            'subject' => 'You can now start training on the ACPM Training Hub',
            'heading' => 'You have been given access to training',
            'lines' => [
                $from.' has given you access to: '.$grant->summary.'.',
                'Choose your '.($grant->quantity === 1 ? 'programme' : 'programmes').' under My learning. You can start straight away.',
                $grant->use_by ? 'Please choose before '.$grant->use_by->format('j F Y').'.' : null,
            ],
            'action' => ['Choose a programme', route('my-learning.access')],
        ]));
    }

    private function expiry(Course $course, ?Carbon $until): ?Carbon
    {
        $own = $course->access_days ? Carbon::now()->addDays($course->access_days) : null;

        return $own && $until ? $own->min($until) : ($own ?? $until);
    }
}
