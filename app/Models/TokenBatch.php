<?php

namespace App\Models;

use App\Models\Concerns\CoversCourses;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Tokens bought by or given to a company. One token opens one programme for one person. */
class TokenBatch extends Model
{
    use CoversCourses;

    protected $guarded = ['id'];

    protected $attributes = ['scope' => 'all', 'include_closed' => true];

    protected $casts = ['quantity' => 'integer', 'expires_at' => 'datetime', 'voided_at' => 'datetime'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function grants(): HasMany
    {
        return $this->hasMany(AccessGrant::class);
    }

    /** Tokens handed to people. When a token is taken back, only what was already used stays spent. */
    public function assigned(): int
    {
        return (int) $this->grants()->withCount('uses')->get()->sum(fn (AccessGrant $g) => $g->revoked_at ? $g->uses_count : (int) $g->quantity);
    }

    public function available(): int
    {
        return $this->voided_at || $this->expires_at?->isPast() ? 0 : max(0, $this->quantity - $this->assigned());
    }
}
