<?php

use App\Models\Setting;

if (! function_exists('setting')) {
    function setting(string $key, $default = null)
    {
        try {
            return Setting::get($key, $default);
        } catch (\Throwable $e) {
            return $default;
        }
    }
}

if (! function_exists('money')) {
    function money(?int $cents): string
    {
        return \App\Support\Money::format($cents);
    }
}

if (! function_exists('media_url')) {
    function media_url(?string $path): ?string
    {
        return \App\Support\Media::url($path);
    }
}
