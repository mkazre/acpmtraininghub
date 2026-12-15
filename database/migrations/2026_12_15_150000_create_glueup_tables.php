<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('glueup_members')) {
            Schema::create('glueup_members', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('member_id')->unique();
                $table->unsignedBigInteger('membership_id')->nullable()->index();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('email')->nullable()->index();
                $table->string('first_name')->nullable();
                $table->string('last_name')->nullable();
                $table->string('company')->nullable();
                $table->string('phone')->nullable();
                $table->string('membership_type')->nullable();
                $table->dateTime('member_since')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->dateTime('synced_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('glueup_events')) {
            Schema::create('glueup_events', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('event_id')->unique();
                $table->string('title');
                $table->string('subtitle')->nullable();
                $table->text('summary')->nullable();
                $table->string('venue')->nullable();
                $table->string('city')->nullable();
                $table->dateTime('starts_at')->nullable()->index();
                $table->dateTime('ends_at')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->dateTime('synced_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('glueup_events');
        Schema::dropIfExists('glueup_members');
    }
};
