<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** One file kept at Bunny. */
class StoredFile extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['size' => 'integer', 'delete_pending' => 'boolean'];

    public static function at(string $disk, string $path): ?self
    {
        return static::where('disk', $disk)->where('path_hash', sha1($path))->where('delete_pending', false)->first();
    }

    public static function remember(string $disk, string $path, int $size, ?string $checksum, ?string $mime): self
    {
        $row = static::updateOrCreate(['disk' => $disk, 'path_hash' => sha1($path)], [
            'path' => $path, 'size' => $size, 'checksum' => $checksum, 'mime' => $mime ? mb_substr($mime, 0, 120) : null, 'delete_pending' => false,
        ]);
        $row->touch();

        return $row;
    }

    /** Everything inside a folder; "%" and "_" in names are taken literally. */
    public function scopeInside(Builder $q, string $disk, string $folder): void
    {
        $q->where('disk', $disk)->where('delete_pending', false);
        if ($folder !== '') {
            $q->whereRaw("path like ? escape '!'", [str_replace(['!', '%', '_'], ['!!', '!%', '!_'], rtrim($folder, '/')).'/%']);
        }
    }
}
