<?php

namespace App\Models\Candidacy;

use Illuminate\Database\Eloquent\Model;

/** One step of the candidate pathway. The order here is the order of the pathway. */
class Stage extends Model
{
    use Sortable;

    public const LIVE_COLUMN = 'is_active';

    protected $table = 'candidacy_stages';

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean'];

    /** What marks the stage as done. Each can be chosen per stage in the admin panel. */
    public const COMPLETES_WHEN = [
        'intake_verified' => 'ACPM has verified the intake form',
        'released' => 'ACPM released the development plan (route decided)',
        'idp_agreed' => 'The development plan is agreed',
        'evidence_complete' => 'Every assigned competency area has submitted evidence',
        'coverage_verified' => 'Every assigned competency area is verified',
        'ready' => 'ACPM recorded the candidate as ready',
        'submitted' => 'The Council submission is recorded',
        'outcome' => 'The official Council outcome is recorded',
        'manual' => 'ACPM marks it done by hand',
    ];

    public function label(): string
    {
        return $this->short_title ?: $this->title;
    }
}
