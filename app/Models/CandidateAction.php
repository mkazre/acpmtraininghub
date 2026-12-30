<?php

namespace App\Models;

use App\Models\Candidacy\Competency;
use App\Models\Candidacy\Module;
use App\Models\Candidacy\Track;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An IDP action, gap or task, with an owner and due date. Actions nobody owns yet stay visible as "not yet assigned". */
class CandidateAction extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['due_on' => 'date', 'done_at' => 'datetime', 'reminded_at' => 'datetime', 'blocking' => 'boolean'];

    public const KINDS = ['workplace' => 'Workplace experience', 'learning' => 'Learning', 'mentoring' => 'Mentoring', 'registration' => 'Council registration', 'admin' => 'Programme administration'];

    public const OWNERS = ['candidate' => 'Candidate', 'mentor' => 'Mentor', 'supervisor' => 'Workplace supervisor', 'coordinator' => 'ACPM coordinator', 'council' => 'Council', 'unassigned' => 'Not yet assigned'];

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    public function idp(): BelongsTo
    {
        return $this->belongsTo(CandidateIdp::class, 'idp_id');
    }

    public function competency(): BelongsTo
    {
        return $this->belongsTo(Competency::class);
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->where('status', 'open');
    }

    public function scopeOverdue(Builder $q): Builder
    {
        return $q->where('status', 'open')->whereNotNull('due_on')->whereDate('due_on', '<', today());
    }

    public function isOverdue(): bool
    {
        return $this->status === 'open' && $this->due_on && $this->due_on->lt(today());
    }

    public function ownerLabel(): string
    {
        return $this->owner?->name ?: (self::OWNERS[$this->owner_role] ?? 'Not yet assigned');
    }
}
