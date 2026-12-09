<?php

declare(strict_types=1);

namespace App\Vito\Plugins\Cp6\VitoDeployHetrixToolsPlugin;

use App\Models\Server;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class DashboardController
{
    public function __invoke(Request $request, Server $server): Response
    {
        $sync = app(SyncService::class);
        $dashboard = $sync->dashboard($server);
        $days = match ($request->query('sizing')) {
            '7' => 7,
            '30' => 30,
            default => null,
        };
        $sizing = $days === null ? [] : $sync->sizing($server, $days, $dashboard);
        $remoteMounts = [];
        if ($days !== null && $dashboard['configured']) {
            try {
                $project = app(Settings::class)->projects()[$server->project_id] ?? [];
                $remoteMounts = $project['remote_mounts'][$server->id] ?? [];
            } catch (\RuntimeException) {
                // An unreadable configuration is already indicated by the dashboard.
            }
        }

        return response()->view('vito-hetrixtools::dashboard', [
            ...$dashboard,
            ...$sizing,
            'sizingDays' => $days,
            'remoteMounts' => $remoteMounts,
            'monitoringUrl' => route(Plugin::DASHBOARD_ROUTE, ['server' => $server]),
            'server' => $server,
            'backUrl' => route('servers.show', ['server' => $server]),
            'settingsUrl' => $request->user()?->isAdmin()
                ? route(Plugin::SETTINGS_ROUTE, ['project' => $server->project_id])
                : null,
        ])->header('Cache-Control', 'private, no-store');
    }
}
