<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>HetrixTools settings · VitoDeploy</title>
    <style>
        :root {
            color-scheme: light dark;
            --canvas: #f5f7fb;
            --surface: #fff;
            --text: #17233d;
            --muted: #53617a;
            --line: #dce4ef;
            --control-line: #8b99b3;
            --accent: #355cd4;
            --button: #355cd4;
            --button-text: #fff;
            --good-text: #166147;
            --good-bg: #d9f5e8;
            --bad-text: #971d3b;
            --bad-bg: #fce3e9;
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --canvas: #111827;
                --surface: #1a2435;
                --text: #eef3fc;
                --muted: #adbcd5;
                --line: #35425a;
                --control-line: #73819b;
                --accent: #9aafff;
                --button: #9aafff;
                --button-text: #15234d;
                --good-text: #9deccf;
                --good-bg: #173d33;
                --bad-text: #ffb5c7;
                --bad-bg: #512736;
            }
        }
        *, *::before, *::after { box-sizing: border-box; }
        body { margin: 0; background: var(--canvas); color: var(--text); font: 1rem/1.5 system-ui, sans-serif; }
        main { width: min(100% - 2rem, 55rem); margin: 0 auto; padding: 2rem 0 3rem; }
        h1, h2, h3, p { margin: 0; }
        h1 { font-size: clamp(1.85rem, 4vw, 2.7rem); line-height: 1.12; }
        h2 { font-size: 1.25rem; overflow-wrap: anywhere; }
        h3 { font-size: 1rem; }
        a { color: var(--accent); text-underline-offset: 0.2em; }
        :focus-visible { outline: 2px solid var(--accent); outline-offset: 4px; }
        .back { display: inline-flex; gap: 0.5rem; align-items: center; margin-bottom: 1.5rem; }
        .panel { margin-top: 1.25rem; padding: clamp(1rem, 2.5vw, 1.5rem); border: 1px solid var(--line); border-radius: 0.85rem; background: var(--surface); }
        .subtext { color: var(--muted); font-size: 0.9rem; }
        .notice { margin-top: 1rem; padding: 0.75rem 1rem; border-radius: 0.6rem; }
        .notice.success { background: var(--good-bg); color: var(--good-text); }
        .notice.error { background: var(--bad-bg); color: var(--bad-text); }
        .inline-error { margin-top: 0.4rem; color: var(--bad-text); font-size: 0.9rem; }
        .field { display: grid; gap: 0.35rem; }
        label { font-size: 0.95rem; font-weight: 650; }
        select, input[type=password], input[type=text] { min-width: 0; width: 100%; padding: 0.55rem 0.65rem; border: 1px solid var(--control-line); border-radius: 0.45rem; background: var(--surface); color: var(--text); font: inherit; }
        [aria-invalid=true] { border-color: var(--bad-text) !important; }
        input[type=checkbox] { width: 1.15rem; height: 1.15rem; margin: 0; accent-color: var(--button); }
        .checkbox { display: inline-flex; gap: 0.6rem; align-items: center; width: fit-content; }
        button { padding: 0.55rem 0.85rem; border: 1px solid var(--control-line); border-radius: 0.45rem; background: var(--surface); color: var(--text); cursor: pointer; font: inherit; font-weight: 650; white-space: nowrap; }
        button.primary { border-color: var(--button); background: var(--button); color: var(--button-text); }
        button:hover { border-color: var(--accent); }
        button.primary:hover { filter: brightness(0.92); }
        .controls { display: flex; flex-wrap: wrap; align-items: center; gap: 0.65rem; }
        .controls select { width: min(100%, 24rem); }
        .settings { display: grid; gap: 1.25rem; margin-top: 1rem; }
        .settings input[type=password] { max-width: 31rem; }
        .monitors { border-top: 1px solid var(--line); padding-top: 1rem; }
        .monitors > .subtext { margin-top: 0.25rem; }
        .server-fields { display: grid; gap: 0.9rem 1.25rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 17rem), 1fr)); margin-top: 1rem; }
        .server-name, .server-ip { overflow-wrap: anywhere; }
        .actions { padding-top: 1rem; border-top: 1px solid var(--line); }
    </style>
</head>
<body>
<main>
    <header>
        <a class="back" href="{{ $pluginsUrl }}"><span aria-hidden="true">←</span> Back to plugins</a>
        <h1>HetrixTools settings</h1>
    </header>

    @if (session('status'))
        <p class="notice success" role="status">{{ session('status') }}</p>
    @endif
    @if ($settingsError)
        <p class="notice error" role="alert">{{ $settingsError }}</p>
    @endif
    @error('project_id')
        <p class="notice error" role="alert">{{ $message }}</p>
    @enderror
    @error('sync')
        <p class="notice error" role="alert">{{ $message }}</p>
    @enderror

    <section class="panel" aria-label="Choose a project">
        @if ($projects->isEmpty())
            <p class="subtext">Create a VitoDeploy project before setting up HetrixTools.</p>
        @else
            <form class="field" method="get" action="{{ route('vito-hetrixtools.settings') }}">
                <label for="project">VitoDeploy project</label>
                <div class="controls">
                    <select name="project" id="project" required>
                        <option value="" @selected(!$project) disabled>Select a project</option>
                        @foreach ($projects as $option)
                            <option value="{{ $option->id }}" @selected($project?->id === $option->id)>{{ $option->name }}</option>
                        @endforeach
                    </select>
                    <button type="submit">Open project</button>
                </div>
            </form>
        @endif
    </section>

    @if ($project)
        <section class="panel" aria-labelledby="project-heading">
            <h2 id="project-heading">{{ $project->name }}</h2>
            <form class="settings" method="post" action="{{ route('vito-hetrixtools.settings.save') }}">
                @csrf
                <input type="hidden" name="project_id" value="{{ $project->id }}">

                <div class="field">
                    <label for="hetrix-token">HetrixTools API v3 token</label>
                    <input id="hetrix-token" type="password" name="token" autocomplete="new-password" spellcheck="false"
                        aria-describedby="token-hint @error('token') token-error @enderror" @error('token') aria-invalid="true" @enderror @required(!$hasToken)>
                    <p class="subtext" id="token-hint">
                        @if ($hasToken)
                            A token is configured. Leave this field blank to keep it.
                        @else
                            Enter a token with permission to read uptime monitors and agent metrics.
                        @endif
                    </p>
                    @error('token') <p class="inline-error" id="token-error">{{ $message }}</p> @enderror
                </div>

                <div class="field">
                    <input type="hidden" name="auto_match" value="0">
                    <label class="checkbox" for="auto-match">
                        <input id="auto-match" type="checkbox" name="auto_match" value="1" @checked(in_array(old('auto_match', $autoMatch), [true, 1, '1'], true))
                            aria-describedby="auto-match-hint @error('auto_match') auto-match-error @enderror" @error('auto_match') aria-invalid="true" @enderror>
                        Match monitors automatically by server IP
                    </label>
                    <p class="subtext" id="auto-match-hint">Automatic matching applies to servers without a monitor ID below.</p>
                    @error('auto_match') <p class="inline-error" id="auto-match-error">{{ $message }}</p> @enderror
                </div>

                <section class="monitors" aria-labelledby="monitors-heading">
                    <h3 id="monitors-heading">Server monitor IDs</h3>
                    @if ($servers->isEmpty())
                        <p class="subtext">This project has no servers.</p>
                    @else
                        <p class="subtext" id="monitor-hint">Enter a HetrixTools monitor ID to explicitly link a server. Leave the field blank to use the automatic matching setting.</p>
                        @error('monitors') <p class="inline-error" role="alert">{{ $message }}</p> @enderror
                        <div class="server-fields">
                            @foreach ($servers as $server)
                                @php
                                    $field = 'monitors.'.$server->id;
                                    $monitorId = old($field, $monitors[$server->id] ?? '');
                                @endphp
                                <div class="field">
                                    <label class="server-name" for="monitor-{{ $server->id }}">{{ $server->name }}</label>
                                    @if ($server->ip)
                                        <p class="subtext server-ip" id="ip-{{ $server->id }}">{{ $server->ip }}</p>
                                    @endif
                                    <input id="monitor-{{ $server->id }}" type="text" name="monitors[{{ $server->id }}]" value="{{ is_string($monitorId) ? $monitorId : '' }}"
                                        autocomplete="off" spellcheck="false" aria-describedby="monitor-hint @if ($server->ip) ip-{{ $server->id }} @endif @error($field) monitor-error-{{ $server->id }} @enderror"
                                        @error($field) aria-invalid="true" @enderror>
                                    @error($field) <p class="inline-error" id="monitor-error-{{ $server->id }}">{{ $message }}</p> @enderror
                                    @php
                                        $mountField = 'remote_mounts.'.$server->id;
                                        $mountValue = old($mountField, implode("\n", $remoteMounts[$server->id] ?? []));
                                    @endphp
                                    <details @if ($errors->has($mountField) || $mountValue) open @endif>
                                        <summary>Remote mounts (optional)</summary>
                                        <label for="remote-mounts-{{ $server->id }}">One exact mount path per line</label>
                                        <textarea id="remote-mounts-{{ $server->id }}" name="remote_mounts[{{ $server->id }}]"
                                            rows="2" maxlength="4096" placeholder="/mnt/hdd" spellcheck="false">{{ is_string($mountValue) ? $mountValue : '' }}</textarea>
                                        <p class="subtext">Labels these mounts as remote in sizing reports. This does not change the server.</p>
                                        @error($mountField) <p class="inline-error">{{ $message }}</p> @enderror
                                    </details>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </section>

                <div class="controls actions">
                    <button class="primary" type="submit">Save settings</button>
                    @if ($hasToken)
                        <button type="submit" form="sync-project">Sync now</button>
                    @endif
                </div>
            </form>
            @if ($hasToken)
                <form id="sync-project" method="post" action="{{ route('vito-hetrixtools.settings.sync') }}">
                    @csrf
                    <input type="hidden" name="project_id" value="{{ $project->id }}">
                </form>
            @endif
        </section>
    @endif
</main>
</body>
</html>
