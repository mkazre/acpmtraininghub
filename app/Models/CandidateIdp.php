<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One version of a candidate's Individual Development Plan and gap assessment (Form 02). An agreed version is locked. */
class CandidateIdp extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['baseline' => 'array', 'submitted_at' => 'datetime', 'agreed_at' => 'datetime', 'review_on' => 'date'];

    public const STATUSES = ['draft' => 'Draft', 'submitted' => 'Awaiting agreement', 'returned' => 'Returned for changes', 'agreed' => 'Agreed', 'superseded' => 'Replaced by a newer version'];

    /** Self and mentor ratings for the baseline. */
    public const RATINGS = ['0' => 'Not yet exposed', '1' => 'Aware', '2' => 'Developing', '3' => 'Competent with support', '4' => 'Competent'];

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    public function actions(): HasMany
    {
        return $this->hasMany(CandidateAction::class, 'idp_id');
    }

    public function agreedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agreed_by');
    }

    public function isLocked(): bool
    {
        return in_array($this->status, ['submitted', 'agreed', 'superseded'], true);
    }

    /** Competency ids the plan marks as applicable (assigned). */
    public function assignedCompetencyIds(): array
    {
        return collect((array) $this->baseline)->filter(fn ($row) => ! empty($row['applicable']))->keys()->map(fn ($k) => (int) $k)->values()->all();
    }
}
