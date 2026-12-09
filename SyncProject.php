<?php

declare(strict_types=1);

namespace App\Vito\Plugins\Cp6\VitoDeployHetrixToolsPlugin;

use App\Models\Plugin as InstalledPlugin;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class SyncProject implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $projectId) {}

    public function handle(Settings $settings, SyncService $sync): void
    {
        if (! InstalledPlugin::query()
            ->where('namespace', Plugin::class)
            ->where('is_installed', true)
            ->where('is_enabled', true)
            ->exists()) {
            return;
        }

        $project = $settings->projects()[$this->projectId] ?? null;
        if ($project !== null) {
            $sync->sync($this->projectId, $project);
        }
    }
}
