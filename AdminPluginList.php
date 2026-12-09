<?php

declare(strict_types=1);

namespace App\Vito\Plugins\Cp6\VitoDeployHetrixToolsPlugin;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

final class AdminPluginList
{
    public const SCRIPT_ROUTE = 'vito-hetrixtools.configure-button';

    private const SCRIPT_PATH = __DIR__.'/assets/admin-plugins.js';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET')
            || ! $request->user()?->isAdmin()
            || ! Route::has(Plugin::SETTINGS_ROUTE)
            || ! is_file(self::SCRIPT_PATH)) {
            return $next($request);
        }

        // Load the plugin's script on the stock admin document, including the
        // first Plugins visit after enabling it from an Inertia tab.
        if ($request->header('X-Inertia')) {
            $request->session()->reflash();

            return Inertia::location($request->fullUrl());
        }

        $response = $next($request);
        if (! $response->isOk() || ! str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            return $response;
        }

        $html = $response->getContent();
        if (! is_string($html) || ($bodyEnd = strripos($html, '</body>')) === false) {
            return $response;
        }

        $script = sprintf(
            '<script defer src="%s" data-hetrixtools-settings-url="%s" data-hetrixtools-plugin-namespace="%s"></script>',
            e(route(self::SCRIPT_ROUTE)),
            e(route(Plugin::SETTINGS_ROUTE)),
            e(Plugin::class),
        );
        $response->setContent(substr_replace($html, $script, $bodyEnd, 0));
        $response->headers->remove('Content-Length');

        return $response;
    }

    public function script(): BinaryFileResponse
    {
        abort_unless(is_file(self::SCRIPT_PATH), 404);

        return response()->file(self::SCRIPT_PATH, [
            'Content-Type' => 'application/javascript; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ])->setPrivate();
    }
}
