<?php

declare(strict_types=1);

namespace App\Vito\Plugins\Cp6\VitoDeployHetrixToolsPlugin;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;

final class HetrixClient
{
    private const API_URL = 'https://api.hetrixtools.com/v3';

    public function __construct(#[SensitiveParameter] private readonly string $token) {}

    public static function isValidMonitorId(string $monitorId): bool
    {
        return preg_match('/\A[A-Za-z0-9]{32}\z/', $monitorId) === 1;
    }

    public static function isValidToken(#[SensitiveParameter] string $token): bool
    {
        return preg_match('/\A[A-Za-z0-9._~+\/-]+=*\z/', $token) === 1;
    }

    /** @return list<array<string, mixed>> */
    public function monitors(): array
    {
        $monitors = [];
        $page = 1;

        do {
            $payload = $this->get('/uptime-monitors', ['per_page' => 100, 'page' => $page]);
            $rows = $payload['monitors'] ?? null;
            $pagination = $payload['meta']['pagination'] ?? null;

            if (! is_array($rows) || ! array_is_list($rows)
                || ! is_array($pagination) || ! array_key_exists('next', $pagination)) {
                throw new HetrixException('HetrixTools returned an invalid uptime monitor list.');
            }

            foreach ($rows as $monitor) {
                if (! is_array($monitor) || ! is_string($monitor['id'] ?? null)
                    || ! self::isValidMonitorId($monitor['id'])) {
                    throw new HetrixException('HetrixTools returned an invalid uptime monitor.');
                }

                $monitors[] = $monitor;
            }

            $nextPage = $pagination['next'];

            if ($nextPage !== null && $nextPage !== $page + 1) {
                throw new HetrixException('HetrixTools returned invalid pagination for the uptime monitor list.');
            }

            $page = $nextPage;
        } while ($page !== null);

        return $monitors;
    }

    /**
     * Fetch the latest agent snapshot and recent samples. An HTTP 404 means
     * metrics are unavailable for this monitor, including when it has no agent.
     *
     * @return array<string, mixed>
     */
    public function metrics(string $monitorId, array $query = []): array
    {
        if (! self::isValidMonitorId($monitorId)) {
            throw new HetrixException('The HetrixTools monitor ID is invalid.');
        }

        $payload = $this->get("/uptime-monitors/{$monitorId}/server-agent/metrics", $query);
        $stats = $payload['stats'] ?? null;

        if (! is_array($stats) || ! array_is_list($stats) || ! is_array($payload['meta'] ?? null)) {
            throw new HetrixException('HetrixTools returned invalid server metrics.');
        }

        return $payload;
    }

    /**
     * @param  array<string, int|string>  $query
     * @return array<string, mixed>
     */
    private function get(string $path, array $query = []): array
    {
        if (! self::isValidToken($this->token)) {
            throw new HetrixException('Set a valid HetrixTools API key before syncing.');
        }

        try {
            $response = Http::acceptJson()
                ->withToken($this->token)
                ->withoutRedirecting()
                ->connectTimeout(5)
                ->timeout(10)
                ->get(self::API_URL.$path, $query);
        } catch (ConnectionException) {
            throw new HetrixException('Could not connect to the HetrixTools API.');
        }

        $status = $response->status();

        if (! $response->successful()) {
            $message = match ($status) {
                400 => 'The HetrixTools API rejected the request.',
                401 => 'The HetrixTools API key was rejected.',
                403 => 'The HetrixTools API key lacks permission for this request.',
                404 => 'HetrixTools could not find the requested resource.',
                429 => 'The HetrixTools API rate limit was reached.',
                500, 502, 503, 504 => 'The HetrixTools API is temporarily unavailable.',
                default => 'The HetrixTools API returned an unexpected HTTP response.',
            };

            $retryAt = null;

            if ($status === 429) {
                $retryAt = max(
                    (int) $response->header('ratelimit-reset-user'),
                    (int) $response->header('ratelimit-reset-endpoint'),
                ) ?: null;
            }

            throw new HetrixException($message, $status, $retryAt);
        }

        $payload = $response->json();

        if (! is_array($payload)) {
            throw new HetrixException('The HetrixTools API returned an invalid response.');
        }

        return $payload;
    }
}
