<?php

namespace App\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

/**
 * Applies database changes that came with a patch zip. The hosting has no terminal, so
 * bootstrap/refresh-after-update.php leaves a flag and the next web request runs the migrations.
 */
class PendingMigrations
{
    public static function flag(): string
    {
        return base_path('bootstrap/cache/.migrate');
    }

    public static function run(): void
    {
        $flag = self::flag();
        if (! is_file($flag)) {
            return;
        }
        $lock = @fopen($flag, 'c+');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            return; // another request is doing it
        }
        try {
            // After a failure, wait five minutes between attempts instead of slowing every page
            $retryAt = (int) stream_get_contents($lock);
            if ($retryAt > time()) {
                return;
            }
            ftruncate($lock, 0);
            rewind($lock);
            fwrite($lock, (string) (time() + 300));
            fflush($lock);

            // On a first installation the setup page creates the database
            if (Schema::hasTable('migrations') && Artisan::call('migrate', ['--force' => true]) !== 0) {
                throw new \RuntimeException('Migration after update failed: '.Artisan::output());
            }
            $done = true;
        } catch (\Throwable $e) {
            report($e);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
            if (! empty($done)) {
                @unlink($flag);
            }
        }
    }
}
