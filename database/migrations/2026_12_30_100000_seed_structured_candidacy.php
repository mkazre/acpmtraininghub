<?php

use App\Models\Candidacy\Cohort;
use App\Models\Candidacy\Competency;
use App\Models\Candidacy\Decision;
use App\Models\Candidacy\ProgrammeForm;
use App\Models\Candidacy\Route;
use App\Models\Candidacy\Stage;
use App\Models\Candidacy\Track;
use App\Models\FormDefinition;
use App\Models\Page;
use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Sets up the Structured Candidacy Programme from ACPM's documents: the Integrated Candidate Pathway
 * (stages, routes, decisions, tracks, form register), Form 01 and the Mentee360° ASCEND model.
 * Everything here is ordinary data that ACPM can change, reorder, add to or put on draft in the admin panel.
 * Nothing is added twice, and nothing ACPM already changed is overwritten.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['candidacy_coordinator', 'programme_leader', 'mentor', 'workplace_supervisor'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        if (! Setting::where('key', 'candidacy')->exists()) {
            Setting::put('candidacy', [
                'programme_name' => 'Structured Candidacy Programme', 'reference_prefix' => 'SCP', 'rules_version' => 'June 2025 rules baseline',
                'verify_days' => 5, 'remind_days_before' => 3, 'remind_every_days' => 3, 'emails_off' => false,
            ]);
        }

        if (Stage::exists()) {
            return; // set up before: leave ACPM's own changes alone
        }

        $stages = [
            ['1. Intake', 'Intake', 'Submit Form 01 and your attachments. ACPM verifies your identity details, qualifications, Council category and registration periods, employer and prior experience.',
                'Candidate submits Form 01 and attachments. ACPM verifies identity details, qualifications, Council category and registration periods, employer and prior experience.',
                'Form 01 — Candidate Intake', 'Verified route or a named action for missing evidence or Council clarification.', 'intake_verified'],
            ['2. Route decision', 'Route', 'ACPM confirms your Council status (active, former, never registered or unclear) and your stream (CM or CPM), and records your prior logbooks.',
                'ACPM confirms active, former, never registered or unclear status. Confirm CM or CPM. Record prior logbooks and distinguish work before, during and between active periods.',
                'Form 01 review', 'Active candidates proceed on the verified route. Former, never registered and unclear candidates can plan development while registration action is tracked.', 'released'],
            ['3. Baseline and agreed plan', 'Plan', 'With your mentor, assess the shared competency areas, identify learning and workplace gaps, and agree your Individual Development Plan.',
                'Candidate and mentor assess the 15 shared competency areas against category-specific activities. Identify learning and workplace gaps, mentor/supervisor, rotation, due dates and evidence.',
                'Form 02 — IDP and gap assessment', 'ACPM records agreed IDP version and review date. Unassigned actions remain visible.', 'idp_agreed'],
            ['4. Deliver and collect', 'Deliver', 'Record your practical work continuously and link your learning and project evidence to your plan. Tracks 1–4 run alongside your workplace experience.',
                'Candidate records practical work continuously. Tracks 1–4 run alongside workplace experience as assigned. Host confirms exposure. Candidate links learning and project evidence to the IDP.',
                'Form 03 — SACPCMP logbook; Form 04; 2027 concept paper/calendar', 'Workplace, learning and intervention records are ready for separate verification.', 'evidence_complete'],
            ['5. Verify and review', 'Verify', 'Your registered supervisor verifies your practical work, and your mentor checks your evidence and competence.',
                'Registered supervisor verifies practical work within their remit. Mentor checks evidence and competency, records corrections or sign-off. ACPM tracks periodic and annual submissions where applicable.',
                'Forms 02–04 and portfolio; applicable mentor/annual records', 'Each item is verified, returned or pending. Unclosed gaps feed the current IDP.', 'coverage_verified'],
            ['6. Review readiness', 'Readiness', 'ACPM checks your signed logbooks, verified portfolio, IDP actions and the applicable Council conditions, and you prepare for assessment.',
                'ACPM checks signed logbooks, verified portfolio, IDP actions and applicable Council conditions. Candidate prepares for the directed assessment route.',
                'Forms 01–04; ACPM readiness record', 'Ready internally, further evidence required or awaiting Council clarification.', 'ready'],
            ['7. Submit and track outcome', 'Outcome', 'You submit through the applicable Council channel. ACPM records the receipt, assessment date, feedback and the official outcome.',
                'Candidate submits via the applicable Council channel. ACPM records receipt, assessment date, feedback and official outcome. Reopen actions if Council requests more evidence.',
                'Council submission record and signed pack', 'Council decision recorded with date/source. Record future development priorities and close or reopen the ACPM case.', 'outcome'],
        ];
        foreach ($stages as $i => [$title, $short, $candidate, $staff, $records, $exit, $when]) {
            Stage::create(['title' => $title, 'short_title' => $short, 'description' => $candidate, 'staff_guidance' => $staff, 'records' => $records,
                'exit_decision' => $exit, 'completes_when' => $when, 'is_active' => true, 'sort' => $i + 1]);
        }

        $routes = [
            ['Currently registered', 'Active candidate', 'Active candidates proceed on the verified route.', 'Verify stream and record prior submissions', 'coordinator', 10, false],
            ['Previously registered', 'Former candidate', 'The candidate can plan development while registration action is tracked.', 'Confirm status and obtain Council direction where needed', 'coordinator', 30, true],
            ['Never registered', 'Never registered', 'The candidate can plan development while registration action is tracked.', 'Assess qualification evidence and support the Council application, or refer for educational evaluation / RPL guidance', 'coordinator', 30, true],
            ['Unsure', 'Status unclear', 'The candidate can plan development while their status is confirmed.', 'Confirm the Council registration status with the candidate and the Council', 'coordinator', 14, true],
        ];
        foreach ($routes as $i => [$status, $title, $desc, $next, $owner, $days, $hold]) {
            Route::create(['council_status' => $status, 'title' => $title, 'description' => $desc, 'next_action' => $next, 'owner' => $owner, 'due_days' => $days,
                'can_plan' => true, 'statutory_hold' => $hold, 'is_active' => true, 'sort' => $i + 1]);
        }

        $decisions = [
            ['Release IDP', 'release', 'Complete your development plan (Form 02) with your mentor', 'candidate', 21,
                'ACPM has verified your intake form and released your Individual Development Plan (Form 02). You can now complete your development plan under My candidacy.', false],
            ['Return for information', 'return', 'Provide the missing information and resubmit Form 01', 'candidate', 14,
                'ACPM needs more information before your intake can be verified. Please update your intake form and submit it again.', true],
            ['Refer for Council clarification', 'refer', 'Obtain Council clarification on the candidate\'s status and route', 'coordinator', 30,
                'ACPM is asking the Council to clarify your status and route. You can carry on planning your development in the meantime.', false],
        ];
        foreach ($decisions as $i => [$label, $effect, $next, $owner, $days, $message, $reopen]) {
            Decision::create(['label' => $label, 'effect' => $effect, 'next_action' => $next, 'owner' => $owner, 'due_days' => $days,
                'candidate_message' => $message, 'reopen_intake' => $reopen, 'is_active' => true, 'sort' => $i + 1]);
        }

        $tracks = [
            ['1', 'SACPCMP registration development', 'Workplace exposure, logbook, applicable modules and readiness preparation.', 'Form 03 and Form 04 Section A. Supervisor verifies work; mentor and ACPM review.', null, false],
            ['2', 'International certification development', 'Assigned PMI courses, advanced innovation and Power Skills in Form 04 Section B.', 'Course evidence and reflection; ACPM tracks eligibility and certification milestones separately.', null, false],
            ['3', 'ACPM Mentorship Hour', 'Two dedicated Thursdays per full month plus companion application hour.', 'Session attendance, exercise and IDP action. Mentor reviews application.', '2027 calendar, Thursdays 13h00–15h00 SAST', true],
            ['4', 'Value-Chain Masterclasses', 'Remaining Thursdays across CM, CPM, property development and infrastructure.', 'Attendance, case output and IDP link; verify real project application where relevant.', '2027 calendar, Thursdays 13h00–15h00 SAST', true],
        ];
        foreach ($tracks as $i => [$n, $title, $activity, $evidence, $schedule, $sessions]) {
            Track::create(['number' => 'Track '.$n, 'title' => $title, 'candidate_activity' => $activity, 'evidence_reviewer' => $evidence,
                'schedule' => $schedule, 'has_sessions' => $sessions, 'is_active' => true, 'sort' => $i + 1]);
        }

        // The 15 shared competency areas were not in the documents supplied: placeholders until ACPM sends them
        for ($n = 1; $n <= 15; $n++) {
            Competency::create(['code' => (string) $n, 'title' => '[Competency area '.$n.']', 'description' => '[To be supplied by ACPM]',
                'streams' => ['CM', 'CPM'], 'cm_activities' => '[CM activities to be supplied by ACPM]', 'cpm_activities' => '[CPM activities to be supplied by ACPM]',
                'is_active' => true, 'sort' => $n]);
        }

        Cohort::create(['name' => '2027 cohort', 'rules_version' => 'June 2025 rules baseline', 'intake_open' => true, 'status' => 'active', 'sort' => 1]);

        $data = json_decode((string) file_get_contents(database_path('data/candidate-intake-form.json')), true);
        $form = FormDefinition::where('slug', $data['slug'])->first() ?? FormDefinition::create($data);

        $stage = fn (int $n) => Stage::where('sort', $n)->value('id');
        $register = [
            ['Form 01', 'Candidate intake and registration profile', 'form', $form->id, 1, 'candidate', 'coordinator', true, 'active',
                'Required at entry for both streams. Establishes your route; verified details are reused later on.'],
            ['Form 02', 'Individual Development Plan and gap assessment', 'idp', null, 3, 'candidate', 'mentor', false, 'active',
                'After your intake is released. Reviewed on milestones and when your role, project or evidence changes.'],
            ['Form 03', 'SACPCMP Candidate Practical Experience Logbook', 'practical', null, 4, 'candidate', 'supervisor', false, 'active',
                'Record supervised practical work for verification and sign-off. Use the applicable Council-issued logbook template for submission to the Council.'],
            ['Form 04', 'Modules to Transition from Candidate to Professional (revision 1)', 'learning', null, 4, 'candidate', 'mentor', false, 'active',
                'After agreeing your IDP. Section A records SACPCMP learning; Section B records international PMI development.'],
            ['Tracks 3–4', '2027 Mentorship and Value-Chain sessions', 'sessions', null, 4, 'candidate', 'mentor', false, 'active',
                'Assigned sessions, attendance, applied outputs and mentoring actions.'],
            ['ASCEND', 'Mentoring agreement, meetings and reflective journal', 'meetings', null, 3, 'candidate', 'mentor', false, 'active',
                'Your mentoring agreement and meeting rhythm, meeting agendas and agreed actions, and your reflective journal (ACPM Mentee360° ASCEND model).'],
        ];
        foreach ($register as $i => [$ref, $title, $handler, $formId, $stageNo, $by, $reviewer, $intake, $status, $desc]) {
            ProgrammeForm::create(['reference' => $ref, 'title' => $title, 'handler' => $handler, 'form_definition_id' => $formId, 'stage_id' => $stage($stageNo),
                'filled_by' => $by, 'reviewed_by' => $reviewer, 'is_intake' => $intake, 'status' => $status, 'description' => $desc, 'sort' => $i + 1]);
        }

        if (! Page::withTrashed()->where('slug', 'structured-candidacy-programme')->exists()) {
            Page::create(['title' => 'Structured Candidacy Programme', 'slug' => 'structured-candidacy-programme', 'status' => 'draft', 'layout' => 'rich',
                'seo_description' => 'ACPM Integrated Candidate Pathway for Construction Management (CM) and Construction Project Management (CPM) candidates.',
                'body' => view('candidacy.page-starter')->render()]);
        }
    }

    public function down(): void
    {
        // left in place: candidates' cases depend on it
    }
};
