<?php

declare(strict_types=1);

namespace App\Vito\Plugins\Cp6\VitoDeployHetrixToolsPlugin;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use JsonException;
use RuntimeException;
use SensitiveParameter;

final class Settings
{
    /**
     * @return array<int, array{token: string, auto_match: bool, monitors: array<int, string>, remote_mounts: array<int, list<string>>}>
     */
    public function projects(): array
    {
        $path = storage_path('app/hetrixtools.json');
        if (! file_exists($path)) {
            return [];
        }

        $contents = @file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException('VitoDeploy could not read storage/app/hetrixtools.json.');
        }

        try {
            $settings = json_decode($contents, associative: false, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new RuntimeException('storage/app/hetrixtools.json must contain valid JSON.');
        }

        if (! is_object($settings) || ! is_object($settings->projects ?? null)) {
            throw new RuntimeException('HetrixTools configuration must contain a projects object.');
        }

        $projects = [];
        foreach ($settings->projects as $projectId => $project) {
            if (! $this->validId($projectId) || ! is_object($project)) {
                throw new RuntimeException('Each HetrixTools project must be keyed by its numeric VitoDeploy project ID.');
            }

            $token = $this->readToken($project);
            $autoMatch = $project->auto_match ?? true;
            $overrides = $project->monitors ?? (object) [];
            if (! is_string($token) || ! preg_match('/\A[\x21-\x7e]+\z/', $token)
                || ! is_bool($autoMatch) || ! is_object($overrides)) {
                throw new RuntimeException("Check the token, auto_match and monitors settings for VitoDeploy project $projectId.");
            }

            $monitors = [];
            foreach ($overrides as $serverId => $monitorId) {
                if (! $this->validId($serverId) || ! is_string($monitorId) || ! HetrixClient::isValidMonitorId($monitorId)) {
                    throw new RuntimeException("Invalid server ID or HetrixTools monitor ID in VitoDeploy project $projectId.");
                }

                $monitors[(int) $serverId] = $monitorId;
            }

            $remoteMounts = [];
            $mountSettings = $project->remote_mounts ?? (object) [];
            if (! is_object($mountSettings)) {
                throw new RuntimeException("Invalid remote mount settings for VitoDeploy project $projectId.");
            }
            foreach ($mountSettings as $serverId => $paths) {
                if (! $this->validId($serverId) || ! is_array($paths) || ! array_is_list($paths)
                    || count($paths) > 40) {
                    throw new RuntimeException("Invalid remote mount settings for VitoDeploy project $projectId.");
                }
                foreach ($paths as $path) {
                    if (! is_string($path) || ! self::validMountPath($path)) {
                        throw new RuntimeException("Invalid remote mount path for VitoDeploy project $projectId.");
                    }
                }
                $remoteMounts[(int) $serverId] = array_values(array_unique($paths));
            }
            $projects[(int) $projectId] = ['token' => $token, 'auto_match' => $autoMatch, 'monitors' => $monitors, 'remote_mounts' => $remoteMounts];
        }

        return $projects;
    }

    /**
     * @param  array<int, ?string>  $monitorUpdates
     * @param  array<int, list<string>>  $remoteUpdates
     */
    public function saveProject(
        int $projectId,
        #[SensitiveParameter] ?string $token,
        bool $autoMatch,
        array $monitorUpdates,
        array $remoteUpdates = [],
    ): void {
        Cache::lock('vito-hetrixtools:settings', 30)->block(5, function () use ($projectId, $token, $autoMatch, $monitorUpdates, $remoteUpdates): void {
            $projects = $this->projects();
            $current = $projects[$projectId] ?? [];
            $token ??= $current['token'] ?? null;
            if ($token === null) {
                throw new InvalidArgumentException('Enter a HetrixTools API key for this project.');
            }

            $monitors = array_filter(array_replace($current['monitors'] ?? [], $monitorUpdates), static fn (?string $id): bool => $id !== null);
            $remoteMounts = array_filter(array_replace($current['remote_mounts'] ?? [], $remoteUpdates));
            $projects[$projectId] = ['token' => $token, 'auto_match' => $autoMatch, 'monitors' => $monitors, 'remote_mounts' => $remoteMounts];
            $encrypted = array_map(static fn (#[SensitiveParameter] array $project): array => [
                'encrypted_token' => Crypt::encryptString($project['token']),
                'auto_match' => $project['auto_match'],
                'monitors' => (object) $project['monitors'],
                'remote_mounts' => (object) $project['remote_mounts'],
            ], $projects);

            $path = storage_path('app/hetrixtools.json');
            File::ensureDirectoryExists(dirname($path));
            $contents = json_encode(['projects' => (object) $encrypted], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
            File::replace($path, $contents.PHP_EOL, 0600);
        });
    }

    private function readToken(object $project): mixed
    {
        if (! property_exists($project, 'encrypted_token')) {
            return $project->token ?? null;
        }

        try {
            if (is_string($project->encrypted_token)) {
                return Crypt::decryptString($project->encrypted_token);
            }
        } catch (DecryptException) {
            // Use the same error for unreadable and malformed encrypted values.
        }

        throw new RuntimeException('VitoDeploy could not decrypt the HetrixTools API key.');
    }

    public static function validMountPath(string $path): bool
    {
        return strlen($path) <= 256 && preg_match('/[\x00-\x1F\x7F]/', $path) === 0
            && (str_starts_with($path, '/') || preg_match('~\A[A-Za-z]:|^\x5c{2}~', $path) === 1);
    }

    private function validId(string $id): bool
    {
        $number = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $number !== false && (string) $number === $id;
    }
}
