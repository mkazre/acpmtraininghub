<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A person linked to a corporate account. */
class CompanyMember extends Model
{
    public const STATUSES = [
        'listed' => 'No account yet', 'requested' => 'Waiting for approval', 'invited' => 'Invited',
        'active' => 'Active', 'declined' => 'Declined', 'removed' => 'Removed',
    ];

    protected $guarded = ['id'];

    protected $casts = ['can_manage' => 'boolean', 'notified_at' => 'datetime', 'decided_at' => 'datetime', 'synced_at' => 'datetime'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The typed or Glue Up name until the person has joined: an account's own name is theirs to share. */
    public function getDisplayNameAttribute(): string
    {
        return ($this->status === 'invited' ? null : $this->user?->name) ?: trim($this->first_name.' '.$this->last_name) ?: $this->email;
    }
}
