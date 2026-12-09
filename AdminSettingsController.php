<?php

declare(strict_types=1);

namespace App\Vito\Plugins\Cp6\VitoDeployHetrixToolsPlugin;

use App\Models\Project;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use RuntimeException;
use SensitiveParameter;
use Throwable;

final class AdminSettingsController
{
    public function index(Request $request, Settings $settings): Response
    {
        $projects = Project::query()->orderBy('name')->orderBy('id')->get(['id', 'name']);
        $projectId = $request->query('project');
        $project = match (true) {
            $projectId === null => $projects->first(),
            is_string($projectId) && ctype_digit($projectId) => $projects->firstWhere('id', (int) $projectId),
            default => null,
        };
        $configuration = [];
        $settingsError = null;
        if ($project !== null) {
            try {
                $configuration = $settings->projects()[$project->id] ?? [];
            } catch (RuntimeException $exception) {
                $settingsError = $exception->getMessage();
            }
        }

        return response()->view('vito-hetrixtools::settings', [
            'projects' => $projects,
            'project' => $project,
            'servers' => $project?->servers()->orderBy('name')->get(['id', 'name', 'ip']) ?? collect(),
            'hasToken' => isset($configuration['token']),
            'autoMatch' => $configuration['auto_match'] ?? true,
            'monitors' => $configuration['monitors'] ?? [],
            'remoteMounts' => $configuration['remote_mounts'] ?? [],
            'settingsError' => $settingsError,
            'pluginsUrl' => route('plugins'),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, Settings $settings): RedirectResponse
    {
        abort_if((bool) config('app.demo'), 403);

        $form = $request->only(['project_id', 'auto_match', 'monitors', 'remote_mounts']);
        $validator = Validator::make([...$form, 'token' => $request->input('token')], [
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'token' => ['bail', 'nullable', 'string', static function (string $attribute, #[SensitiveParameter] string $value, Closure $fail): void {
                if (! HetrixClient::isValidToken($value)) {
                    $fail('Enter a valid HetrixTools API key.');
                }
            }],
            'auto_match' => ['sometimes', 'boolean'],
            'monitors' => ['sometimes', 'array'],
            'monitors.*' => ['nullable', 'string', 'regex:/\A[A-Za-z0-9]{32}\z/'],
            'remote_mounts' => ['sometimes', 'array'],
            'remote_mounts.*' => ['bail', 'nullable', 'string', 'max:4096', static function (string $attribute, string $value, Closure $fail): void {
                $paths = SizingReport::mountPaths($value);
                if (count($paths) > 40 || array_filter($paths, fn (string $path): bool => ! Settings::validMountPath($path))) {
                    $fail('Enter up to 40 absolute remote mount paths, one per line.');
                }
            }],
        ], ['monitors.*.regex' => 'Enter a 32-character HetrixTools monitor ID.']);

        $projectId = $request->integer('project_id');
        $redirect = $this->redirect($projectId);
        if ($validator->fails()) {
            return $redirect->withErrors($validator)->withInput($form);
        }

        $data = $validator->validated();
        $monitorUpdates = $data['monitors'] ?? [];
        $remoteUpdates = array_map(fn (?string $value): array => SizingReport::mountPaths($value ?? ''), $data['remote_mounts'] ?? []);
        $project = Project::findOrFail($projectId);
        if (! $this->monitorUpdatesBelongToProject($project, $monitorUpdates + $remoteUpdates)) {
            return $redirect->withErrors(['monitors' => 'Choose servers in the selected project.'])->withInput($form);
        }

        try {
            $settings->saveProject($projectId, $data['token'] ?? null, (bool) ($data['auto_match'] ?? false), $monitorUpdates, $remoteUpdates);
        } catch (InvalidArgumentException $exception) {
            return $redirect->withErrors(['token' => $exception->getMessage()])->withInput($form);
        } catch (Throwable) {
            return $redirect->withErrors(['token' => 'VitoDeploy could not save the HetrixTools settings.'])->withInput($form);
        }

        return $redirect->with('status', 'HetrixTools settings saved. The next scheduled sync will use these settings.');
    }

    public function sync(Request $request, Settings $settings): RedirectResponse
    {
        abort_if((bool) config('app.demo'), 403);

        $validator = Validator::make($request->only('project_id'), [
            'project_id' => ['required', 'integer', 'exists:projects,id'],
        ]);
        $projectId = $request->integer('project_id');
        $redirect = $this->redirect($projectId);
        if ($validator->fails()) {
            return $redirect->withErrors($validator);
        }

        try {
            if (! isset($settings->projects()[$projectId])) {
                return $redirect->withErrors(['sync' => 'Save a HetrixTools API key for this project first.']);
            }

            SyncProject::dispatch($projectId);
        } catch (Throwable) {
            return $redirect->withErrors(['sync' => 'VitoDeploy could not queue the HetrixTools sync.']);
        }

        return $redirect->with('status', 'HetrixTools sync queued.');
    }

    private function monitorUpdatesBelongToProject(Project $project, array $updates): bool
    {
        $ids = array_keys($updates);
        foreach ($ids as $id) {
            if (! is_int($id) || $id < 1) {
                return false;
            }
        }

        return $ids === [] || $project->servers()->whereIn('id', $ids)->count() === count($ids);
    }

    private function redirect(int $projectId): RedirectResponse
    {
        return redirect()->route(Plugin::SETTINGS_ROUTE, $projectId > 0 ? ['project' => $projectId] : []);
    }
}
