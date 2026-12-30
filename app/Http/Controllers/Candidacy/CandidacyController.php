<?php

namespace App\Http\Controllers\Candidacy;

use App\Http\Controllers\Controller;
use App\Models\Candidacy\ProgrammeForm;
use App\Models\Candidate;
use App\Models\CandidateAction;
use App\Models\CandidateCouncilRecord;
use App\Models\CandidateEvidence;
use App\Models\FormDraft;
use App\Services\Candidacy\Access;
use App\Services\Candidacy\Progress;
use App\Services\Candidacy\ReadinessPack;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CandidacyController extends Controller
{
    public const TABS = ['overview' => 'Overview', 'plan' => 'Development plan', 'evidence' => 'Practical evidence', 'learning' => 'Learning and tracks', 'mentoring' => 'Mentoring', 'forms' => 'Forms', 'history' => 'History'];

    public function __construct(private Progress $progress, private Access $access) {}

    /** The candidate's own case. Without one yet, how to start. */
    public function show(Request $request)
    {
        $user = $request->user();
        $candidate = $user->candidate;
        if (! $candidate) {
            $intake = ProgrammeForm::intake();
            $draft = $intake ? FormDraft::where('form_definition_id', $intake->form_definition_id)->where('user_id', $user->id)->first() : null;

            return view('candidacy.start', ['intake' => $intake, 'draft' => $draft]);
        }

        return $this->render($request, $candidate, 'candidate');
    }

    /** Mentors and workplace supervisors: the candidates and work items assigned to them. */
    public function workspace(Request $request)
    {
        $user = $request->user();
        $cases = Access::workspaceCases($user)->with(['user', 'stage', 'cohort'])->get();
        abort_if($cases->isEmpty() && ! $user->hasAnyRole(['mentor', 'workplace_supervisor']), 403);
        $evidence = CandidateEvidence::with('candidate.user')
            ->where(fn ($q) => $q->where(fn ($s) => $s->where('status', 'submitted')->where('kind', 'practical')
                ->where(fn ($w) => $w->where('supervisor_id', $user->id)->orWhere(fn ($x) => $x->whereNull('supervisor_id')->whereHas('candidate', fn ($c) => $c->where('supervisor_id', $user->id)))))
                ->orWhere(fn ($m) => $m->whereHas('candidate', fn ($c) => $c->where('mentor_id', $user->id))
                    ->where(fn ($w) => $w->where('status', 'supervisor_verified')->orWhere(fn ($l) => $l->where('status', 'submitted')->where('kind', 'learning')))))
            ->orderBy('submitted_at')->get();
        $actions = CandidateAction::open()->where('owner_id', $user->id)->with('candidate.user')->orderByRaw('due_on is null')->orderBy('due_on')->get();

        return view('candidacy.workspace', compact('cases', 'evidence', 'actions'));
    }

    /** A case opened from the workspace. Mentors see the whole case; supervisors only their work items. */
    public function case(Request $request, Candidate $candidate)
    {
        $user = $request->user();
        abort_unless($this->access->canView($user, $candidate) && $user->id !== $candidate->user_id, 403);
        $role = $this->access->isMentorOf($user, $candidate) || Access::isStaff($user) ? 'mentor' : 'supervisor';

        return $this->render($request, $candidate, $role);
    }

    private function render(Request $request, Candidate $candidate, string $viewer)
    {
        $tabs = $viewer === 'supervisor' ? ['evidence' => 'Work items to verify'] : self::TABS;
        $tab = array_key_exists($request->query('tab'), $tabs) ? $request->query('tab') : array_key_first($tabs);
        $candidate->load(['user', 'stage', 'cohort', 'route', 'mentor', 'supervisor', 'decision']);

        return view('candidacy.show', [
            'candidate' => $candidate, 'viewer' => $viewer, 'tabs' => $tabs, 'tab' => $tab,
            'summary' => $this->progress->summary($candidate), 'timeline' => $this->progress->timeline($candidate),
            'register' => ProgrammeForm::live()->ordered()->with(['form', 'stage'])->get(),
        ]);
    }

    /** Evidence and Council files: for the candidate, staff, the mentor and the supervisor of that item. */
    public function file(Request $request, string $type, int $id, string $file)
    {
        $user = $request->user();
        $record = $type === 'evidence' ? CandidateEvidence::findOrFail($id) : CandidateCouncilRecord::findOrFail($id);
        $candidate = $record->candidate;
        $allowed = $type === 'evidence'
            ? (Access::isStaff($user) || $user->id === $candidate->user_id || $user->id === $candidate->mentor_id || $user->id === $record->supervisor_id || (! $record->supervisor_id && $user->id === $candidate->supervisor_id))
            : (Access::isStaff($user) || $user->id === $candidate->user_id || $user->id === $candidate->mentor_id);
        abort_unless($allowed, 403);
        $meta = ((array) $record->files)[$file] ?? null;
        abort_unless($meta && ! empty($meta['path']) && Storage::disk('local')->exists($meta['path']), 404);

        return Storage::disk('local')->response($meta['path'], $meta['name'] ?? basename($meta['path']), [
            'Content-Type' => $meta['mime'] ?? 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ], $request->boolean('download') ? 'attachment' : 'inline');
    }

    public function pack(Request $request, ReadinessPack $pack)
    {
        $candidate = $request->user()->candidate;
        abort_unless($candidate, 404);

        return $this->sendPack($candidate, $pack);
    }

    public function casePack(Request $request, Candidate $candidate, ReadinessPack $pack)
    {
        $user = $request->user();
        abort_unless(Access::isStaff($user) || $this->access->isMentorOf($user, $candidate), 403);

        return $this->sendPack($candidate, $pack);
    }

    private function sendPack(Candidate $candidate, ReadinessPack $pack)
    {
        $path = $pack->zip($candidate);

        return response()->download($path, $candidate->reference.' readiness pack '.now()->format('Y-m-d His').'.zip')->deleteFileAfterSend();
    }
}
