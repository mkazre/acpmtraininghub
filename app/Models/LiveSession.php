<?php

namespace App\Models;

use App\Models\Candidacy\Track;
use App\Services\ProgrammeSessions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LiveSession extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'cpd_credits' => 'float', 'accepts_presenters' => 'boolean'];

    public const STATUSES = ['scheduled' => 'Scheduled', 'cancelled' => 'Cancelled'];

    protected static function booted(): void
    {
        static::saved(fn (LiveSession $s) => app(ProgrammeSessions::class)->syncCandidacy($s));
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function attendance(): HasMany
    {
        return $this->hasMany(SessionAttendance::class);
    }

    public function presenters(): HasMany
    {
        return $this->hasMany(SessionPresenter::class)->orderBy('sort')->orderBy('id');
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(SessionRegistration::class);
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    public function candidacyTrack(): BelongsTo
    {
        return $this->belongsTo(Track::class, 'candidacy_track_id');
    }

    /** The two topics, or the title. */
    public function topicsLabel(): string
    {
        return collect([$this->topic_one, $this->topic_two])->filter()->implode(' / ') ?: $this->title;
    }

    public function toIcs(): string
    {
        $fmt = fn ($d) => $d->clone()->utc()->format('Ymd\THis\Z');
        $end = $this->ends_at ?? $this->starts_at->clone()->addHours(3);
        $esc = fn ($s) => addcslashes((string) $s, ',;\\');
        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//ACPM Training Hub//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:live-session-'.$this->id.'@'.parse_url(config('app.url'), PHP_URL_HOST),
            'DTSTAMP:'.$fmt(now()),
            'DTSTART:'.$fmt($this->starts_at),
            'DTEND:'.$fmt($end),
            'SUMMARY:'.$esc($this->title),
            'DESCRIPTION:'.$esc(trim(strip_tags((string) $this->description).($this->join_url ? ' Join: '.$this->join_url : ''))),
            'LOCATION:'.$esc($this->join_url ?: $this->venue),
            'END:VEVENT', 'END:VCALENDAR',
        ];

        return implode("\r\n", $lines)."\r\n";
    }
}
