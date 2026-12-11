<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Enrolment extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'enrolled_at' => 'datetime',
        'expires_at' => 'datetime',
        'completed_at' => 'datetime',
        'expiry_notified_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function progress(): HasMany
    {
        return $this->hasMany(Progress::class);
    }

    public function isActive(): bool
    {
        return ! $this->expires_at || $this->expires_at->isFuture();
    }

    public function getStatusLabelAttribute(): string
    {
        if ($this->completed_at) {
            return 'Completed';
        }
        if (! $this->isActive()) {
            return 'Expired';
        }

        return $this->progress_percent > 0 ? 'In progress' : 'Not started';
    }
}
