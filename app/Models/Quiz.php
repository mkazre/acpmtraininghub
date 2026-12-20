<?php

namespace App\Models;

use App\Models\Concerns\IsCourseStep;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Quiz extends Model
{
    use IsCourseStep;

    protected $guarded = ['id'];

    protected $casts = [
        'randomise_questions' => 'boolean',
        'randomise_answers' => 'boolean',
        'show_feedback' => 'boolean',
        'show_correct_answers' => 'boolean',
        'required_for_completion' => 'boolean',
        'partial_credit' => 'boolean',
    ];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(CourseSection::class, 'section_id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class)->orderBy('sort');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }

    public function getCourse(): Course
    {
        return $this->course;
    }
}
