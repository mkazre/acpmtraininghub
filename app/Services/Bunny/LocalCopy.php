<?php

namespace App\Services\Bunny;

use Illuminate\Support\Facades\Storage;

/** A real file on the hosting, for code that cannot work with a stream. Copies are thrown away after a day. */
class LocalCopy
{
    private const FOLDER = 'app/private/tmp/bunny';

    public static function path(string $disk, string $path): string
    {
        $storage = Storage::disk($disk);
        if (is_file($here = $storage->path($path))) {
            return $here;
        }
        $dir = storage_path(self::FOLDER);
        is_dir($dir) || @mkdir($dir, 0775, true);
        $copy = $dir.'/'.sha1($disk.$path.$storage->lastModified($path)).'.'.(preg_replace('/[^A-Za-z0-9]/', '', pathinfo($path, PATHINFO_EXTENSION)) ?: 'bin');
        if (! is_file($copy)) {
            $in = $storage->readStream($path) ?: throw new BunnyException('The file could not be read from Bunny.');
            $part = $copy.'.'.bin2hex(random_bytes(4));
            file_put_contents($part, $in);
            fclose($in);
            rename($part, $copy);
        }

        return $copy;
    }

    public static function forgetOld(): void
    {
        foreach (glob(storage_path(self::FOLDER).'/*') ?: [] as $file) {
            is_file($file) && filemtime($file) < time() - 86400 && @unlink($file);
        }
    }
}
