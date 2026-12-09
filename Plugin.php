<?php

declare(strict_types=1);

namespace App\Vito\Plugins\Cp6\VitoDeployHetrixToolsPlugin;

use App\Http\Controllers\Admin\PluginController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Plugins\AbstractPlugin;
use App\Plugins\RegisterCommand;
use App\Plugins\RegisterServerFeature;
use App\Plugins\RegisterServerFeatureAction;
use App\Plugins\RegisterViews;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Routing\Events\Routing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;

final class Plugin extends AbstractPlugin
{
    public const DASHBOARD_ROUTE = 'vito-hetrixtools.dashboard';

    public const SETTINGS_ROUTE = 'vito-hetrixtools.settings';

    protected string $name = 'HetrixTools Monitoring';

    protected string $description = 'Sync HetrixTools uptime and resource usage for VitoDeploy servers.';

    public function boot(): void
    {
        RegisterViews::make('vito-hetrixtools')->path(__DIR__.'/views')->register();

        RegisterServerFeature::make('hetrixtools')
            ->label('HetrixTools Monitoring')
            ->description('See uptime and resource usage from HetrixTools.')
            ->register();

        RegisterServerFeatureAction::make('hetrixtools', 'view')
            ->label('View monitoring')
            ->handler(MonitoringAction::class)
            ->register();

        $this->registerRoutes();

        Event::listen(RouteMatched::class, static function (RouteMatched $event): void {
            $route = $event->route;
            if ($route->getName() === 'plugins'
                && $route->getActionName() === PluginController::class.'@index'
                && ! in_array(AdminPluginList::class, $route->middleware(), true)) {
                $route->middleware(AdminPluginList::class);
            }
        });

        if (app()->runningInConsole()) {
            RegisterCommand::make(SyncCommand::class)->register();

            app(Schedule::class)->command('hetrixtools:sync')
                ->everyFiveMinutes()
                ->withoutOverlapping()
                ->runInBackground();
        }
    }

    private function registerRoutes(): void
    {
        // Register at request time so Vito's route cache never keeps the
        // plugin routes after it is disabled.
        Event::listen(Routing::class, static function (): void {
            if (Route::has(self::DASHBOARD_ROUTE)) {
                return;
            }

            Route::middleware(['web', 'auth', 'has-project', 'can:view,server'])
                ->get('/servers/{server}/hetrixtools', [
                    'as' => self::DASHBOARD_ROUTE,
                    'uses' => DashboardController::class,
                ])
                ->withoutMiddleware(HandleInertiaRequests::class);

            Route::middleware(['web', 'auth', 'must-be-admin'])
                ->withoutMiddleware(HandleInertiaRequests::class)
                ->prefix('admin/plugins/hetrixtools')
                ->name('vito-hetrixtools.')
                ->group(static function (): void {
                    Route::get('/', ['as' => 'settings', 'uses' => AdminSettingsController::class.'@index']);
                    Route::post('/', ['as' => 'settings.save', 'uses' => AdminSettingsController::class.'@save']);
                    Route::post('/sync', ['as' => 'settings.sync', 'uses' => AdminSettingsController::class.'@sync']);
                    Route::get('/configure-button.js', ['as' => 'configure-button', 'uses' => AdminPluginList::class.'@script']);
                });
        });
    }
}
