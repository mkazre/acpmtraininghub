<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A reflective journal entry, or a challenge with its corrective action plan. */
class CandidateJournalEntry extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['entry_on' => 'date', 'shared' => 'boolean'];

    public const KINDS = ['reflection' => 'Reflection', 'challenge' => 'Challenge and corrective action'];

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    public function action(): BelongsTo
    {
        return $this->belongsTo(CandidateAction::class);
    }
}
