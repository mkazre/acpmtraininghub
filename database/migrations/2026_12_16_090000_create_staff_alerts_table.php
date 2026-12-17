<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('staff_alerts')) {
            return; // an interrupted update may run this again
        }
        Schema::create('staff_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('event', 60)->index();
            $table->string('subject');
            $table->json('lines')->nullable();
            $table->string('url', 500)->nullable();
            $table->string('reply_to')->nullable();
            $table->string('mode', 10)->default('now'); // now|daily
            $table->json('recipients')->nullable();
            $table->json('unsent')->nullable(); // addresses still to send to
            $table->string('status', 10)->default('queued'); // queued|sending|sent|failed
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('error', 500)->nullable();
            $table->string('dedupe', 64)->nullable()->index();
            $table->unsignedInteger('times')->default(1);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'mode']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_alerts');
    }
};
