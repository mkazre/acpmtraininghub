<?php

namespace App\Models;

use App\Models\Concerns\HasRevisions;
use App\Models\Concerns\HasSeo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Scout\Searchable;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Page extends Model
{
    use HasRevisions, HasSeo, LogsActivity, Searchable, SoftDeletes;

    protected $guarded = ['id'];

    protected $casts = [
        'published_at' => 'datetime',
        'visibility' => 'array',
        'noindex' => 'boolean',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['title', 'slug', 'status', 'published_at'])->logOnlyDirty();
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Page::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Page::class, 'parent_id')->orderBy('sort');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function scopePublished(Builder $q): Builder
    {
        return $q->whereIn('status', ['published', 'scheduled'])
            ->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    public function getPathAttribute(): string
    {
        $segments = [$this->slug];
        $p = $this->parent;
        while ($p) {
            array_unshift($segments, $p->slug);
            $p = $p->parent;
        }

        return implode('/', $segments);
    }

    public function getUrlAttribute(): string
    {
        return $this->slug === 'home' ? url('/') : url($this->path);
    }

    public function toSearchableArray(): array
    {
        return ['title' => $this->title, 'body' => strip_tags((string) ($this->html ?: $this->body))];
    }

    public function shouldBeSearchable(): bool
    {
        return $this->status === 'published';
    }
}
