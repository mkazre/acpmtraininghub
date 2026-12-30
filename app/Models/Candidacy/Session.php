<?php

namespace App\Models\Candidacy;

use App\Models\CandidateSessionAttendance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A Track 3 or 4 session (Mentorship Hour or Value-Chain Masterclass) on the programme calendar. */
class Session extends Model
{
    protected $table = 'candidacy_sessions';

    protected $guarded = ['id'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime'];

    public const VALUE_CHAINS = ['Construction Management', 'Construction Project Management', 'Property development', 'Infrastructure', 'All'];

    public function scopePublished(Builder $q): Builder
    {
        return $q->where('status', 'published');
    }

    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class);
    }

    public function cohort(): BelongsTo
    {
        return $this->belongsTo(Cohort::class);
    }

    public function attendance(): HasMany
    {
        return $this->hasMany(CandidateSessionAttendance::class, 'session_id');
    }
}
