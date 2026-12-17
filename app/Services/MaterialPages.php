<?php

namespace App\Services;

use App\Models\Lesson;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * "View online only" materials. The original file is never sent to learners: a staff browser turns it
 * into page images once (resources/js/material-converter.js), and learners get those images one at a
 * time, each stamped with their own details. Pages live on the private disk in material-pages/{key}, which
 * may be at Bunny; the small meta.json always stays on the hosting.
 */
class MaterialPages
{
    /** Formats that can be shown as a flipbook. */
    public const VIEWABLE = ['pdf', 'pptx', 'docx', 'xlsx', 'xls', 'csv', 'jpg', 'jpeg', 'png', 'webp', 'gif'];

    public const MAX_PAGES = 600;

    public static function isViewOnly(array $material): bool
    {
        return (bool) ($material['view_only'] ?? false);
    }

    public static function viewable(string $path): bool
    {
        return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::VIEWABLE, true);
    }

    public static function key(string $path): string
    {
        return sha1($path);
    }

    public function dir(string $path): string
    {
        return storage_path('app/private/material-pages/'.self::key($path));
    }

    /** @return array{status: string, pages?: int, width?: int, height?: int, error?: string} */
    public function meta(string $path): array
    {
        $file = $this->dir($path).'/meta.json';

        return (is_file($file) ? json_decode((string) file_get_contents($file), true) : null) ?: ['status' => 'pending'];
    }

    public function writeMeta(string $path, array $meta): void
    {
        File::ensureDirectoryExists($this->dir($path));
        File::put($this->dir($path).'/meta.json', json_encode($meta), true);
    }

    /** Place of one page on the private disk. */
    public function pageFile(string $path, int $page): string
    {
        return 'material-pages/'.self::key($path).'/'.$page.'.jpg';
    }

    /** Pages already stored without a gap, so an interrupted conversion continues where it stopped. */
    public function storedPages(string $path): int
    {
        $files = array_flip(Storage::disk('local')->files('material-pages/'.self::key($path)));
        $n = 0;
        while (isset($files[$this->pageFile($path, $n + 1)])) {
            $n++;
        }

        return $n;
    }

    /**
     * Every view-only file that still needs its pages made, keyed by file key.
     *
     * @return array<string, array{key: string, path: string, name: string}>
     */
    public function pending(): array
    {
        $out = [];
        foreach ([Lesson::class, Topic::class] as $model) {
            foreach ($model::query()->whereNotNull('materials')->get(['id', 'materials']) as $step) {
                foreach ((array) $step->materials as $m) {
                    $path = $m['path'] ?? null;
                    if (! is_string($path) || ! self::isViewOnly($m) || ! self::viewable($path)
                        || $this->meta($path)['status'] !== 'pending' || ! Storage::disk('local')->exists($path)) {
                        continue;
                    }
                    $out[self::key($path)] = ['key' => self::key($path), 'path' => $path, 'name' => $m['name'] ?? basename($path)];
                }
            }
        }

        return $out;
    }

    /** One page as JPEG bytes with the reader's details repeated across it. */
    public function stampedPage(string $path, int $page, ?User $user): string
    {
        $bytes = (string) Storage::disk('local')->get($this->pageFile($path, $page));
        abort_if($bytes === '', 503, 'The page could not be loaded. Please try again in a minute.');
        $img = $user && setting('protect_watermark', true) ? @imagecreatefromstring($bytes) : false;
        if (! $img) {
            return $bytes;
        }

        $w = imagesx($img);
        $h = imagesy($img);
        $text = $user->name.' · '.$user->email.($user->member_no ? ' · '.$user->member_no : '').' · '.now()->format('Y-m-d H:i');
        $font = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf');
        $size = max(11, (int) round(max($w, $h) / 95));
        // Dark text with a faint light edge stays visible on both white pages and dark slides
        $dark = imagecolorallocatealpha($img, 20, 40, 70, 106);
        $light = imagecolorallocatealpha($img, 255, 255, 255, 100);

        if (function_exists('imagettftext') && is_file($font)) {
            $stepX = (int) (mb_strlen($text) * $size * 0.85);
            $stepY = $size * 13;
            for ($row = 0, $y = $stepY; $y < $h + $stepY * 2; $y += $stepY, $row++) {
                for ($x = -($row % 2) * (int) ($stepX / 2); $x < $w; $x += $stepX) {
                    imagettftext($img, $size, 20, $x + 1, $y + 1, $light, $font, $text);
                    imagettftext($img, $size, 20, $x, $y, $dark, $font, $text);
                }
            }
        } else {
            for ($y = 60; $y < $h; $y += 160) {
                imagestring($img, 5, 20, $y, $text, $dark);
            }
        }

        ob_start();
        imagejpeg($img, null, 82);

        return (string) ob_get_clean();
    }
}
