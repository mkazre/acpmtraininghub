<?php

namespace App\Services\Bunny;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Bunny Storage's own HTTP interface: https://bunny.net/docs/storage/http */
class StorageZone
{
    public function __construct(private string $host, private string $zone, private string $password) {}

    /** @param  resource  $stream  can be rewound */
    public function put(string $path, $stream, string $sha256, ?string $mime = null): void
    {
        for ($try = 1; ; $try++) {
            rewind($stream);
            // The request closes what it sends, and we may need the stream again
            $body = \GuzzleHttp\Psr7\Utils::streamFor($this->copy($stream));
            try {
                $res = $this->http(300)->withHeaders(['Checksum' => strtoupper($sha256)])->withBody($body, $mime ?: 'application/octet-stream')->put($this->url($path));
                if ($res->successful()) {
                    return;
                }
                $error = $this->explain($res);
            } catch (ConnectionException) {
                $res = null;
                $error = 'Bunny could not be reached.';
            }
            if ($try >= 2 || ($res && $res->status() < 500 && $res->status() !== 429)) {
                throw new BunnyException($error);
            }
            usleep(400000);
        }
    }

    /** @return resource a temporary file, at its start */
    public function get(string $path)
    {
        $file = tempnam(sys_get_temp_dir(), 'bny');
        try {
            $res = $this->http(180)->retry(2, 400, fn ($e) => $e instanceof ConnectionException, throw: false)->sink($file)->get($this->url($path));
            if (! $res->successful()) {
                throw new BunnyException($res->status() === 404 ? 'The file is not at Bunny.' : $this->explain($res));
            }
            $out = fopen('php://temp/maxmemory:2097152', 'w+b');
            $in = fopen($file, 'rb');
            stream_copy_to_stream($in, $out);
            fclose($in);
            rewind($out);

            return $out;
        } catch (ConnectionException) {
            throw new BunnyException('Bunny could not be reached.');
        } finally {
            @unlink($file);
        }
    }

    /** True when it is gone, also when it was not there. */
    public function delete(string $path): bool
    {
        if (trim($path, '/') === '') {
            return false; // never the whole zone
        }
        try {
            $res = $this->http(30)->delete($this->url($path));

            return $res->successful() || $res->status() === 404;
        } catch (ConnectionException) {
            return false;
        }
    }

    /** @return array<string, int> file name => size, for one folder */
    public function list(string $folder): array
    {
        try {
            $res = $this->http(60)->acceptJson()->get($this->url($folder.'/'));
        } catch (ConnectionException) {
            throw new BunnyException('Bunny could not be reached.');
        }
        if ($res->status() === 404) {
            return [];
        }
        if (! $res->successful() || ! is_array($res->json())) {
            throw new BunnyException($this->explain($res));
        }

        return collect($res->json())->reject(fn ($f) => $f['IsDirectory'] ?? false)->mapWithKeys(fn ($f) => [(string) $f['ObjectName'] => (int) $f['Length']])->all();
    }

    private function http(int $seconds): PendingRequest
    {
        return Http::withHeaders(['AccessKey' => $this->password])->connectTimeout(6)->timeout($seconds);
    }

    private function url(string $path): string
    {
        // A slash at the end means the folder
        return 'https://'.$this->host.'/'.rawurlencode($this->zone).rtrim('/'.self::encode($path), '/').(str_ends_with($path, '/') ? '/' : '');
    }

    public static function encode(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', trim($path, '/'))));
    }

    private function copy($stream)
    {
        $copy = fopen('php://temp/maxmemory:2097152', 'w+b');
        stream_copy_to_stream($stream, $copy);
        rewind($copy);

        return $copy;
    }

    private function explain(Response $res): string
    {
        return match (true) {
            $res->status() === 401 => 'Bunny refused the password. Check the zone name, the password and the region of the zone "'.$this->zone.'".',
            $res->status() === 429 => 'Bunny asks us to slow down. Try again in a minute.',
            $res->status() >= 500 => 'Bunny has a problem at the moment (error '.$res->status().').',
            default => 'Bunny did not accept the request (error '.$res->status().').',
        };
    }
}
