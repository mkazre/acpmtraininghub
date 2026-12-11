<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Question extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['points' => 'float'];

    public const TYPES = [
        'single' => 'Single choice',
        'multiple' => 'Multiple choice',
        'true_false' => 'True / false',
        'free_text' => 'Free text (auto-marked)',
        'fill_blank' => 'Fill in the blank',
        'sorting' => 'Sorting',
        'matching' => 'Matching',
        'essay' => 'Essay (manually graded)',
    ];

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    public function bank(): BelongsTo
    {
        return $this->belongsTo(QuestionBank::class, 'question_bank_id');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(Answer::class)->orderBy('sort');
    }
}
