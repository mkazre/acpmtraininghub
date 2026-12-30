<?php

namespace App\Models\Candidacy;

use App\Models\Candidate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An intake group of candidates, with the Council rules version that applies to it. */
class Cohort extends Model
{
    use Sortable;

    public const LIVE_COLUMN = 'status';

    protected $table = 'candidacy_cohorts';

    protected $guarded = ['id'];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date', 'intake_open' => 'boolean'];

    public function candidates(): HasMany
    {
        return $this->hasMany(Candidate::class, 'cohort_id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(Session::class, 'cohort_id');
    }
}
