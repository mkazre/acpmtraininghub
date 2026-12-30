<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A mentoring session: agenda before, discussion and agreed actions during, reflection after (ASCEND "make every session count"). */
class CandidateMeeting extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['scheduled_at' => 'datetime'];

    public const STATUSES = ['planned' => 'Planned', 'held' => 'Held', 'cancelled' => 'Cancelled'];

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_id');
    }
}
