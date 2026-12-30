<?php

namespace App\Livewire\Candidacy;

use App\Models\Candidate;
use App\Services\Candidacy\Access;
use App\Services\Candidacy\CandidacyService;
use Livewire\Attributes\Locked;

/** Every candidacy screen checks, on every request, that the person may see this case, and in which role. */
trait ResolvesCase
{
    #[Locked]
    public int $candidateId;

    public function candidate(): Candidate
    {
        $c = Candidate::findOrFail($this->candidateId);
        abort_unless(app(Access::class)->canView(auth()->user(), $c), 403);

        return $c;
    }

    /** candidate, mentor, supervisor, staff or leader (looks only). */
    public function viewer(): string
    {
        $user = auth()->user();
        $c = $this->candidate();

        return match (true) {
            $user->id === $c->user_id => 'candidate',
            $user->id === $c->mentor_id => 'mentor',
            Access::canManage($user) => 'staff',
            Access::isStaff($user) => 'leader',
            default => 'supervisor',
        };
    }

    protected function service(): CandidacyService
    {
        return app(CandidacyService::class);
    }

    protected function guard(bool $allowed, string $message = 'You cannot change this.'): void
    {
        abort_unless($allowed, 403, $message);
    }

    protected function closedGuard(): void
    {
        abort_if($this->candidate()->status === 'closed', 403, 'This case is closed.');
    }
}
