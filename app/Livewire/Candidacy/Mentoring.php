<?php

namespace App\Livewire\Candidacy;

use App\Models\CandidateJournalEntry;
use App\Models\CandidateMeeting;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Mentoring, following the ACPM Mentee360° ASCEND model:
 * C · Connect and contract — the mentoring agreement and the mentor map (support network);
 * E · Engage — meetings: agenda before, discussion and agreed actions during, reflection after;
 * N · Navigate feedback and challenges — the reflective journal and corrective action plans.
 */
class Mentoring extends Component
{
    use ResolvesCase;

    public array $agreement = [];

    public array $network = [];

    public array $meeting = [];

    public ?int $meetingId = null;

    public array $entry = [];

    public ?int $entryId = null;

    public function mount(int $candidateId): void
    {
        $this->candidateId = $candidateId;
        $c = $this->candidate();
        $this->agreement = array_merge(['goals' => '', 'roles' => '', 'boundaries' => '', 'rhythm' => '', 'confidentiality' => '', 'candidate_confirmed_at' => null, 'mentor_confirmed_at' => null], (array) $c->mentoring_agreement);
        $this->network = array_values((array) $c->support_network) ?: [['name' => '', 'relationship' => '', 'help' => '']];
        $this->resetMeeting();
        $this->resetEntry();
    }

    private function canEditAgreement(): bool
    {
        return in_array($this->viewer(), ['candidate', 'mentor', 'staff'], true);
    }

    public function saveAgreement(): void
    {
        $this->closedGuard();
        $this->guard($this->canEditAgreement());
        $this->validate(['agreement.goals' => 'nullable|string|max:5000', 'agreement.roles' => 'nullable|string|max:5000', 'agreement.boundaries' => 'nullable|string|max:5000',
            'agreement.rhythm' => 'nullable|string|max:1000', 'agreement.confidentiality' => 'nullable|string|max:3000']);
        $c = $this->candidate();
        $old = (array) $c->mentoring_agreement;
        $text = fn (array $a) => json_encode(array_intersect_key($a, array_flip(['goals', 'roles', 'boundaries', 'rhythm', 'confidentiality'])));
        $changed = $text($old) !== $text($this->agreement);
        // a change to the wording asks both people to confirm again
        $values = array_intersect_key($this->agreement, array_flip(['goals', 'roles', 'boundaries', 'rhythm', 'confidentiality'])) + [
            'candidate_confirmed_at' => $changed ? null : ($old['candidate_confirmed_at'] ?? null),
            'mentor_confirmed_at' => $changed ? null : ($old['mentor_confirmed_at'] ?? null),
        ];
        $c->forceFill(['mentoring_agreement' => $values, 'last_activity_at' => now()])->save();
        $this->agreement = $values;
        if ($changed) {
            $this->service()->event($c, 'mentoring', 'Mentoring agreement updated', null, true);
        }
        session()->flash('mentoring_saved', 'Agreement saved.');
    }

    public function confirmAgreement(): void
    {
        $this->closedGuard();
        $viewer = $this->viewer();
        $this->guard(in_array($viewer, ['candidate', 'mentor'], true));
        $this->saveAgreement();
        $c = $this->candidate();
        $a = (array) $c->mentoring_agreement;
        $a[$viewer === 'candidate' ? 'candidate_confirmed_at' : 'mentor_confirmed_at'] = now()->toIso8601String();
        $c->forceFill(['mentoring_agreement' => $a])->save();
        $this->agreement = array_merge($this->agreement, $a);
        $this->service()->event($c, 'mentoring', 'Mentoring agreement confirmed by the '.($viewer === 'candidate' ? 'candidate' : 'mentor'), null, true);
    }

    public function addContact(): void
    {
        $this->network[] = ['name' => '', 'relationship' => '', 'help' => ''];
    }

    public function removeContact(int $i): void
    {
        unset($this->network[$i]);
        $this->network = array_values($this->network);
    }

    public function saveNetwork(): void
    {
        $this->closedGuard();
        $this->guard($this->viewer() === 'candidate' || in_array($this->viewer(), ['mentor', 'staff'], true));
        $this->validate(['network' => 'array|max:30', 'network.*.name' => 'nullable|string|max:190', 'network.*.relationship' => 'nullable|string|max:190', 'network.*.help' => 'nullable|string|max:1000']);
        $rows = array_values(array_filter($this->network, fn ($r) => filled($r['name'] ?? null)));
        $this->candidate()->forceFill(['support_network' => $rows, 'last_activity_at' => now()])->save();
        session()->flash('mentoring_saved', 'Mentor map saved.');
    }

    // ── Meetings ──

    public function resetMeeting(): void
    {
        $this->meetingId = null;
        $this->meeting = ['scheduled_at' => null, 'status' => 'planned', 'agenda' => '', 'discussion' => '', 'agreed_actions' => '', 'candidate_reflection' => '', 'mentor_notes' => ''];
    }

    public function editMeeting(int $id): void
    {
        $m = $this->candidate()->meetings()->findOrFail($id);
        $this->meetingId = $m->id;
        $this->meeting = $m->only(array_keys($this->meeting));
        $this->meeting['scheduled_at'] = $m->scheduled_at?->format('Y-m-d\TH:i');
    }

    public function saveMeeting(): void
    {
        $this->closedGuard();
        $viewer = $this->viewer();
        $this->guard(in_array($viewer, ['candidate', 'mentor', 'staff'], true));
        $this->validate([
            'meeting.scheduled_at' => 'required|date', 'meeting.status' => ['required', Rule::in(array_keys(CandidateMeeting::STATUSES))],
            'meeting.agenda' => 'nullable|string|max:5000', 'meeting.discussion' => 'nullable|string|max:10000', 'meeting.agreed_actions' => 'nullable|string|max:5000',
            'meeting.candidate_reflection' => 'nullable|string|max:5000', 'meeting.mentor_notes' => 'nullable|string|max:5000',
        ], [], ['meeting.scheduled_at' => 'date and time']);
        $m = $this->meetingId ? $this->candidate()->meetings()->findOrFail($this->meetingId) : new CandidateMeeting(['candidate_id' => $this->candidateId, 'mentor_id' => $this->candidate()->mentor_id]);
        $data = $this->meeting;
        // each person writes their own part: the reflection is the candidate's, the notes are the mentor's
        if ($viewer === 'candidate') {
            unset($data['mentor_notes']);
        } else {
            unset($data['candidate_reflection']);
        }
        $new = ! $m->exists;
        $m->fill($data)->save();
        if ($new) {
            $this->service()->event($this->candidate(), 'mentoring', 'Mentoring meeting planned for '.$m->scheduled_at->format('j M Y H:i'), null, true);
        }
        $this->candidate()->forceFill(['last_activity_at' => now()])->save();
        $this->resetMeeting();
        session()->flash('mentoring_saved', 'Meeting saved.');
    }

    /** Agreed actions from a meeting go onto the action tracker. */
    public function actionsToTracker(int $id): void
    {
        $this->closedGuard();
        $this->guard(in_array($this->viewer(), ['candidate', 'mentor', 'staff'], true));
        $m = $this->candidate()->meetings()->findOrFail($id);
        $c = $this->candidate();
        $n = 0;
        foreach (preg_split('/\r?\n/', (string) $m->agreed_actions) as $line) {
            $title = trim(ltrim(trim($line), '-•*0123456789.) '));
            if ($title !== '' && ! $c->actions()->where('title', $title)->where('status', 'open')->exists()) {
                $c->actions()->create(['title' => mb_substr($title, 0, 250), 'kind' => 'mentoring', 'owner_role' => 'candidate', 'owner_id' => $c->user_id, 'status' => 'open',
                    'idp_id' => $c->idps()->first()?->id, 'description' => 'Agreed at the mentoring meeting of '.$m->scheduled_at?->format('j M Y')]);
                $n++;
            }
        }
        session()->flash('mentoring_saved', $n ? $n.' '.Str::plural('action', $n).' added to the action tracker.' : 'Nothing new to add: write one agreed action per line.');
    }

    // ── Reflective journal ──

    public function resetEntry(): void
    {
        $this->entryId = null;
        $this->entry = ['entry_on' => today()->toDateString(), 'kind' => 'reflection', 'title' => '', 'experience' => '', 'learning' => '', 'next_steps' => '', 'action_id' => null, 'shared' => true];
    }

    public function editEntry(int $id): void
    {
        $this->guard($this->viewer() === 'candidate');
        $e = $this->candidate()->journal()->findOrFail($id);
        $this->entryId = $e->id;
        $this->entry = $e->only(array_keys($this->entry));
        $this->entry['entry_on'] = $e->entry_on->toDateString();
    }

    public function saveEntry(): void
    {
        $this->closedGuard();
        $this->guard($this->viewer() === 'candidate');
        $data = $this->validate([
            'entry.entry_on' => 'required|date', 'entry.kind' => ['required', Rule::in(array_keys(CandidateJournalEntry::KINDS))], 'entry.title' => 'required|string|max:190',
            'entry.experience' => 'nullable|string|max:10000', 'entry.learning' => 'nullable|string|max:10000', 'entry.next_steps' => 'nullable|string|max:5000',
            'entry.action_id' => ['nullable', 'integer', Rule::in($this->candidate()->actions()->pluck('id')->all())], 'entry.shared' => 'boolean',
        ], [], ['entry.title' => 'title'])['entry'];
        $this->entryId ? $this->candidate()->journal()->findOrFail($this->entryId)->update($data) : $this->candidate()->journal()->create($data);
        $this->candidate()->forceFill(['last_activity_at' => now()])->save();
        $this->resetEntry();
        session()->flash('mentoring_saved', 'Journal entry saved.');
    }

    public function render()
    {
        $c = $this->candidate();
        $viewer = $this->viewer();

        return view('livewire.candidacy.mentoring', [
            'c' => $c, 'viewer' => $viewer, 'meetings' => $c->meetings()->with('mentor')->get(),
            // private entries stay with the candidate
            'journal' => $viewer === 'candidate' ? $c->journal()->with('action')->get() : $c->journal()->where('shared', true)->with('action')->get(),
            'actions' => $c->actions()->open()->orderBy('title')->get(),
        ]);
    }
}
