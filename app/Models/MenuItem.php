<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

class MenuItem extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['new_tab' => 'boolean'];

    public const TYPES = ['url' => 'Custom URL', 'page' => 'Page', 'course' => 'Course', 'category' => 'Course category', 'route' => 'Built-in page'];

    public const ROUTES = [
        'home' => 'Home',
        'catalogue' => 'All programmes',
        'insights.index' => 'Research & insights',
        'my-learning' => 'My learning',
        'contact' => 'Contact us',
        'login' => 'Login',
        'cart' => 'Cart',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget('menus'));
        static::deleted(fn () => Cache::forget('menus'));
    }

    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(MenuItem::class, 'parent_id')->orderBy('sort');
    }

    public function getHrefAttribute(): string
    {
        return match ($this->type) {
            'page' => ($p = Page::find($this->target_id)) ? $p->url : '#',
            'course' => ($c = Course::find($this->target_id)) ? route('courses.show', $c) : '#',
            'category' => ($c = CourseCategory::find($this->target_id)) ? route('catalogue.category', $c) : '#',
            'route' => Route::has($this->url) ? route($this->url) : '#',
            default => $this->url ?: '#',
        };
    }

    public function isActive(): bool
    {
        $href = rtrim($this->href, '/');
        $current = rtrim(url()->current(), '/');
        if ($href === rtrim(url('/'), '/')) {
            return $current === $href;
        }

        return $href !== '#' && str_starts_with($current, $href);
    }

    public function visibleTo(): bool
    {
        return match ($this->visibility) {
            'guests' => auth()->guest(),
            'auth' => auth()->check(),
            default => true,
        };
    }
}
