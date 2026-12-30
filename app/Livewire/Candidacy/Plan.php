<?php

namespace App\Livewire\Candidacy;

use App\Models\Candidacy\Competency;
use App\Models\Candidacy\Module;
use App\Models\Candidacy\Track;
use App\Models\CandidateAction;
use App\Models\CandidateIdp;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * The Individual Development Plan and gap assessment (Form 02): baseline against the competency areas,
 * goals and direction (ASCEND "Assess" and "Set"), and the action tracker. The candidate drafts it,
 * the mentor rates the baseline and agrees or returns it. An agreed version is locked; changes make a new version.
 */
class Plan extends Component
{
    use ResolvesCase;

    public ?int $idpId = null;

    public array $plan = [];

    public array $baseline = [];

    public array $action = [];

    public ?int $editingAction = null;

    public string $decisionNote = '';

    public ?string $reviewOn = null;

    public function mount(int $candidateId): void
    {
        $this->candidateId = $candidateId;
        $this->load($this->candidate()->idps()->first()?->id);
        $this->resetAction();
    }

    public function load(?int $id): void
    {
        $idp = $id ? $this->candidate()->idps()->find($id) : null;
        $this->idpId = $idp?->id;
        $this->plan = $idp ? $idp->only(['aspirations', 'goals', 'rotation', 'support_needed']) + ['review_on' => $idp->review_on?->toDateString()] : [];
        $this->baseline = [];
        foreach ($this->competencies() as $comp) {
            $row = (array) (($idp?->baseline ?? [])[$comp->id] ?? []);
            $this->baseline[$comp->id] = ['applicable' => (bool) ($row['applicable'] ?? true), 'self' => (string) ($row['self'] ?? ''), 'mentor' => (string) ($row['mentor'] ?? ''), 'gap' => (string) ($row['gap'] ?? '')];
        }
        $this->reviewOn = $idp?->review_on?->toDateString();
    }

    public function idp(): ?CandidateIdp
    {
        return $this->idpId ? $this->candidate()->idps()->find($this->idpId) : null;
    }

    private function competencies()
    {
        $stream = $this->candidate()->stream ?: (in_array($this->candidate()->stream_claimed, ['CM', 'CPM'], true) ? $this->candidate()->stream_claimed : null);

        return Competency::live()->ordered()->get()->filter(fn ($c) => $c->appliesTo($stream))->values();
    }

    /** The candidate edits a draft or returned plan; the mentor and staff may always rate the baseline. */
    private function candidateCanEdit(): bool
    {
        $idp = $this->idp();

        return $this->viewer() === 'candidate' && $idp && in_array($idp->status, ['draft', 'returned'], true) && $this->candidate()->released_at;
    }

    private function reviewerCanEdit(): bool
    {
        return in_array($this->viewer(), ['mentor', 'staff'], true) && $this->idp() && $this->idp()->status !== 'superseded';
    }

    public function save(): void
    {
        $this->closedGuard();
        $idp = $this->idp();
        $candidate = $this->candidateCanEdit();
        $reviewer = $this->reviewerCanEdit();
        $this->guard($candidate || $reviewer);
        $this->validate([
            'plan.aspirations' => 'nullable|string|max:5000', 'plan.goals' => 'nullable|string|max:5000', 'plan.rotation' => 'nullable|string|max:5000',
            'plan.support_needed' => 'nullable|string|max:5000', 'plan.review_on' => 'nullable|date',
            'baseline.*.self' => ['nullable', Rule::in(array_keys(CandidateIdp::RATINGS))], 'baseline.*.mentor' => ['nullable', Rule::in(array_keys(CandidateIdp::RATINGS))],
            'baseline.*.gap' => 'nullable|string|max:2000',
        ]);
        $old = (array) $idp->baseline;
        $rows = [];
        foreach ($this->competencies() as $comp) {
            $new = (array) ($this->baseline[$comp->id] ?? []);
            $prev = (array) ($old[$comp->id] ?? []);
            $rows[$comp->id] = [
                // candidates set their own rating, applicability and gaps; mentors add their rating (and may adjust applicability while agreeing)
                'applicable' => $candidate || $reviewer ? (bool) ($new['applicable'] ?? false) : (bool) ($prev['applicable'] ?? true),
                'self' => $candidate ? ($new['self'] ?? '') : ($prev['self'] ?? ''),
                'mentor' => $reviewer ? ($new['mentor'] ?? '') : ($prev['mentor'] ?? ''),
                'gap' => $candidate || $reviewer ? ($new['gap'] ?? '') : ($prev['gap'] ?? ''),
            ];
        }
        $idp->baseline = $rows;
        if ($candidate || $reviewer) {
            $idp->fill(array_intersect_key($this->plan, array_flip(['aspirations', 'goals', 'rotation', 'support_needed'])) + ['review_on' => $this->plan['review_on'] ?: null]);
        }
        $idp->save();
        $this->candidate()->forceFill(['last_activity_at' => now()])->save();
        session()->flash('plan_saved', 'Saved.');
    }

    public function submit(): void
    {
        $this->guard($this->candidateCanEdit());
        $this->save();
        $idp = $this->idp();
        if (! collect((array) $idp->baseline)->contains(fn ($r) => ! empty($r['applicable']) && $r['self'] !== '')) {
            $this->addError('plan', 'Please rate yourself on the competency areas that apply to you before submitting.');

            return;
        }
        $this->service()->submitIdp($idp, auth()->user());
        $this->load($idp->id);
    }

    public function agree(): void
    {
        $this->guard(in_array($this->viewer(), ['mentor', 'staff'], true) && $this->idp()?->status === 'submitted');
        $this->validate(['reviewOn' => 'required|date|after:today', 'decisionNote' => 'nullable|string|max:3000'], [], ['reviewOn' => 'next review date']);
        $this->save();
        $this->service()->agreeIdp($this->idp(), auth()->user(), $this->decisionNote ?: null, $this->reviewOn);
        $this->decisionNote = '';
        $this->load($this->idpId);
    }

    public function returnPlan(): void
    {
        $this->guard(in_array($this->viewer(), ['mentor', 'staff'], true) && $this->idp()?->status === 'submitted');
        $this->validate(['decisionNote' => 'required|string|max:3000'], [], ['decisionNote' => 'reasons']);
        $this->save();
        $this->service()->returnIdp($this->idp(), auth()->user(), $this->decisionNote);
        $this->decisionNote = '';
        $this->load($this->idpId);
    }

    public function newVersion(): void
    {
        $this->closedGuard();
        $this->guard(in_array($this->viewer(), ['candidate', 'mentor', 'staff'], true) && $this->idp()?->status === 'agreed');
        $idp = $this->service()->newIdpVersion($this->candidate(), auth()->user());
        $this->load($idp->id);
    }

    // ── The action tracker ──

    public function resetAction(): void
    {
        $this->editingAction = null;
        $this->action = ['title' => '', 'kind' => 'workplace', 'competency_id' => null, 'module_id' => null, 'track_id' => null, 'stage_of_work' => '',
            'owner_role' => $this->viewer() === 'candidate' ? 'candidate' : 'candidate', 'due_on' => null, 'due_source' => '', 'blocking' => false, 'description' => ''];
    }

    public function editAction(int $id): void
    {
        $a = $this->candidate()->actions()->findOrFail($id);
        $this->guard($this->canEditAction($a));
        $this->editingAction = $a->id;
        $this->action = $a->only(array_keys($this->action)) + ['due_on' => null];
        $this->action['due_on'] = $a->due_on?->toDateString();
    }

    private function canEditAction(?CandidateAction $a = null): bool
    {
        if ($a && $a->system_key) {
            return in_array($this->viewer(), ['staff'], true); // programme actions are run by ACPM
        }

        return $this->candidateCanEdit() || in_array($this->viewer(), ['mentor', 'staff'], true);
    }

    public function saveAction(): void
    {
        $this->closedGuard();
        $a = $this->editingAction ? $this->candidate()->actions()->findOrFail($this->editingAction) : null;
        $this->guard($this->canEditAction($a));
        $data = $this->validate([
            'action.title' => 'required|string|max:250', 'action.kind' => ['required', Rule::in(array_keys(CandidateAction::KINDS))],
            'action.competency_id' => 'nullable|integer|exists:candidacy_competencies,id', 'action.module_id' => 'nullable|integer|exists:candidacy_modules,id',
            'action.track_id' => 'nullable|integer|exists:candidacy_tracks,id', 'action.stage_of_work' => 'nullable|string|max:190',
            'action.owner_role' => ['required', Rule::in(array_keys(CandidateAction::OWNERS))], 'action.due_on' => 'nullable|date',
            'action.due_source' => 'nullable|string|max:190', 'action.blocking' => 'boolean', 'action.description' => 'nullable|string|max:3000',
        ], [], ['action.title' => 'action', 'action.owner_role' => 'owner'])['action'];
        $data = array_map(fn ($v) => $v === '' ? null : $v, $data);
        if (! empty($data['due_on']) && empty($data['due_source'])) {
            $data['due_source'] = 'Programme date (agreed in the IDP)';
        }
        $data['owner_id'] = $this->service()->personFor($this->candidate(), $data['owner_role'])?->id;
        if ($a) {
            $a->update($data);
        } else {
            $this->candidate()->actions()->create($data + ['idp_id' => $this->idpId, 'status' => 'open']);
        }
        $this->resetAction();
        $this->service()->refresh($this->candidate());
    }

    public function toggleDone(int $id): void
    {
        $this->closedGuard();
        $a = $this->candidate()->actions()->findOrFail($id);
        $v = $this->viewer();
        $this->guard(! $a->system_key && ($v === 'mentor' || $v === 'staff' || ($v === 'candidate' && $a->owner_role === 'candidate')));
        $a->status === 'done' ? $a->update(['status' => 'open', 'done_at' => null, 'done_by' => null]) : $this->service()->closeAction($a, auth()->user());
        $this->service()->event($this->candidate(), 'action', ($a->fresh()->status === 'done' ? 'Action done: ' : 'Action reopened: ').$a->title, null, true);
        $this->service()->refresh($this->candidate());
    }

    public function removeAction(int $id): void
    {
        $a = $this->candidate()->actions()->findOrFail($id);
        $this->guard($this->canEditAction($a) && ! $a->system_key);
        $a->update(['status' => 'cancelled']);
        $this->service()->event($this->candidate(), 'action', 'Action cancelled: '.$a->title, null, true);
    }

    public function render()
    {
        $c = $this->candidate();

        return view('livewire.candidacy.plan', [
            'c' => $c, 'viewer' => $this->viewer(), 'idp' => $this->idp(), 'versions' => $c->idps()->get(),
            'competencies' => $this->competencies(), 'canEdit' => $this->candidateCanEdit(), 'canRate' => $this->reviewerCanEdit(),
            'actions' => $c->actions()->with(['competency', 'module', 'track', 'owner'])->where('status', '!=', 'cancelled')
                ->orderByRaw("case when status = 'open' then 0 else 1 end")->orderByRaw('due_on is null')->orderBy('due_on')->orderBy('id')->get(),
            'modules' => Module::live()->ordered()->get(), 'tracks' => Track::live()->ordered()->get(),
            'reviews' => $c->reviews()->whereNotNull('idp_id')->with('reviewer')->get(),
        ]);
    }
}
