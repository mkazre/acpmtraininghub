<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A contact without a membership or an account, kept for marketing. POPIA: nothing is sent without consent. */
class Lead extends Model
{
    public const CONSENT = ['yes' => 'Agreed', 'unknown' => 'Not asked yet', 'no' => 'Opted out'];

    protected $guarded = ['id'];

    protected $attributes = ['consent' => 'unknown'];

    protected $casts = ['consent_at' => 'datetime', 'consent_requested_at' => 'datetime'];

    protected static function booted(): void
    {
        static::saving(fn (Lead $l) => $l->email = strtolower(trim($l->email)));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getNameAttribute(): string
    {
        return trim($this->first_name.' '.$this->last_name) ?: $this->email;
    }
}
