<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Part marks for questions with several answers, and videos that Bunny fetches from another website. Safe to run again. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('quizzes', 'partial_credit')) {
            Schema::table('quizzes', fn (Blueprint $t) => $t->boolean('partial_credit')->default(false)->after('pass_percent'));
        }
        if (! Schema::hasTable('video_fetches')) {
            Schema::create('video_fetches', function (Blueprint $t) {
                $t->id();
                $t->foreignId('lesson_id')->constrained()->cascadeOnDelete();
                $t->string('source_url', 700);
                $t->string('title');
                $t->string('status', 20)->default('waiting')->index(); // waiting, sent, done, failed
                $t->string('guid', 64)->nullable();
                $t->string('message', 500)->nullable();
                $t->boolean('publish_when_ready')->default(false);
                $t->unsignedSmallInteger('tries')->default(0);
                $t->timestamp('sent_at')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('video_fetches');
        if (Schema::hasColumn('quizzes', 'partial_credit')) {
            Schema::table('quizzes', fn (Blueprint $t) => $t->dropColumn('partial_credit'));
        }
    }
};
