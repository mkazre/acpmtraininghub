<?php

namespace App\Models;

use App\Models\Candidacy\Cohort;
use App\Models\Candidacy\Decision;
use App\Models\Candidacy\Route;
use App\Models\Candidacy\Stage;
use App\Services\Candidacy\Access;
use App\Services\Candidacy\CandidacyService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** One person's case on the Structured Candidacy Programme. */
class Candidate extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'registration_periods' => 'array', 'mentoring_agreement' => 'array', 'support_network' => 'array',
        'intake_submitted_at' => 'datetime', 'intake_verified_at' => 'datetime', 'decision_at' => 'datetime', 'released_at' => 'datetime',
        'idp_agreed_at' => 'datetime', 'evidence_complete_at' => 'datetime', 'ready_at' => 'datetime', 'submitted_at' => 'datetime',
        'outcome_at' => 'datetime', 'closed_at' => 'datetime', 'last_activity_at' => 'datetime', 'next_review_on' => 'date',
    ];

    public const STREAMS = ['CM' => 'Construction Management (CM)', 'CPM' => 'Construction Project Management (CPM)'];

    /** Fields whose every change is written to the case history with the old and new value. */
    public const AUDITED = [
        'stage_id' => 'Stage', 'stream' => 'Verified stream', 'council_status' => 'Verified Council status', 'route_id' => 'Route',
        'cohort_id' => 'Cohort', 'mentor_id' => 'Mentor', 'supervisor_id' => 'Workplace supervisor', 'coordinator_id' => 'Coordinator',
        'decision_id' => 'Intake decision', 'status' => 'Case status', 'outcome' => 'Council outcome', 'blocker' => 'Current blocker',
        'rules_version' => 'Council rules version', 'next_review_on' => 'Next review',
    ];

    protected static function booted(): void
    {
        // The audit trail: every change to these fields, with who made it, in which role, and the value before and after
        static::updated(function (Candidate $c) {
            foreach (self::AUDITED as $field => $label) {
                if (! $c->wasChanged($field)) {
                    continue;
                }
                $user = auth()->user();
                $c->events()->create([
                    'user_id' => $user?->id, 'role' => Access::roleOf($user, $c), 'type' => 'change',
                    'title' => $label.' changed', 'field' => $field,
                    'old_value' => self::describe($field, $c->getOriginal($field)), 'new_value' => self::describe($field, $c->getAttribute($field)),
                    'visible_to_candidate' => in_array($field, ['stage_id', 'stream', 'council_status', 'mentor_id', 'outcome', 'status'], true),
                ]);
            }
        });
    }

    /** A field's value in words, for the history. */
    public static function describe(string $field, mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('j M Y');
        }

        return match ($field) {
            'stage_id' => Stage::find($value)?->title,
            'route_id' => Route::find($value)?->title,
            'cohort_id' => Cohort::find($value)?->name,
            'decision_id' => Decision::find($value)?->label,
            'mentor_id', 'supervisor_id', 'coordinator_id' => User::find($value)?->name,
            default => (string) $value,
        };
    }

    public static function nextReference(): string
    {
        $prefix = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) CandidacyService::setting('reference_prefix', 'SCP'))) ?: 'SCP';
        $year = now()->format('Y');
        $last = static::where('reference', 'like', "$prefix-$year-%")->orderByDesc('id')->value('reference');
        $n = $last ? (int) substr($last, -4) + 1 : 1;

        return sprintf('%s-%s-%04d', $prefix, $year, $n);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function cohort(): BelongsTo
    {
        return $this->belongsTo(Cohort::class);
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(Stage::class);
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class);
    }

    public function decision(): BelongsTo
    {
        return $this->belongsTo(Decision::class);
    }

    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_id');
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }

    public function coordinator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'coordinator_id');
    }

    public function intake(): BelongsTo
    {
        return $this->belongsTo(FormSubmission::class, 'intake_submission_id');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(FormSubmission::class)->latest('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(CandidateEvent::class)->latest('id');
    }

    public function idps(): HasMany
    {
        return $this->hasMany(CandidateIdp::class)->orderByDesc('version');
    }

    /** The plan in force: the agreed one, else the newest draft. */
    public function currentIdp(): HasOne
    {
        return $this->hasOne(CandidateIdp::class)->whereIn('status', ['draft', 'submitted', 'returned', 'agreed'])->latestOfMany('version');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(CandidateAction::class);
    }

    public function openActions(): HasMany
    {
        return $this->actions()->where('status', 'open');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(CandidateEvidence::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(CandidateReview::class)->latest('id');
    }

    public function meetings(): HasMany
    {
        return $this->hasMany(CandidateMeeting::class)->orderByDesc('scheduled_at');
    }

    public function journal(): HasMany
    {
        return $this->hasMany(CandidateJournalEntry::class)->orderByDesc('entry_on');
    }

    public function attendance(): HasMany
    {
        return $this->hasMany(CandidateSessionAttendance::class);
    }

    public function councilRecords(): HasMany
    {
        return $this->hasMany(CandidateCouncilRecord::class)->orderByDesc('occurred_on')->orderByDesc('id');
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->where('status', 'open');
    }

    /** Who may open this case: ACPM staff for the programme, the candidate, and the mentor and supervisor assigned to it. */
    public function canBeSeenBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->hasAnyRole(['admin', 'candidacy_coordinator', 'programme_leader'])
            || $user->id === $this->user_id || $user->id === $this->mentor_id || $user->id === $this->supervisor_id
            || $this->evidence()->where('supervisor_id', $user->id)->exists();
    }

    public function getNameAttribute(): string
    {
        return (string) ($this->user?->name ?: $this->user?->email);
    }

    public function streamLabel(): string
    {
        return $this->stream ?: ($this->stream_claimed ? $this->stream_claimed.' (not yet verified)' : 'Not yet set');
    }

    public function councilStatusLabel(): string
    {
        return $this->council_status ?: ($this->council_status_claimed ? $this->council_status_claimed.' (not yet verified)' : 'Not yet set');
    }
}
