<?php

namespace App\Services\Candidacy;

use App\Models\Candidacy\Cohort;
use App\Models\Candidacy\Decision;
use App\Models\Candidacy\ProgrammeForm;
use App\Models\Candidacy\Route;
use App\Models\Candidacy\Stage;
use App\Models\Candidate;
use App\Models\CandidateAction;
use App\Models\CandidateCouncilRecord;
use App\Models\CandidateEvent;
use App\Models\CandidateEvidence;
use App\Models\CandidateIdp;
use App\Models\CandidateReview;
use App\Models\FormSubmission;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\LmsNotification;
use App\Support\FormEngine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** The workflow of the Structured Candidacy Programme. Every step is written to the case history. */
class CandidacyService
{
    public function __construct(private Progress $progress) {}

    public static function setting(string $key, mixed $default = null): mixed
    {
        return ((array) Setting::get('candidacy', []))[$key] ?? $default;
    }

    // ── Forms arriving ─────────────────────────────────────

    /** A form was sent. When it is on the programme's form register, it joins the sender's case (the intake form opens the case). */
    public function received(FormSubmission $submission): ?Candidate
    {
        $entry = ProgrammeForm::live()->where('form_definition_id', $submission->form_definition_id)->ordered()->first();
        if (! $entry || ! $submission->user_id) {
            return null;
        }

        return DB::transaction(fn () => $entry->is_intake ? $this->intake($submission, $entry) : $this->programmeForm($submission, $entry));
    }

    private function intake(FormSubmission $submission, ProgrammeForm $entry): Candidate
    {
        $form = $submission->form;
        $data = (array) $submission->data;
        $values = FormEngine::caseValues($form, $data);
        $candidate = Candidate::where('user_id', $submission->user_id)->first();
        $first = ! $candidate;

        if ($first) {
            $cohort = Cohort::where('status', 'active')->where('intake_open', true)->ordered()->first();
            $candidate = Candidate::create($values + [
                'user_id' => $submission->user_id, 'reference' => Candidate::nextReference(), 'cohort_id' => $cohort?->id,
                'rules_version' => $cohort?->rules_version ?: self::setting('rules_version'), 'status' => 'open',
            ]);
        } else {
            $candidate->fill($values);
        }
        $previous = $candidate->intake;
        $candidate->forceFill([
            'intake_submission_id' => $submission->id, 'intake_submitted_at' => now(), 'last_activity_at' => now(),
            'route_id' => $candidate->council_status ? $candidate->route_id : Route::for($candidate->council_status_claimed)?->id,
        ])->save();
        $submission->forceFill([
            'candidate_id' => $candidate->id, 'candidacy_form_id' => $entry->id, 'status' => 'submitted',
            'staff_data' => $previous?->staff_data, // ACPM's review notes carry over to the new version
        ])->save();
        $previous?->forceFill(['status' => $previous->status === 'returned' ? 'returned' : 'superseded'])->save();

        $version = $candidate->submissions()->where('candidacy_form_id', $entry->id)->count();
        $this->event($candidate, 'form', $first ? $entry->label().' submitted' : $entry->label().' updated (version '.$version.')', null, true, ['submission_id' => $submission->id]);

        // Whatever was waiting on the candidate for the intake is now with ACPM again
        $candidate->actions()->open()->where('system_key', 'intake_return')->get()->each(fn ($a) => $this->closeAction($a));
        $candidate->forceFill(['intake_verified_at' => null])->save();
        $this->systemAction($candidate, 'verify_intake', 'Verify '.$entry->label().($first ? '' : ' (updated version)'), [
            'owner_role' => 'coordinator', 'owner_id' => $candidate->coordinator_id, 'kind' => 'admin', 'blocking' => true,
            'due_on' => now()->addDays((int) self::setting('verify_days', 5)), 'due_source' => 'Programme service standard',
            'description' => 'Check identity details, qualifications, Council category and registration periods, employer and prior experience. Record the verified route and decision.',
        ]);
        foreach (FormEngine::followUps($form, $data) as $title) {
            $this->systemAction($candidate, 'follow_up:'.md5($title), $title, ['owner_role' => 'coordinator', 'owner_id' => $candidate->coordinator_id, 'kind' => 'admin', 'due_on' => now()->addDays(14), 'due_source' => 'Programme service standard']);
        }
        if ($first) {
            $this->notify($candidate->user, 'intake_received', $candidate, []);
        }
        $this->refresh($candidate);

        return $candidate;
    }

    private function programmeForm(FormSubmission $submission, ProgrammeForm $entry): ?Candidate
    {
        $candidate = Candidate::where('user_id', $submission->user_id)->first();
        if (! $candidate) {
            return null;
        }
        $submission->forceFill(['candidate_id' => $candidate->id, 'candidacy_form_id' => $entry->id, 'status' => $entry->reviewed_by === 'none' ? 'accepted' : 'submitted'])->save();
        $this->event($candidate, 'form', $entry->label().' submitted', null, true, ['submission_id' => $submission->id]);
        $candidate->actions()->open()->where('system_key', 'form:'.$entry->id)->where('owner_role', 'candidate')->get()->each(fn ($a) => $this->closeAction($a));
        if ($entry->reviewed_by !== 'none') {
            $owner = $this->personFor($candidate, $entry->reviewed_by);
            $this->systemAction($candidate, 'review_form:'.$submission->id, 'Review '.$entry->label(), [
                'owner_role' => $entry->reviewed_by, 'owner_id' => $owner?->id, 'kind' => 'admin', 'due_on' => now()->addDays(7), 'due_source' => 'Programme service standard',
            ]);
            if ($owner) {
                $this->notify($owner, 'review_request', $candidate, ['item' => $entry->label()]);
            }
        }
        $candidate->forceFill(['last_activity_at' => now()])->save();
        $this->refresh($candidate);

        return $candidate;
    }

    /** A coordinator or mentor accepts or returns a programme form. */
    public function reviewSubmission(FormSubmission $submission, User $by, string $decision, ?string $reason = null): void
    {
        $candidate = $submission->candidate ?? throw new InvalidArgumentException('Not a programme form.');
        $label = $submission->candidacyForm?->label() ?? $submission->form->name;
        $submission->forceFill(['status' => $decision === 'returned' ? 'returned' : 'accepted', 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_note' => $reason])->save();
        CandidateReview::create(['candidate_id' => $candidate->id, 'submission_id' => $submission->id, 'reviewer_id' => $by->id,
            'role' => Access::roleOf($by, $candidate), 'decision' => $decision, 'reasons' => $reason, 'decided_on' => today()]);
        $candidate->actions()->open()->where('system_key', 'review_form:'.$submission->id)->get()->each(fn ($a) => $this->closeAction($a, $by));
        $this->event($candidate, 'review', $label.': '.(CandidateReview::DECISIONS[$decision] ?? $decision), $reason, true);
        if ($decision === 'returned') {
            $this->systemAction($candidate, 'form:'.$submission->candidacy_form_id, 'Update and resubmit '.$label, ['owner_role' => 'candidate', 'owner_id' => $candidate->user_id, 'blocking' => true, 'description' => $reason, 'due_on' => now()->addDays(14), 'due_source' => 'Programme service standard']);
        }
        $this->notify($candidate->user, $decision === 'returned' ? 'returned' : 'accepted', $candidate, ['item' => $label, 'reason' => (string) $reason, 'decision' => mb_strtolower(CandidateReview::DECISIONS[$decision] ?? $decision)]);
        $this->refresh($candidate);
    }

    // ── Intake review and route ────────────────────────────

    /** ACPM verifies the intake: stream, Council status, route and rules version, with their review answers. */
    public function verifyIntake(Candidate $c, User $by, array $data): void
    {
        $route = ! empty($data['route_id']) ? Route::find($data['route_id']) : Route::for($data['council_status'] ?? $c->council_status_claimed);
        $c->fill(array_filter([
            'stream' => $data['stream'] ?? null, 'council_status' => $data['council_status'] ?? null, 'cohort_id' => $data['cohort_id'] ?? null,
            'rules_version' => $data['rules_version'] ?? null, 'council_category' => $data['council_category'] ?? null,
            'registration_number' => $data['registration_number'] ?? null,
        ], fn ($v) => $v !== null && $v !== ''))->forceFill(['route_id' => $route?->id ?? $c->route_id, 'intake_verified_at' => now(), 'last_activity_at' => now()]);
        if (array_key_exists('registration_periods', $data)) {
            $c->registration_periods = array_values((array) $data['registration_periods']);
        }
        $c->save();
        if (array_key_exists('staff', $data) && $c->intake) {
            $c->intake->forceFill(['staff_data' => (array) $data['staff']])->save();
        }
        $c->actions()->open()->where('system_key', 'verify_intake')->get()->each(fn ($a) => $this->closeAction($a, $by));
        $this->event($c, 'verified', 'Intake verified', trim(($route ? 'Route: '.$route->title : '').($c->stream ? ' · Stream: '.$c->stream : '')), true);
        if ($route) {
            $this->systemAction($c, 'route', $route->next_action, [
                'owner_role' => $route->owner, 'owner_id' => $this->personFor($c, $route->owner)?->id, 'kind' => 'registration', 'blocking' => (bool) $route->statutory_hold,
                'due_on' => $route->due_days ? now()->addDays($route->due_days) : null, 'due_source' => $route->due_days ? 'Route: '.$route->title : null,
                'description' => $route->description,
            ], replace: true);
            $c->forceFill(['blocker' => $route->statutory_hold ? 'Statutory steps wait for Council direction' : null])->save();
        }
        $this->refresh($c);
    }

    /** ACPM records a decision on the intake (release the IDP, return for information, refer for Council clarification, or any decision they add). */
    public function decide(Candidate $c, Decision $decision, User $by, ?string $note = null, ?string $dueOn = null): void
    {
        $c->forceFill(['decision_id' => $decision->id, 'decision_at' => now(), 'decision_note' => $note, 'last_activity_at' => now()]);
        $due = $dueOn ?: ($decision->due_days ? now()->addDays($decision->due_days)->toDateString() : null);
        $owner = $this->personFor($c, $decision->owner);

        switch ($decision->effect) {
            case 'release':
                $c->released_at ??= now();
                $c->blocker = null;
                $c->save();
                $c->actions()->open()->whereIn('system_key', ['verify_intake', 'refer'])->get()->each(fn ($a) => $this->closeAction($a, $by));
                if (! $c->idps()->exists()) {
                    CandidateIdp::create(['candidate_id' => $c->id, 'version' => 1, 'status' => 'draft']);
                }
                break;
            case 'return':
                $c->save();
                $c->intake?->forceFill(['status' => 'returned', 'review_note' => $note, 'reviewed_by' => $by->id, 'reviewed_at' => now()])->save();
                break;
            case 'refer':
                $c->blocker = 'Awaiting Council clarification';
                $c->save();
                break;
            default:
                $c->save();
        }
        if ($decision->next_action) {
            $key = match ($decision->effect) {
                'return' => 'intake_return', 'refer' => 'refer', 'release' => 'idp_start', default => 'decision:'.$decision->id
            };
            $this->systemAction($c, $key, $decision->next_action, [
                'owner_role' => $decision->owner, 'owner_id' => $owner?->id, 'blocking' => $decision->effect !== 'other', 'description' => $note,
                'kind' => $decision->effect === 'refer' ? 'registration' : 'admin', 'due_on' => $due, 'due_source' => $due ? 'Intake decision: '.$decision->label : null,
            ], replace: true);
        }
        $this->event($c, 'decision', 'Decision: '.$decision->label, $note, true, ['decision_id' => $decision->id]);
        $this->notify($c->user, 'decision', $c, ['decision' => $decision->label, 'message' => (string) $decision->candidate_message, 'reason' => (string) $note]);
        $this->refresh($c);
    }

    // ── People ─────────────────────────────────────────────

    /** Assigns a mentor, workplace supervisor or coordinator by email. People without an account get one and an invitation. */
    public function assign(Candidate $c, string $role, string $email, ?string $name, User $by): User
    {
        $column = ['mentor' => 'mentor_id', 'workplace_supervisor' => 'supervisor_id', 'candidacy_coordinator' => 'coordinator_id'][$role]
            ?? throw new InvalidArgumentException('Unknown role.');
        [$user, $new] = $this->person($email, $name, $role);
        $c->forceFill([$column => $user->id, 'last_activity_at' => now()])->save();
        $label = Access::ROLES[$role];
        $this->notify($user, $new ? 'invite' : 'assigned', $c, ['role' => mb_strtolower($label)], $new ? $this->inviteLink($user) : null);
        // open actions that waited for this person now belong to them
        $owner = ['mentor' => 'mentor', 'workplace_supervisor' => 'supervisor', 'candidacy_coordinator' => 'coordinator'][$role];
        $c->actions()->open()->where('owner_role', $owner)->whereNull('owner_id')->update(['owner_id' => $user->id]);
        $this->refresh($c);

        return $user;
    }

    /** @return array{0: User, 1: bool} the person, and whether the account is new */
    public function person(string $email, ?string $name, string $role): array
    {
        $email = mb_strtolower(trim($email));
        $user = User::where('email', $email)->first();
        $new = ! $user;
        if ($new) {
            [$first, $last] = array_pad(explode(' ', trim((string) $name) ?: Str::before($email, '@'), 2), 2, '');
            $user = User::create(['email' => $email, 'first_name' => $first, 'last_name' => $last, 'password' => Str::password(32), 'email_verified_at' => now()]);
            $user->assignRole('learner');
        }
        if (! $user->hasRole($role)) {
            $user->assignRole($role);
        }

        return [$user, $new];
    }

    private function inviteLink(User $user): array
    {
        $token = Password::broker()->createToken($user);

        return ['Set your password', route('password.reset', ['token' => $token, 'email' => $user->email])];
    }

    /** The person behind a role on this case, if one is assigned. */
    public function personFor(Candidate $c, ?string $role): ?User
    {
        return match ($role) {
            'candidate' => $c->user,
            'mentor' => $c->mentor,
            'supervisor' => $c->supervisor,
            'coordinator' => $c->coordinator,
            default => null,
        };
    }

    // ── Development plan (Form 02) ─────────────────────────

    public function submitIdp(CandidateIdp $idp, User $by): void
    {
        $c = $idp->candidate;
        $idp->forceFill(['status' => 'submitted', 'submitted_at' => now()])->save();
        $c->actions()->open()->where('system_key', 'idp_start')->get()->each(fn ($a) => $this->closeAction($a, $by));
        $reviewer = $c->mentor ?? $c->coordinator;
        $this->systemAction($c, 'idp_agree', 'Agree development plan version '.$idp->version, ['owner_role' => $c->mentor ? 'mentor' : 'coordinator', 'owner_id' => $reviewer?->id, 'blocking' => true, 'kind' => 'mentoring', 'due_on' => now()->addDays(10), 'due_source' => 'Programme service standard'], replace: true);
        $this->event($c, 'idp', 'Development plan version '.$idp->version.' submitted for agreement', null, true);
        if ($reviewer) {
            $this->notify($reviewer, 'review_request', $c, ['item' => 'development plan version '.$idp->version]);
        }
        $this->refresh($c);
    }

    public function agreeIdp(CandidateIdp $idp, User $by, ?string $note = null, ?string $reviewOn = null): void
    {
        $c = $idp->candidate;
        $c->idps()->where('id', '!=', $idp->id)->where('status', 'agreed')->update(['status' => 'superseded']);
        $idp->forceFill(['status' => 'agreed', 'agreed_at' => now(), 'agreed_by' => $by->id, 'mentor_note' => $note, 'review_on' => $reviewOn ?: $idp->review_on])->save();
        $c->forceFill(['idp_agreed_at' => $c->idp_agreed_at ?? now(), 'next_review_on' => $idp->review_on, 'last_activity_at' => now()])->save();
        CandidateReview::create(['candidate_id' => $c->id, 'idp_id' => $idp->id, 'revision' => $idp->version, 'reviewer_id' => $by->id, 'role' => Access::roleOf($by, $c), 'decision' => 'agreed', 'reasons' => $note, 'decided_on' => today()]);
        $c->actions()->open()->where('system_key', 'idp_agree')->get()->each(fn ($a) => $this->closeAction($a, $by));
        $this->event($c, 'idp', 'Development plan version '.$idp->version.' agreed', $note, true);
        $this->notify($c->user, 'accepted', $c, ['item' => 'Your development plan (version '.$idp->version.')', 'decision' => 'agreed', 'reason' => (string) $note]);
        $this->refresh($c);
    }

    public function returnIdp(CandidateIdp $idp, User $by, string $reason): void
    {
        $c = $idp->candidate;
        $idp->forceFill(['status' => 'returned', 'mentor_note' => $reason])->save();
        CandidateReview::create(['candidate_id' => $c->id, 'idp_id' => $idp->id, 'revision' => $idp->version, 'reviewer_id' => $by->id, 'role' => Access::roleOf($by, $c), 'decision' => 'returned', 'reasons' => $reason, 'decided_on' => today()]);
        $c->actions()->open()->where('system_key', 'idp_agree')->get()->each(fn ($a) => $this->closeAction($a, $by));
        $this->systemAction($c, 'idp_start', 'Update your development plan', ['owner_role' => 'candidate', 'owner_id' => $c->user_id, 'blocking' => true, 'kind' => 'mentoring', 'description' => $reason, 'due_on' => now()->addDays(10), 'due_source' => 'Programme service standard'], replace: true);
        $this->event($c, 'idp', 'Development plan version '.$idp->version.' returned', $reason, true);
        $this->notify($c->user, 'returned', $c, ['item' => 'Your development plan', 'reason' => $reason]);
        $this->refresh($c);
    }

    /** A new version, e.g. at a milestone or when the role, project or evidence changes. The agreed version stays as it was. */
    public function newIdpVersion(Candidate $c, User $by): CandidateIdp
    {
        $base = $c->idps()->first();
        $idp = CandidateIdp::create([
            'candidate_id' => $c->id, 'version' => (int) $c->idps()->max('version') + 1, 'status' => 'draft',
        ] + ($base ? $base->only(['baseline', 'aspirations', 'goals', 'rotation', 'support_needed', 'review_on']) : []));
        if ($base) {
            $base->actions()->open()->update(['idp_id' => $idp->id]); // open actions carry forward
        }
        $this->event($c, 'idp', 'Development plan version '.$idp->version.' started', null, true);
        $this->systemAction($c, 'idp_start', 'Update your development plan (version '.$idp->version.')', ['owner_role' => 'candidate', 'owner_id' => $c->user_id, 'kind' => 'mentoring', 'due_on' => now()->addDays(14), 'due_source' => 'Programme service standard'], replace: true);
        $this->refresh($c);

        return $idp;
    }

    // ── Evidence and sign-off ──────────────────────────────

    public function submitEvidence(CandidateEvidence $e, User $by, ?string $note = null): void
    {
        if (! $e->isEditable()) {
            throw new InvalidArgumentException('This item is with a reviewer and is locked.');
        }
        $c = $e->candidate;
        $wasReturned = $e->status === 'returned';
        $number = $wasReturned || $e->revisions()->exists() ? (int) $e->revisions()->max('number') + 1 : 1;
        if ($e->kind === 'practical' && ! $e->supervisor_id && $e->supervisor_email) {
            [$sup, $new] = $this->person($e->supervisor_email, $e->supervisor_name, 'workplace_supervisor');
            $e->supervisor_id = $sup->id;
            if ($new) {
                $this->notify($sup, 'invite', $c, ['role' => 'workplace supervisor'], $this->inviteLink($sup));
            }
        }
        $e->supervisor_id ??= $e->kind === 'practical' ? $c->supervisor_id : null;
        $e->forceFill(['status' => 'submitted', 'revision' => $number, 'submitted_at' => now(), 'locked_at' => now()])->save();
        $e->revisions()->create(['number' => $number, 'snapshot' => $e->snapshot(), 'note' => $note, 'submitted_by' => $by->id, 'submitted_at' => now()]);
        $c->actions()->open()->where('system_key', 'evidence_return:'.$e->id)->get()->each(fn ($a) => $this->closeAction($a, $by));

        // practical work goes to the supervisor first; learning goes to the mentor
        $role = $e->kind === 'practical' ? 'supervisor' : 'mentor';
        $reviewer = $e->kind === 'practical' ? ($e->supervisor ?? $c->supervisor) : $c->mentor;
        $this->systemAction($c, 'evidence_review:'.$e->id, ($e->kind === 'practical' ? 'Verify practical work: ' : 'Review learning: ').$e->title.' (revision '.$number.')', [
            'owner_role' => $reviewer ? $role : 'unassigned', 'owner_id' => $reviewer?->id, 'kind' => $e->kind === 'practical' ? 'workplace' : 'learning',
            'due_on' => now()->addDays(10), 'due_source' => 'Programme service standard',
        ], replace: true);
        $this->event($c, 'evidence', ($wasReturned ? 'Resubmitted: ' : 'Submitted: ').$e->title.' (revision '.$number.')', $note, true, ['evidence_id' => $e->id]);
        if ($reviewer) {
            $this->notify($reviewer, 'review_request', $c, ['item' => $e->title]);
        }
        $c->forceFill(['last_activity_at' => now()])->save();
        $this->refresh($c);
    }

    /** A dated decision on the revision under review. Returning unlocks the item; the next submission becomes a new revision. */
    public function reviewEvidence(CandidateEvidence $e, User $by, string $decision, ?string $observed = null, ?string $reasons = null, ?string $decidedOn = null): void
    {
        $c = $e->candidate;
        $allowed = $this->allowedDecisions($e, $by);
        if (! in_array($decision, $allowed, true)) {
            throw new InvalidArgumentException('That decision is not open to you on this item now.');
        }
        if ($decision === 'returned' && blank($reasons)) {
            throw new InvalidArgumentException('Please give the reasons for returning it.');
        }
        CandidateReview::create(['candidate_id' => $c->id, 'evidence_id' => $e->id, 'revision' => $e->revision, 'reviewer_id' => $by->id,
            'role' => Access::roleOf($by, $c), 'decision' => $decision, 'observed' => $observed, 'reasons' => $reasons, 'decided_on' => $decidedOn ?: today()]);
        $e->forceFill(['status' => $decision, 'locked_at' => $decision === 'returned' ? null : $e->locked_at])->save();
        $c->actions()->open()->where('system_key', 'evidence_review:'.$e->id)->get()->each(fn ($a) => $this->closeAction($a, $by));
        $label = CandidateReview::DECISIONS[$decision] ?? $decision;
        $this->event($c, 'review', $e->title.' (revision '.$e->revision.'): '.$label, $reasons ?: $observed, true, ['evidence_id' => $e->id]);

        if ($decision === 'returned') {
            $this->systemAction($c, 'evidence_return:'.$e->id, 'Correct and resubmit: '.$e->title, ['owner_role' => 'candidate', 'owner_id' => $c->user_id, 'kind' => $e->kind === 'practical' ? 'workplace' : 'learning', 'description' => $reasons, 'due_on' => now()->addDays(14), 'due_source' => 'Programme service standard'], replace: true);
            $this->notify($c->user, 'returned', $c, ['item' => $e->title, 'reason' => (string) $reasons]);
        } elseif ($decision === 'supervisor_verified') {
            $this->systemAction($c, 'evidence_review:'.$e->id, 'Review practical work: '.$e->title, ['owner_role' => $c->mentor ? 'mentor' : 'unassigned', 'owner_id' => $c->mentor_id, 'kind' => 'workplace', 'due_on' => now()->addDays(10), 'due_source' => 'Programme service standard'], replace: true);
            if ($c->mentor) {
                $this->notify($c->mentor, 'review_request', $c, ['item' => $e->title]);
            }
            $this->notify($c->user, 'accepted', $c, ['item' => $e->title, 'decision' => 'verified by your workplace supervisor', 'reason' => (string) $observed]);
        } elseif ($decision !== 'archived') {
            $this->notify($c->user, 'accepted', $c, ['item' => $e->title, 'decision' => mb_strtolower($label), 'reason' => (string) ($observed ?: $reasons)]);
        }
        $c->forceFill(['last_activity_at' => now()])->save();
        $this->refresh($c);
    }

    /** Decisions open to this person on this item now: the supervisor step for practical work, then the mentor, then ACPM. */
    public function allowedDecisions(CandidateEvidence $e, ?User $by): array
    {
        if (! $by) {
            return [];
        }
        $c = $e->candidate;
        $isSupervisor = $e->supervisor_id === $by->id || (! $e->supervisor_id && $c->supervisor_id === $by->id);
        $isMentor = $c->mentor_id === $by->id;
        $isStaff = Access::canManage($by);

        return array_values(array_unique(match ($e->status) {
            'submitted' => $e->kind === 'practical'
                ? array_merge($isSupervisor || $isStaff ? ['supervisor_verified', 'returned'] : [])
                : array_merge($isMentor || $isStaff ? ['mentor_reviewed', 'returned'] : []),
            'supervisor_verified' => $isMentor || $isStaff ? ['mentor_reviewed', 'returned'] : [],
            'mentor_reviewed' => $isStaff ? ['accepted', 'returned'] : [],
            'accepted' => $isStaff ? ['archived'] : [],
            default => [],
        }));
    }

    /** Reopening a locked item: a new revision and a new review task. The earlier decision stays on record. */
    public function reopenEvidence(CandidateEvidence $e, User $by, string $reason): void
    {
        $e->forceFill(['status' => 'returned', 'locked_at' => null])->save();
        $c = $e->candidate;
        $this->event($c, 'evidence', 'Reopened: '.$e->title, $reason, true, ['evidence_id' => $e->id]);
        $this->systemAction($c, 'evidence_return:'.$e->id, 'Update and resubmit: '.$e->title, ['owner_role' => 'candidate', 'owner_id' => $c->user_id, 'description' => $reason, 'due_on' => now()->addDays(14), 'due_source' => 'Programme service standard'], replace: true);
        $this->refresh($c);
    }

    // ── Readiness and the Council ──────────────────────────

    public function councilRecord(Candidate $c, User $by, array $data): CandidateCouncilRecord
    {
        $record = $c->councilRecords()->create(array_merge(['user_id' => $by->id], array_intersect_key($data, array_flip(['kind', 'decision', 'occurred_on', 'source', 'reference', 'notes', 'files']))));
        $kind = CandidateCouncilRecord::KINDS[$record->kind] ?? $record->kind;
        $when = $record->occurred_on;
        switch ($record->kind) {
            case 'readiness':
                $c->ready_at = $record->decision === 'ready' ? $when : null;
                $c->blocker = $record->decision === 'awaiting_council' ? 'Awaiting Council clarification' : ($record->decision === 'ready' ? null : $c->blocker);
                if ($record->decision === 'further_evidence') {
                    $this->systemAction($c, 'readiness', 'Provide further evidence for readiness', ['owner_role' => 'candidate', 'owner_id' => $c->user_id, 'blocking' => true, 'description' => $record->notes, 'due_on' => now()->addDays(30), 'due_source' => 'ACPM readiness review'], replace: true);
                }
                break;
            case 'submission':
                $c->submitted_at = $when;
                break;
            case 'query':
                // the Council asked for more: reopen actions
                $this->systemAction($c, 'council_query:'.$record->id, 'Respond to the Council request'.($record->reference ? ' ('.$record->reference.')' : ''), ['owner_role' => 'candidate', 'owner_id' => $c->user_id, 'blocking' => true, 'kind' => 'registration', 'description' => $record->notes, 'due_on' => $data['due_on'] ?? now()->addDays(30), 'due_source' => ! empty($data['due_on']) ? 'Council deadline ('.($record->source ?: 'Council').')' : 'Programme service standard']);
                $c->outcome_at = null;
                break;
            case 'outcome':
                $c->outcome = $record->decision;
                $c->outcome_at = $when;
                break;
        }
        $c->last_activity_at = now();
        $c->save();
        $this->event($c, 'council', $kind.($record->decision ? ': '.(CandidateCouncilRecord::READINESS[$record->decision] ?? $record->decision) : ''), trim(($record->source ? 'Source: '.$record->source.'. ' : '').($record->reference ? 'Reference: '.$record->reference.'. ' : '').(string) $record->notes), true, ['record_id' => $record->id]);
        $this->notify($c->user, 'council', $c, ['item' => $kind.($record->decision ? ' – '.(CandidateCouncilRecord::READINESS[$record->decision] ?? $record->decision) : ''), 'reason' => (string) $record->notes]);
        $this->refresh($c);

        return $record;
    }

    /** For stages ACPM marks as done by hand. */
    public function completeStage(Candidate $c, Stage $stage, User $by, ?string $note = null): void
    {
        $this->event($c, 'stage_completed', 'Stage completed: '.$stage->title, $note, true, ['stage_id' => $stage->id]);
        $this->refresh($c);
    }

    public function close(Candidate $c, User $by, string $reason): void
    {
        $c->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        $c->actions()->open()->update(['status' => 'cancelled']);
        $this->event($c, 'case', 'Case closed', $reason, true);
    }

    public function reopen(Candidate $c, User $by, string $reason): void
    {
        $c->forceFill(['status' => 'open', 'closed_at' => null])->save();
        $this->event($c, 'case', 'Case reopened', $reason, true);
        $this->refresh($c);
    }

    // ── Actions, history and notices ───────────────────────

    /** An action the programme itself opens. With $replace, an open one with the same key is updated rather than added. */
    public function systemAction(Candidate $c, string $key, string $title, array $attributes = [], bool $replace = false): CandidateAction
    {
        // one open action per key: asking again updates it rather than adding a copy
        $existing = $c->actions()->open()->where('system_key', $key)->first();
        $values = array_merge(['kind' => 'admin', 'owner_role' => 'candidate'], $attributes, ['title' => mb_substr($title, 0, 250), 'system_key' => $key, 'status' => 'open']);
        if (($values['owner_role'] ?? null) && empty($values['owner_id']) && $values['owner_role'] !== 'unassigned') {
            $values['owner_id'] = $this->personFor($c, $values['owner_role'])?->id;
        }
        if ($existing) {
            $existing->update($values);

            return $existing;
        }

        return $c->actions()->create($values);
    }

    public function closeAction(CandidateAction $a, ?User $by = null): void
    {
        $a->update(['status' => 'done', 'done_at' => now(), 'done_by' => $by?->id ?? auth()->id()]);
    }

    public function event(Candidate $c, string $type, string $title, ?string $body = null, bool $candidateSees = false, array $data = [], ?string $field = null, ?string $old = null, ?string $new = null): CandidateEvent
    {
        $user = auth()->user();

        return $c->events()->create([
            'user_id' => $user?->id, 'role' => Access::roleOf($user, $c), 'type' => $type, 'title' => mb_substr($title, 0, 250), 'body' => $body,
            'data' => $data ?: null, 'visible_to_candidate' => $candidateSees, 'field' => $field, 'old_value' => $old, 'new_value' => $new,
        ]);
    }

    /** Keeps the stage up to date with the records. A stage change is written to the history like any other change. */
    public function refresh(Candidate $c): void
    {
        $c->refresh();
        $stage = $this->progress->currentStage($c);
        if ($stage && $stage->id !== $c->stage_id) {
            $c->stage_id = $stage->id;
            $c->save();
        }
    }

    public function notify(?User $to, string $message, Candidate $c, array $vars, ?array $action = null): void
    {
        if (! $to || ! $to->email || self::setting('emails_off')) {
            return;
        }
        $m = Messages::render($message, $vars + [
            'name' => $to->first_name ?: $to->name, 'reference' => $c->reference, 'candidate' => $c->user?->name ?: $c->reference,
            'item' => '', 'reason' => '', 'due' => '', 'decision' => '', 'message' => '', 'role' => '',
        ]);
        $link = $action ?? ($to->id === $c->user_id ? ['Open My candidacy', route('candidacy.show')] : (Access::isStaff($to) ? null : ['Open my candidacy workspace', route('candidacy.workspace')]));
        rescue(fn () => $to->notify(new LmsNotification('candidacy', array_filter([
            'subject' => $m['subject'], 'heading' => $m['greeting'], 'lines' => $m['lines'], 'action' => $link,
            'meta' => ['candidate_id' => $c->id, 'message' => $message],
        ]))), null, false);
    }

    /** Daily reminders: actions due within the set number of days or overdue, at most once every few days per action. */
    public function remind(): int
    {
        $ahead = (int) self::setting('remind_days_before', 3);
        $every = max(1, (int) self::setting('remind_every_days', 3));
        $sent = 0;
        CandidateAction::open()->whereNotNull('due_on')->whereDate('due_on', '<=', today()->addDays($ahead))
            ->where(fn ($q) => $q->whereNull('reminded_at')->orWhere('reminded_at', '<', now()->subDays($every)))
            ->whereHas('candidate', fn ($q) => $q->where('status', 'open'))
            ->with('candidate.user')->chunkById(100, function ($actions) use (&$sent) {
                foreach ($actions as $a) {
                    $to = $a->owner ?? $this->personFor($a->candidate, $a->owner_role);
                    if (! $to) {
                        continue;
                    }
                    $this->notify($to, 'reminder', $a->candidate, ['item' => $a->title, 'due' => $a->due_on->format('j M Y').($a->isOverdue() ? ' (overdue)' : '')]);
                    $a->forceFill(['reminded_at' => now()])->save();
                    $sent++;
                }
            });

        return $sent;
    }

    /** Sends the reminders once a day, from 07:00. Called by the cron job, or by page visits when the cron job is not running. */
    public function dailyReminders(): int
    {
        if (now()->hour < 7 || Setting::get('candidacy_reminded_on') === today()->toDateString()) {
            return 0;
        }
        Setting::put('candidacy_reminded_on', today()->toDateString());

        return $this->remind();
    }
}
