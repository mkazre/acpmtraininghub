<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('color')->nullable();
            $table->string('image')->nullable();
            $table->integer('sort')->default(0);
            $table->string('seo_title')->nullable();
            $table->text('seo_description')->nullable();
            $table->unsignedBigInteger('wp_term_id')->nullable();
            $table->timestamps();
        });

        Schema::create('facilitators', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('title')->nullable();
            $table->text('bio')->nullable();
            $table->string('photo')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('certificate_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('orientation')->default('landscape');
            $table->string('background')->nullable();
            $table->json('fields')->nullable(); // [{key,x,y,font_size,font_weight,color,align,width}]
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('summary')->nullable();
            $table->longText('description')->nullable();
            $table->string('featured_image')->nullable();
            $table->foreignId('category_id')->nullable()->constrained('course_categories')->nullOnDelete();
            $table->string('format')->default('online'); // webinar|masterclass|summit|online|bundle
            $table->decimal('cpd_credits', 6, 2)->default(0);
            $table->string('duration_label')->nullable();
            $table->string('access_mode')->default('free'); // open|free|buy|recurring|closed
            $table->unsignedInteger('price_cents')->default(0);
            $table->unsignedInteger('member_price_cents')->nullable();
            $table->unsignedInteger('sale_price_cents')->nullable();
            $table->string('recurring_interval')->nullable(); // month|year
            $table->unsignedInteger('access_days')->nullable();
            $table->boolean('linear_progression')->default(true);
            $table->foreignId('certificate_template_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('certificate_enabled')->default(true);
            $table->foreignId('facilitator_id')->nullable()->constrained()->nullOnDelete();
            $table->json('learning_outcomes')->nullable();
            $table->json('includes')->nullable();
            $table->string('status')->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->boolean('is_featured')->default(false);
            $table->string('seo_title')->nullable();
            $table->text('seo_description')->nullable();
            $table->string('og_image')->nullable();
            $table->unsignedBigInteger('wp_course_id')->nullable()->unique();
            $table->integer('sort')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('course_prerequisites', function (Blueprint $table) {
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('prerequisite_id')->constrained('courses')->cascadeOnDelete();
            $table->primary(['course_id', 'prerequisite_id']);
        });

        Schema::create('bundle_course', function (Blueprint $table) {
            $table->foreignId('bundle_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->integer('sort')->default(0);
            $table->primary(['bundle_id', 'course_id']);
        });

        Schema::create('course_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->integer('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('lessons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('section_id')->nullable()->constrained('course_sections')->nullOnDelete();
            $table->string('title');
            $table->string('slug');
            $table->longText('body')->nullable();
            $table->longText('builder_json')->nullable();
            $table->string('video_url')->nullable();
            $table->unsignedInteger('video_duration_seconds')->nullable();
            $table->boolean('video_completion_required')->default(false);
            $table->unsignedInteger('timer_seconds')->nullable();
            $table->string('drip_type')->default('none'); // none|days|date
            $table->string('drip_value')->nullable();
            $table->boolean('assignment_enabled')->default(false);
            $table->boolean('assignment_auto_approve')->default(false);
            $table->unsignedInteger('assignment_points')->nullable();
            $table->json('materials')->nullable(); // [{name, path}]
            $table->string('duration_label')->nullable();
            $table->boolean('is_preview')->default(false);
            $table->unsignedBigInteger('wp_post_id')->nullable();
            $table->integer('sort')->default(0);
            $table->timestamps();
            $table->unique(['course_id', 'slug']);
        });

        Schema::create('topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lesson_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('slug');
            $table->longText('body')->nullable();
            $table->string('video_url')->nullable();
            $table->boolean('video_completion_required')->default(false);
            $table->unsignedInteger('timer_seconds')->nullable();
            $table->json('materials')->nullable();
            $table->string('duration_label')->nullable();
            $table->unsignedBigInteger('wp_post_id')->nullable();
            $table->integer('sort')->default(0);
            $table->timestamps();
            $table->unique(['lesson_id', 'slug']);
        });

        Schema::create('quizzes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('section_id')->nullable()->constrained('course_sections')->nullOnDelete();
            $table->foreignId('lesson_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('slug');
            $table->text('description')->nullable();
            $table->unsignedTinyInteger('pass_percent')->default(70);
            $table->unsignedInteger('time_limit_seconds')->nullable();
            $table->unsignedInteger('max_attempts')->nullable();
            $table->unsignedInteger('retake_cooldown_hours')->nullable();
            $table->boolean('randomise_questions')->default(false);
            $table->boolean('randomise_answers')->default(false);
            $table->unsignedInteger('question_limit')->nullable(); // draw N from bank
            $table->boolean('show_feedback')->default(true);
            $table->boolean('show_correct_answers')->default(true);
            $table->boolean('required_for_completion')->default(true);
            $table->unsignedBigInteger('wp_post_id')->nullable();
            $table->integer('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('question_banks', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('question_bank_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type'); // single|multiple|true_false|free_text|fill_blank|sorting|matching|essay
            $table->text('prompt');
            $table->decimal('points', 6, 2)->default(1);
            $table->text('explanation')->nullable();
            $table->text('correct_feedback')->nullable();
            $table->text('incorrect_feedback')->nullable();
            $table->integer('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->text('text');
            $table->boolean('is_correct')->default(false);
            $table->string('match_key')->nullable();
            $table->integer('sort_position')->nullable();
            $table->text('feedback')->nullable();
            $table->integer('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('groups', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('company')->nullable();
            $table->unsignedInteger('seats')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('group_leaders', function (Blueprint $table) {
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['group_id', 'user_id']);
        });

        Schema::create('group_user', function (Blueprint $table) {
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['group_id', 'user_id']);
        });

        Schema::create('course_group', function (Blueprint $table) {
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('seats')->nullable();
            $table->primary(['group_id', 'course_id']);
        });

        Schema::create('enrolments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('group_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable();
            $table->string('source')->default('free'); // purchase|free|admin|group|import|bundle
            $table->timestamp('enrolled_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('last_step_type')->nullable();
            $table->unsignedBigInteger('last_step_id')->nullable();
            $table->unsignedTinyInteger('progress_percent')->default(0);
            $table->timestamp('expiry_notified_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'course_id']);
        });

        Schema::create('progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrolment_id')->constrained()->cascadeOnDelete();
            $table->morphs('progressable');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('last_position_seconds')->default(0);
            $table->boolean('video_completed')->default(false);
            $table->timestamps();
            $table->unique(['enrolment_id', 'progressable_type', 'progressable_id'], 'progress_unique');
        });

        Schema::create('quiz_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->json('question_ids')->nullable(); // the drawn/ordered set
            $table->timestamp('started_at');
            $table->timestamp('submitted_at')->nullable();
            $table->decimal('score', 8, 2)->nullable();
            $table->decimal('max_score', 8, 2)->nullable();
            $table->decimal('percent', 5, 2)->nullable();
            $table->boolean('passed')->nullable();
            $table->string('status')->default('in_progress'); // in_progress|graded|pending_review
            $table->json('answers')->nullable();
            $table->json('results')->nullable();
            $table->timestamps();
        });

        Schema::create('assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lesson_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('file_path');
            $table->string('original_name')->nullable();
            $table->string('status')->default('pending'); // pending|approved|rejected
            $table->decimal('grade', 6, 2)->nullable();
            $table->text('feedback')->nullable();
            $table->foreignId('graded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('graded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('assignment_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('live_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->string('join_url')->nullable();
            $table->string('recording_url')->nullable();
            $table->decimal('cpd_credits', 6, 2)->default(0);
            $table->unsignedInteger('min_attendance_minutes')->nullable();
            $table->string('venue')->default('Online');
            $table->timestamps();
        });

        Schema::create('session_attendance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('minutes')->default(0);
            $table->boolean('attended')->default(true);
            $table->timestamp('marked_at')->nullable();
            $table->timestamps();
            $table->unique(['live_session_id', 'user_id']);
        });

        Schema::create('certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('certificate_template_id')->nullable()->constrained()->nullOnDelete();
            $table->string('number')->unique();
            $table->string('recipient_name');
            $table->string('course_title');
            $table->decimal('cpd_credits', 6, 2)->default(0);
            $table->timestamp('issued_at');
            $table->string('pdf_path')->nullable();
            $table->string('privyseal_id')->nullable();
            $table->string('privyseal_status')->nullable();
            $table->string('verify_url')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoked_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('cpd_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('live_session_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('credits', 6, 2);
            $table->unsignedSmallInteger('cycle_year');
            $table->string('source'); // course|live_session|manual|import
            $table->string('description')->nullable();
            $table->timestamp('awarded_at');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('notifications_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type');
            $table->string('channel')->default('mail');
            $table->string('subject')->nullable();
            $table->string('recipient')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['notifications_log', 'cpd_entries', 'certificates', 'session_attendance', 'live_sessions', 'assignment_comments', 'assignments', 'quiz_attempts', 'progress', 'enrolments', 'course_group', 'group_user', 'group_leaders', 'groups', 'answers', 'questions', 'question_banks', 'quizzes', 'topics', 'lessons', 'course_sections', 'bundle_course', 'course_prerequisites', 'courses', 'certificate_templates', 'facilitators', 'course_categories'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
