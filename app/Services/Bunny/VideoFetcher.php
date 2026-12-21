<?php

namespace App\Services\Bunny;

use App\Models\VideoFetch;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Has Bunny download lesson videos from another website, then puts them in their lessons.
 * Bunny's fetch does not say which video it creates, so the video is found again by its title.
 */
class VideoFetcher
{
    /** Pages of the Contracts on Demand player, whose video needs the visitor cookie the page hands out. */
    private const WATCH_PAGE = '~^https://(www\.)?fh\.co\.za/cod/documents/das/watch/\d+-[a-f0-9]+/?$~';

    private const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

    public function __construct(private VideoLibrary $library) {}

    public static function canFetch(string $url): bool
    {
        return (bool) preg_match(self::WATCH_PAGE, $url) || (bool) preg_match('~^https://[^\s]+\.(mp4|mov|m4v|webm)(\?\S*)?$~i', $url);
    }

    /** Sends what is waiting and looks after what Bunny is fetching. Run by the cron job and by the buttons. */
    public function tick(int $send = 5): void
    {
        if (! VideoLibrary::ready()) {
            return;
        }
        foreach (VideoFetch::where('status', 'sent')->get() as $fetch) {
            $this->check($fetch);
        }
        foreach (VideoFetch::where('status', 'waiting')->oldest('id')->take($send)->get() as $fetch) {
            $this->send($fetch);
        }
    }

    public function send(VideoFetch $fetch): void
    {
        $fetch->increment('tries');
        try {
            [$url, $headers] = $this->source($fetch->source_url);
            $this->library->fetch($url, $fetch->title, $headers);
            $fetch->update(['status' => 'sent', 'sent_at' => now(), 'message' => null, 'guid' => null]);
        } catch (BunnyException $e) {
            $busy = str_contains($e->getMessage(), 'busy');
            $fetch->update(['status' => $busy || $fetch->tries < 3 ? 'waiting' : 'failed', 'message' => $e->getMessage()]);
        }
    }

    public function check(VideoFetch $fetch): void
    {
        try {
            $video = $this->find($fetch);
        } catch (BunnyException $e) {
            $fetch->update(['message' => $e->getMessage()]);

            return;
        }
        $status = (int) ($video['status'] ?? -1);
        if ($video) {
            $fetch->guid = $video['guid'];
        }
        if ($status === 4) {
            $this->attach($fetch, $video);
        } elseif (in_array($status, [5, 6], true)) {
            $fetch->fill(['status' => 'failed', 'message' => 'Bunny could not prepare the video. Delete it under Learning, Videos and send it again.'])->save();
        } elseif (! $video && $fetch->sent_at && $fetch->sent_at->lt(now()->subHours(6))) {
            $fetch->fill(['status' => 'failed', 'message' => 'Bunny did not fetch the video within 6 hours.'])->save();
        } else {
            $fetch->fill(['message' => $video ? (VideoLibrary::STATUS[$status] ?? 'Being prepared').(in_array($status, [2, 3]) ? ' '.(int) ($video['encodeProgress'] ?? 0).'%' : '') : 'Bunny is downloading it'])->save();
        }
    }

    /** The newest video with this title that Bunny made after it was asked. */
    private function find(VideoFetch $fetch): ?array
    {
        if ($fetch->guid) {
            foreach ($this->library->videos(1, 100, $fetch->title)['items'] as $v) {
                if ($v['guid'] === $fetch->guid) {
                    return $v;
                }
            }
        }
        $since = $fetch->sent_at?->copy()->subMinutes(10);

        return collect($this->library->videos(1, 100, $fetch->title)['items'])
            ->filter(fn ($v) => trim((string) ($v['title'] ?? '')) === trim($fetch->title))
            ->filter(fn ($v) => ! $since || empty($v['dateUploaded']) || Carbon::parse($v['dateUploaded'])->gte($since))
            ->sortByDesc('dateUploaded')->first();
    }

    private function attach(VideoFetch $fetch, array $video): void
    {
        $lesson = $fetch->lesson;
        $lesson->update(['video_url' => VideoLibrary::link($video['guid']), 'video_duration_seconds' => ((int) ($video['length'] ?? 0)) ?: $lesson->video_duration_seconds]);
        try {
            $this->library->lower($video); // keeps to the quality chosen in Settings
        } catch (BunnyException) {
            // the video plays anyway; Learning, Videos can lower it later
        }
        $course = $lesson->course;
        $fetch->fill(['status' => 'done', 'message' => null])->save();
        $waiting = VideoFetch::where('status', '!=', 'done')->whereIn('lesson_id', $course?->lessons()->pluck('id') ?? [])->exists(); // publish only when every video of the course is in
        if ($fetch->publish_when_ready && $course && $course->status === 'draft' && ! $waiting) {
            $course->update(['status' => 'published', 'published_at' => $course->published_at ?? now()]);
        }
    }

    /** @return array{0: string, 1: array<string, string>} the address Bunny downloads and the headers it must send */
    private function source(string $url): array
    {
        if (! preg_match(self::WATCH_PAGE, $url)) {
            return [$url, []];
        }
        try {
            $page = Http::withUserAgent(self::BROWSER)->connectTimeout(8)->timeout(30)->get($url);
        } catch (ConnectionException) {
            throw new BunnyException('The video website could not be reached.');
        }
        if (! $page->successful() || ! preg_match('~data-path="(https://[^"]+/watch/stream/[^"]+)"~', $page->body(), $m)) {
            throw new BunnyException('The video website did not show a video on that page.');
        }
        $cookies = collect($page->cookies()->toArray())->map(fn ($c) => $c['Name'].'='.$c['Value'])->implode('; ');

        return [html_entity_decode($m[1]), array_filter(['Cookie' => $cookies, 'Referer' => $url, 'User-Agent' => self::BROWSER])];
    }
}
