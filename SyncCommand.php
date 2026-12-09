<?php

declare(strict_types=1);

namespace App\Vito\Plugins\Cp6\VitoDeployHetrixToolsPlugin;

use Illuminate\Console\Command;
use RuntimeException;

final class SyncCommand extends Command
{
    protected $signature = 'hetrixtools:sync {--project= : Sync only this VitoDeploy project ID}';

    protected $description = 'Sync VitoDeploy server uptime and resource metrics from HetrixTools';

    public function handle(Settings $settings, SyncService $sync): int
    {
        try {
            $projects = $settings->projects();
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $selected = $this->option('project');
        if ($selected !== null) {
            if (! isset($projects[$selected])) {
                $this->error('This VitoDeploy project ID is not configured in storage/app/hetrixtools.json.');

                return self::FAILURE;
            }

            $projects = [(int) $selected => $projects[$selected]];
        }

        if ($projects === []) {
            $this->info('Add a project to storage/app/hetrixtools.json to enable HetrixTools sync.');

            return self::SUCCESS;
        }

        $failed = false;
        foreach ($projects as $projectId => $project) {
            $result = $sync->sync($projectId, $project);
            if ($result['error'] !== null) {
                $this->error("Project $projectId: {$result['error']}");
                $failed = true;

                continue;
            }

            if ($result['status'] !== null) {
                $this->info("Project $projectId: {$result['status']}");

                continue;
            }

            $this->line("Project $projectId: {$result['synced']} synced, {$result['unmatched']} unmatched, {$result['metrics_failed']} with metrics errors.");
            $failed = $failed || $result['metrics_failed'] > 0;
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
