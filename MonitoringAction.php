<?php

declare(strict_types=1);

namespace App\Vito\Plugins\Cp6\VitoDeployHetrixToolsPlugin;

use App\DTOs\DynamicField;
use App\DTOs\DynamicForm;
use App\ServerFeatures\Action;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Inertia\Inertia;

final class MonitoringAction extends Action
{
    public function name(): string
    {
        return 'view';
    }

    public function active(): bool
    {
        return true;
    }

    public function form(): DynamicForm
    {
        return DynamicForm::make([
            DynamicField::make('dashboard')
                ->alert()
                ->description('See this server’s uptime and resource usage.')
                ->link('Open HetrixTools dashboard', $this->dashboardUrl()),
        ]);
    }

    public function handle(Request $request): void
    {
        throw new HttpResponseException(Inertia::location($this->dashboardUrl()));
    }

    private function dashboardUrl(): string
    {
        return route(Plugin::DASHBOARD_ROUTE, ['server' => $this->server]);
    }
}
