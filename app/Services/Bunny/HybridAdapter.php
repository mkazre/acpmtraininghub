<?php

namespace App\Services\Bunny;

use App\Models\StoredFile;
use League\Flysystem\Config;
use League\Flysystem\DirectoryAttributes;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\Local\LocalFilesystemAdapter as LocalAdapter;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToRetrieveMetadata;
use League\MimeTypeDetection\ExtensionMimeTypeDetector;

/**
 * Keeps files at Bunny while the rest of the site keeps using its normal disks.
 *
 * Reading looks on the hosting first and then at Bunny. Writing goes to Bunny; when that fails, the file
 * stays on the hosting and FileMover brings it over later, so an upload is never lost.
 */
class HybridAdapter implements FilesystemAdapter
{
    /** Short-lived working files, which must stay on the hosting. */
    private const STAY = '#^(livewire-tmp|uploads-tmp|tmp|imports|backup-temp)(/|$)|(^|/)\.|^material-pages/[^/]+/meta\.json$#';

    public function __construct(private LocalAdapter $local, private StorageZone $zone, private string $disk) {}

    public static function belongsAtBunny(string $disk, string $path): bool
    {
        // Backups of the whole website, made before this existed, hold the website's passwords
        $old = config('app.name').'/';

        return ! preg_match(self::STAY, $path) && ! ($disk === 'local' && str_starts_with($path, $old));
    }

    public function fileExists(string $path): bool
    {
        return $this->local->fileExists($path) || $this->row($path) !== null;
    }

    public function directoryExists(string $path): bool
    {
        return $this->local->directoryExists($path) || StoredFile::inside($this->disk, $path)->exists();
    }

    public function write(string $path, string $contents, Config $config): void
    {
        $stream = fopen('php://temp/maxmemory:2097152', 'w+b');
        fwrite($stream, $contents);
        rewind($stream);
        $this->writeStream($path, $stream, $config);
        is_resource($stream) && fclose($stream);
    }

    public function writeStream(string $path, $contents, Config $config): void
    {
        if (! Bunny::on() || ! Bunny::reachable() || ! self::belongsAtBunny($this->disk, $path)) {
            $this->local->writeStream($path, $contents, $config);

            return;
        }
        // Into a file of our own first: it can be read twice, for the checksum and for sending
        $copy = fopen('php://temp/maxmemory:2097152', 'w+b');
        stream_copy_to_stream($contents, $copy);
        try {
            $this->send($path, $copy);
            $this->local->fileExists($path) && $this->local->delete($path);
        } catch (BunnyException $e) {
            Bunny::failed($e);
            rewind($copy);
            $this->local->writeStream($path, $copy, $config);
        } finally {
            is_resource($copy) && fclose($copy);
        }
    }

    /** @param  resource  $stream  can be rewound */
    public function send(string $path, $stream): StoredFile
    {
        rewind($stream);
        $hash = hash_init('sha256');
        $size = hash_update_stream($hash, $stream);
        $sum = hash_final($hash);
        rewind($stream);
        $mime = (new ExtensionMimeTypeDetector)->detectMimeTypeFromPath($path)
            ?? ((new \finfo(FILEINFO_MIME_TYPE))->buffer((string) fread($stream, 65536)) ?: null);
        $this->zone->put($path, $stream, $sum, $mime);

        return StoredFile::remember($this->disk, $path, $size, $sum, $mime);
    }

    public function read(string $path): string
    {
        $stream = $this->readStream($path);
        try {
            return (string) stream_get_contents($stream);
        } finally {
            fclose($stream);
        }
    }

    public function readStream(string $path)
    {
        if ($this->local->fileExists($path) || ! self::belongsAtBunny($this->disk, $path)) {
            return $this->local->readStream($path);
        }
        try {
            return $this->zone->get($path);
        } catch (BunnyException $e) {
            throw UnableToReadFile::fromLocation($path, $e->getMessage(), $e);
        }
    }

    public function delete(string $path): void
    {
        $this->local->delete($path);
        $row = $this->row($path);
        if ($row) {
            // When Bunny cannot be reached, FileMover tries again later
            $this->zone->delete($path) ? $row->delete() : $row->update(['delete_pending' => true]);
        }
    }

    public function deleteDirectory(string $path): void
    {
        if (trim($path, '/') === '') {
            return;
        }
        $this->local->deleteDirectory($path);
        $rows = StoredFile::inside($this->disk, $path);
        if ((clone $rows)->exists()) {
            $this->zone->delete($path.'/') ? $rows->delete() : $rows->update(['delete_pending' => true]);
        }
    }

    public function createDirectory(string $path, Config $config): void
    {
        self::belongsAtBunny($this->disk, $path.'/x') && Bunny::on() ?: $this->local->createDirectory($path, $config); // Bunny makes folders by itself
    }

    public function setVisibility(string $path, string $visibility): void
    {
        $this->local->fileExists($path) && $this->local->setVisibility($path, $visibility);
    }

    public function visibility(string $path): FileAttributes
    {
        return new FileAttributes($path, null, $this->disk === 'public' ? 'public' : 'private');
    }

    public function mimeType(string $path): FileAttributes
    {
        return $this->local->fileExists($path) ? $this->local->mimeType($path) : $this->attributes($path, 'mimeType');
    }

    public function lastModified(string $path): FileAttributes
    {
        return $this->local->fileExists($path) ? $this->local->lastModified($path) : $this->attributes($path, 'lastModified');
    }

    public function fileSize(string $path): FileAttributes
    {
        return $this->local->fileExists($path) ? $this->local->fileSize($path) : $this->attributes($path, 'fileSize');
    }

    public function listContents(string $path, bool $deep): iterable
    {
        $seen = [];
        if ($this->local->directoryExists($path)) {
            foreach ($this->local->listContents($path, $deep) as $item) {
                $seen[$item->path()] = true;
                yield $item;
            }
        }
        $from = $path === '' ? 0 : strlen(rtrim($path, '/')) + 1;
        foreach (StoredFile::inside($this->disk, $path)->orderBy('id')->lazyById() as $row) {
            $parts = explode('/', substr($row->path, $from));
            array_pop($parts);
            $folder = rtrim(substr($row->path, 0, $from), '/');
            foreach ($parts as $part) {
                $folder = ltrim($folder.'/'.$part, '/');
                if (! isset($seen[$folder])) {
                    $seen[$folder] = true;
                    yield new DirectoryAttributes($folder);
                }
                if (! $deep) {
                    continue 2;
                }
            }
            if (! isset($seen[$row->path])) {
                yield $this->describe($row);
            }
        }
    }

    public function move(string $source, string $destination, Config $config): void
    {
        $this->copy($source, $destination, $config);
        $this->delete($source);
    }

    public function copy(string $source, string $destination, Config $config): void
    {
        $stream = $this->readStream($source);
        $this->writeStream($destination, $stream, $config);
        is_resource($stream) && fclose($stream);
    }

    private function row(string $path): ?StoredFile
    {
        return self::belongsAtBunny($this->disk, $path) ? StoredFile::at($this->disk, $path) : null;
    }

    private function attributes(string $path, string $what): FileAttributes
    {
        return ($row = $this->row($path)) ? $this->describe($row) : throw UnableToRetrieveMetadata::create($path, $what, 'The file does not exist.');
    }

    private function describe(StoredFile $row): FileAttributes
    {
        return new FileAttributes($row->path, $row->size, $this->disk === 'public' ? 'public' : 'private', $row->updated_at?->timestamp, $row->mime ?? 'application/octet-stream');
    }
}
