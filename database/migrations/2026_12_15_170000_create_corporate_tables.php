<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Corporate accounts, tokens, course access grants, leads and campaigns. Safe to run again after a partial failure. */
return new class extends Migration
{
    public function up(): void
    {
        $create = fn (string $table, Closure $columns) => Schema::hasTable($table) ?: Schema::create($table, $columns);

        $create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('search_name')->index(); // lower case, without "(Pty) Ltd" and punctuation
            $table->string('status', 20)->default('active')->index(); // active|pending|suspended
            $table->boolean('is_listed')->default(true); // may be suggested at sign-up (name only)
            $table->foreignId('contact_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('contact_name')->nullable();
            $table->string('contact_email')->nullable()->index();
            $table->string('phone', 60)->nullable();
            $table->string('registration_no', 60)->nullable();
            $table->string('vat_number', 60)->nullable();
            $table->text('address')->nullable();
            $table->text('notes')->nullable();
            $table->string('source', 20)->default('signup'); // signup|admin|glueup|order
            $table->unsignedBigInteger('glueup_id')->nullable()->unique();
            $table->unsignedBigInteger('glueup_membership_id')->nullable();
            $table->string('membership_type')->nullable();
            $table->string('membership_status', 20)->nullable(); // active|lapsed
            $table->dateTime('member_since')->nullable();
            $table->dateTime('synced_at')->nullable();
            $table->timestamps();
        });

        $create('company_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('status', 20)->default('listed')->index(); // listed|requested|invited|active|declined|removed
            $table->boolean('can_manage')->default(false);
            $table->string('source', 20)->default('signup'); // signup|invite|admin|glueup
            $table->dateTime('notified_at')->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->string('decided_by')->nullable();
            $table->dateTime('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'email']);
            $table->index('email');
        });

        $rules = function (Blueprint $table) {
            $table->string('scope', 20)->default('all'); // all|category|courses
            $table->json('course_ids')->nullable();
            $table->json('category_ids')->nullable();
            $table->boolean('include_closed')->default(true); // "by invitation" programmes too
        };

        $create('token_batches', function (Blueprint $table) use ($rules) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('quantity');
            $rules($table);
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('voided_at')->nullable();
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $create('access_grants', function (Blueprint $table) use ($rules) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('token_batch_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity')->nullable(); // empty = no limit
            $rules($table);
            $table->dateTime('use_by')->nullable(); // last day to choose programmes
            $table->dateTime('access_until')->nullable(); // last day the chosen programmes stay open
            $table->dateTime('revoked_at')->nullable();
            $table->string('note')->nullable();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $create('access_grant_uses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('access_grant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('enrolment_id')->constrained()->cascadeOnDelete(); // unenrolling gives the choice back
            $table->timestamps();
            $table->unique(['access_grant_id', 'enrolment_id']);
        });

        if (! Schema::hasColumn('products', 'token_rules')) {
            Schema::table('products', fn (Blueprint $table) => $table->json('token_rules')->nullable());
        }

        $create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('phone', 60)->nullable();
            $table->string('company')->nullable();
            $table->string('consent', 10)->default('unknown')->index(); // yes|unknown|no
            $table->dateTime('consent_at')->nullable();
            $table->string('consent_source')->nullable();
            $table->dateTime('consent_requested_at')->nullable();
            $table->boolean('ask_queued')->default(false)->index(); // waiting for the "may we email you" message
            $table->string('source')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        $create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('subject');
            $table->string('heading');
            $table->text('body');
            $table->json('course_ids')->nullable();
            $table->json('audiences');
            $table->unsignedInteger('per_hour')->default(200);
            $table->string('status', 20)->default('draft'); // draft|sending
            $table->dateTime('sent_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $create('campaign_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('first_name')->nullable();
            $table->string('status', 20)->default('queued'); // queued|sent|skipped|failed
            $table->dateTime('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['campaign_id', 'email']);
        });
    }

    public function down(): void
    {
        foreach (['campaign_recipients', 'campaigns', 'leads', 'access_grant_uses', 'access_grants', 'token_batches', 'company_members', 'companies'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('token_rules'));
    }
};
