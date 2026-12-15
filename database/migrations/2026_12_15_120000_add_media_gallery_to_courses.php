<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Featured video and gallery shown at the top of the programme page. */
return new class extends Migration
{
    private const COLUMNS = ['featured_video_url' => 'string', 'featured_video_file' => 'string', 'gallery' => 'json'];

    public function up(): void
    {
        // One at a time, so it can be repeated if the server stops it halfway
        foreach (self::COLUMNS as $name => $type) {
            if (! Schema::hasColumn('courses', $name)) {
                Schema::table('courses', fn (Blueprint $t) => $t->{$type}($name)->nullable());
            }
        }
    }

    public function down(): void
    {
        Schema::table('courses', fn (Blueprint $t) => $t->dropColumn(array_keys(self::COLUMNS)));
    }
};
