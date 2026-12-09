<?php

declare(strict_types=1);

namespace App\Vito\Plugins\Cp6\VitoDeployHetrixToolsPlugin;

final class MonitorIndex
{
    private array $byId = [];

    private array $byAddress = [];

    public function __construct(array $monitors)
    {
        foreach ($monitors as $monitor) {
            $id = $monitor['id'];
            $this->byId[$id] = $monitor;

            $target = match ($monitor['type'] ?? null) {
                'ping', 'service', 'smtp' => $monitor['target'] ?? null,
                'heartbeat' => ($monitor['heartbeat_type'] ?? null) === 'server_agent'
                    ? ($monitor['resolve_address'] ?? null)
                    : null,
                default => null,
            };
            $address = self::address($target);
            if ($address !== null) {
                $this->byAddress[$address][$id] = $monitor;
            }
        }
    }

    /**
     * @return array{0: ?array, 1: ?string}
     */
    public function find(?string $serverAddress, ?string $monitorId, bool $autoMatch): array
    {
        if ($monitorId !== null) {
            return isset($this->byId[$monitorId])
                ? [$this->byId[$monitorId], null]
                : [null, 'The configured monitor ID was not found in this project’s HetrixTools account.'];
        }

        if (! $autoMatch) {
            return [null, 'Set a monitor ID for this server in the plugin configuration.'];
        }

        $address = self::address($serverAddress);
        $matches = $address === null ? [] : ($this->byAddress[$address] ?? []);

        return match (count($matches)) {
            0 => [null, 'No monitor matched the server’s public IP. Set a monitor ID to link this server.'],
            1 => [reset($matches), null],
            default => [null, 'Several monitors matched the server’s public IP. Set a monitor ID to choose one.'],
        };
    }

    public static function address(mixed $value): ?string
    {
        if (! is_string($value) || filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false) {
            return null;
        }

        return inet_ntop(inet_pton($value));
    }
}
