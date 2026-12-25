<?php

namespace App\Models;

use App\Models\Concerns\CoversCourses;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Permission for one person to start programmes of their choice, from ACPM or from their company's tokens. */
class AccessGrant extends Model
{
    use CoversCourses;

    protected $guarded = ['id'];

    protected $attributes = ['scope' => 'all', 'include_closed' => true];

    protected $casts = ['quantity' => 'integer', 'use_by' => 'datetime', 'access_until' => 'datetime', 'revoked_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(TokenBatch::class, 'token_batch_id');
    }

    public function uses(): HasMany
    {
        return $this->hasMany(AccessGrantUse::class);
    }

    public function scopeUsable(Builder $query): void
    {
        $query->whereNull('revoked_at')
            ->where(fn ($q) => $q->whereNull('use_by')->orWhere('use_by', '>', now()))
            ->where(fn ($q) => $q->whereNull('access_until')->orWhere('access_until', '>', now()))
            ->where(fn ($q) => $q->whereNull('company_id')->orWhereHas('company', fn ($q) => $q->where('status', 'active')));
    }

    /** Programmes still to choose; null means no limit. */
    public function remaining(): ?int
    {
        return $this->quantity === null ? null : max(0, $this->quantity - ($this->uses_count ?? $this->uses()->count()));
    }

    public function getSummaryAttribute(): string
    {
        if ($this->scope === 'courses' && $this->quantity === 1 && count($this->course_ids ?? []) === 1) {
            return $this->coverage_label;
        }
        if ($this->quantity === null) {
            return $this->scope === 'all' ? 'All programmes' : ($this->scope === 'category' ? 'All programmes in '.$this->coverage_label : 'All of '.$this->coverage_label);
        }
        $n = $this->quantity.' '.($this->quantity === 1 ? 'programme' : 'programmes');

        return match ($this->scope) {
            'category' => 'Any '.$n.' in '.$this->coverage_label, 'courses' => 'Any '.$n.' from '.$this->coverage_label, default => 'Any '.$n
        };
    }
}
