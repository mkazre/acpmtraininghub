<?php

namespace App\Models;

use App\Support\IdNumber;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser, HasName, MustVerifyEmail
{
    use HasFactory, HasRoles, LogsActivity, Notifiable;

    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'id_number'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_member' => 'boolean',
            'is_committee' => 'boolean',
            'last_activity_at' => 'datetime',
            'nudged_at' => 'datetime',
            'marketing_opt_in' => 'boolean',
            'show_on_leaderboard' => 'boolean',
            'preferences' => 'array',
            'id_number' => 'encrypted',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (User $u) {
            if ($u->first_name || $u->last_name) {
                $u->name = trim($u->first_name.' '.$u->last_name);
            } elseif ($u->name && ! $u->first_name) {
                [$f, $l] = array_pad(explode(' ', $u->name, 2), 2, null);
                $u->first_name = $f;
                $u->last_name = $l;
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['name', 'email', 'membership_grade', 'member_no', 'council'])->logOnlyDirty();
    }

    public function canAccessPanel(Panel $panel): bool
    {
        // Group leaders are customers who bought team seats: they use My team on the website, never the admin
        // The candidacy panel is for the people who run the Structured Candidacy Programme
        if ($panel->getId() === 'candidacy') {
            return $this->hasAnyRole(['admin', 'candidacy_coordinator', 'programme_leader']);
        }

        return $this->hasAnyRole(['admin', 'editor', 'facilitator']);
    }

    public function getFilamentName(): string
    {
        return $this->name ?: $this->email;
    }

    public function isAdmin(): bool
    {
        return $this->hasRole('admin');
    }

    public function getInitialsAttribute(): string
    {
        // Letters only, so placeholder names like "[First name]" don't render "[[".
        $clean = fn ($v) => preg_replace('/[^\pL\s]+/u', '', (string) $v);
        $first = trim($clean($this->first_name ?: $this->name));
        $last = trim($clean($this->last_name));

        return mb_strtoupper(mb_substr($first, 0, 1).mb_substr($last, 0, 1)) ?: '·';
    }

    public function candidate(): HasOne
    {
        return $this->hasOne(Candidate::class);
    }

    public function enrolments(): HasMany
    {
        return $this->hasMany(Enrolment::class);
    }

    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'enrolments')->withPivot(['enrolled_at', 'expires_at', 'completed_at', 'progress_percent']);
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }

    public function cpdEntries(): HasMany
    {
        return $this->hasMany(CpdEntry::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function quizAttempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class)->withTimestamps();
    }

    public function ledGroups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'group_leaders');
    }

    public function accessGrants(): HasMany
    {
        return $this->hasMany(AccessGrant::class);
    }

    /** The person's entry in ACPM's member register; a current membership wins over a lapsed one. */
    public function memberRecord(): HasOne
    {
        return $this->hasOne(GlueUpMember::class)->orderByDesc('is_active')->orderByDesc('member_since');
    }

    /** What the person entered themselves, or what ACPM has on its register. */
    public function idNumber(): ?string
    {
        return IdNumber::read($this) ?? ($this->memberRecord ? IdNumber::read($this->memberRecord) : null);
    }

    public function companyMemberships(): HasMany
    {
        return $this->hasMany(CompanyMember::class);
    }

    public function attendance(): HasMany
    {
        return $this->hasMany(SessionAttendance::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(LessonNote::class);
    }

    public function bookmarks(): HasMany
    {
        return $this->hasMany(Bookmark::class);
    }

    public function wishlist(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'wishlists')->withTimestamps();
    }

    public function badges(): BelongsToMany
    {
        return $this->belongsToMany(Badge::class)->withPivot('awarded_at');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function activity(): HasMany
    {
        return $this->hasMany(LearningActivity::class);
    }

    public function cpdTarget(): int
    {
        return (int) ($this->cpd_target ?: setting('cpd_target', 25));
    }

    public function icalToken(): string
    {
        if (! $this->ical_token) {
            $this->forceFill(['ical_token' => Str::random(48)])->saveQuietly();
        }

        return $this->ical_token;
    }

    public function cpdForCycle(?int $year = null): float
    {
        return (float) $this->cpdEntries()->where('cycle_year', $year ?? now()->year)->sum('credits');
    }
}
