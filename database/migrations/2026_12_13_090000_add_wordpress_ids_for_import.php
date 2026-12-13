<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WordPress / LearnDash IDs so the importer can be re-run safely (it updates instead of duplicating)
 * and so quiz answers exported later from LearnDash's ProQuiz tables can be matched to questions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->unsignedBigInteger('wp_post_id')->nullable()->index();
            $table->unsignedBigInteger('wp_pro_id')->nullable()->index();
        });
        Schema::table('certificate_templates', function (Blueprint $table) {
            $table->unsignedBigInteger('wp_post_id')->nullable()->index();
        });
        Schema::table('groups', function (Blueprint $table) {
            $table->unsignedBigInteger('wp_post_id')->nullable()->index();
        });
        Schema::table('quizzes', function (Blueprint $table) {
            $table->unsignedBigInteger('wp_pro_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('questions', fn (Blueprint $t) => $t->dropColumn(['wp_post_id', 'wp_pro_id']));
        Schema::table('certificate_templates', fn (Blueprint $t) => $t->dropColumn('wp_post_id'));
        Schema::table('groups', fn (Blueprint $t) => $t->dropColumn('wp_post_id'));
        Schema::table('quizzes', fn (Blueprint $t) => $t->dropColumn('wp_pro_id'));
    }
};
