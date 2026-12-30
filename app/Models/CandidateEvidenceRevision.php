<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The exact version of an evidence item as it was submitted for review. Kept unchanged. */
class CandidateEvidenceRevision extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['snapshot' => 'array', 'submitted_at' => 'datetime'];

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(CandidateEvidence::class, 'evidence_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }
}
