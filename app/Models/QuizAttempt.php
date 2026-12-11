<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuizAttempt extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'question_ids' => 'array',
        'answers' => 'array',
        'results' => 'array',
        'started_at' => 'datetime',
        'submitted_at' => 'datetime',
        'passed' => 'boolean',
        'percent' => 'float',
        'score' => 'float',
        'max_score' => 'float',
    ];

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function secondsRemaining(): ?int
    {
        if (! $this->quiz->time_limit_seconds) {
            return null;
        }

        return max(0, $this->quiz->time_limit_seconds - (int) $this->started_at->diffInSeconds(now()));
    }
}
