<?php

namespace App\Models\Candidacy;

use Illuminate\Database\Eloquent\Builder;

/** Set-up lists ACPM reorders by dragging and can put on draft. */
trait Sortable
{
    protected static function bootSortable(): void
    {
        static::creating(function ($model) {
            if (! $model->sort) {
                $model->sort = (int) static::max('sort') + 1;
            }
        });
    }

    public function scopeOrdered(Builder $q): Builder
    {
        return $q->orderBy('sort')->orderBy('id');
    }

    /** Only the entries that are switched on (not on draft). */
    public function scopeLive(Builder $q): Builder
    {
        return static::LIVE_COLUMN === 'is_active' ? $q->where('is_active', true) : $q->where('status', 'active');
    }
}
