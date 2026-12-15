<?php

/*
 * The hosting has no terminal, so updates arrive as a zip extracted over the site. Laravel would keep
 * using its cached routes, settings and views from before the update. When the VERSION file differs
 * from the one the caches were made with, they are removed here, and Laravel rebuilds what it needs.
 */
(static function (string $base): void {
    $version = trim((string) @file_get_contents($base.'/VERSION'));
    $seen = $base.'/bootstrap/cache/.version';
    if ($version === '' || trim((string) @file_get_contents($seen)) === $version) {
        return;
    }

    $stale = array_merge(
        glob($base.'/bootstrap/cache/*.php') ?: [],
        glob($base.'/bootstrap/cache/filament/*.php') ?: [],
        glob($base.'/bootstrap/cache/filament/*/*.php') ?: [],
        glob($base.'/storage/framework/views/*.php') ?: [],
    );
    foreach ($stale as $file) {
        @unlink($file);
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }
    }
    // Picked up by App\Support\PendingMigrations once Laravel is running
    @file_put_contents($base.'/bootstrap/cache/.migrate', '', LOCK_EX);
    @file_put_contents($seen, $version, LOCK_EX);
})(dirname(__DIR__));
