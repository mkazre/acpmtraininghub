<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Readiness decisions and everything to and from the Council, each with its own date and source. */
class CandidateCouncilRecord extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['occurred_on' => 'date', 'files' => 'array'];

    public const KINDS = [
        'readiness' => 'ACPM readiness decision', 'submission' => 'Submitted to the Council', 'receipt' => 'Council receipt',
        'assessment' => 'Assessment date', 'feedback' => 'Council feedback', 'query' => 'Council query or request for evidence',
        'outcome' => 'Official Council outcome', 'correspondence' => 'Other correspondence',
    ];

    public const READINESS = ['ready' => 'Ready internally', 'further_evidence' => 'Further evidence required', 'awaiting_council' => 'Awaiting Council clarification'];

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
