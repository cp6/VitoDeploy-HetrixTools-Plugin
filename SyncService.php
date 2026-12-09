<?php

declare(strict_types=1);

namespace App\Vito\Plugins\Cp6\VitoDeployHetrixToolsPlugin;

use App\Models\Server;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

final class SyncService
{
    private const CACHE_SECONDS = 7 * 24 * 60 * 60;

    private const STALE_SECONDS = 15 * 60;

    private const THROTTLED = 'HetrixTools rate limited requests. Sync will retry after the rate limit resets.';

    public function __construct(private readonly Settings $settings) {}

    public function dashboard(Server $server): array
    {
        $snapshot = null;
        $configured = false;
        $stale = false;

        try {
            $project = $this->settings->projects()[$server->project_id] ?? null;
        } catch (RuntimeException) {
            $error = 'HetrixTools configuration could not be loaded. Contact your VitoDeploy administrator.';

            return compact('snapshot', 'error', 'configured', 'stale');
        }

        if ($project === null) {
            $error = null;

            return compact('snapshot', 'error', 'configured', 'stale');
        }

        $configured = true;
        $cached = Cache::get($this->serverKey($server, $project), []);
        $snapshot = $cached['snapshot'] ?? null;
        $error = Cache::get($this->projectKey($server->project_id, $project).':error') ?? ($cached['error'] ?? null);
        $stale = $snapshot !== null
            && ($error !== null || $snapshot['synced_at'] <= now()->timestamp - self::STALE_SECONDS);

        return compact('snapshot', 'error', 'configured', 'stale');
    }

    public function sizing(Server $server, int $days, array $dashboard): array
    {
        $report = null;
        $snapshot = $dashboard['snapshot'] ?? [];
        $monitor = $snapshot['monitor']['id'] ?? null;

        if (($dashboard['error'] ?? null) !== null || ! is_string($monitor)
            || ! is_array($snapshot['metrics'] ?? null)) {
            $reportError = 'A linked HetrixTools agent and a successful sync are needed for sizing reports.';

            return compact('report', 'reportError');
        }

        try {
            $project = $this->settings->projects()[$server->project_id] ?? null;
        } catch (RuntimeException) {
            $project = null;
        }
        // Do not request history under a different token/assignment if settings changed.
        if ($project === null
            || (Cache::get($this->serverKey($server, $project), [])['snapshot']['monitor']['id'] ?? null) !== $monitor) {
            $reportError = 'Monitoring settings changed. Wait for the next sync before reopening the report.';

            return compact('report', 'reportError');
        }

        $range = SizingReport::range($days, now()->timestamp);
        $key = $this->serverKey($server, $project).":sizing:v1:$monitor:$days:".$range['to'];
        $report = Cache::get($key);
        if ($report !== null) {
            return ['report' => $report, 'reportError' => null];
        }

        $rateKey = 'vito-hetrixtools:rate:'.hash('sha256', $project['token']);
        $lock = Cache::lock($this->serverKey($server, $project).':sizing-lock', 60);
        if (! $lock->get()) {
            $reportError = 'A sizing report is already loading. Reopen it in a moment.';

            return compact('report', 'reportError');
        }

        $reportError = null;
        try {
            $report = Cache::get($key);
            if ($report === null) {
                if (Cache::has($rateKey)) {
                    throw new HetrixException('HetrixTools is rate limiting requests. Try again after the limit resets.');
                }

                $client = new HetrixClient($project['token']);
                $batches = [];
                foreach ($range['windows'] as [$from, $to]) {
                    $payload = $client->metrics($monitor, ['from' => $from, 'to' => $to, 'interval' => $range['interval']]);
                    $history = $payload['meta']['history'] ?? [];
                    if (($history['interval'] ?? null) !== $range['interval']
                        || ($history['from'] ?? null) !== $from || ($history['to'] ?? null) !== $to) {
                        throw new HetrixException('HetrixTools returned an unexpected history window. Please try again.');
                    }

                    $batches[] = $payload['stats'];
                }

                $report = SizingReport::summarize($range, $batches);
                Cache::put($key, $report, 3600);
            }
        } catch (HetrixException $exception) {
            $reportError = $this->apiError($exception, $rateKey);
        } finally {
            $lock->release();
        }

        return compact('report', 'reportError');
    }

    /**
     * @return array{synced: int, unmatched: int, metrics_failed: int, status: ?string, error: ?string}
     */
    public function sync(int $projectId, #[\SensitiveParameter] array $project): array
    {
        $result = ['synced' => 0, 'unmatched' => 0, 'metrics_failed' => 0, 'status' => null, 'error' => null];
        $lock = Cache::lock("vito-hetrixtools:sync:$projectId", 60 * 60);
        if (! $lock->get()) {
            $result['status'] = 'A sync is already running.';

            return $result;
        }

        try {
            $projectKey = $this->projectKey($projectId, $project);
            $servers = Server::query()->where('project_id', $projectId)->get();
            if ($servers->isEmpty()) {
                Cache::forget($projectKey.':error');
                $result['status'] = 'No VitoDeploy servers found.';

                return $result;
            }

            $rateKey = 'vito-hetrixtools:rate:'.hash('sha256', $project['token']);
            $client = new HetrixClient($project['token']);
            try {
                if (Cache::has($rateKey)) {
                    throw new HetrixException(self::THROTTLED);
                }
                $index = new MonitorIndex($client->monitors());
            } catch (HetrixException $exception) {
                $result['error'] = $this->apiError($exception, $rateKey);
                Cache::put($projectKey.':error', $result['error'], self::CACHE_SECONDS);
                if (in_array($exception->getCode(), [401, 403], true)) {
                    foreach ($servers as $server) {
                        Cache::forget($this->serverKey($server, $project));
                    }
                }

                return $result;
            }

            Cache::forget($projectKey.':error');
            $assignments = [];
            $addresses = $servers->countBy(fn (Server $server): string => MonitorIndex::address($server->ip) ?? '');
            foreach ($servers as $server) {
                $key = $this->serverKey($server, $project);
                $override = $project['monitors'][$server->id] ?? null;
                $address = MonitorIndex::address($server->ip);
                if ($override === null && $project['auto_match'] && $address !== null && $addresses[$address] > 1) {
                    Cache::put($key, ['error' => 'Several VitoDeploy servers share this public IP. Set a monitor ID to link this server.'], self::CACHE_SECONDS);
                    $result['unmatched']++;

                    continue;
                }

                [$monitor, $error] = $index->find($server->ip, $override, $project['auto_match']);
                if ($monitor === null) {
                    Cache::put($key, ['error' => $error], self::CACHE_SECONDS);
                    $result['unmatched']++;

                    continue;
                }

                $previous = Cache::get($key, [])['snapshot'] ?? [];
                $assignments[] = [
                    'key' => $key,
                    'monitor' => $monitor,
                    'previous' => ($previous['monitor']['id'] ?? null) === $monitor['id'] ? $previous : [],
                ];
            }

            // Give monitors skipped by a previous rate limit the first requests this time.
            usort($assignments, fn (array $a, array $b): int => ($a['previous']['metrics_checked_at'] ?? 0) <=> ($b['previous']['metrics_checked_at'] ?? 0));
            $metricsByMonitor = [];
            foreach ($assignments as ['key' => $key, 'monitor' => $monitor, 'previous' => $previous]) {
                $id = $monitor['id'];
                $metricsByMonitor[$id] ??= $this->fetchMetrics($client, $monitor, $rateKey);
                $reading = $metricsByMonitor[$id];
                $snapshot = [
                    'synced_at' => now()->timestamp,
                    'monitor' => $this->monitorFields($monitor),
                    'metrics' => $reading['keep_previous'] ? ($previous['metrics'] ?? null) : $reading['metrics'],
                    'metrics_error' => $reading['error'],
                    'metrics_checked_at' => $reading['checked_at'] ?? ($previous['metrics_checked_at'] ?? null),
                ];
                Cache::put($key, ['snapshot' => $snapshot], self::CACHE_SECONDS);
                $result['synced']++;
                $result['metrics_failed'] += (int) $reading['failed'];
            }

            return $result;
        } finally {
            $lock->release();
        }
    }

    private function fetchMetrics(HetrixClient $client, array $monitor, string $rateKey): array
    {
        $reading = ['metrics' => null, 'error' => null, 'checked_at' => null, 'keep_previous' => false, 'failed' => false];
        if (($monitor['has_agent'] ?? false) !== true || ($monitor['heartbeat_type'] ?? null) === 'cron_job') {
            $reading['error'] = 'This monitor needs a HetrixTools server monitoring agent to collect resource metrics.';

            return $reading;
        }

        if (Cache::has($rateKey)) {
            $reading['error'] = self::THROTTLED;
            $reading['keep_previous'] = $reading['failed'] = true;

            return $reading;
        }

        try {
            $reading['metrics'] = $this->metricFields($client->metrics($monitor['id']));
            $reading['checked_at'] = now()->timestamp;
        } catch (HetrixException $exception) {
            $missing = $exception->getCode() === 404;
            $reading['error'] = $missing ? 'HetrixTools has no server-agent metrics for this monitor yet.' : $this->apiError($exception, $rateKey);
            $reading['checked_at'] = $exception->getCode() === 429 ? null : now()->timestamp;
            $reading['keep_previous'] = ! in_array($exception->getCode(), [401, 403], true);
            $reading['failed'] = ! $missing;
        }

        return $reading;
    }

    private function apiError(HetrixException $exception, string $rateKey): string
    {
        if ($exception->getCode() === 429) {
            $seconds = max(60, ($exception->retryAt ?? 0) - now()->timestamp);
            Cache::put($rateKey, true, $seconds);

            return self::THROTTLED;
        }

        return $exception->getMessage();
    }

    private function monitorFields(array $monitor): array
    {
        $fields = $this->fields($monitor, ['id', 'name', 'type', 'target', 'uptime_status', 'monitor_status', 'uptime', 'last_check']);
        if (($fields['type'] ?? null) === 'website' && is_string($fields['target'] ?? null)) {
            $host = parse_url($fields['target'], PHP_URL_HOST);
            $fields['target'] = is_string($host) ? $host : null;
        }

        return $fields;
    }

    private function metricFields(array $metrics): array
    {
        $stats = $this->rows($metrics['stats'] ?? [], ['timestamp', 'cpu', 'ram', 'disk', 'swap', 'iowait', 'net_in', 'net_out', 'load_1', 'load_5', 'load_15']);
        $stats = array_values(array_filter($stats, fn (array $sample): bool => is_numeric($sample['timestamp'] ?? null)));
        usort($stats, fn (array $a, array $b): int => $b['timestamp'] <=> $a['timestamp']);

        return [
            'system' => $this->fields($metrics['system'] ?? [], ['uptime']),
            'memory' => $this->fields($metrics['memory'] ?? [], ['ram_size', 'swap_size']),
            'meta' => $this->fields($metrics['meta'] ?? [], ['last_updated']),
            'stats' => array_slice($stats, 0, 60),
            'disk' => ['disks' => $this->rows($metrics['disk']['disks'] ?? [], ['mount', 'size', 'used', 'available', 'usage_percent', 'io_read', 'io_write'])],
            'network_interfaces' => $this->rows($metrics['network_interfaces'] ?? [], ['name', 'net_in', 'net_out']),
        ];
    }

    private function fields(mixed $data, array $fields): array
    {
        if (! is_array($data)) {
            return [];
        }

        return array_filter(
            array_intersect_key($data, array_flip($fields)),
            fn (mixed $value): bool => is_scalar($value) || $value === null,
        );
    }

    private function rows(mixed $data, array $fields): array
    {
        return is_array($data)
            ? array_values(array_filter(array_map(fn (mixed $row): array => $this->fields($row, $fields), $data)))
            : [];
    }

    private function projectKey(int $projectId, #[\SensitiveParameter] array $project): string
    {
        return 'vito-hetrixtools:v1:'.$projectId.':'.hash('sha256', $project['token']);
    }

    private function serverKey(Server $server, #[\SensitiveParameter] array $project): string
    {
        $identity = implode('|', [$server->ip, (int) $project['auto_match'], $project['monitors'][$server->id] ?? '']);

        return $this->projectKey($server->project_id, $project).":server:$server->id:".hash('sha256', $identity);
    }
}
