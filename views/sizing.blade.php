<section class="panel" id="sizing" aria-labelledby="sizing-heading">
    <div class="section-heading">
        <h2 id="sizing-heading">Server sizing</h2>
        <nav class="sizing-options" aria-label="Sizing report period">
            @foreach ([7, 30] as $period)
                <a href="{{ $monitoringUrl }}?sizing={{ $period }}#sizing"
                    @if ($sizingDays === $period) aria-current="page" @endif>{{ $period }} days</a>
            @endforeach
        </nav>
    </div>
    @if (!$sizingDays)
        <p class="empty">Choose a period to see how much CPU, memory and swap this server actually uses before downsizing.</p>
    @else
        @if ($reportError ?? null)
            <p class="notice" role="status">{{ $reportError }}</p>
        @elseif ($report ?? null)
            @php
                $minutes = $report['interval'] === '1m';
                $coverage = 100 * $report['observed'] / $report['expected'];
                $ramBytes = $metrics['memory']['ram_size'] ?? null;
                $swapBytes = $metrics['memory']['swap_size'] ?? null;
                $format = static fn ($value, $total) => $percent($value).(
                    is_numeric($value) && is_numeric($total) && $total > 0
                        ? ' (~'.$bytes($value * $total / 100).')' : ''
                );
            @endphp
            <p class="reading-meta">{{ $timeLabel($report['from']) }} to {{ $timeLabel($report['to']) }}. {{ $minutes ? 'One-minute samples' : 'Hourly averages' }}.</p>
            <p class="reading-meta">{{ number_format($report['observed']) }} of {{ number_format($report['expected']) }} time slots reported ({{ $percent($coverage) }}).
                @if ($report['latest'] !== null) Latest slot: {{ $timeLabel($report['latest']) }}. @endif
            </p>
            @if ($coverage < 90)
                <p class="notice" role="status">History has gaps. Don’t size a replacement from this report alone.</p>
            @endif
            @if ($report['observed'] > 0)
                <div class="table-scroll" tabindex="0" role="region" aria-label="Historical resource usage">
                    <table>
                        <thead><tr><th scope="col">Metric</th><th scope="col">Typical (median)</th><th scope="col">95th percentile</th>
                            <th scope="col">{{ $minutes ? 'Highest observed minute' : 'Highest hourly average' }}</th><th scope="col">Readings</th></tr></thead>
                        <tbody>
                            @foreach (['cpu' => 'CPU', 'ram' => 'RAM', 'swap' => 'Swap', 'iowait' => 'CPU I/O wait', 'steal' => 'CPU steal'] as $field => $label)
                                @php
                                    $row = $report['metrics'][$field];
                                    $total = match ($field) { 'ram' => $ramBytes, 'swap' => $swapBytes, default => null };
                                @endphp
                                <tr><th scope="row">{{ $label }}</th>
                                    <td>{{ $format($row['p50'], $total) }}</td><td>{{ $format($row['p95'], $total) }}</td>
                                    <td>{{ $format($row['max'], $total) }}</td><td>{{ number_format($row['count']) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="reading-meta">Missing values aren’t counted as zero. RAM and swap sizes are estimates using the latest reported capacity, not historical hardware sizes.</p>
                @if ($minutes && is_numeric($ramBytes) && $ramBytes > 0 && $report['metrics']['ram']['count'] >= 0.9 * $report['expected'])
                    @php $ramPeak = $report['metrics']['ram']['max'] * $ramBytes / 100; @endphp
                    <h3 class="sizing-mounts">RAM headroom against the observed peak</h3>
                    <dl class="details">
                        @foreach ([32, 64] as $capacity)
                            @php $headroom = $capacity * 1073741824 - $ramPeak; @endphp
                            <div><dt>{{ $capacity }} GiB server</dt><dd>{{ $bytes(abs($headroom)) }} {{ $headroom >= 0 ? 'spare' : 'short' }}</dd></div>
                        @endforeach
                    </dl>
                    <p class="reading-meta">RAM only. Check swap usage, recurring jobs and growth before downsizing.</p>
                @endif
                @unless ($minutes)
                    <p class="reading-meta">Hourly averages can hide short spikes. Use the 7-day minute report to check recent peaks.</p>
                @endunless
            @else
                <p class="empty">No historical resource readings were returned for this period.</p>
            @endif
        @endif

        <h3 class="sizing-mounts">Storage by mount (latest snapshot)</h3>
        @if ($sampleTime)
            <p class="reading-meta">Last agent sample: {{ $timeLabel($sampleTime) }}{{ $sampleIsStale ? ' (stale)' : '' }}.</p>
        @endif
        @if ($disks)
            <div class="table-scroll" tabindex="0" role="region" aria-label="Storage by mount">
                <table>
                    <thead><tr><th scope="col">Mount</th><th scope="col">Type</th><th scope="col">Used</th><th scope="col">Free</th><th scope="col">Capacity</th></tr></thead>
                    <tbody>
                        @foreach ($disks as $disk)
                            @php $mount = (string) ($disk['mount'] ?? ''); @endphp
                            <tr><th scope="row">{{ $mount !== '' ? $mount : 'Unknown mount' }}</th>
                                <td>{{ \App\Vito\Plugins\Cp6\VitoDeployHetrixToolsPlugin\SizingReport::mountType($mount, $remoteMounts) }}</td>
                                <td>{{ $bytes($disk['used'] ?? null) }}</td><td>{{ $bytes($disk['available'] ?? null) }}</td>
                                <td>{{ $bytes($disk['size'] ?? null) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="reading-meta">No combined total. HetrixTools doesn’t identify remote filesystems in this response. Label known remote mounts in HetrixTools settings; verify unclassified mounts and allow space for growth and migration.</p>
        @else
            <p class="empty">No per-mount storage data has been synced yet.</p>
        @endif
    @endif
</section>
