<?php

namespace Tests\Feature;

use App\Filament\Candidacy\Pages\CandidacySettings;
use App\Filament\Candidacy\Resources\Candidates\CandidateResource;
use App\Filament\Candidacy\Resources\Candidates\Pages\ViewCandidate;
use App\Filament\Candidacy\Resources\Candidates\RelationManagers\ActionsRelationManager;
use App\Filament\Candidacy\Resources\Candidates\RelationManagers\CouncilRecordsRelationManager;
use App\Filament\Candidacy\Resources\Candidates\RelationManagers\EventsRelationManager;
use App\Filament\Candidacy\Resources\Candidates\RelationManagers\EvidenceRelationManager;
use App\Filament\Candidacy\Resources\Candidates\RelationManagers\IdpsRelationManager;
use App\Filament\Candidacy\Resources\Candidates\RelationManagers\MeetingsRelationManager;
use App\Filament\Candidacy\Resources\Candidates\RelationManagers\SubmissionsRelationManager;
use App\Filament\Candidacy\Resources\Cohorts\Pages\ManageCohorts;
use App\Filament\Candidacy\Resources\Competencies\Pages\ManageCompetencies;
use App\Filament\Candidacy\Resources\Decisions\Pages\ManageDecisions;
use App\Filament\Candidacy\Resources\Modules\Pages\ManageModules;
use App\Filament\Candidacy\Resources\ProgrammeForms\Pages\ManageProgrammeForms;
use App\Filament\Candidacy\Resources\Routes\Pages\ManageRoutes;
use App\Filament\Candidacy\Resources\Sessions\Pages\EditSession;
use App\Filament\Candidacy\Resources\Sessions\RelationManagers\AttendanceRelationManager;
use App\Filament\Candidacy\Resources\Stages\Pages\ManageStages;
use App\Filament\Candidacy\Resources\Tracks\Pages\ManageTracks;
use App\Livewire\Candidacy\Evidence;
use App\Livewire\Candidacy\Plan;
use App\Livewire\FormWizard;
use App\Models\Candidacy\Competency;
use App\Models\Candidacy\Decision;
use App\Models\Candidacy\ProgrammeForm;
use App\Models\Candidacy\Route;
use App\Models\Candidacy\Session;
use App\Models\Candidacy\Stage;
use App\Models\Candidacy\Track;
use App\Models\Candidate;
use App\Models\CandidateEvidence;
use App\Models\FormDefinition;
use App\Models\FormDraft;
use App\Models\FormSubmission;
use App\Models\Setting;
use App\Models\User;
use App\Services\Candidacy\CandidacyService;
use App\Services\Candidacy\Messages;
use App\Services\Candidacy\Progress;
use App\Support\FormEngine;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The Structured Candidacy Programme: intake and routes, plan, portfolio, readiness and the Council, the register, access and the form builder. Invented people only. */
class StructuredCandidacyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin', 'editor', 'learner'] as $r) {
            Role::findOrCreate($r, 'web');
        }
        Storage::fake('local');
    }

    private function person(string $name, ?string $role = null): User
    {
        $u = User::create(['name' => $name, 'email' => str($name)->slug().'@example.test', 'password' => bcrypt('secret-password'), 'email_verified_at' => now()]);
        if ($role) {
            $u->assignRole($role);
        }

        return $u;
    }

    private function service(): CandidacyService
    {
        return app(CandidacyService::class);
    }

    private function intakeForm(): FormDefinition
    {
        return ProgrammeForm::intake()->form;
    }

    /** An intake form as the candidate sends it. */
    private function intake(User $u, string $status = 'Never registered', array $more = []): Candidate
    {
        $s = FormSubmission::create(['form_definition_id' => $this->intakeForm()->id, 'user_id' => $u->id,
            'data' => $more + ['intended_stream' => 'CPM', 'council_status' => $status, 'employer' => 'Testbuild (Pty) Ltd', 'job_title' => 'Site agent']]);

        return $this->service()->received($s);
    }

    private function released(string $name = 'Thandi Testcase'): array
    {
        $u = $this->person($name);
        $c = $this->intake($u);
        $coord = $this->person('Cora Coordinator', 'candidacy_coordinator');
        $this->service()->verifyIntake($c, $coord, ['stream' => 'CPM', 'council_status' => 'Never registered']);
        $this->service()->decide($c->fresh(), Decision::where('effect', 'release')->first(), $coord, 'Welcome');

        return [$c->fresh(), $u, $coord];
    }

    public function test_the_programme_is_set_up_and_every_list_is_editable_data(): void
    {
        $this->assertSame(7, Stage::count());
        $this->assertSame(4, Route::count());
        $this->assertSame(3, Decision::count());
        $this->assertSame(15, Competency::count());
        $this->assertNotNull(ProgrammeForm::intake());
        $this->assertSame('candidate-intake', $this->intakeForm()->slug);

        // a set-up row put on draft disappears from the programme
        Route::where('council_status', 'Unsure')->update(['is_active' => false]);
        $this->assertNull(Route::for('Unsure'));
    }

    public function test_each_council_status_routes_to_its_own_next_action(): void
    {
        $coord = $this->person('Cora Coordinator', 'candidacy_coordinator');
        foreach (Route::ordered()->get() as $i => $route) {
            $u = $this->person('Route Person '.$i);
            $c = $this->intake($u, $route->council_status);
            $this->assertSame($route->id, $c->route_id, 'claimed route for '.$route->council_status);
            $this->assertTrue($c->actions()->open()->where('system_key', 'verify_intake')->exists());

            $this->service()->verifyIntake($c, $coord, ['stream' => 'CM', 'council_status' => $route->council_status]);
            $c->refresh();
            $this->assertNotNull($c->intake_verified_at);
            $this->assertFalse($c->actions()->open()->where('system_key', 'verify_intake')->exists());
            $routeAction = $c->actions()->open()->where('system_key', 'route')->first();
            $this->assertSame($route->next_action, $routeAction?->title, 'next action for '.$route->council_status);
            $this->assertSame($route->owner, $routeAction->owner_role);
            $this->assertSame((bool) $route->statutory_hold, (bool) $c->blocker);
        }
        $this->assertSame(Route::count(), Candidate::count());
        $this->assertSame(Candidate::count(), Candidate::distinct('reference')->count('reference'));
    }

    public function test_verification_changes_are_audited_with_old_and_new_values(): void
    {
        $u = $this->person('Audit Person');
        $c = $this->intake($u, 'Unsure');
        $coord = $this->person('Cora Coordinator', 'candidacy_coordinator');
        $this->actingAs($coord);
        $this->service()->verifyIntake($c, $coord, ['stream' => 'CM', 'council_status' => 'Previously registered']);
        $change = $c->events()->where('type', 'change')->where('field', 'stream')->first();
        $this->assertNotNull($change);
        $this->assertSame('CM', $change->new_value);
        $this->assertSame($coord->id, $change->user_id);
    }

    public function test_return_for_information_and_resubmission_keeps_the_history(): void
    {
        $u = $this->person('Return Person');
        $c = $this->intake($u);
        $coord = $this->person('Cora Coordinator', 'candidacy_coordinator');
        $this->service()->decide($c, Decision::where('effect', 'return')->first(), $coord, 'Please add your qualifications');
        $this->assertSame('returned', $c->fresh()->intake->status);
        $this->assertTrue($c->actions()->open()->where('system_key', 'intake_return')->where('owner_role', 'candidate')->exists());

        $c2 = $this->intake($u);
        $this->assertSame($c->id, $c2->id);
        $this->assertSame(2, FormSubmission::where('candidate_id', $c->id)->count());
        $this->assertFalse($c->actions()->open()->where('system_key', 'intake_return')->exists());
        $this->assertTrue($c->actions()->open()->where('system_key', 'verify_intake')->exists());
        $this->assertTrue($c->events()->where('title', 'like', '%version 2%')->exists());
    }

    public function test_release_opens_the_plan_and_the_plan_is_agreed_in_versions(): void
    {
        [$c, $u, $coord] = $this->released();
        $this->assertNotNull($c->released_at);
        $idp = $c->idps()->first();
        $this->assertSame('draft', $idp->status);

        $ids = Competency::ordered()->limit(3)->pluck('id');
        $idp->update(['aspirations' => 'Register as a candidate', 'baseline' => $ids->mapWithKeys(fn ($id) => [$id => ['applicable' => true, 'self' => 1]])->all()]);
        $this->service()->submitIdp($idp, $u);
        $this->service()->agreeIdp($idp->fresh(), $coord, 'Good plan', today()->addMonths(3)->toDateString());
        $this->assertSame('agreed', $idp->fresh()->status);
        $this->assertSame(3, app(Progress::class)->assignedCompetencies($c->fresh())->count());

        $v2 = $this->service()->newIdpVersion($c->fresh(), $coord);
        $this->assertSame(2, $v2->version);
        $this->assertSame('agreed', $idp->fresh()->status, 'the agreed version stays on record');
    }

    public function test_evidence_return_and_resubmit_makes_a_new_revision_and_keeps_the_decision(): void
    {
        [$c, $u] = $this->released();
        $sup = $this->person('Sipho Supervisor');
        $e = CandidateEvidence::create(['candidate_id' => $c->id, 'kind' => 'practical', 'title' => 'Programme of works', 'contribution' => 'Drew up the programme', 'hours' => 12, 'status' => 'draft', 'supervisor_id' => $sup->id]);

        $this->service()->submitEvidence($e, $u);
        $this->assertSame(['supervisor_verified', 'returned'], $this->service()->allowedDecisions($e->fresh(), $sup));
        $this->assertSame([], $this->service()->allowedDecisions($e->fresh(), $u), 'candidates cannot review their own work');

        $this->service()->reviewEvidence($e->fresh(), $sup, 'returned', null, 'Add the dates');
        $this->assertTrue($e->fresh()->isEditable());
        $this->service()->submitEvidence($e->fresh(), $u, 'Dates added');
        $e->refresh();
        $this->assertSame(2, $e->revision);
        $this->assertSame(2, $e->revisions()->count());
        $first = $e->reviews()->where('revision', 1)->first();
        $this->assertSame('returned', $first->decision);
        $this->assertSame('Add the dates', $first->reasons);
        $this->assertFalse($e->isEditable(), 'locked while with the reviewer');
    }

    public function test_learning_and_practice_stay_apart_and_hours_count_once(): void
    {
        [$c, $u, $coord] = $this->released();
        $comp = Competency::ordered()->first();
        $practice = CandidateEvidence::create(['candidate_id' => $c->id, 'kind' => 'practical', 'title' => 'Site meeting minutes', 'contribution' => 'Chaired', 'hours' => 8, 'status' => 'draft', 'competency_ids' => [$comp->id]]);
        $learning = CandidateEvidence::create(['candidate_id' => $c->id, 'kind' => 'learning', 'title' => 'Contracts workshop', 'contribution' => 'Learned NEC basics', 'hours' => 6, 'status' => 'draft', 'competency_ids' => [$comp->id]]);
        $this->service()->submitEvidence($practice, $u);
        $this->service()->submitEvidence($learning, $u);
        $this->service()->reviewEvidence($practice->fresh(), $coord, 'supervisor_verified');

        $summary = app(Progress::class)->summary($c->fresh());
        $this->assertSame(8.0, $summary['hours']['recorded'], 'learning hours are not practical hours');
        $this->assertSame(8.0, $summary['hours']['verified']);
        $this->assertSame(1, $summary['learning']['recorded']);

        // the same practical activity is not counted twice when resubmitted
        $this->service()->reviewEvidence($practice->fresh(), $coord, 'returned', null, 'Attach minutes');
        $this->service()->submitEvidence($practice->fresh(), $u);
        $this->assertSame(8.0, app(Progress::class)->hours($c->fresh())['recorded']);
    }

    public function test_readiness_submission_and_outcome_each_keep_their_own_date_and_source(): void
    {
        [$c, , $coord] = $this->released();
        $this->service()->councilRecord($c, $coord, ['kind' => 'readiness', 'decision' => 'ready', 'occurred_on' => '2027-03-01', 'source' => 'ACPM readiness panel']);
        $this->service()->councilRecord($c->fresh(), $coord, ['kind' => 'submission', 'occurred_on' => '2027-03-10', 'source' => 'Candidate', 'reference' => 'APP-0001']);
        $this->service()->councilRecord($c->fresh(), $coord, ['kind' => 'outcome', 'decision' => 'registered', 'occurred_on' => '2027-06-01', 'source' => 'Council letter']);
        $c->refresh();
        $this->assertSame('2027-03-01', $c->ready_at->toDateString());
        $this->assertSame('2027-03-10', $c->submitted_at->toDateString());
        $this->assertSame('2027-06-01', $c->outcome_at->toDateString());
        $this->assertSame(['ACPM readiness panel', 'Candidate', 'Council letter'], $c->councilRecords()->reorder()->orderBy('occurred_on')->pluck('source')->all());

        // a Council query reopens work with the Council deadline and its source
        $this->service()->councilRecord($c, $coord, ['kind' => 'query', 'occurred_on' => '2027-06-05', 'source' => 'Council email', 'due_on' => '2027-07-05']);
        $q = $c->actions()->open()->where('system_key', 'like', 'council_query:%')->first();
        $this->assertSame('2027-07-05', $q->due_on->toDateString());
        $this->assertStringContainsString('Council deadline', $q->due_source);
    }

    public function test_register_queues_match_the_filtered_rows(): void
    {
        $coord = $this->person('Cora Coordinator', 'candidacy_coordinator');
        foreach (range(1, 3) as $i) {
            $this->intake($this->person('Queue Person '.$i));
        }
        $this->service()->verifyIntake(Candidate::first(), $coord, ['stream' => 'CM', 'council_status' => 'Never registered']);
        foreach (CandidateResource::queues() as $key => [$label, $scope]) {
            $count = $scope(Candidate::query())->count();
            $this->assertSame($count, $scope(Candidate::query())->pluck('id')->count(), $label);
        }
        $this->assertSame(2, CandidateResource::queues()['awaiting_verification'][1](Candidate::query())->count());
    }

    public function test_people_only_see_cases_and_files_they_are_part_of(): void
    {
        [$c, $u] = $this->released();
        Storage::disk('local')->put('candidacy/1/evidence/x.pdf', '%PDF-1.4 test');
        $e = CandidateEvidence::create(['candidate_id' => $c->id, 'kind' => 'practical', 'title' => 'Item', 'contribution' => 'x', 'status' => 'submitted',
            'files' => ['f1' => ['path' => 'candidacy/1/evidence/x.pdf', 'name' => 'x.pdf', 'mime' => 'application/pdf']]]);
        $stranger = $this->person('Stranger Danger');
        $editor = $this->person('Eddie Editor', 'editor');

        $this->actingAs($u)->get(route('candidacy.file', ['evidence', $e->id, 'f1']))->assertOk();
        $this->actingAs($stranger)->get(route('candidacy.file', ['evidence', $e->id, 'f1']))->assertForbidden();
        $this->actingAs($stranger)->get(route('candidacy.case', $c))->assertForbidden();
        $this->actingAs($stranger)->get('/candidacy-admin/candidates')->assertForbidden();
        $this->actingAs($editor)->get('/candidacy-admin/candidates')->assertForbidden();
        $this->actingAs($u)->get(route('candidacy.show'))->assertOk()->assertSee($c->reference);

        $mentor = $this->person('Mandla Mentor');
        $this->service()->assign($c, 'mentor', $mentor->email, null, $this->person('Ada Admin', 'admin'));
        $this->actingAs($mentor->fresh())->get(route('candidacy.case', $c))->assertOk();
        $this->actingAs($mentor->fresh())->get(route('candidacy.file', ['evidence', $e->id, 'f1']))->assertOk();
    }

    public function test_the_candidacy_admin_pages_open_for_staff(): void
    {
        [$c] = $this->released();
        $c->update(['notes' => 'x']);
        $coord = $this->person('Cora Coordinator 2', 'candidacy_coordinator');
        $admin = $this->person('Ada Admin', 'admin');
        foreach ([$coord, $admin] as $who) {
            $this->flushSession();
            $this->actingAs($who);
            foreach (['/candidacy-admin/candidacy-overview', '/candidacy-admin/candidates', '/candidacy-admin/candidates/'.$c->id, '/candidacy-admin/candidates/'.$c->id.'/edit',
                '/candidacy-admin/stages', '/candidacy-admin/routes', '/candidacy-admin/decisions', '/candidacy-admin/competencies', '/candidacy-admin/tracks',
                '/candidacy-admin/modules', '/candidacy-admin/programme-forms', '/candidacy-admin/cohorts', '/candidacy-admin/sessions', '/candidacy-admin/candidacy-settings'] as $url) {
                $r = $this->get($url);
                if ($r->status() !== 200) {
                    $this->fail($url.' for '.$who->name.': '.($r->exception?->getMessage() ?? $r->status()));
                }
            }
        }
        $this->flushSession();
        $this->actingAs($admin)->get('/admin/form-definitions/'.$this->intakeForm()->id.'/edit')->assertOk();
        $this->flushSession();
        $this->actingAs($coord)->get('/admin')->assertForbidden();
    }

    public function test_a_programme_leader_can_view_but_not_change(): void
    {
        [$c] = $this->released();
        $leader = $this->person('Lerato Leader', 'programme_leader');
        $this->actingAs($leader)->get('/candidacy-admin/candidates/'.$c->id)->assertOk();
        $this->actingAs($leader)->get('/candidacy-admin/candidates/'.$c->id.'/edit')->assertForbidden();
    }

    public function test_the_readiness_pack_downloads(): void
    {
        [$c, $u] = $this->released();
        $res = $this->actingAs($u)->get(route('candidacy.pack'));
        $res->assertOk();
        $this->assertStringContainsString('zip', (string) $res->headers->get('content-type'));
    }

    public function test_the_candidate_plan_and_evidence_screens_work(): void
    {
        [$c, $u] = $this->released();
        $this->actingAs($u);
        Livewire::test(Plan::class, ['candidateId' => $c->id])->assertOk();
        Livewire::test(Evidence::class, ['candidateId' => $c->id, 'kind' => 'learning'])->assertOk();
        $this->actingAs($this->person('Stranger Two'));
        Livewire::test(Evidence::class, ['candidateId' => $c->id, 'kind' => 'learning'])->assertForbidden();
    }

    public function test_staff_run_a_case_from_the_admin_case_page(): void
    {
        $u = $this->person('Case Person');
        $c = $this->intake($u, 'Currently registered');
        $coord = $this->person('Cora Coordinator', 'candidacy_coordinator');
        $this->actingAs($coord);
        Filament::setCurrentPanel('candidacy');
        $route = Route::for('Currently registered');

        $page = Livewire::test(ViewCandidate::class, ['record' => $c->getRouteKey()]);
        $page->callAction('verify', ['stream' => 'CM', 'council_status' => 'Currently registered', 'route_id' => $route->id, 'registration_periods' => [], 'staff' => []])->assertHasNoActionErrors();
        $this->assertNotNull($c->fresh()->intake_verified_at);
        $this->assertSame('CM', $c->fresh()->stream);

        $page->callAction('decide', ['decision_id' => Decision::where('effect', 'release')->value('id'), 'note' => 'Welcome aboard'])->assertHasNoActionErrors();
        $this->assertNotNull($c->fresh()->released_at);

        $page->callAction(TestAction::make('council'), ['kind' => 'readiness', 'decision' => 'ready', 'occurred_on' => '2027-03-01', 'source' => 'Panel'])->assertHasNoActionErrors();
        $this->assertSame('2027-03-01', $c->fresh()->ready_at->toDateString());

        // every tab of the case opens
        foreach ([
            ActionsRelationManager::class,
            SubmissionsRelationManager::class,
            EvidenceRelationManager::class,
            IdpsRelationManager::class,
            CouncilRecordsRelationManager::class,
            MeetingsRelationManager::class,
            EventsRelationManager::class,
        ] as $rm) {
            Livewire::test($rm, ['ownerRecord' => $c->fresh(), 'pageClass' => ViewCandidate::class])->assertOk();
        }

        // an action added by hand, then done
        $rm = Livewire::test(ActionsRelationManager::class, ['ownerRecord' => $c->fresh(), 'pageClass' => ViewCandidate::class]);
        $rm->callAction(TestAction::make('create')->table(), ['title' => 'Book a site visit', 'kind' => 'admin', 'owner_role' => 'coordinator'])->assertHasNoActionErrors();
        $a = $c->actions()->where('title', 'Book a site visit')->firstOrFail();
        $this->assertSame('open', $a->status);
        $rm->callAction(TestAction::make('done')->table($a));
        $this->assertSame('done', $a->fresh()->status);

        // the evidence tab shows the item with its file and records a decision
        $e = CandidateEvidence::create(['candidate_id' => $c->id, 'kind' => 'learning', 'title' => 'Workshop', 'contribution' => 'x', 'status' => 'draft']);
        $this->service()->submitEvidence($e, $u);
        $ev = Livewire::test(EvidenceRelationManager::class, ['ownerRecord' => $c->fresh(), 'pageClass' => ViewCandidate::class]);
        $ev->assertCanSeeTableRecords([$e]);
        $ev->callAction(TestAction::make('decide')->table($e), ['decision' => 'mentor_reviewed', 'decided_on' => today()->toDateString()])->assertHasNoActionErrors();
        $this->assertSame('mentor_reviewed', $e->fresh()->status);
        $ev->mountAction(TestAction::make('view')->table($e))->assertOk();

        $forms = Livewire::test(SubmissionsRelationManager::class, ['ownerRecord' => $c->fresh(), 'pageClass' => ViewCandidate::class]);
        $forms->mountAction(TestAction::make('view')->table($c->intake))->assertOk();
        $this->assertStringContainsString('Testbuild', view('filament.candidacy.submission', ['getRecord' => fn () => $c->intake])->render());
        $this->assertStringContainsString('Workshop', view('filament.candidacy.evidence', ['getRecord' => fn () => $e->fresh()])->render());
        $this->assertStringContainsString('Version 1', view('filament.candidacy.idp', ['getRecord' => fn () => $c->idps()->first()])->render());
    }

    public function test_settings_and_email_wording_save(): void
    {
        $this->actingAs($this->person('Ada Admin', 'admin'));
        Filament::setCurrentPanel('candidacy');
        Livewire::test(CandidacySettings::class)
            ->set('data.settings.reference_prefix', 'abc')
            ->set('data.messages.intake_received.subject', 'We have your form')
            ->call('save')->assertHasNoErrors();
        $this->assertSame('ABC', CandidacyService::setting('reference_prefix'));
        $this->assertSame('We have your form', Messages::get('intake_received')['subject']);
        $this->assertCount(1, (array) Setting::get('candidacy_messages'), 'only changed wording is stored');
        $this->assertStringStartsWith('ABC-', Candidate::nextReference());
    }

    public function test_reminders_go_once_a_day(): void
    {
        [$c, $u] = $this->released();
        $c->actions()->open()->update(['due_on' => today()->addDay(), 'owner_role' => 'candidate', 'owner_id' => $u->id]);
        $this->travelTo(today()->setTime(8, 0));
        $first = $this->service()->dailyReminders();
        $this->assertGreaterThan(0, $first);
        $this->assertSame(0, $this->service()->dailyReminders());
    }

    public function test_the_website_side_opens_for_candidate_mentor_and_supervisor(): void
    {
        [$c, $u, $coord] = $this->released();
        $session = Session::create(['title' => 'Planning workshop', 'track_id' => Track::ordered()->value('id'), 'status' => 'published', 'starts_at' => now()->addWeek()]);
        $session->attendance()->create(['candidate_id' => $c->id, 'status' => 'assigned']);
        $mentor = $this->service()->assign($c, 'mentor', 'mandla.mentor@example.test', 'Mandla Mentor', $coord);
        $sup = $this->service()->assign($c->fresh(), 'workplace_supervisor', 'sipho.sup@example.test', 'Sipho Supervisor', $coord);

        $this->get('/forms/candidate-intake')->assertOk();
        foreach (['overview', 'plan', 'evidence', 'learning', 'mentoring', 'forms', 'history'] as $tab) {
            $this->flushSession();
            $this->actingAs($u)->get(route('candidacy.show', ['tab' => $tab]))->assertOk();
            $this->flushSession();
            $this->actingAs($mentor->fresh())->get(route('candidacy.case', ['candidate' => $c, 'tab' => $tab]))->assertOk();
        }
        $this->flushSession();
        $this->actingAs($mentor->fresh())->get(route('candidacy.workspace'))->assertOk()->assertSee($c->reference);
        $this->flushSession();
        $this->actingAs($sup->fresh())->get(route('candidacy.case', $c))->assertOk();
        $this->flushSession();
        $this->actingAs($u)->get(route('candidacy.show', ['tab' => 'learning']))->assertSee('Planning workshop');

        $this->flushSession();
        $this->actingAs($coord);
        $this->get('/candidacy-admin/sessions/'.$session->id.'/edit')->assertOk();
        Filament::setCurrentPanel('candidacy');
        Livewire::test(AttendanceRelationManager::class, ['ownerRecord' => $session, 'pageClass' => EditSession::class])->assertOk();
    }

    public function test_set_up_lists_can_be_added_to_duplicated_put_on_draft_and_filtered(): void
    {
        $this->actingAs($this->person('Ada Admin', 'admin'));
        Filament::setCurrentPanel('candidacy');
        $page = Livewire::test(ManageRoutes::class);
        $unsure = Route::where('council_status', 'Unsure')->first();

        $page->callAction(TestAction::make('replicate')->table($unsure))->assertHasNoActionErrors();
        $this->assertSame(5, Route::count());

        $page->selectTableRecords([$unsure->id])->callAction(TestAction::make('draft')->table()->bulk());
        $this->assertFalse((bool) $unsure->fresh()->is_active);
        $page->filterTable('live', false)->assertCanSeeTableRecords([$unsure])->assertCanNotSeeTableRecords([Route::where('council_status', 'Never registered')->first()]);

        foreach ([
            ManageStages::class, ManageDecisions::class,
            ManageCompetencies::class, ManageTracks::class,
            ManageModules::class, ManageProgrammeForms::class,
            ManageCohorts::class,
        ] as $list) {
            Livewire::test($list)->filterTable('live', true)->assertOk()->mountAction(TestAction::make('create'))->assertOk();
        }
        Livewire::test(ManageCompetencies::class)
            ->callAction(TestAction::make('create'), ['title' => 'Risk management', 'code' => 'C16', 'is_active' => true])->assertHasNoActionErrors();
        $this->assertTrue(Competency::where('title', 'Risk management')->exists());
    }

    public function test_visitors_know_how_accounts_work_before_they_start(): void
    {
        // Form 01 makes the account itself: visitors can start straight away, or sign in first
        $this->get('/forms/candidate-intake')->assertOk()->assertSee('Sign in first')->assertDontSee('Sign in to start this form');

        // a form that needs an account but cannot make one asks for it before the first question
        FormDefinition::create(['name' => 'Members only', 'slug' => 'members-only', 'is_active' => true, 'settings' => ['account' => 'required'],
            'fields' => [['type' => 'text', 'name' => 'q', 'label' => 'Question']]]);
        $this->get('/forms/members-only')->assertOk()->assertSee('Sign in to start this form')->assertSee('Create a free account');
        $this->assertSame(route('forms.show', 'members-only'), session('url.intended'));
        $u = $this->person('Returning Person');
        $this->post(route('login'), ['email' => $u->email, 'password' => 'secret-password'])->assertRedirect(route('forms.show', 'members-only'));
        $this->flushSession();
        $this->actingAs($u)->get('/forms/members-only')->assertOk()->assertDontSee('Sign in to start this form');
    }

    public function test_answers_survive_when_a_known_email_has_to_sign_in(): void
    {
        $u = $this->person('Known Person');
        $form = $this->intakeForm();
        $answers = ['first_name' => 'Known', 'employer' => 'Testbuild (Pty) Ltd', 'email' => $u->email, 'password' => 'whatever-123'];
        session()->put('form-resume.'.$form->id, ['answers' => $answers, 'files' => [], 'step' => 2]);
        $this->actingAs($u);
        Livewire::test(FormWizard::class, ['form' => $form])->assertSet('answers.employer', 'Testbuild (Pty) Ltd')->assertSet('step', 2);
        $this->assertNull(session('form-resume.'.$form->id));
    }

    // ── Form builder ─────────────────────────────────────

    private function builderForm(): FormDefinition
    {
        return FormDefinition::create(['name' => 'Advanced test form', 'slug' => 'advanced-test', 'is_active' => true, 'settings' => ['drafts' => true], 'fields' => [
            ['type' => 'step', 'title' => 'One'],
            ['type' => 'text', 'name' => 'full_name', 'label' => 'Name', 'required' => true],
            ['type' => 'daterange', 'name' => 'period', 'label' => 'Period', 'required' => true],
            ['type' => 'duration', 'name' => 'length', 'label' => 'Length', 'from_field' => 'period'],
            ['type' => 'file', 'name' => 'cv', 'label' => 'CV', 'file_types' => 'pdf', 'max_files' => 1],
            ['type' => 'text', 'name' => 'acpm_note', 'label' => 'ACPM note', 'audience' => 'staff'],
        ]]);
    }

    public function test_staff_only_fields_are_hidden_from_the_public_form(): void
    {
        $form = $this->builderForm();
        $this->assertTrue(FormEngine::hasStaffFields($form));
        $names = collect(FormEngine::items($form))->pluck('name')->filter()->all();
        $this->assertNotContains('acpm_note', $names);
        $this->assertContains('acpm_note', collect(FormEngine::items($form, 'staff'))->pluck('name')->all());
        $clean = FormEngine::clean($form, ['full_name' => 'A', 'acpm_note' => 'sneaky']);
        $this->assertArrayNotHasKey('acpm_note', $clean);
    }

    public function test_date_ranges_are_validated_and_their_length_is_worked_out(): void
    {
        $form = $this->builderForm();
        $items = FormEngine::items($form);
        $rules = FormEngine::rules($items, ['period' => ['from' => '2025-01-01', 'to' => '2024-01-01']]);
        $v = validator(['answers' => ['full_name' => 'A', 'period' => ['from' => '2025-01-01', 'to' => '2024-01-01']]], $rules);
        $this->assertTrue($v->fails(), 'an end date before the start is refused');

        $duration = collect($items)->firstWhere('name', 'length');
        $text = FormEngine::duration($duration, ['period' => ['from' => '2024-01-01', 'to' => '2025-07-01']]);
        $this->assertSame('1 year 6 months', $text);
    }

    public function test_a_signed_in_person_can_save_a_draft_and_upload_a_file(): void
    {
        $form = $this->builderForm();
        $u = $this->person('Draft Person');
        $this->actingAs($u);
        Livewire::test(FormWizard::class, ['form' => $form])
            ->set('answers.full_name', 'Draft Person')
            ->set('uploads.cv', UploadedFile::fake()->create('cv.pdf', 20, 'application/pdf'))
            ->call('saveDraft');
        $draft = FormDraft::where('user_id', $u->id)->where('form_definition_id', $form->id)->first();
        $this->assertNotNull($draft);
        $this->assertSame('Draft Person', $draft->data['full_name']);
        $this->assertCount(1, (array) $draft->files);

        // coming back restores the draft
        Livewire::test(FormWizard::class, ['form' => $form])->assertSet('answers.full_name', 'Draft Person');
    }

    public function test_a_program_file_is_refused(): void
    {
        $form = $this->builderForm();
        $this->actingAs($this->person('Upload Person'));
        Livewire::test(FormWizard::class, ['form' => $form])
            ->set('uploads.cv', UploadedFile::fake()->create('virus.exe', 5, 'application/octet-stream'))
            ->assertHasErrors();
    }
}
