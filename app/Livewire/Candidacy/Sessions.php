<?php

namespace App\Livewire\Candidacy;

use App\Models\Candidacy\Session;
use App\Models\CandidateSessionAttendance;
use Illuminate\Validation\Rule;
use Livewire\Component;

/** Track 3 and 4 sessions: the calendar, attendance, the exercise or case output, its IDP link, and the mentor's review. */
class Sessions extends Component
{
    use ResolvesCase;

    public ?int $editing = null;

    public array $output = ['output' => '', 'action_id' => null];

    public string $reviewNote = '';

    public function mount(int $candidateId): void
    {
        $this->candidateId = $candidateId;
    }

    private function attendance(int $sessionId): CandidateSessionAttendance
    {
        $c = $this->candidate();
        $session = Session::published()->where(fn ($q) => $q->whereNull('cohort_id')->orWhere('cohort_id', $c->cohort_id))->findOrFail($sessionId);

        return CandidateSessionAttendance::firstOrNew(['session_id' => $session->id, 'candidate_id' => $c->id], ['status' => 'assigned']);
    }

    public function edit(int $sessionId): void
    {
        $this->guard($this->viewer() === 'candidate');
        $a = $this->attendance($sessionId);
        $this->editing = $sessionId;
        $this->output = ['output' => (string) $a->output, 'action_id' => $a->action_id];
    }

    public function save(): void
    {
        $this->closedGuard();
        $this->guard($this->viewer() === 'candidate' && $this->editing);
        $this->validate(['output.output' => 'required|string|max:10000', 'output.action_id' => ['nullable', 'integer', Rule::in($this->candidate()->actions()->pluck('id')->all())]], [], ['output.output' => 'output']);
        $a = $this->attendance($this->editing);
        $a->fill(['output' => $this->output['output'], 'action_id' => $this->output['action_id'] ?: null])->save();
        $this->service()->event($this->candidate(), 'session', 'Session output recorded: '.$a->session->title, null, true);
        $this->editing = null;
    }

    public function review(int $sessionId): void
    {
        $this->guard(in_array($this->viewer(), ['mentor', 'staff'], true));
        $this->validate(['reviewNote' => 'required|string|max:3000'], [], ['reviewNote' => 'review']);
        $a = $this->attendance($sessionId);
        abort_unless($a->exists, 404);
        $a->update(['reviewed_by' => auth()->id(), 'reviewed_at' => now(), 'review_note' => $this->reviewNote]);
        $this->service()->event($this->candidate(), 'session', 'Mentor reviewed the application of: '.$a->session->title, $this->reviewNote, true);
        $this->reviewNote = '';
    }

    public function render()
    {
        $c = $this->candidate();
        $sessions = Session::published()->with('track')->where(fn ($q) => $q->whereNull('cohort_id')->orWhere('cohort_id', $c->cohort_id))->orderBy('starts_at')->get();
        $mine = $c->attendance()->with(['reviewer', 'action'])->get()->keyBy('session_id');

        return view('livewire.candidacy.sessions', [
            'c' => $c, 'viewer' => $this->viewer(), 'mine' => $mine,
            'upcoming' => $sessions->filter(fn ($s) => ! $s->starts_at || $s->starts_at->isFuture()),
            'past' => $sessions->filter(fn ($s) => $s->starts_at && $s->starts_at->isPast())->reverse(),
            'actions' => $c->actions()->where('status', '!=', 'cancelled')->orderBy('title')->get(),
        ]);
    }
}
