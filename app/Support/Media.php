<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

class Media
{
    public static function url(?string $path): ?string
    {
        if (! $path) {
            return null;
        }
        if (preg_match('#^(https?:)?//#', $path) || str_starts_with($path, '/')) {
            return $path;
        }

        return Storage::disk('public')->url($path);
    }

    /** Converts a YouTube/Vimeo/Bunny URL to an embeddable URL + provider. */
    public static function embed(?string $url): ?array
    {
        if (! $url) {
            return null;
        }
        if (preg_match('~(?:youtube\.com/(?:watch\?v=|embed/|shorts/)|youtu\.be/)([\w-]{11})~', $url, $m)) {
            return ['provider' => 'youtube', 'id' => $m[1], 'src' => 'https://www.youtube.com/embed/'.$m[1].'?enablejsapi=1&rel=0&modestbranding=1'];
        }
        if (preg_match('~vimeo\.com/(?:video/)?(\d+)(?:/(\w+))?~', $url, $m)) {
            $h = isset($m[2]) ? '&h='.$m[2] : '';

            return ['provider' => 'vimeo', 'id' => $m[1], 'src' => 'https://player.vimeo.com/video/'.$m[1].'?dnt=1'.$h];
        }
        if (preg_match('~(?:iframe|player)\.mediadelivery\.net/(?:embed|play)/(\d+)/([\w-]+)~', $url, $m)) {
            return ['provider' => 'bunny', 'id' => $m[2], 'src' => 'https://iframe.mediadelivery.net/embed/'.$m[1].'/'.$m[2].'?autoplay=false&preload=true'];
        }
        if (preg_match('~\.(mp4|webm|m3u8)(\?|$)~i', $url)) {
            return ['provider' => 'file', 'id' => null, 'src' => $url];
        }

        return ['provider' => 'iframe', 'id' => null, 'src' => $url];
    }
}
