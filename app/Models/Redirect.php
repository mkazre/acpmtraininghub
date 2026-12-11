<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Redirect extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['last_hit_at' => 'datetime'];

    protected static function booted(): void
    {
        static::saving(function (Redirect $r) {
            $r->from_path = '/'.ltrim(rtrim(parse_url($r->from_path, PHP_URL_PATH) ?: $r->from_path, '/'), '/');
        });
        static::saved(fn () => Cache::forget('redirects'));
        static::deleted(fn () => Cache::forget('redirects'));
    }

    public static function map(): array
    {
        return Cache::rememberForever('redirects', fn () => static::pluck('id', 'from_path')->all());
    }
}
