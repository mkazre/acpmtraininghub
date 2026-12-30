<?php

namespace App\Services\Candidacy;

use App\Models\Candidacy\Competency;
use App\Models\Candidacy\Stage;
use App\Models\Candidacy\Track;
use App\Models\Candidate;
use App\Models\CandidateAction;
use App\Models\CandidateEvidence;
use Illuminate\Support\Collection;

/**
 * Where a candidate stands, worked out from their records (the status and progress rules of the specification):
 * - one current stage, from the last completed milestone, following the stages in the order ACPM set them;
 * - the next action: the earliest overdue blocking action, then the earliest upcoming blocking action, then the next open action;
 * - competency coverage: verified applicable areas out of assigned applicable areas, with learning and practice kept apart;
 * - practical hours counted once per activity, however many competency areas it supports.
 */
class Progress
{
    /** @return Collection<int, Stage> */
    public function stages(): Collection
    {
        return Stage::live()->ordered()->get();
    }

    public function milestoneDone(Candidate $c, Stage $stage): bool
    {
        return match ($stage->completes_when) {
            'intake_verified' => (bool) $c->intake_verified_at,
            'released' => (bool) $c->released_at,
            'idp_agreed' => (bool) $c->idp_agreed_at,
            'evidence_complete' => (bool) $c->evidence_complete_at || $this->coverage($c)['all_submitted'],
            'coverage_verified' => $this->coverage($c)['complete'],
            'ready' => (bool) $c->ready_at,
            'submitted' => (bool) $c->submitted_at,
            'outcome' => (bool) $c->outcome_at,
            default => $c->events()->where('type', 'stage_completed')->where('data->stage_id', $stage->id)->exists(),
        };
    }

    /** The first stage whose milestone is not done; the last stage when all are done. */
    public function currentStage(Candidate $c): ?Stage
    {
        $stages = $this->stages();
        foreach ($stages as $stage) {
            if (! $this->milestoneDone($c, $stage)) {
                return $stage;
            }
        }

        return $stages->last();
    }

    /** @return list<array{stage: Stage, done: bool, current: bool}> */
    public function timeline(Candidate $c): array
    {
        $current = $this->currentStage($c);
        $out = [];
        foreach ($this->stages() as $stage) {
            $out[] = ['stage' => $stage, 'done' => $this->milestoneDone($c, $stage), 'current' => $current && $current->id === $stage->id];
        }

        return $out;
    }

    /** The one action to show, by the rule in the specification. */
    public function nextAction(Candidate $c): ?CandidateAction
    {
        $open = $c->actions()->open()->get();
        $today = today();
        $byDue = fn (Collection $list) => $list->sortBy(fn ($a) => [$a->due_on?->timestamp ?? PHP_INT_MAX, $a->sort, $a->id])->first();

        return $byDue($open->filter(fn ($a) => $a->blocking && $a->due_on && $a->due_on->lt($today)))
            ?? $byDue($open->filter(fn ($a) => $a->blocking))
            ?? $byDue($open);
    }

    /** Competency areas the plan assigns to this candidate. */
    public function assignedCompetencies(Candidate $c): Collection
    {
        $idp = $c->idps()->where('status', 'agreed')->first() ?? $c->currentIdp;
        $ids = $idp ? $idp->assignedCompetencyIds() : [];

        return Competency::whereIn('id', $ids)->ordered()->get();
    }

    /**
     * The competency matrix and coverage. Practice and learning are counted separately; only practical evidence
     * verified by the supervisor and reviewed by the mentor (or accepted) counts as verified practice.
     */
    public function coverage(Candidate $c): array
    {
        $assigned = $this->assignedCompetencies($c);
        $evidence = $c->evidence()->where('status', '!=', 'archived')->get();
        $rows = [];
        foreach ($assigned as $comp) {
            $for = $evidence->filter(fn (CandidateEvidence $e) => in_array($comp->id, array_map('intval', (array) $e->competency_ids), true));
            $practice = $for->where('kind', 'practical');
            $learning = $for->where('kind', 'learning');
            $rows[] = [
                'competency' => $comp,
                'practice_submitted' => $practice->whereNotIn('status', ['draft'])->count(),
                'practice_verified' => $practice->whereIn('status', CandidateEvidence::VERIFIED)->count(),
                'learning_submitted' => $learning->whereNotIn('status', ['draft'])->count(),
                'learning_done' => $learning->whereIn('status', CandidateEvidence::VERIFIED)->count(),
                'evidence' => $for->values(),
            ];
        }
        $verified = collect($rows)->filter(fn ($r) => $r['practice_verified'] > 0)->count();
        $submitted = collect($rows)->filter(fn ($r) => $r['practice_submitted'] > 0)->count();
        $total = count($rows);

        return [
            'rows' => $rows,
            'assigned' => $total,
            'verified' => $verified,
            'submitted' => $submitted,
            'learning' => collect($rows)->filter(fn ($r) => $r['learning_done'] > 0)->count(),
            'all_submitted' => $total > 0 && $submitted === $total,
            'complete' => $total > 0 && $verified === $total,
            'percent' => $total ? (int) round($verified / $total * 100) : 0,
        ];
    }

    /** Practical hours, each activity counted once. Verified hours only count verified practice. */
    public function hours(Candidate $c): array
    {
        $practice = $c->evidence()->where('kind', 'practical')->where('status', '!=', 'archived')->get();

        return [
            'recorded' => (float) $practice->whereNotIn('status', ['draft'])->sum('hours'),
            'verified' => (float) $practice->whereIn('status', ['supervisor_verified', ...CandidateEvidence::VERIFIED])->sum('hours'),
        ];
    }

    /** Learning, practice, logbook and Council status shown side by side, never merged. */
    public function summary(Candidate $c): array
    {
        $learning = $c->evidence()->where('kind', 'learning')->get();
        $coverage = $this->coverage($c);

        return [
            'coverage' => $coverage,
            'hours' => $this->hours($c),
            'learning' => ['recorded' => $learning->whereNotIn('status', ['draft'])->count(), 'done' => $learning->whereIn('status', CandidateEvidence::VERIFIED)->count()],
            'logbook' => $c->evidence()->where('kind', 'practical')->whereNotNull('logbook_ref')->where('logbook_ref', '!=', '')->count(),
            'council' => $c->councilStatusLabel(),
            'tracks' => $this->tracks($c),
            'next' => $this->nextAction($c),
        ];
    }

    /** Progress per development track: assigned and completed sessions, actions and learning. */
    public function tracks(Candidate $c): array
    {
        $out = [];
        foreach (Track::live()->ordered()->get() as $track) {
            $sessions = $c->attendance()->whereHas('session', fn ($q) => $q->where('track_id', $track->id))->get();
            $actions = $c->actions()->where('track_id', $track->id)->where('status', '!=', 'cancelled')->get();
            $moduleIds = $track->modules()->pluck('id');
            $learning = $c->evidence()->where(fn ($q) => $q->whereIn('module_id', $moduleIds)->orWhereHas('session', fn ($s) => $s->where('track_id', $track->id)))->get();
            $out[] = [
                'track' => $track,
                'sessions_assigned' => $sessions->count(),
                'sessions_attended' => $sessions->where('status', 'attended')->count(),
                'actions_open' => $actions->where('status', 'open')->count(),
                'actions_done' => $actions->where('status', 'done')->count(),
                'evidence' => $learning->whereNotIn('status', ['draft'])->count(),
                'evidence_done' => $learning->whereIn('status', CandidateEvidence::VERIFIED)->count(),
            ];
        }

        return $out;
    }
}
