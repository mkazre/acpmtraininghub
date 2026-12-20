<?php

namespace App\Services\Bunny;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** ACPM's library at Bunny Stream: https://bunny.net/docs/stream/http-api */
class VideoLibrary
{
    private const API = 'https://video.bunnycdn.com';

    /** Highest quality => the versions Bunny makes. Lower ones are kept for slow connections. */
    public const QUALITY = ['480' => '240p,360p,480p', '720' => '240p,360p,480p,720p', '1080' => '240p,360p,480p,720p,1080p'];

    public const ALL = ['240p', '360p', '480p', '720p', '1080p', '1440p', '2160p'];

    public const STATUS = [0 => 'Waiting for the file', 1 => 'Uploaded', 2 => 'Being prepared', 3 => 'Being prepared', 4 => 'Ready', 5 => 'Failed', 6 => 'Upload failed', 7 => 'Being prepared', 8 => 'Being prepared'];

    public static function id(): string
    {
        return (string) setting('bunny_library_id');
    }

    public static function ready(): bool
    {
        return self::id() !== '' && Bunny::secret('bunny_stream_key') !== '';
    }

    /** Highest quality learners may get, from Settings. */
    public static function quality(): string
    {
        $q = (string) setting('video_quality', '720');

        return isset(self::QUALITY[$q]) ? $q : '720';
    }

    public static function link(string $guid): string
    {
        return 'https://iframe.mediadelivery.net/embed/'.self::id().'/'.$guid;
    }

    /** Extra part of the player address, which lets only people on our pages play the video, for a limited time. */
    public static function token(string $library, string $guid, int $hours = 12): string
    {
        $key = $library === self::id() ? Bunny::secret('bunny_stream_token_key') : '';
        $until = now()->addHours($hours)->timestamp;

        return $key === '' ? '' : '&token='.hash('sha256', $key.$guid.$until).'&expires='.$until;
    }

    /** Makes an empty video and signs an upload straight from the browser, so the file does not pass through the hosting. */
    public function startUpload(string $title): array
    {
        $guid = (string) ($this->call('POST', '/videos', ['title' => $title])['guid'] ?? '');
        if ($guid === '') {
            throw new BunnyException('Bunny did not start the upload.');
        }
        $until = now()->addHours(24)->timestamp;

        return [
            'endpoint' => self::API.'/tusupload', 'url' => self::link($guid),
            'headers' => [
                'AuthorizationSignature' => hash('sha256', self::id().Bunny::secret('bunny_stream_key').$until.$guid), 'AuthorizationExpire' => (string) $until,
                'LibraryId' => self::id(), 'VideoId' => $guid, 'EnabledResolutions' => self::QUALITY[self::quality()],
            ],
        ];
    }

    /** Asks Bunny to download a video from another website itself, so it does not pass through the hosting. Bunny does not say which video it made. */
    public function fetch(string $url, string $title, array $headers = []): void
    {
        $res = $this->call('POST', '/videos/fetch', array_filter(['url' => $url, 'title' => $title, 'headers' => $headers ?: null]));
        if (array_key_exists('success', $res) && ! $res['success']) {
            throw new BunnyException('Bunny did not accept the link: '.($res['message'] ?? 'no reason given').'.');
        }
    }

    /** @return array{total: int, items: list<array>} */
    public function videos(int $page = 1, int $perPage = 25, ?string $search = null): array
    {
        $res = $this->call('GET', '/videos?'.http_build_query(array_filter(['page' => $page, 'itemsPerPage' => $perPage, 'search' => $search, 'orderBy' => 'date'])));

        return ['total' => (int) ($res['totalItems'] ?? 0), 'items' => array_values((array) ($res['items'] ?? []))];
    }

    public function delete(string $guid): void
    {
        $this->call('DELETE', '/videos/'.rawurlencode($guid));
    }

    /** Versions of this video above the chosen quality; none when a video would be left with nothing to play. */
    public static function tooHigh(array $video): array
    {
        $has = array_filter(explode(',', (string) ($video['availableResolutions'] ?? '')));
        $allowed = explode(',', self::QUALITY[self::quality()]);

        return array_intersect($has, $allowed) ? array_values(array_diff(array_intersect($has, self::ALL), $allowed)) : [];
    }

    /** Removes the versions above the chosen quality. They cannot be made again without uploading the video again. */
    public function lower(array $video): bool
    {
        $remove = self::tooHigh($video);
        if (! $remove || (int) ($video['status'] ?? 0) !== 4) {
            return false;
        }
        $this->call('POST', '/videos/'.rawurlencode($video['guid']).'/resolutions/cleanup?'.http_build_query(['resolutionsToDelete' => implode(',', $remove)]));

        return true;
    }

    private function call(string $method, string $path, array $body = []): array
    {
        if (! self::ready()) {
            throw new BunnyException('Add the video library under System, Bunny first.');
        }
        try {
            $res = Http::withHeaders(['AccessKey' => Bunny::secret('bunny_stream_key')])->acceptJson()->connectTimeout(6)->timeout(30)
                ->send($method, self::API.'/library/'.rawurlencode(self::id()).$path, $body ? ['json' => $body] : []);
        } catch (ConnectionException) {
            throw new BunnyException('Bunny could not be reached.');
        }
        if (! $res->successful()) {
            throw new BunnyException(match ($res->status()) {
                401, 403 => 'Bunny refused the video library key. Check the library ID and the API key.',
                404 => 'Bunny does not know this video or library.',
                422 => 'Bunny could not download the video from the other website.',
                429 => 'Bunny is busy with other videos. It will be tried again.',
                default => 'Bunny answered with error '.$res->status().'.',
            });
        }

        return (array) $res->json();
    }
}
