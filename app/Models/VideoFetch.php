<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A video that Bunny downloads from another website for a lesson. */
class VideoFetch extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['sent_at' => 'datetime', 'publish_when_ready' => 'boolean'];

    public const STATUS = ['waiting' => 'Waiting to be sent', 'sent' => 'Bunny is fetching it', 'done' => 'In the lesson', 'failed' => 'Failed'];

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }
}
