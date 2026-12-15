<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** A published Glue Up event, copied here by GlueUpSync. */
class GlueUpEvent extends Model
{
    protected $table = 'glueup_events';

    protected $guarded = ['id'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'synced_at' => 'datetime', 'is_active' => 'boolean'];

    public function scopeUpcoming(Builder $query): void
    {
        $query->where('is_active', true)
            ->where(fn ($q) => $q->where('ends_at', '>=', now())->orWhere(fn ($q) => $q->whereNull('ends_at')->where('starts_at', '>=', now())))
            ->orderBy('starts_at');
    }

    /** Path of the event's own page on the Glue Up portal, where registration happens. */
    public function getPortalPathAttribute(): string
    {
        return '/event/'.(Str::slug($this->title) ?: 'event').'-'.$this->event_id.'/';
    }
}
