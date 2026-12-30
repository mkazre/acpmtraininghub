<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Structured Candidacy Programme: everything ACPM sets up (stages, routes, decisions, competency areas,
 * tracks, learning modules, programme forms, cohorts and sessions) and every candidate's case.
 * The set-up lists are ordinary records: they can be edited, reordered, added to or put on draft in the admin panel.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ── What ACPM sets up ─────────────────────────────
        Schema::create('candidacy_cohorts', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->date('starts_on')->nullable();
            $t->date('ends_on')->nullable();
            $t->string('rules_version')->nullable();
            $t->boolean('intake_open')->default(true);
            $t->string('status')->default('active'); // active, draft, closed
            $t->text('notes')->nullable();
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('candidacy_stages', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->string('short_title')->nullable();
            $t->text('description')->nullable();       // what the candidate sees
            $t->text('staff_guidance')->nullable();    // action and accountability, for ACPM
            $t->string('records')->nullable();         // applicable form or record
            $t->text('exit_decision')->nullable();
            $t->string('completes_when')->default('manual');
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('candidacy_routes', function (Blueprint $t) {
            $t->id();
            $t->string('council_status');               // matches the answer on the intake form
            $t->string('title');
            $t->text('description')->nullable();
            $t->string('next_action');
            $t->string('owner')->default('coordinator');
            $t->unsignedInteger('due_days')->nullable();
            $t->boolean('can_plan')->default(true);      // may plan development while registration is tracked
            $t->boolean('statutory_hold')->default(false); // statutory sign-offs wait for Council direction
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('candidacy_decisions', function (Blueprint $t) {
            $t->id();
            $t->string('label');
            $t->string('effect')->default('other');      // release, return, refer, other
            $t->string('next_action')->nullable();
            $t->string('owner')->default('candidate');
            $t->unsignedInteger('due_days')->nullable();
            $t->text('candidate_message')->nullable();
            $t->boolean('reopen_intake')->default(false);
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('candidacy_competencies', function (Blueprint $t) {
            $t->id();
            $t->string('code')->nullable();
            $t->string('title');
            $t->text('description')->nullable();
            $t->json('streams')->nullable();
            $t->text('cm_activities')->nullable();
            $t->text('cpm_activities')->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('candidacy_tracks', function (Blueprint $t) {
            $t->id();
            $t->string('number')->nullable();
            $t->string('title');
            $t->text('candidate_activity')->nullable();
            $t->text('evidence_reviewer')->nullable();
            $t->string('schedule')->nullable();
            $t->boolean('has_sessions')->default(false);
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('candidacy_modules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('track_id')->nullable()->constrained('candidacy_tracks')->nullOnDelete();
            $t->string('section')->nullable();
            $t->string('title');
            $t->text('description')->nullable();
            $t->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $t->json('competency_ids')->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('candidacy_forms', function (Blueprint $t) {
            $t->id();
            $t->string('reference');
            $t->string('title');
            $t->text('description')->nullable();
            $t->string('handler')->default('form');      // form, idp, practical, learning, upload, sessions, meetings
            $t->foreignId('form_definition_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('stage_id')->nullable()->constrained('candidacy_stages')->nullOnDelete();
            $t->string('filled_by')->default('candidate');
            $t->string('reviewed_by')->default('coordinator');
            $t->string('template_path')->nullable();
            $t->string('template_name')->nullable();
            $t->boolean('is_intake')->default(false);
            $t->boolean('repeatable')->default(false);
            $t->boolean('required')->default(true);
            $t->string('status')->default('active');     // active, draft
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('candidacy_sessions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('track_id')->nullable()->constrained('candidacy_tracks')->nullOnDelete();
            $t->foreignId('cohort_id')->nullable()->constrained('candidacy_cohorts')->nullOnDelete();
            $t->string('title');
            $t->string('value_chain')->nullable();
            $t->dateTime('starts_at')->nullable();
            $t->dateTime('ends_at')->nullable();
            $t->string('location')->nullable();
            $t->string('facilitator')->nullable();
            $t->text('description')->nullable();
            $t->string('exercise')->nullable();
            $t->string('cpd_reference')->nullable();
            $t->string('status')->default('draft');      // draft, published, cancelled
            $t->timestamps();
        });

        // ── Each candidate's case ─────────────────────────
        Schema::create('candidates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('reference')->unique();
            $t->foreignId('cohort_id')->nullable()->constrained('candidacy_cohorts')->nullOnDelete();
            $t->string('stream_claimed')->nullable();
            $t->string('stream')->nullable();
            $t->string('council_status_claimed')->nullable();
            $t->string('council_status')->nullable();
            $t->foreignId('route_id')->nullable()->constrained('candidacy_routes')->nullOnDelete();
            $t->string('council_category')->nullable();
            $t->string('registration_number')->nullable();
            $t->string('employer')->nullable();
            $t->string('job_title')->nullable();
            $t->string('province')->nullable();
            $t->foreignId('stage_id')->nullable()->constrained('candidacy_stages')->nullOnDelete();
            $t->string('status')->default('open');       // open, closed
            $t->string('blocker')->nullable();
            $t->foreignId('mentor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('supervisor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('coordinator_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('intake_submission_id')->nullable()->constrained('form_submissions')->nullOnDelete();
            $t->timestamp('intake_submitted_at')->nullable();
            $t->timestamp('intake_verified_at')->nullable();
            $t->foreignId('decision_id')->nullable()->constrained('candidacy_decisions')->nullOnDelete();
            $t->timestamp('decision_at')->nullable();
            $t->text('decision_note')->nullable();
            $t->timestamp('released_at')->nullable();
            $t->string('rules_version')->nullable();
            $t->json('registration_periods')->nullable();
            $t->timestamp('idp_agreed_at')->nullable();
            $t->timestamp('evidence_complete_at')->nullable();
            $t->timestamp('ready_at')->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->string('outcome')->nullable();
            $t->timestamp('outcome_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->date('next_review_on')->nullable();
            $t->json('mentoring_agreement')->nullable(); // ASCEND: roles, boundaries, meeting rhythm, confirmed by both
            $t->json('support_network')->nullable();     // ASCEND: the mentor map
            $t->timestamp('last_activity_at')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('candidate_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('candidate_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('role')->nullable();
            $t->string('type');
            $t->string('title');
            $t->text('body')->nullable();
            $t->string('field')->nullable();
            $t->text('old_value')->nullable();
            $t->text('new_value')->nullable();
            $t->json('data')->nullable();
            $t->boolean('visible_to_candidate')->default(false);
            $t->timestamp('created_at')->nullable();
        });

        Schema::create('candidate_idps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('candidate_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('version')->default(1);
            $t->string('status')->default('draft');      // draft, submitted, returned, agreed, superseded
            $t->json('baseline')->nullable();
            $t->text('aspirations')->nullable();
            $t->text('goals')->nullable();
            $t->text('rotation')->nullable();
            $t->text('support_needed')->nullable();
            $t->text('mentor_note')->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('agreed_at')->nullable();
            $t->foreignId('agreed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->date('review_on')->nullable();
            $t->timestamps();
        });

        Schema::create('candidate_actions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('candidate_id')->constrained()->cascadeOnDelete();
            $t->foreignId('idp_id')->nullable()->constrained('candidate_idps')->nullOnDelete();
            $t->foreignId('competency_id')->nullable()->constrained('candidacy_competencies')->nullOnDelete();
            $t->foreignId('module_id')->nullable()->constrained('candidacy_modules')->nullOnDelete();
            $t->foreignId('track_id')->nullable()->constrained('candidacy_tracks')->nullOnDelete();
            $t->string('kind')->default('workplace');    // workplace, learning, mentoring, registration, admin
            $t->string('title');
            $t->text('description')->nullable();
            $t->string('stage_of_work')->nullable();
            $t->string('owner_role')->default('candidate');
            $t->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $t->date('due_on')->nullable();
            $t->string('due_source')->nullable();
            $t->boolean('blocking')->default(false);
            $t->string('status')->default('open');       // open, done, cancelled
            $t->timestamp('done_at')->nullable();
            $t->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('system_key')->nullable();
            $t->timestamp('reminded_at')->nullable();
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('candidate_evidence', function (Blueprint $t) {
            $t->id();
            $t->foreignId('candidate_id')->constrained()->cascadeOnDelete();
            $t->string('kind')->default('practical');    // practical, learning
            $t->string('title');
            $t->string('project')->nullable();
            $t->string('employer')->nullable();
            $t->date('from_on')->nullable();
            $t->date('to_on')->nullable();
            $t->string('role')->nullable();
            $t->text('contribution')->nullable();
            $t->text('outcome')->nullable();
            $t->decimal('hours', 8, 2)->nullable();
            $t->string('stage_of_work')->nullable();
            $t->string('registration_period')->nullable();
            $t->string('logbook_ref')->nullable();
            $t->foreignId('supervisor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('supervisor_name')->nullable();
            $t->string('supervisor_email')->nullable();
            $t->foreignId('module_id')->nullable()->constrained('candidacy_modules')->nullOnDelete();
            $t->foreignId('session_id')->nullable()->constrained('candidacy_sessions')->nullOnDelete();
            $t->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $t->json('competency_ids')->nullable();
            $t->json('action_ids')->nullable();
            $t->json('files')->nullable();
            $t->string('status')->default('draft');
            $t->unsignedInteger('revision')->default(1);
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('locked_at')->nullable();
            $t->timestamps();
        });

        Schema::create('candidate_evidence_revisions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('evidence_id')->constrained('candidate_evidence')->cascadeOnDelete();
            $t->unsignedInteger('number');
            $t->json('snapshot');
            $t->text('note')->nullable();
            $t->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('submitted_at')->nullable();
            $t->timestamps();
        });

        Schema::create('candidate_reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('candidate_id')->constrained()->cascadeOnDelete();
            $t->foreignId('evidence_id')->nullable()->constrained('candidate_evidence')->cascadeOnDelete();
            $t->foreignId('idp_id')->nullable()->constrained('candidate_idps')->cascadeOnDelete();
            $t->foreignId('submission_id')->nullable()->constrained('form_submissions')->cascadeOnDelete();
            $t->unsignedInteger('revision')->nullable();
            $t->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('role');
            $t->string('decision');
            $t->text('observed')->nullable();
            $t->text('reasons')->nullable();
            $t->date('decided_on');
            $t->timestamps();
        });

        Schema::create('candidate_meetings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('candidate_id')->constrained()->cascadeOnDelete();
            $t->foreignId('mentor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('scheduled_at')->nullable();
            $t->string('status')->default('planned');    // planned, held, cancelled
            $t->text('agenda')->nullable();
            $t->text('discussion')->nullable();
            $t->text('agreed_actions')->nullable();
            $t->text('candidate_reflection')->nullable();
            $t->text('mentor_notes')->nullable();
            $t->timestamps();
        });

        Schema::create('candidate_journal_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('candidate_id')->constrained()->cascadeOnDelete();
            $t->date('entry_on');
            $t->string('kind')->default('reflection');   // reflection, challenge
            $t->string('title');
            $t->text('experience')->nullable();
            $t->text('learning')->nullable();
            $t->text('next_steps')->nullable();
            $t->foreignId('action_id')->nullable()->constrained('candidate_actions')->nullOnDelete();
            $t->boolean('shared')->default(true);
            $t->timestamps();
        });

        Schema::create('candidate_session_attendance', function (Blueprint $t) {
            $t->id();
            $t->foreignId('session_id')->constrained('candidacy_sessions')->cascadeOnDelete();
            $t->foreignId('candidate_id')->constrained()->cascadeOnDelete();
            $t->string('status')->default('assigned');   // assigned, attended, absent, excused
            $t->text('output')->nullable();
            $t->foreignId('action_id')->nullable()->constrained('candidate_actions')->nullOnDelete();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->text('review_note')->nullable();
            $t->timestamps();
            $t->unique(['session_id', 'candidate_id']);
        });

        Schema::create('candidate_council_records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('candidate_id')->constrained()->cascadeOnDelete();
            $t->string('kind');                          // readiness, submission, assessment, feedback, query, outcome, correspondence
            $t->string('decision')->nullable();
            $t->date('occurred_on');
            $t->string('source')->nullable();
            $t->string('reference')->nullable();
            $t->text('notes')->nullable();
            $t->json('files')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });

        // ── The form builder ──────────────────────────────
        Schema::table('form_submissions', function (Blueprint $t) {
            $t->foreignId('candidate_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('candidacy_form_id')->nullable()->constrained('candidacy_forms')->nullOnDelete();
            $t->string('status')->nullable();            // submitted, returned, accepted (for programme forms)
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->text('review_note')->nullable();
            $t->json('files')->nullable();               // files uploaded with the answers, by id
            $t->json('staff_data')->nullable();          // answers to staff-only fields, filled in the admin panel
        });

        Schema::create('form_drafts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('form_definition_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->json('data');
            $t->json('files')->nullable();
            $t->unsignedInteger('step')->default(0);
            $t->timestamps();
            $t->unique(['form_definition_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_drafts');
        Schema::table('form_submissions', function (Blueprint $t) {
            foreach (['candidate_id', 'candidacy_form_id', 'reviewed_by'] as $c) {
                $t->dropConstrainedForeignId($c);
            }
            $t->dropColumn(['status', 'reviewed_at', 'review_note', 'files', 'staff_data']);
        });
        foreach (['candidate_council_records', 'candidate_session_attendance', 'candidate_journal_entries', 'candidate_meetings', 'candidate_reviews',
            'candidate_evidence_revisions', 'candidate_evidence', 'candidate_actions', 'candidate_idps', 'candidate_events', 'candidates',
            'candidacy_sessions', 'candidacy_forms', 'candidacy_modules', 'candidacy_tracks', 'candidacy_competencies', 'candidacy_decisions',
            'candidacy_routes', 'candidacy_stages', 'candidacy_cohorts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
