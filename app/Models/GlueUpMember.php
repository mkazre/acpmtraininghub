<?php

namespace App\Models;

use App\Models\Concerns\ContactPerson;
use App\Services\Memberships;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * ACPM's register of members: from the Glue Up exports, the Glue Up connection, or a lead that became a member.
 * "is_active" means the person gets member benefits; that includes the grace period after the expiry date.
 */
class GlueUpMember extends Model
{
    use ContactPerson;

    public const STATUSES = ['active' => 'Active', 'due' => 'Due for renewal', 'lapsed' => 'Lapsed'];

    protected $table = 'glueup_members';

    protected $guarded = ['id'];

    protected $hidden = ['id_number'];

    protected $attributes = ['status' => 'active', 'consent' => 'unknown', 'source' => 'Glue Up', 'ended' => false];

    protected $casts = [
        'member_since' => 'datetime', 'synced_at' => 'datetime', 'is_active' => 'boolean', 'expires_at' => 'date', 'left_at' => 'date', 'ended' => 'boolean', 'id_number' => 'encrypted',
    ];

    protected static function booted(): void
    {
        static::saving(function (GlueUpMember $m) {
            $m->status = $m->currentStatus();
            $m->is_active = $m->status !== 'lapsed';
        });
    }

    public function currentStatus(): string
    {
        if ($this->ended) {
            return 'lapsed';
        }
        $status = Memberships::statusFor($this->expires_at, $this->left_at);

        // Past its date here, but Glue Up lists active members only and listed this person in the last few days
        return $status === 'lapsed' && ! $this->left_at && $this->synced_at?->gt(now()->subDays(3)) ? 'active' : $status;
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** "Full Member, member number M123, valid until 31 December 2026" */
    public function getSummaryAttribute(): string
    {
        return implode(', ', array_filter([$this->membership_type ?: $this->membership_class ?: 'ACPM member', $this->member_no ? 'number '.$this->member_no : null, $this->expires_at ? 'valid until '.$this->expires_at->format('j F Y') : null]));
    }

    /** The date offered when a membership starts or is renewed: ACPM's year ends on 31 December. */
    public static function nextExpiry(): Carbon
    {
        return now()->addMonths(2)->endOfYear()->startOfDay();
    }
}
