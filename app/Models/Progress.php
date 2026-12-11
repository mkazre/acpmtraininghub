<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Progress extends Model
{
    protected $table = 'progress';

    protected $guarded = ['id'];

    protected $casts = ['started_at' => 'datetime', 'completed_at' => 'datetime', 'video_completed' => 'boolean'];

    public function enrolment(): BelongsTo
    {
        return $this->belongsTo(Enrolment::class);
    }

    public function progressable(): MorphTo
    {
        return $this->morphTo();
    }
}
