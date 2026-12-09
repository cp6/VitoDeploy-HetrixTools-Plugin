<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $server->name }} · HetrixTools monitoring</title>
    <style>
        :root {
            color-scheme: light dark;
            --canvas: #f5f7fb;
            --surface: #fff;
            --text: #17233d;
            --muted: #53617a;
            --line: #dce4ef;
            --accent: #355cd4;
            --track: #e8edf6;
            --good-text: #166147;
            --good-bg: #d9f5e8;
            --bad-text: #971d3b;
            --bad-bg: #fce3e9;
            --warn-text: #714800;
            --warn-bg: #fff0c9;
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --canvas: #111827;
                --surface: #1a2435;
                --text: #eef3fc;
                --muted: #adbcd5;
                --line: #35425a;
                --accent: #9aafff;
                --track: #2d3950;
                --good-text: #9deccf;
                --good-bg: #173d33;
                --bad-text: #ffb5c7;
                --bad-bg: #512736;
                --warn-text: #ffdc8c;
                --warn-bg: #49391f;
            }
        }
        *, *::before, *::after { box-sizing: border-box; }
        body { margin: 0; background: var(--canvas); color: var(--text); font: 1rem/1.5 system-ui, sans-serif; }
        main { width: min(100% - 2rem, 72rem); margin: 0 auto; padding: 2rem 0 3rem; }
        h1, h2, h3, p, dl { margin: 0; }
        h1 { font-size: clamp(1.85rem, 4vw, 2.7rem); line-height: 1.12; overflow-wrap: anywhere; }
        h2 { font-size: 1.2rem; }
        h3 { font-size: 0.9rem; font-weight: 600; }
        a { color: var(--accent); text-underline-offset: 0.2em; }
        :focus-visible { outline: 2px solid var(--accent); outline-offset: 4px; }
        .back { display: inline-flex; gap: 0.5rem; align-items: center; margin-bottom: 1.5rem; }
        .navigation { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0.5rem 1rem; }
        .provider { margin-top: 0.5rem; color: var(--muted); }
        .panel, .metric { border: 1px solid var(--line); border-radius: 0.85rem; background: var(--surface); }
        .panel { margin-top: 1.25rem; padding: clamp(1rem, 2.5vw, 1.5rem); }
        .section-heading { display: flex; align-items: baseline; justify-content: space-between; flex-wrap: wrap; gap: 0.5rem 1rem; margin-bottom: 1rem; }
        .reading-meta, .empty, .monitor-target, dt { color: var(--muted); font-size: 0.9rem; }
        .monitor-name, .monitor-target { overflow-wrap: anywhere; }
        .monitor-name { font-weight: 650; }
        .monitor-target { margin-top: 0.2rem; }
        .status { white-space: nowrap; color: var(--muted); background: var(--track); padding: 0.25rem 0.65rem; border-radius: 999px; font-size: 0.85rem; font-weight: 700; }
        .status.up { color: var(--good-text); background: var(--good-bg); }
        .status.down { color: var(--bad-text); background: var(--bad-bg); }
        .status.warning { color: var(--warn-text); background: var(--warn-bg); }
        .notice { border-radius: 0.6rem; background: var(--warn-bg); color: var(--warn-text); padding: 0.75rem 1rem; margin-top: 1rem; }
        .details { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 10rem), 1fr)); gap: 1rem; margin-top: 1rem; border-top: 1px solid var(--line); padding-top: 1rem; }
        dd { margin: 0.2rem 0 0; font-weight: 650; font-variant-numeric: tabular-nums; }
        .metrics { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr)); gap: 0.75rem; }
        .notice + .metrics { margin-top: 1rem; }
        .metric { padding: 0.9rem 1rem; }
        .metric-value { margin: 0.3rem 0; font-size: 1.4rem; font-weight: 650; font-variant-numeric: tabular-nums; }
        .trend { display: flex; align-items: flex-end; gap: 1px; height: 2rem; margin-top: 0.75rem; border-bottom: 1px solid var(--track); }
        .trend span { flex: 1; height: var(--height, 0); min-width: 0; background: var(--accent); border-radius: 2px 2px 0 0; }
        .table-scroll { overflow-x: auto; }
        table { border-collapse: collapse; width: 100%; font-variant-numeric: tabular-nums; font-size: 0.9rem; }
        th, td { text-align: right; white-space: nowrap; padding: 0.65rem 0.75rem; border-bottom: 1px solid var(--line); }
        thead th { color: var(--muted); font-weight: 650; }
        tr > :first-child { text-align: left; padding-left: 0; }
        tr > :last-child { padding-right: 0; }
        tbody tr:last-child > * { border-bottom: none; }
        .sizing-options { display: flex; gap: 0.5rem; }
        .sizing-options a { display: inline-block; border: 1px solid var(--line); padding: 0.3rem 0.75rem; border-radius: 0.5rem; }
        .sizing-options a[aria-current] { background: var(--track); font-weight: 700; }
        .sizing-mounts { margin-top: 1rem; }
        .table-scroll + .reading-meta { margin-top: 0.4rem; }
    </style>
</head>
<body>
@php
    $monitor = $snapshot['monitor'] ?? [];
    $metrics = $snapshot['metrics'] ?? [];
    $samples = $metrics['stats'] ?? [];
    $latest = $samples[0] ?? [];
    $sampleTime = $latest['timestamp'] ?? $metrics['meta']['last_updated'] ?? null;
    $sampleIsStale = is_numeric($sampleTime) && now()->timestamp - (int) $sampleTime > 900;
    $disks = $metrics['disk']['disks'] ?? [];
    $interfaces = $metrics['network_interfaces'] ?? [];
    [$statusLabel, $statusClass] = match ($monitor['monitor_status'] ?? null) {
        'paused' => ['Paused', 'warning'],
        'disabled' => ['Disabled', 'warning'],
        'maint', 'maint_dnd' => ['Maintenance', 'warning'],
        'active' => match ($monitor['uptime_status'] ?? null) {
            'up' => ['Up', 'up'],
            'down' => ['Down', 'down'],
            default => ['Unknown', ''],
        },
        default => ['Unknown', ''],
    };
    $percent = static fn ($value, int $digits = 1): string => is_numeric($value)
        ? number_format((float) $value, $digits).'%' : '—';
    $bytes = static function ($value, bool $rate = false): string {
        if (!is_numeric($value) || (float) $value < 0) {
            return '—';
        }

        $value = (float) $value;
        foreach (['B', 'KiB', 'MiB', 'GiB', 'TiB', 'PiB'] as $unit) {
            if ($value < 1024 || $unit === 'PiB') {
                return number_format($value, $unit === 'B' ? 0 : 1).' '.$unit.($rate ? '/s' : '');
            }
            $value /= 1024;
        }
    };
    $duration = static function ($value): string {
        if (!is_numeric($value) || (int) $value < 0) {
            return '—';
        }

        $seconds = (int) $value;
        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        return $days > 0 ? "{$days}d {$hours}h" : ($hours > 0 ? "{$hours}h {$minutes}m" : "{$minutes}m");
    };
    $timeLabel = static fn ($value): string => is_numeric($value) && (int) $value > 0
        ? gmdate('d M Y, H:i:s', (int) $value).' UTC' : '—';
    $metricFields = [
        'cpu' => 'CPU usage',
        'ram' => 'RAM usage',
        'disk' => 'Disk usage',
        'swap' => 'Swap usage',
        'iowait' => 'CPU I/O wait',
        'net_in' => 'Network received',
        'net_out' => 'Network sent',
        'load_1' => '1-minute load',
    ];
@endphp
<main>
    <header>
        <nav class="navigation" aria-label="HetrixTools">
            <a class="back" href="{{ $backUrl }}"><span aria-hidden="true">←</span> Back to server</a>
            @if ($settingsUrl ?? null)
                <a class="back" href="{{ $settingsUrl }}">HetrixTools settings</a>
            @endif
        </nav>
        <h1>{{ $server->name }}</h1>
        <p class="provider">HetrixTools monitoring</p>
    </header>

    @if ($error)
        <p class="notice" role="status">{{ $error }}</p>
    @elseif (!$configured)
        <p class="notice" role="status">A VitoDeploy administrator must configure this project to start syncing HetrixTools monitors.</p>
    @elseif (!$snapshot)
        <p class="notice" role="status">Waiting for the first HetrixTools sync.</p>
    @endif

    @if ($snapshot)
        @if ($stale)
            <p class="notice" role="status">The last successful sync is stale. Availability and usage may have changed.</p>
        @endif

        <section class="panel" aria-labelledby="availability-heading">
            <div class="section-heading">
                <h2 id="availability-heading">Availability</h2>
                <span class="status {{ $statusClass }}">{{ $statusLabel }}</span>
            </div>
            <p class="monitor-name">{{ $monitor['name'] ?? 'HetrixTools monitor' }}</p>
            @if (!empty($monitor['target']))
                <p class="monitor-target">{{ $monitor['target'] }}</p>
            @endif
            <dl class="details">
                <div><dt>Uptime</dt><dd>{{ $percent($monitor['uptime'] ?? null, 4) }}</dd></div>
                <div><dt>Last check</dt><dd>{{ $timeLabel($monitor['last_check'] ?? null) }}</dd></div>
                <div><dt>Last sync</dt><dd>{{ $timeLabel($snapshot['synced_at'] ?? null) }}</dd></div>
            </dl>
        </section>

        @include('vito-hetrixtools::sizing')

        <section class="panel" aria-labelledby="usage-heading">
            <div class="section-heading">
                <h2 id="usage-heading">System metrics</h2>
                @if ($sampleTime)
                    <p class="reading-meta">Last sample {{ $timeLabel($sampleTime) }}</p>
                @endif
            </div>
            @if (!empty($snapshot['metrics_error']))
                <p class="notice" role="status">{{ $snapshot['metrics_error'] }}</p>
            @endif
            @if ($sampleIsStale)
                <p class="notice" role="status">The latest agent sample is more than 15 minutes old.</p>
            @endif
            @if ($samples)
                <div class="metrics">
                    @foreach ($metricFields as $field => $label)
                        @php
                            $value = $latest[$field] ?? null;
                            $isRate = $field === 'net_in' || $field === 'net_out';
                            $isLoad = $field === 'load_1';
                            $history = array_filter(array_column($samples, $field), 'is_numeric');
                            $scale = $isRate || $isLoad ? max([1, ...$history]) : 100;
                            $hasTrend = count($history) > 1;
                        @endphp
                        <div class="metric">
                            <h3>{{ $label }}</h3>
                            <p class="metric-value">
                                @if ($isRate)
                                    {{ $bytes($value, true) }}
                                @elseif ($isLoad)
                                    {{ is_numeric($value) ? number_format((float) $value, 2) : '—' }}
                                @else
                                    {{ $percent($value) }}
                                @endif
                            </p>
                            @if ($hasTrend)
                                <div class="trend" aria-hidden="true">
                                    @foreach (array_reverse($samples) as $sample)
                                        @php
                                            $historical = $sample[$field] ?? null;
                                            $height = is_numeric($historical) ? max(3, min(100, $historical * 100 / $scale)) : 0;
                                        @endphp
                                        <span style="--height: {{ (int) $height }}%"></span>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @elseif (empty($snapshot['metrics_error']))
                <p class="empty">HetrixTools has no recent samples for this monitor.</p>
            @endif
            @if (isset($metrics['system']['uptime']) || is_numeric($latest['load_5'] ?? null) || is_numeric($latest['load_15'] ?? null))
                <dl class="details">
                    @if (isset($metrics['system']['uptime']))
                        <div><dt>System uptime</dt><dd>{{ $duration($metrics['system']['uptime']) }}</dd></div>
                    @endif
                    @if (is_numeric($latest['load_5'] ?? null))
                        <div><dt>5-minute load</dt><dd>{{ number_format((float) $latest['load_5'], 2) }}</dd></div>
                    @endif
                    @if (is_numeric($latest['load_15'] ?? null))
                        <div><dt>15-minute load</dt><dd>{{ number_format((float) $latest['load_15'], 2) }}</dd></div>
                    @endif
                </dl>
            @endif
        </section>

        @if ($disks)
            <section class="panel" aria-labelledby="disk-heading">
                <div class="section-heading"><h2 id="disk-heading">Disks</h2></div>
                <div class="table-scroll" tabindex="0" role="region" aria-labelledby="disk-heading">
                    <table>
                        <thead><tr><th scope="col">Mount</th><th scope="col">Usage</th><th scope="col">Used</th><th scope="col">Available</th><th scope="col">Capacity</th><th scope="col">Read</th><th scope="col">Write</th></tr></thead>
                        <tbody>
                        @foreach ($disks as $disk)
                            <tr>
                                <th scope="row">{{ $disk['mount'] ?? '—' }}</th>
                                <td>{{ $percent($disk['usage_percent'] ?? null) }}</td>
                                <td>{{ $bytes($disk['used'] ?? null) }}</td>
                                <td>{{ $bytes($disk['available'] ?? null) }}</td>
                                <td>{{ $bytes($disk['size'] ?? null) }}</td>
                                <td>{{ $bytes($disk['io_read'] ?? null, true) }}</td>
                                <td>{{ $bytes($disk['io_write'] ?? null, true) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        @if ($interfaces)
            <section class="panel" aria-labelledby="network-heading">
                <div class="section-heading"><h2 id="network-heading">Network interfaces</h2></div>
                <div class="table-scroll" tabindex="0" role="region" aria-labelledby="network-heading">
                    <table>
                        <thead><tr><th scope="col">Interface</th><th scope="col">Received</th><th scope="col">Sent</th></tr></thead>
                        <tbody>
                        @foreach ($interfaces as $interface)
                            <tr>
                                <th scope="row">{{ $interface['name'] ?? '—' }}</th>
                                <td>{{ $bytes($interface['net_in'] ?? null, true) }}</td>
                                <td>{{ $bytes($interface['net_out'] ?? null, true) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    @endif
</main>
</body>
</html>
