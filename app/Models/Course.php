<?php

namespace App\Models;

use App\Models\Concerns\HasSeo;
use App\Services\ProgrammeSessions;
use App\Support\Media;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Laravel\Scout\Searchable;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Course extends Model
{
    use HasSeo, LogsActivity, Searchable, SoftDeletes;

    protected $guarded = ['id'];

    protected $casts = [
        'learning_outcomes' => 'array',
        'session_settings' => 'array',
        'includes' => 'array',
        'gallery' => 'array',
        'linear_progression' => 'boolean',
        'certificate_enabled' => 'boolean',
        'is_featured' => 'boolean',
        'published_at' => 'datetime',
        'cpd_credits' => 'float',
        'cpd_details' => 'array',
    ];

    public const FORMATS = [
        'webinar' => 'Webinar',
        'masterclass' => 'Masterclass',
        'summit' => 'Summit',
        'online' => 'Online course',
        'bundle' => 'Bundle',
        'mentorship' => 'Mentorship programme',
        'conversation' => 'Conversation',
        'publication' => 'Publication',
    ];

    public const ACCESS_MODES = [
        'open' => 'Open (no login)',
        'free' => 'Free (login required)',
        'buy' => 'Buy now',
        'recurring' => 'Recurring / subscription',
        'closed' => 'Closed (manual / group only)',
    ];

    protected ?Collection $stepsCache = null;

    protected static function booted(): void
    {
        // publishing, hiding or changing a session programme's settings updates the sessions candidates see
        static::saved(function (Course $course) {
            if ($course->wasChanged(['status', 'session_settings']) && $course->liveSessions()->whereNotNull('candidacy_track_id')->exists()) {
                $course->liveSessions()->get()->each(fn ($s) => app(ProgrammeSessions::class)->syncCandidacy($s));
            }
        });

        // a new programme goes to the end of the order set in the admin panel
        static::creating(function (Course $course) {
            if (! $course->sort) {
                $course->sort = (int) static::withTrashed()->max('sort') + 1;
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['title', 'slug', 'status', 'price_cents', 'access_mode', 'cpd_credits'])->logOnlyDirty();
    }

    /** Slides for the top of the programme page: the featured video or image first, then the gallery. */
    public function mediaSlides(): array
    {
        $slides = [];
        if ($video = Media::videoSlide($this->featured_video_url, $this->featured_video_file, $this->featured_image)) {
            $slides[] = $video;
        } elseif ($this->featured_image) {
            $slides[] = ['type' => 'image', 'src' => Media::url($this->featured_image), 'caption' => null];
        }
        foreach ((array) $this->gallery as $item) {
            $caption = ($item['caption'] ?? null) ?: null;
            if (($item['type'] ?? 'image') === 'image') {
                $slides[] = filled($item['image'] ?? null) ? ['type' => 'image', 'src' => Media::url($item['image']), 'caption' => $caption] : null;
            } else {
                $link = $item['type'] === 'video_link';
                $slides[] = Media::videoSlide($link ? ($item['video_url'] ?? null) : null, $link ? null : ($item['video_file'] ?? null), $item['image'] ?? null, $caption);
            }
        }

        return array_values(array_filter($slides));
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(CourseCategory::class, 'category_id');
    }

    public function facilitator(): BelongsTo
    {
        return $this->belongsTo(Facilitator::class);
    }

    public function certificateTemplate(): BelongsTo
    {
        return $this->belongsTo(CertificateTemplate::class);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(CourseSection::class)->orderBy('sort');
    }

    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class)->orderBy('sort');
    }

    public function quizzes(): HasMany
    {
        return $this->hasMany(Quiz::class)->orderBy('sort');
    }

    public function topics()
    {
        return $this->hasManyThrough(Topic::class, Lesson::class);
    }

    public function prerequisites(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'course_prerequisites', 'course_id', 'prerequisite_id');
    }

    /** The CPD validation table rows that have a value. */
    public function cpdDetails(bool $certificateOnly = false): array
    {
        return array_values(array_filter((array) $this->cpd_details, fn ($r) => filled($r['label'] ?? null) && filled($r['value'] ?? null) && (! $certificateOnly || ! empty($r['on_certificate']))));
    }

    /** Bundles this programme is part of. */
    public function bundles(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'bundle_course', 'course_id', 'bundle_id')->withPivot('sort', 'label');
    }

    /** A form learners fill in before they enrol or pay. */
    public function enrolForm(): BelongsTo
    {
        return $this->belongsTo(FormDefinition::class, 'enrol_form_id');
    }

    public function bundledCourses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'bundle_course', 'bundle_id', 'course_id')->withPivot('sort', 'label')->orderByPivot('sort');
    }

    public function enrolments(): HasMany
    {
        return $this->hasMany(Enrolment::class);
    }

    public function liveSessions(): HasMany
    {
        return $this->hasMany(LiveSession::class)->orderBy('starts_at');
    }

    public function product(): HasOne
    {
        return $this->hasOne(Product::class)->where('type', 'course');
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class)->latest();
    }

    public function announcements(): HasMany
    {
        return $this->hasMany(CourseAnnouncement::class)->latest();
    }

    public function comments()
    {
        return $this->morphMany(Comment::class, 'commentable');
    }

    public function ratingSummary(): array
    {
        $r = $this->reviews()->where('is_approved', true);

        return ['avg' => round((float) (clone $r)->avg('rating'), 1), 'count' => (clone $r)->count()];
    }

    public function scopePublished(Builder $q): Builder
    {
        return $q->where('status', 'published')
            ->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    public function nextLiveSession(): ?LiveSession
    {
        return $this->liveSessions()->where('starts_at', '>=', now())->first();
    }

    /** Ordered list of every completable step: lessons, topics, quizzes. */
    public function steps(): Collection
    {
        if ($this->stepsCache) {
            return $this->stepsCache;
        }
        $this->loadMissing(['sections', 'lessons.topics', 'lessons.quizzes', 'quizzes']);
        $steps = collect();
        $addLesson = function (Lesson $lesson) use ($steps) {
            $lesson->setRelation('course', $this);
            $steps->push($lesson);
            foreach ($lesson->topics as $t) {
                $t->setRelation('lesson', $lesson);
                $steps->push($t);
            }
            foreach ($lesson->quizzes as $q) {
                $q->setRelation('course', $this);
                $steps->push($q);
            }
        };
        foreach ($this->sections as $section) {
            foreach ($this->lessons->where('section_id', $section->id)->sortBy('sort') as $lesson) {
                $addLesson($lesson);
            }
            foreach ($this->quizzes->where('section_id', $section->id)->whereNull('lesson_id')->sortBy('sort') as $q) {
                $q->setRelation('course', $this);
                $steps->push($q);
            }
        }
        foreach ($this->lessons->whereNull('section_id')->sortBy('sort') as $lesson) {
            $addLesson($lesson);
        }
        foreach ($this->quizzes->whereNull('section_id')->whereNull('lesson_id')->sortBy('sort') as $q) {
            $q->setRelation('course', $this);
            $steps->push($q);
        }

        return $this->stepsCache = $steps->values();
    }

    public function flushSteps(): void
    {
        $this->stepsCache = null;
        $this->unsetRelations();
    }

    public function isFree(): bool
    {
        return in_array($this->access_mode, ['open', 'free']) || ($this->access_mode !== 'closed' && $this->price_cents === 0);
    }

    public function isPurchasable(): bool
    {
        return in_array($this->access_mode, ['buy', 'recurring']) && $this->price_cents > 0;
    }

    public function effectivePriceCents(?User $user = null): int
    {
        if ($user && $user->is_member && $this->member_price_cents !== null) {
            return min($this->member_price_cents, $this->sale_price_cents ?? $this->price_cents);
        }

        return $this->sale_price_cents ?? $this->price_cents;
    }

    public function getPriceLabelAttribute(): string
    {
        if ($this->access_mode === 'closed') {
            return 'By invitation';
        }
        if ($this->isFree()) {
            return 'Free';
        }

        return Money::format($this->sale_price_cents ?? $this->price_cents)
            .($this->access_mode === 'recurring' ? ' / '.($this->recurring_interval ?? 'year') : '');
    }

    public function getFormatLabelAttribute(): string
    {
        return self::FORMATS[$this->format] ?? ucfirst((string) $this->format);
    }

    public function getCpdLabelAttribute(): string
    {
        $n = rtrim(rtrim(number_format((float) $this->cpd_credits, 2), '0'), '.');

        return $n.' CPD '.((float) $this->cpd_credits == 1.0 ? 'credit' : 'credits');
    }

    public function getUrlAttribute(): string
    {
        return route('courses.show', $this);
    }

    public function toSearchableArray(): array
    {
        return [
            'title' => $this->title,
            'summary' => $this->summary,
            'description' => strip_tags((string) $this->description),
        ];
    }

    public function shouldBeSearchable(): bool
    {
        return $this->status === 'published';
    }
}
