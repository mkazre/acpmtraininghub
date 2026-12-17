<?php

namespace App\Support;

use App\Services\Bunny\VideoLibrary;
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
            return ['provider' => 'bunny', 'id' => $m[2], 'src' => 'https://iframe.mediadelivery.net/embed/'.$m[1].'/'.$m[2].'?autoplay=false&preload=false&levelCap=true'.VideoLibrary::token($m[1], $m[2])];
        }
        if (preg_match('~\.(mp4|webm|m3u8)(\?|$)~i', $url)) {
            return ['provider' => 'file', 'id' => null, 'src' => $url];
        }

        return ['provider' => 'iframe', 'id' => null, 'src' => $url];
    }

    /** Only services and files the programme page can play; anything else would show an unknown site in a frame. */
    public static function playable(?string $url): bool
    {
        $embed = self::embed($url);

        return $embed !== null && $embed['provider'] !== 'iframe' && ! preg_match('~\.m3u8(\?|$)~i', (string) $url);
    }

    /**
     * One video slide: {type, provider, src, poster}. The player is only loaded when the visitor presses play.
     *
     * @return array{type: string, provider: string, src: string, poster: ?string, caption: ?string}|null
     */
    public static function videoSlide(?string $url, ?string $file, ?string $poster = null, ?string $caption = null): ?array
    {
        if ($file) {
            return ['type' => 'video', 'provider' => 'file', 'src' => self::url($file), 'poster' => self::url($poster), 'caption' => $caption];
        }
        if (! self::playable($url)) {
            return null;
        }
        $embed = self::embed($url);
        $src = match ($embed['provider']) {
            'youtube' => 'https://www.youtube-nocookie.com/embed/'.$embed['id'].'?autoplay=1&rel=0&modestbranding=1&playsinline=1',
            'vimeo' => $embed['src'].'&autoplay=1',
            'bunny' => str_replace('autoplay=false', 'autoplay=true', $embed['src']),
            default => $embed['src'],
        };
        $poster = self::url($poster) ?? ($embed['provider'] === 'youtube' ? 'https://i.ytimg.com/vi/'.$embed['id'].'/hqdefault.jpg' : null);

        return ['type' => 'video', 'provider' => $embed['provider'], 'src' => $src, 'poster' => $poster, 'caption' => $caption];
    }
}
