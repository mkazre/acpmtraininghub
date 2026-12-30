<?php

namespace App\Models;

use App\Models\Candidacy\Module;
use App\Models\Candidacy\Session;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A piece of portfolio evidence: practical work (verified by the workplace supervisor, then the mentor)
 * or learning (reviewed by the mentor). A reviewed version is locked; reopening makes a new revision.
 */
class CandidateEvidence extends Model
{
    protected $table = 'candidate_evidence';

    protected $guarded = ['id'];

    protected $casts = [
        'from_on' => 'date', 'to_on' => 'date', 'hours' => 'decimal:2', 'competency_ids' => 'array', 'action_ids' => 'array',
        'files' => 'array', 'submitted_at' => 'datetime', 'locked_at' => 'datetime',
    ];

    public const KINDS = ['practical' => 'Practical experience', 'learning' => 'Learning'];

    public const STATUSES = [
        'draft' => 'Draft', 'submitted' => 'Submitted', 'supervisor_verified' => 'Supervisor verified', 'mentor_reviewed' => 'Mentor reviewed',
        'returned' => 'Returned', 'accepted' => 'Accepted', 'archived' => 'Archived',
    ];

    /** States in which the candidate may still change the item. */
    public const EDITABLE = ['draft', 'returned'];

    /** States that count as verified for competency coverage. */
    public const VERIFIED = ['mentor_reviewed', 'accepted'];

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(Session::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(CandidateEvidenceRevision::class, 'evidence_id')->orderByDesc('number');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(CandidateReview::class, 'evidence_id')->latest('id');
    }

    public function isEditable(): bool
    {
        return in_array($this->status, self::EDITABLE, true);
    }

    /** Who has the item now. */
    public function holder(): string
    {
        return match ($this->status) {
            'draft', 'returned' => 'Candidate',
            'submitted' => $this->kind === 'practical' ? 'Workplace supervisor' : 'Mentor',
            'supervisor_verified' => 'Mentor',
            'mentor_reviewed' => 'ACPM coordinator',
            default => '—',
        };
    }

    /** The values a revision keeps. */
    public function snapshot(): array
    {
        return $this->only(['kind', 'title', 'project', 'employer', 'role', 'contribution', 'outcome', 'hours', 'stage_of_work', 'registration_period',
            'logbook_ref', 'supervisor_name', 'supervisor_email', 'module_id', 'session_id', 'course_id', 'competency_ids', 'action_ids', 'files'])
            + ['from_on' => $this->from_on?->toDateString(), 'to_on' => $this->to_on?->toDateString()];
    }
}
