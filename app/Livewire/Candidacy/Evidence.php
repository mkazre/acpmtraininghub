<?php

namespace App\Livewire\Candidacy;

use App\Models\Candidacy\Competency;
use App\Models\Candidacy\Module;
use App\Models\Candidacy\Session;
use App\Models\CandidateEvidence;
use App\Models\Course;
use App\Models\Enrolment;
use App\Support\FormEngine;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * The online portfolio: practical experience (Form 03 logbook evidence) or learning (Form 04 and track sessions).
 * Candidates draft, attach files and submit; supervisors verify practical work, mentors review, ACPM accepts.
 * A reviewed version is locked. Returning it lets the candidate correct it and submit a new revision; earlier decisions stay visible.
 */
class Evidence extends Component
{
    use ResolvesCase, WithFileUploads;

    #[Locked]
    public string $kind = 'practical';

    public ?int $editing = null;

    public bool $showForm = false;

    public array $item = [];

    /** Files on the item being edited, by id. Only the server adds to this. */
    #[Locked]
    public array $files = [];

    public array $fileNotes = [];

    public $upload = [];

    public ?int $reviewing = null;

    public array $review = ['decision' => '', 'observed' => '', 'reasons' => '', 'decided_on' => null];

    public string $statusFilter = '';

    public function mount(int $candidateId, string $kind = 'practical'): void
    {
        $this->candidateId = $candidateId;
        $this->kind = in_array($kind, ['practical', 'learning'], true) ? $kind : 'practical';
        $this->blank();
    }

    private function blank(): void
    {
        $c = $this->candidate();
        $this->item = [
            'title' => '', 'project' => '', 'employer' => $c->employer, 'from_on' => null, 'to_on' => null, 'role' => '', 'contribution' => '', 'outcome' => '',
            'hours' => null, 'stage_of_work' => '', 'registration_period' => '', 'logbook_ref' => '', 'supervisor_name' => $c->supervisor?->name, 'supervisor_email' => $c->supervisor?->email,
            'module_id' => null, 'session_id' => null, 'course_id' => null, 'competency_ids' => [], 'action_ids' => [],
        ];
        $this->files = [];
        $this->fileNotes = [];
        $this->editing = null;
    }

    public function create(): void
    {
        $this->guard($this->viewer() === 'candidate');
        $this->closedGuard();
        $this->blank();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $e = $this->find($id);
        $this->guard($this->viewer() === 'candidate' && $e->isEditable());
        $this->editing = $e->id;
        $this->item = Arr::only($e->snapshot(), array_keys($this->item));
        $this->item['competency_ids'] = array_map('strval', (array) $e->competency_ids);
        $this->item['action_ids'] = array_map('strval', (array) $e->action_ids);
        $this->files = (array) $e->files;
        $this->fileNotes = collect($this->files)->map(fn ($f) => (string) ($f['note'] ?? ''))->all();
        $this->showForm = true;
    }

    public function cancel(): void
    {
        $this->showForm = false;
        $this->blank();
        $this->resetValidation();
    }

    private function find(int $id): CandidateEvidence
    {
        return $this->candidate()->evidence()->where('kind', $this->kind)->findOrFail($id);
    }

    public function updatedUpload(): void
    {
        $this->guard($this->viewer() === 'candidate');
        foreach (array_filter(Arr::wrap($this->upload), fn ($f) => $f instanceof TemporaryUploadedFile) as $file) {
            if (count($this->files) >= 20) {
                $this->addError('upload', 'Up to 20 files per item.');
                break;
            }
            $check = Validator::make(['file' => $file], ['file' => 'file|max:25600|mimes:'.implode(',', FormEngine::SAFE_FILE_TYPES)],
                ['file.mimes' => 'This file type is not allowed. Please use PDF, Word, Excel, PowerPoint, an image or a ZIP.', 'file.max' => 'Each file can be up to 25 MB.']);
            if ($check->fails()) {
                $this->addError('upload', $check->errors()->first('file'));

                continue;
            }
            $id = (string) Str::uuid();
            $path = $file->storeAs('candidacy/'.$this->candidateId.'/evidence', $id.'.'.strtolower($file->getClientOriginalExtension() ?: 'bin'), 'local');
            $this->files[$id] = ['path' => $path, 'name' => mb_substr($file->getClientOriginalName(), 0, 190), 'size' => $file->getSize(), 'mime' => $file->getMimeType(), 'uploaded_at' => now()->toIso8601String()];
            $this->fileNotes[$id] = '';
        }
        $this->upload = [];
    }

    public function removeFile(string $id): void
    {
        unset($this->files[$id], $this->fileNotes[$id]);
    }

    private function rules(): array
    {
        $practical = $this->kind === 'practical';

        return [
            'item.title' => 'required|string|max:190',
            'item.project' => [$practical ? 'required' : 'nullable', 'string', 'max:190'],
            'item.employer' => 'nullable|string|max:190', 'item.role' => [$practical ? 'required' : 'nullable', 'string', 'max:190'],
            'item.from_on' => [$practical ? 'required' : 'nullable', 'date'], 'item.to_on' => 'nullable|date|after_or_equal:item.from_on',
            'item.contribution' => 'required|string|max:10000', 'item.outcome' => 'nullable|string|max:10000',
            'item.hours' => 'nullable|numeric|min:0|max:100000', 'item.stage_of_work' => 'nullable|string|max:190', 'item.registration_period' => 'nullable|string|max:190',
            'item.logbook_ref' => 'nullable|string|max:190', 'item.supervisor_name' => [$practical ? 'required' : 'nullable', 'string', 'max:190'],
            'item.supervisor_email' => [$practical ? 'required' : 'nullable', 'email:rfc', 'max:190'],
            'item.module_id' => 'nullable|integer|exists:candidacy_modules,id', 'item.session_id' => 'nullable|integer|exists:candidacy_sessions,id',
            'item.course_id' => 'nullable|integer|exists:courses,id',
            'item.competency_ids' => 'array', 'item.competency_ids.*' => ['integer', Rule::exists('candidacy_competencies', 'id')],
            'item.action_ids' => 'array', 'item.action_ids.*' => ['integer', Rule::in($this->candidate()->actions()->pluck('id')->all())],
            'fileNotes.*' => 'nullable|string|max:500',
        ];
    }

    private function labels(): array
    {
        return ['item.title' => 'title', 'item.project' => 'project', 'item.role' => 'your role', 'item.from_on' => 'start date', 'item.to_on' => 'end date',
            'item.contribution' => $this->kind === 'practical' ? 'what you personally did' : 'what you learned', 'item.supervisor_name' => 'supervisor name', 'item.supervisor_email' => 'supervisor email'];
    }

    public function saveDraft(): ?CandidateEvidence
    {
        $this->guard($this->viewer() === 'candidate');
        $this->closedGuard();
        $data = $this->validate($this->rules(), [], $this->labels())['item'];
        $existing = $this->editing ? $this->find($this->editing) : null;
        if ($existing && ! $existing->isEditable()) {
            throw new InvalidArgumentException('Locked.');
        }
        $files = collect($this->files)->map(fn ($f, $id) => $f + ['note' => (string) ($this->fileNotes[$id] ?? '')])->all();
        $data = array_map(fn ($v) => $v === '' ? null : $v, $data);
        $data['competency_ids'] = array_map('intval', (array) ($data['competency_ids'] ?? []));
        $data['action_ids'] = array_map('intval', (array) ($data['action_ids'] ?? []));
        $data['files'] = $files ?: null;
        if ($this->kind === 'learning') {
            $data['hours'] = null; // practical hours are only counted on practical work, once per activity
        }
        if ($existing && $existing->supervisor_email !== ($data['supervisor_email'] ?? null)) {
            $data['supervisor_id'] = null; // a new supervisor is looked up when submitted
        }
        $e = $existing ? tap($existing)->update($data) : $this->candidate()->evidence()->create($data + ['kind' => $this->kind, 'status' => 'draft']);
        $this->editing = $e->id;
        session()->flash('evidence_saved', 'Draft saved.');

        return $e;
    }

    public function submit(?int $id = null): void
    {
        $this->guard($this->viewer() === 'candidate');
        $e = $id ? $this->find($id) : $this->saveDraft();
        if (! $e) {
            return;
        }
        if ($this->kind === 'practical' && blank($e->supervisor_email) && ! $e->supervisor_id && ! $this->candidate()->supervisor_id) {
            $this->addError('item.supervisor_email', 'Practical work needs the supervisor who can verify it.');

            return;
        }
        try {
            $this->service()->submitEvidence($e, auth()->user());
        } catch (InvalidArgumentException $ex) {
            $this->addError('item', $ex->getMessage());

            return;
        }
        $this->cancel();
        session()->flash('evidence_saved', 'Submitted for review.');
    }

    public function deleteDraft(int $id): void
    {
        $e = $this->find($id);
        $this->guard($this->viewer() === 'candidate' && $e->status === 'draft' && ! $e->revisions()->exists());
        $e->delete();
    }

    // ── Reviewing ──

    public function startReview(int $id): void
    {
        $e = $this->find($id);
        $this->guard((bool) $this->service()->allowedDecisions($e, auth()->user()));
        $this->reviewing = $e->id;
        $this->review = ['decision' => '', 'observed' => '', 'reasons' => '', 'decided_on' => today()->toDateString()];
    }

    public function decide(): void
    {
        $e = $this->find((int) $this->reviewing);
        $allowed = $this->service()->allowedDecisions($e, auth()->user());
        $this->validate([
            'review.decision' => ['required', Rule::in($allowed)], 'review.observed' => 'nullable|string|max:5000',
            'review.reasons' => [($this->review['decision'] ?? '') === 'returned' ? 'required' : 'nullable', 'string', 'max:5000'],
            'review.decided_on' => 'required|date|before_or_equal:today',
        ], [], ['review.decision' => 'decision', 'review.reasons' => 'reasons', 'review.decided_on' => 'date']);
        $this->service()->reviewEvidence($e, auth()->user(), $this->review['decision'], $this->review['observed'] ?: null, $this->review['reasons'] ?: null, $this->review['decided_on']);
        $this->reviewing = null;
        session()->flash('evidence_saved', 'Your decision is recorded.');
    }

    public function reopen(int $id, string $reason = ''): void
    {
        $this->guard($this->viewer() === 'staff');
        $this->service()->reopenEvidence($this->find($id), auth()->user(), $reason ?: 'Reopened by ACPM');
    }

    public function render()
    {
        $c = $this->candidate();
        $viewer = $this->viewer();
        $q = $c->evidence()->where('kind', $this->kind)->with(['reviews.reviewer', 'revisions', 'module', 'session', 'course'])->latest('updated_at');
        if ($viewer === 'supervisor') {
            $me = auth()->id();
            $q->where(fn ($w) => $w->where('supervisor_id', $me)->orWhere(fn ($x) => $x->whereNull('supervisor_id')->where('status', '!=', 'draft')))->where('status', '!=', 'draft');
        } elseif ($viewer !== 'candidate') {
            $q->where('status', '!=', 'draft'); // drafts stay private to the candidate
        }
        if ($this->statusFilter !== '') {
            $q->where('status', $this->statusFilter);
        }

        return view('livewire.candidacy.evidence', [
            'c' => $c, 'viewer' => $viewer, 'items' => $q->get(),
            'competencies' => Competency::live()->ordered()->get(),
            'actions' => $c->actions()->where('status', '!=', 'cancelled')->orderBy('title')->get(),
            'modules' => Module::live()->ordered()->with('track')->get(),
            'sessions' => Session::published()->where(fn ($s) => $s->whereNull('cohort_id')->orWhere('cohort_id', $c->cohort_id))->orderByDesc('starts_at')->get(),
            'courses' => Course::whereIn('id', Enrolment::where('user_id', $c->user_id)->pluck('course_id'))->orderBy('title')->get(['id', 'title']),
            'periods' => ['Before Council registration', 'While actively registered', 'During a registration gap', 'Never registered'],
        ]);
    }
}
