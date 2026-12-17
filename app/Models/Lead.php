<?php

namespace App\Models;

use App\Models\Concerns\ContactPerson;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A contact who is not an ACPM member. Once they pay for a membership the lead is converted: the person moves to
 * the member register (GlueUpMember) and this row stays behind, out of sight, as the record of where they came from.
 * POPIA: no marketing is sent without consent.
 */
class Lead extends Model
{
    use ContactPerson;

    public const CONSENT = ['yes' => 'Agreed', 'unknown' => 'Not asked yet', 'no' => 'Opted out'];

    public const STAGES = ['new' => 'New', 'contacted' => 'Contacted', 'interested' => 'Interested', 'applied' => 'Applied, waiting for payment', 'not_interested' => 'Not interested'];

    protected $guarded = ['id'];

    protected $attributes = ['consent' => 'unknown', 'stage' => 'new'];

    protected $casts = ['converted_at' => 'datetime'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(GlueUpMember::class, 'member_id');
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('converted_at');
    }
}
