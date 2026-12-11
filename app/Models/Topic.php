<?php

namespace App\Models;

use App\Models\Concerns\IsCourseStep;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Topic extends Model
{
    use IsCourseStep;

    protected $guarded = ['id'];

    protected $casts = ['materials' => 'array', 'video_completion_required' => 'boolean'];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    public function getCourse(): Course
    {
        return $this->lesson->course;
    }
}
