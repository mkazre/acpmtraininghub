<?php

namespace App\Models;

use App\Support\AlertEvents;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/** One message to ACPM staff about something that happened. Written by App\Services\StaffAlerts. */
class StaffAlert extends Model
{
    use MassPrunable;

    public const STATUSES = ['queued' => 'Waiting', 'sending' => 'Sending', 'sent' => 'Sent', 'failed' => 'Not sent'];

    protected $guarded = ['id'];

    protected $attributes = ['mode' => 'now', 'status' => 'queued', 'times' => 1, 'attempts' => 0];

    protected $casts = ['lines' => 'array', 'recipients' => 'array', 'unsent' => 'array', 'sent_at' => 'datetime'];

    /** Kept for half a year, because these messages hold personal details. */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subMonths(6));
    }

    public function getEventLabelAttribute(): string
    {
        return AlertEvents::label($this->event);
    }
}
