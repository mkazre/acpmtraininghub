<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('active_session_id')->nullable();      // single-session enforcement
            $table->string('ical_token', 64)->nullable()->unique(); // personal calendar feed
            $table->unsignedSmallInteger('cpd_target')->nullable(); // personal CPD goal override
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamp('nudged_at')->nullable();
            $table->boolean('marketing_opt_in')->default(false);
            $table->boolean('show_on_leaderboard')->default(false);
            $table->json('preferences')->nullable();
        });

        Schema::table('lessons', function (Blueprint $table) {
            $table->longText('transcript')->nullable();
        });

        Schema::table('carts', function (Blueprint $table) {
            $table->timestamp('reminded_at')->nullable();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->string('gift_recipient_email')->nullable();
            $table->string('gift_recipient_name')->nullable();
            $table->text('gift_message')->nullable();
            $table->string('gift_code')->nullable()->unique();
            $table->timestamp('gift_redeemed_at')->nullable();
        });

        Schema::create('lesson_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->morphs('notable');
            $table->longText('body')->nullable();
            $table->unsignedInteger('video_timestamp')->nullable();
            $table->timestamps();
        });

        Schema::create('bookmarks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->morphs('bookmarkable');
            $table->timestamps();
            $table->unique(['user_id', 'bookmarkable_type', 'bookmarkable_id']);
        });

        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->morphs('commentable');
            $table->foreignId('parent_id')->nullable()->constrained('comments')->cascadeOnDelete();
            $table->text('body');
            $table->boolean('is_answer')->default(false);
            $table->boolean('is_approved')->default(true);
            $table->timestamps();
        });

        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->string('title')->nullable();
            $table->text('body')->nullable();
            $table->boolean('is_approved')->default(false);
            $table->timestamps();
            $table->unique(['user_id', 'course_id']);
        });

        Schema::create('wishlists', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['user_id', 'course_id']);
        });

        Schema::create('badges', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('description')->nullable();
            $table->string('icon')->default('award');
            $table->string('rule'); // first_lesson|first_course|courses_completed|cpd_credits|streak_days|quiz_perfect|reviews
            $table->unsignedInteger('threshold')->default(1);
            $table->timestamps();
        });

        Schema::create('badge_user', function (Blueprint $table) {
            $table->foreignId('badge_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('awarded_at');
            $table->primary(['badge_id', 'user_id']);
        });

        Schema::create('learning_activity', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('steps_completed')->default(0);
            $table->unsignedInteger('minutes')->default(0);
            $table->unique(['user_id', 'day']);
        });

        Schema::create('course_announcements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->text('body');
            $table->boolean('email_learners')->default(false);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });

        Schema::create('webhooks', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('url');
            $table->string('secret', 64);
            $table->json('events');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_sent_at')->nullable();
            $table->unsignedSmallInteger('last_status')->nullable();
            $table->timestamps();
        });

        Schema::create('api_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('token', 64)->unique(); // sha256 of plain token
            $table->json('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('content_access_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event'); // material_download|copy_attempt|devtools|session_kicked
            $table->string('subject')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['content_access_log', 'api_tokens', 'webhooks', 'course_announcements', 'learning_activity', 'badge_user', 'badges', 'wishlists', 'reviews', 'comments', 'bookmarks', 'lesson_notes'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
