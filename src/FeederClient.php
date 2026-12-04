<?php

declare(strict_types=1);

namespace Digitalku\Modules\Feeder;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * Neo Feeder web service client: POST {url}/ws/live2.php with {act, token, ...}.
 *
 * Credentials come from Settings → Feeder (password stored encrypted). The token
 * from GetToken is cached encrypted and renewed once when Feeder rejects it.
 * Nothing here writes to the application log; error messages carry only the
 * action name and Feeder's error description.
 */
class FeederClient
{
    public const TOKEN_CACHE = 'dk-feeder:token';

    /** Feeder error codes meaning "token invalid / expired". */
    private const TOKEN_ERRORS = [100, 104, 105];

    public function __construct(private Cache $cache) {}

    public function configured(): bool
    {
        return filled(setting('feeder.connection.url')) && filled(setting('feeder.connection.username')) && filled(setting('feeder.connection.password'));
    }

    public function endpoint(): string
    {
        $url = rtrim((string) setting('feeder.connection.url'), '/');

        return str_ends_with($url, '.php') ? $url : $url.'/ws/live2.php';
    }

    /**
     * Call an action; returns the "data" part of the answer.
     *
     * @param  array<string, mixed>  $params
     * @return array<mixed>
     */
    public function call(string $act, array $params = []): array
    {
        $answer = $this->post(['act' => $act, 'token' => $this->token()] + $params, $act);
        if (in_array((int) ($answer['error_code'] ?? 0), self::TOKEN_ERRORS, true)) {
            $this->forgetToken();
            $answer = $this->post(['act' => $act, 'token' => $this->token()] + $params, $act);
        }
        $this->assertOk($answer, $act);
        $data = $answer['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    /**
     * Read rows (Get* actions).
     *
     * @return list<array<string, mixed>>
     */
    public function get(string $act, string $filter = '', int $limit = 0): array
    {
        $rows = $this->call($act, array_filter(['filter' => $filter, 'limit' => $limit ?: null], fn ($v) => $v !== null && $v !== ''));

        return array_values(array_filter($rows, 'is_array'));
    }

    /** Checks the connection and credentials; returns the Feeder version text when available. */
    public function test(): string
    {
        $this->forgetToken();
        $data = $this->call('GetProfilPT');
        $row = is_array($data[0] ?? null) ? $data[0] : [];

        return trim((string) ($row['nama_perguruan_tinggi'] ?? ''));
    }

    public function forgetToken(): void
    {
        $this->cache->forget(self::TOKEN_CACHE);
    }

    private function token(): string
    {
        $cached = $this->cache->get(self::TOKEN_CACHE);
        if (is_string($cached) && $cached !== '') {
            return Crypt::decryptString($cached);
        }
        if (! $this->configured()) {
            throw new FeederException(__('feeder::feeder.err.not_configured'), connection: true);
        }

        $answer = $this->post(['act' => 'GetToken', 'username' => (string) setting('feeder.connection.username'), 'password' => (string) setting('feeder.connection.password')], 'GetToken');
        $this->assertOk($answer, 'GetToken', connection: true);
        $token = (string) (is_array($answer['data'] ?? null) ? ($answer['data']['token'] ?? '') : '');
        if ($token === '') {
            throw new FeederException(__('feeder::feeder.err.no_token'), connection: true);
        }
        $this->cache->put(self::TOKEN_CACHE, Crypt::encryptString($token), now()->addMinutes(50));

        return $token;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function post(array $payload, string $act): array
    {
        try {
            $response = Http::acceptJson()->asJson()->timeout((int) config('dk-feeder.timeout', 60))->post($this->endpoint(), $payload);
        } catch (ConnectionException) {
            throw new FeederException(__('feeder::feeder.err.unreachable', ['act' => $act]), connection: true);
        }
        $json = $response->json();
        if (! $response->successful() || ! is_array($json)) {
            throw new FeederException(__('feeder::feeder.err.http', ['act' => $act, 'status' => $response->status()]), connection: true);
        }

        return $json;
    }

    /** @param  array<string, mixed>  $answer */
    private function assertOk(array $answer, string $act, bool $connection = false): void
    {
        $code = (int) ($answer['error_code'] ?? 0);
        if ($code !== 0) {
            $desc = mb_substr(trim((string) ($answer['error_desc'] ?? '')), 0, 500);
            throw new FeederException(__('feeder::feeder.err.feeder', ['act' => $act, 'code' => $code, 'desc' => $desc]), $connection || in_array($code, self::TOKEN_ERRORS, true));
        }
    }
}
