<?php

namespace App\Models;

use App\Models\Concerns\IsCourseStep;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lesson extends Model
{
    use IsCourseStep;

    protected $guarded = ['id'];

    protected $casts = [
        'materials' => 'array',
        'video_completion_required' => 'boolean',
        'assignment_enabled' => 'boolean',
        'assignment_auto_approve' => 'boolean',
        'is_preview' => 'boolean',
    ];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(CourseSection::class, 'section_id');
    }

    public function topics(): HasMany
    {
        return $this->hasMany(Topic::class)->orderBy('sort');
    }

    public function quizzes(): HasMany
    {
        return $this->hasMany(Quiz::class)->orderBy('sort');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    public function getCourse(): Course
    {
        return $this->course;
    }
}
