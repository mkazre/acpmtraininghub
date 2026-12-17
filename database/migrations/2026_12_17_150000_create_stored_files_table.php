<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The list of files kept at Bunny, so pages do not have to ask Bunny whether a file exists. Safe to run again. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('stored_files')) {
            return;
        }
        Schema::create('stored_files', function (Blueprint $t) {
            $t->id();
            $t->string('disk', 20);
            $t->string('path', 700);
            $t->char('path_hash', 40);
            $t->unsignedBigInteger('size')->default(0);
            $t->string('mime', 120)->nullable();
            $t->char('checksum', 64)->nullable(); // sha256
            $t->boolean('delete_pending')->default(false)->index(); // deleted here, still to be removed at Bunny
            $t->timestamps();
            $t->unique(['disk', 'path_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stored_files');
    }
};
