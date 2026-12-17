<?php

namespace App\Services\Bunny;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

/** ACPM's Bunny details, from System, Bunny. Passwords and keys are stored encrypted. */
class Bunny
{
    public const SECRETS = ['bunny_private_password', 'bunny_public_password', 'bunny_stream_key', 'bunny_stream_token_key'];

    /** Our two Laravel disks => the Bunny storage zone behind them. */
    public const DISKS = ['local' => 'private', 'public' => 'public'];

    public const HOSTS = [
        'jh.storage.bunnycdn.com' => 'Johannesburg', 'storage.bunnycdn.com' => 'Frankfurt', 'uk.storage.bunnycdn.com' => 'London', 'se.storage.bunnycdn.com' => 'Stockholm',
        'ny.storage.bunnycdn.com' => 'New York', 'la.storage.bunnycdn.com' => 'Los Angeles', 'br.storage.bunnycdn.com' => 'São Paulo', 'sg.storage.bunnycdn.com' => 'Singapore', 'syd.storage.bunnycdn.com' => 'Sydney',
    ];

    public static function secret(string $key): string
    {
        $value = setting($key);

        return $value ? (string) rescue(fn () => Crypt::decryptString($value), '', false) : '';
    }

    public static function storeSecret(string $key, string $value): void
    {
        Setting::put($key, Crypt::encryptString(trim($value)));
    }

    /** The zone behind one of our disks, or null when it has not been set up. */
    public static function zone(string $disk): ?StorageZone
    {
        $kind = self::DISKS[$disk] ?? null;
        $name = $kind ? (string) setting("bunny_{$kind}_zone") : '';
        $host = $kind ? (string) setting("bunny_{$kind}_host", 'jh.storage.bunnycdn.com') : '';
        $password = $kind && $name !== '' ? self::secret("bunny_{$kind}_password") : '';
        if ($password === '' || ! isset(self::HOSTS[$host]) || ($kind === 'public' && ! self::cdn())) {
            return null;
        }

        return new StorageZone($host, $name, $password);
    }

    /** Address of the public pull zone, such as https://acpm-media.b-cdn.net */
    public static function cdn(): ?string
    {
        $host = (string) setting('bunny_cdn_host');

        return $host !== '' ? 'https://'.$host : null;
    }

    /** New files go to Bunny. Files that are already there stay readable when this is off. */
    public static function on(): bool
    {
        return (bool) setting('bunny_on', false);
    }

    /** After a failure, new files stay on the hosting for two minutes instead of making everyone wait. */
    public static function reachable(): bool
    {
        return ! Cache::has('bunny:down');
    }

    public static function failed(\Throwable $e): void
    {
        Cache::put('bunny:down', true, 120);
        \App\Support\AlertHooks::storageFailed($e->getMessage());
        rescue(fn () => report($e), null, false);
    }

    /** Settings changed: build the disks again with the new details. */
    public static function refresh(): void
    {
        Cache::forget('bunny:down');
        Storage::forgetDisk(array_keys(self::DISKS));
    }
}
