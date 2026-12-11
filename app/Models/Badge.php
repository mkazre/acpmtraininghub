<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Badge extends Model
{
    protected $guarded = ['id'];

    public const RULES = [
        'first_lesson' => 'Completed first lesson',
        'courses_completed' => 'Programmes completed (threshold)',
        'cpd_credits' => 'CPD credits earned this cycle (threshold)',
        'streak_days' => 'Learning streak in days (threshold)',
        'quiz_perfect' => 'Perfect quiz scores (threshold)',
        'reviews' => 'Reviews written (threshold)',
    ];

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('awarded_at');
    }
}
