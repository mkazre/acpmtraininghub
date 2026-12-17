<?php

namespace App\Services\Bunny;

use Illuminate\Filesystem\LocalFilesystemAdapter;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter as LocalAdapter;

/** A Laravel disk whose files may be at Bunny. path() still points at the hosting: use LocalCopy for a real file. */
class HybridDisk extends LocalFilesystemAdapter
{
    private string $kind = 'local';

    public static function make(LocalAdapter $local, StorageZone $zone, string $name, array $config): self
    {
        $adapter = new HybridAdapter($local, $zone, $name);
        $disk = new self(new Filesystem($adapter, array_intersect_key($config, array_flip(['url', 'visibility', 'directory_visibility']))), $adapter, $config);
        $disk->kind = $name;

        return $disk->diskName($name)->shouldServeSignedUrls($config['serve'] ?? false, fn () => app('url'));
    }

    public function url($path)
    {
        $path = ltrim((string) $path, '/');
        if ($this->kind !== 'public' || is_file($this->path($path)) || ! ($cdn = Bunny::cdn())) {
            return parent::url($path);
        }

        return $cdn.'/'.StorageZone::encode(rawurldecode($path)); // some callers encode it already
    }
}
