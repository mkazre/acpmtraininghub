<?php

namespace App\Services\Bunny;

use App\Models\Setting;
use App\Models\StoredFile;
use Illuminate\Support\Facades\Cache;

/**
 * Brings existing files to Bunny in small steps that can be stopped and continued at any time.
 * Copying and removing are separate: the originals stay until an admin asks to free up the space,
 * and only files that Bunny lists with the same size and the same content are removed.
 */
class FileMover
{
    /** @return array{waiting: int, waiting_size: int, copied: int, copied_size: int} what is on the hosting */
    public function state(): array
    {
        $out = ['waiting' => 0, 'waiting_size' => 0, 'copied' => 0, 'copied_size' => 0];
        foreach ($this->files() as [$disk, $path, $file, $row]) {
            $kind = $this->same($file, $row) ? 'copied' : 'waiting';
            $out[$kind]++;
            $out[$kind.'_size'] += filesize($file);
        }

        return $out;
    }

    /** @return array{done: int, failed: ?string} */
    public function copy(int $seconds = 15): array
    {
        return $this->run($seconds, function (string $disk, string $path, string $file, ?StoredFile $row) {
            if ($this->same($file, $row)) {
                return false;
            }
            $in = fopen($file, 'rb');
            try {
                (new HybridAdapter($this->local($disk), Bunny::zone($disk), $disk))->send($path, $in);
            } finally {
                is_resource($in) && fclose($in);
            }

            return true;
        });
    }

    /** @return array{done: int, failed: ?string} */
    public function free(int $seconds = 15): array
    {
        $lists = [];

        return $this->run($seconds, function (string $disk, string $path, string $file, ?StoredFile $row) use (&$lists) {
            if (! $this->same($file, $row)) {
                return false;
            }
            $folder = dirname($path) === '.' ? '' : dirname($path);
            $there = $lists[$disk.'/'.$folder] ??= Bunny::zone($disk)->list($folder);
            if (($there[basename($path)] ?? null) !== filesize($file) || hash_file('sha256', $file) !== $row->checksum) {
                $row->delete(); // not safe at Bunny after all: copied again with the next move

                return false;
            }

            return @unlink($file);
        });
    }

    /** From the scheduler: finish deletions, and bring over what stayed here while Bunny could not be reached. */
    public function tidy(): void
    {
        LocalCopy::forgetOld();
        foreach (StoredFile::where('delete_pending', true)->oldest('updated_at')->limit(100)->get() as $row) {
            if ($zone = Bunny::zone($row->disk)) {
                $zone->delete($row->path) ? $row->delete() : $row->touch();
            }
        }
        if (Bunny::on() && Bunny::reachable() && Setting::get('bunny_moved_at')) {
            $this->copy(40);
            Setting::get('bunny_freed_at') && $this->free(40);
        }
    }

    private function run(int $seconds, callable $each): array
    {
        $lock = Cache::lock('bunny:mover', $seconds + 330);
        if (! $lock->get()) {
            return ['done' => 0, 'failed' => 'Files are already being moved. Try again in a few minutes.'];
        }
        $until = microtime(true) + $seconds;
        $done = 0;
        try {
            foreach ($this->files() as $args) {
                $each(...$args) && $done++;
                if (microtime(true) > $until) {
                    break;
                }
            }

            return ['done' => $done, 'failed' => null];
        } catch (BunnyException $e) {
            return ['done' => $done, 'failed' => $e->getMessage()];
        } finally {
            $lock->release();
        }
    }

    /** Every file on the hosting that belongs at Bunny. @return iterable<array{0: string, 1: string, 2: string, 3: ?StoredFile}> */
    private function files(): iterable
    {
        foreach (array_keys(Bunny::DISKS) as $disk) {
            $root = config("filesystems.disks.$disk.root");
            if (! Bunny::zone($disk) || ! is_dir($root)) {
                continue;
            }
            $rows = StoredFile::where('disk', $disk)->where('delete_pending', false)->get()->keyBy('path');
            $all = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            $list = []; // the folder changes while we work
            foreach ($all as $f) {
                $f->isFile() && ! $f->isLink() && $list[] = $f->getPathname();
            }
            sort($list);
            foreach ($list as $file) {
                $path = str_replace('\\', '/', substr($file, strlen(rtrim($root, '/\\')) + 1));
                if (HybridAdapter::belongsAtBunny($disk, $path) && is_file($file)) {
                    yield [$disk, $path, $file, $rows[$path] ?? null];
                }
            }
        }
    }

    private function same(string $file, ?StoredFile $row): bool
    {
        clearstatcache(true, $file);

        return $row && $row->size === filesize($file) && $row->updated_at->timestamp >= filemtime($file);
    }

    private function local(string $disk): \League\Flysystem\Local\LocalFilesystemAdapter
    {
        return new \League\Flysystem\Local\LocalFilesystemAdapter(config("filesystems.disks.$disk.root"));
    }
}
