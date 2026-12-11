<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('templates', function (Blueprint $table) {
            $table->id();
            $table->string('type'); // header|footer|course_single|course_archive|lesson|post|404|page
            $table->string('name');
            $table->longText('builder_json')->nullable();
            $table->longText('html')->nullable();
            $table->longText('css')->nullable();
            $table->json('conditions')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug');
            $table->foreignId('parent_id')->nullable()->constrained('pages')->nullOnDelete();
            $table->string('status')->default('draft'); // draft|scheduled|published
            $table->timestamp('published_at')->nullable();
            $table->foreignId('template_id')->nullable()->constrained('templates')->nullOnDelete();
            $table->string('layout')->default('builder'); // builder|rich
            $table->longText('body')->nullable();
            $table->longText('builder_json')->nullable();
            $table->longText('html')->nullable();
            $table->longText('css')->nullable();
            $table->longText('custom_css')->nullable();
            $table->json('visibility')->nullable(); // {audience: all|guests|auth, roles: []}
            $table->string('seo_title')->nullable();
            $table->text('seo_description')->nullable();
            $table->string('og_image')->nullable();
            $table->boolean('noindex')->default(false);
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->integer('sort')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['slug', 'parent_id']);
        });

        Schema::create('page_revisions', function (Blueprint $table) {
            $table->id();
            $table->morphs('revisionable');
            $table->string('title')->nullable();
            $table->longText('builder_json')->nullable();
            $table->longText('html')->nullable();
            $table->longText('css')->nullable();
            $table->longText('body')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('reusable_blocks', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('category')->default('Saved sections');
            $table->boolean('is_global')->default(false); // global = edit once update everywhere
            $table->longText('builder_json')->nullable();
            $table->longText('html')->nullable();
            $table->longText('css')->nullable();
            $table->timestamps();
        });

        Schema::create('menus', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('location')->unique(); // header|footer_programmes|footer_hub
            $table->timestamps();
        });

        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('menu_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('menu_items')->cascadeOnDelete();
            $table->string('label');
            $table->string('type')->default('url'); // page|course|category|url|route
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('url')->nullable();
            $table->boolean('new_tab')->default(false);
            $table->string('visibility')->default('all'); // all|guests|auth
            $table->integer('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('excerpt')->nullable();
            $table->longText('body')->nullable();
            $table->string('featured_image')->nullable();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status')->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->string('seo_title')->nullable();
            $table->text('seo_description')->nullable();
            $table->string('og_image')->nullable();
            $table->unsignedBigInteger('wp_post_id')->nullable()->unique();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('terms', function (Blueprint $table) {
            $table->id();
            $table->string('taxonomy'); // post_category|post_tag
            $table->string('name');
            $table->string('slug');
            $table->text('description')->nullable();
            $table->timestamps();
            $table->unique(['taxonomy', 'slug']);
        });

        Schema::create('termables', function (Blueprint $table) {
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->morphs('termable');
            $table->primary(['term_id', 'termable_id', 'termable_type']);
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        Schema::create('redirects', function (Blueprint $table) {
            $table->id();
            $table->string('from_path')->unique();
            $table->string('to_path');
            $table->unsignedSmallInteger('code')->default(301);
            $table->unsignedInteger('hits')->default(0);
            $table->timestamp('last_hit_at')->nullable();
            $table->timestamps();
        });

        Schema::create('form_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->json('fields');
            $table->json('notify_emails')->nullable();
            $table->string('success_message')->nullable();
            $table->string('submit_label')->default('Send message');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('form_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_definition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->json('data');
            $table->string('ip')->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('media_folders', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('parent_id')->nullable()->constrained('media_folders')->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_folder_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('alt')->nullable();
            $table->string('caption')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['assets', 'media_folders', 'form_submissions', 'form_definitions', 'redirects', 'settings', 'termables', 'terms', 'posts', 'menu_items', 'menus', 'reusable_blocks', 'page_revisions', 'pages', 'templates'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
