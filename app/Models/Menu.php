<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class Menu extends Model
{
    protected $guarded = ['id'];

    public const LOCATIONS = [
        'header' => 'Header menu',
        'footer_programmes' => 'Footer: Programmes',
        'footer_hub' => 'Footer: The Hub',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget('menus'));
        static::deleted(fn () => Cache::forget('menus'));
    }

    public function items(): HasMany
    {
        return $this->hasMany(MenuItem::class)->orderBy('sort');
    }

    public function rootItems(): HasMany
    {
        return $this->items()->whereNull('parent_id')->with('children');
    }

    public static function tree(string $location)
    {
        return Cache::rememberForever('menus', function () {
            return static::with(['rootItems.children.children'])->get()->keyBy('location');
        })->get($location)?->rootItems ?? collect();
    }
}
