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
        return response()->view('vito-hetrixtools::dashboard', [
            ...app(SyncService::class)->dashboard($server),
            'server' => $server,
            'backUrl' => route('servers.show', ['server' => $server]),
            'settingsUrl' => $request->user()?->isAdmin()
                ? route(Plugin::SETTINGS_ROUTE, ['project' => $server->project_id])
                : null,
        ])->header('Cache-Control', 'private, no-store');
    }
}
