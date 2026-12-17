<?php

namespace App\Models\Concerns;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/** What ACPM keeps about a person, shared by leads and members. */
trait ContactPerson
{
    public function initializeContactPerson(): void
    {
        $this->mergeCasts([
            'date_of_birth' => 'date', 'lists' => 'array', 'details' => 'array', 'is_speaker' => 'boolean', 'glueup_created_at' => 'datetime',
            'consent_at' => 'datetime', 'consent_requested_at' => 'datetime', 'ask_queued' => 'boolean',
        ]);
    }

    protected static function bootContactPerson(): void
    {
        // No short closure: a value returned here would stop the other listeners
        static::saving(function ($person) {
            $person->email = $person->email ? strtolower(trim($person->email)) : null;
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function getNameAttribute(): string
    {
        return trim($this->first_name.' '.$this->last_name) ?: (string) $this->email;
    }

    /** The Glue Up contact lists in use, for filters. */
    public static function listNames(): Collection
    {
        return static::whereNotNull('lists')->pluck('lists')->flatten()->filter()->unique()->sort()->values();
    }
}
