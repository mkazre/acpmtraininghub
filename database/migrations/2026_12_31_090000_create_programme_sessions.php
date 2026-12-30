<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Programmes made of scheduled sessions, such as the Candidate Mentorship Hour: two topics per session, presenters,
 * registrations, recordings for members, presenter certificates, and the link to the Structured Candidacy tracks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $t) {
            $t->json('session_settings')->nullable(); // registration, recordings, presenters, candidacy link, reserve topics
        });

        Schema::table('live_sessions', function (Blueprint $t) {
            $t->string('status')->default('scheduled');               // scheduled, cancelled
            $t->string('topic_one')->nullable();                      // first hour
            $t->string('topic_two')->nullable();                      // second hour
            $t->string('practice_area')->nullable();
            $t->string('session_type')->nullable();                   // e.g. Mentorship, Masterclass
            $t->foreignId('candidacy_track_id')->nullable()->constrained('candidacy_tracks')->nullOnDelete();
            $t->string('application')->nullable();                    // the candidate's practical output
            $t->string('lead_profile')->nullable();                   // the kind of presenter wanted for each hour
            $t->string('co_profile')->nullable();
            $t->text('cpd_mapping')->nullable();
            $t->foreignId('lesson_id')->nullable()->constrained('lessons')->nullOnDelete(); // recording and slides
            $t->boolean('accepts_presenters')->default(true);
        });

        Schema::create('session_presenters', function (Blueprint $t) {
            $t->id();
            $t->foreignId('live_session_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('form_submission_id')->nullable()->constrained()->nullOnDelete();
            $t->string('slot')->default('both');                      // both, first, second
            $t->string('name');
            $t->string('designation')->nullable();
            $t->string('organisation')->nullable();
            $t->string('email')->nullable();
            $t->text('bio')->nullable();
            $t->string('photo_path')->nullable();
            $t->string('topic')->nullable();                          // when it differs from the session's topic
            $t->boolean('show_publicly')->default(true);              // name, photo and biography on the website
            $t->string('status')->default('confirmed');               // confirmed, delivered, cancelled
            $t->timestamp('delivered_at')->nullable();
            $t->foreignId('certificate_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('session_registrations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('live_session_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['live_session_id', 'user_id']);
        });

        Schema::table('users', function (Blueprint $t) {
            $t->boolean('is_committee')->default(false); // ACPM committee member, set in the admin
        });

        Schema::table('candidacy_sessions', function (Blueprint $t) {
            $t->foreignId('live_session_id')->nullable()->unique()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('candidacy_sessions', fn (Blueprint $t) => $t->dropConstrainedForeignId('live_session_id'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('is_committee'));
        Schema::dropIfExists('session_registrations');
        Schema::dropIfExists('session_presenters');
        Schema::table('live_sessions', function (Blueprint $t) {
            $t->dropConstrainedForeignId('candidacy_track_id');
            $t->dropConstrainedForeignId('lesson_id');
            $t->dropColumn(['status', 'topic_one', 'topic_two', 'practice_area', 'session_type', 'application', 'lead_profile', 'co_profile', 'cpd_mapping', 'accepts_presenters']);
        });
        Schema::table('courses', fn (Blueprint $t) => $t->dropColumn('session_settings'));
    }
};
