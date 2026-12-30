<?php

namespace App\Services\Candidacy;

use App\Models\Candidate;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may see and do what on the Structured Candidacy Programme.
 * Coordinators run the programme; programme leadership sees summaries and may open cases but changes nothing;
 * mentors see only the candidates assigned to them; workplace supervisors only the work items assigned to them.
 */
class Access
{
    public const ROLES = [
        'candidacy_coordinator' => 'Candidacy coordinator',
        'programme_leader' => 'Programme leadership',
        'mentor' => 'Mentor',
        'workplace_supervisor' => 'Workplace supervisor',
    ];

    public static function isStaff(?User $user): bool
    {
        return (bool) $user?->hasAnyRole(['admin', 'candidacy_coordinator', 'programme_leader']);
    }

    /** Staff who may change cases. Programme leadership only looks. */
    public static function canManage(?User $user): bool
    {
        return (bool) $user?->hasAnyRole(['admin', 'candidacy_coordinator']);
    }

    public function canView(?User $user, Candidate $candidate): bool
    {
        if (! $user) {
            return false;
        }

        return self::isStaff($user) || $user->id === $candidate->user_id || $user->id === $candidate->mentor_id
            || $user->id === $candidate->supervisor_id || $candidate->evidence()->where('supervisor_id', $user->id)->exists();
    }

    /** Mentors see everything on the cases assigned to them. */
    public function isMentorOf(?User $user, Candidate $candidate): bool
    {
        return $user && $candidate->mentor_id === $user->id;
    }

    /** Cases a person may open from the mentor and supervisor workspace. */
    public static function workspaceCases(User $user): Builder
    {
        return Candidate::query()->where(fn ($q) => $q->where('mentor_id', $user->id)->orWhere('supervisor_id', $user->id)
            ->orWhereHas('evidence', fn ($e) => $e->where('supervisor_id', $user->id)));
    }

    /** The role a person acted in, written to the case history. */
    public static function roleOf(?User $user, ?Candidate $candidate = null): string
    {
        if (! $user) {
            return 'System';
        }
        if ($candidate && $user->id === $candidate->user_id) {
            return 'Candidate';
        }
        if ($candidate && $user->id === $candidate->mentor_id) {
            return 'Mentor';
        }
        if ($candidate && ($user->id === $candidate->supervisor_id || $candidate->evidence()->where('supervisor_id', $user->id)->exists())) {
            return 'Workplace supervisor';
        }

        return match (true) {
            $user->hasRole('admin') => 'Administrator',
            $user->hasRole('candidacy_coordinator') => 'Candidacy coordinator',
            $user->hasRole('programme_leader') => 'Programme leadership',
            default => 'User',
        };
    }
}
