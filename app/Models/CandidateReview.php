<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A dated decision by a supervisor, mentor or coordinator on evidence, a plan or a programme form. */
class CandidateReview extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['decided_on' => 'date'];

    public const DECISIONS = [
        'verified' => 'Verified', 'mentor_reviewed' => 'Reviewed and signed off', 'accepted' => 'Accepted', 'returned' => 'Returned with reasons',
        'agreed' => 'Plan agreed', 'archived' => 'Archived',
    ];

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(CandidateEvidence::class, 'evidence_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
