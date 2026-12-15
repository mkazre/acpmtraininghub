<?php

namespace App\Services\GlueUp;

use App\Models\Setting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * Glue Up open API v2 (https://glueup.apidog.io). Every request carries an "a" header:
 * v=1.0;k=PUBLIC;ts=MILLISECONDS;d=HMAC-SHA256(METHOD + PUBLIC + 1.0 + ts, PRIVATE).
 */
class GlueUpClient
{
    private const VERSION = '1.0';

    public const PAGE = 100;

    public function publicKey(): string
    {
        return (string) setting('glueup_public_key', '');
    }

    private function privateKey(): string
    {
        $stored = (string) setting('glueup_private_key', '');

        return $stored === '' ? '' : (string) rescue(fn () => Crypt::decryptString($stored), '', false);
    }

    public static function storePrivateKey(string $key): void
    {
        Setting::put('glueup_private_key', Crypt::encryptString($key));
    }

    public function configured(): bool
    {
        return $this->publicKey() !== '' && $this->privateKey() !== '';
    }

    public function authHeader(string $method, ?int $ts = null): string
    {
        $ts ??= (int) (microtime(true) * 1000);
        $digest = hash_hmac('sha256', strtoupper($method).$this->publicKey().self::VERSION.$ts, $this->privateKey());

        return 'v='.self::VERSION.';k='.$this->publicKey().';ts='.$ts.';d='.$digest;
    }

    /** @return array{value: mixed, total: ?int} */
    public function request(string $method, string $path, array $data = [], ?string $token = null): array
    {
        if (! $this->configured()) {
            throw new GlueUpException('The Glue Up keys have not been added yet.');
        }

        $http = Http::acceptJson()->asJson()->timeout(25)->connectTimeout(10)->withHeaders(array_filter([
            'a' => $this->authHeader($method),
            'requestOrganizationId' => (string) setting('glueup_organization_id', ''),
            'token' => $token,
        ]));
        $url = rtrim((string) config('services.glueup.base_url'), '/').$path;

        try {
            $response = strtoupper($method) === 'GET' ? $http->get($url, $data) : $http->send($method, $url, ['json' => $data ?: new \stdClass]);
        } catch (ConnectionException) {
            throw new GlueUpException('Glue Up could not be reached. Please try again in a few minutes.');
        }

        $json = (array) $response->json();
        // The documentation shows answers both inside "data" and at the top level
        $body = isset($json['data']) && is_array($json['data']) ? $json['data'] : $json;
        $errors = (array) ($body['errors'] ?? []);

        if ($response->failed() || $errors) {
            $messages = collect($errors)->flatMap(fn ($e) => is_array($e) ? (array) ($e['messages'] ?? []) : [$e])->filter()->implode(' ');
            throw new GlueUpException($messages ?: 'Glue Up answered with error '.$response->status().'.', $response->status());
        }

        return ['value' => array_key_exists('value', $body) ? $body['value'] : $body, 'total' => $body['metadata']['pagination']['total'] ?? null];
    }

    /** Every record of a paged list. Throws rather than returning half a list. */
    public function all(string $path, array $query): array
    {
        $rows = [];
        for ($offset = 0; $offset < 100000; $offset += self::PAGE) {
            $page = $this->request('POST', $path, $query + ['offset' => $offset, 'limit' => self::PAGE]);
            $value = $page['value'];
            if (! is_array($value) || ! array_is_list($value)) {
                throw new GlueUpException('Glue Up sent an answer in an unexpected format.');
            }
            array_push($rows, ...$value);
            if (count($value) < self::PAGE || ($page['total'] !== null && count($rows) >= $page['total'])) {
                break;
            }
        }

        return $rows;
    }

    /** Signs a person in to Glue Up and returns their session token. */
    public function login(string $email, string $password): string
    {
        // md5 is what Glue Up's API asks for; the connection itself is encrypted
        $session = $this->request('POST', '/user/session', ['email' => ['value' => $email], 'passphrase' => ['value' => md5($password)]]);
        $token = (string) ($session['value']['token'] ?? '');

        return $token !== '' ? $token : throw new GlueUpException('Glue Up did not return a session.');
    }

    /** The signed-in person: email, names and whether Glue Up has verified the address. */
    public function person(string $token): array
    {
        $user = (array) ($this->request('GET', '/user/snapshot/en', [], $token)['value']['user'] ?? []);

        return [
            'email' => strtolower(trim((string) ($user['email']['value'] ?? ''))),
            'first_name' => trim((string) ($user['givenName'] ?? '')),
            'last_name' => trim((string) ($user['familyName'] ?? '')),
            'verified' => ($user['verified'] ?? false) === true,
        ];
    }

    /** A one-time link that opens a Glue Up page with the person already signed in. */
    public function signedInLink(string $token, string $path): ?string
    {
        $value = $this->request('GET', '/user/redirect/token', [
            'new_broker' => 'php_'.$this->publicKey(), 'timestamp' => (int) (microtime(true) * 1000), 'redirect_url' => $path,
        ], $token)['value'];
        $link = (string) ($value['redirect'] ?? '');
        $host = (string) parse_url($link, PHP_URL_HOST);

        return str_starts_with($link, 'https://') && ($host === 'glueup.com' || str_ends_with($host, '.glueup.com')) ? $link : null;
    }
}
