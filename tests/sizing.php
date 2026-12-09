<?php

declare(strict_types=1);

require dirname(__DIR__).'/SizingReport.php';

use App\Vito\Plugins\Cp6\VitoDeployHetrixToolsPlugin\SizingReport;

function check(bool $assertion, string $message): void
{
    if (! $assertion) {
        throw new RuntimeException($message);
    }
    echo "PASS: $message\n";
}

$now = 1796780039;
$week = SizingReport::range(7, $now);
check($week['to'] % 3600 === 0 && $week['to'] <= $now && count($week['windows']) === 3, 'seven days use three requests and end on a completed hour');
$cursor = $week['from'];
foreach ($week['windows'] as [$from, $to]) {
    check($from === $cursor && intdiv($to - $from, 60) <= 5000, 'history ranges remain adjacent and under the API bucket limit');
    $cursor = $to;
}
check($cursor === $week['to'], 'requests cover the entire window');

$t = $week['from'];
$report = SizingReport::summarize($week, [[
    ['timestamp' => $t, 'ram' => 10, 'cpu' => 0, 'swap' => null],
    ['timestamp' => $t + 60, 'ram' => 80, 'swap' => 0],
    ['timestamp' => $t + 120, 'ram' => 55, 'cpu' => 101],
    ['timestamp' => $t + 121, 'ram' => 90],
    ['timestamp' => $t + 180, 'partial' => true, 'ram' => 99],
    ['timestamp' => $week['to'], 'ram' => 100],
], [
    ['timestamp' => $t + 120, 'ram' => 66, 'swap' => 5],
    ['timestamp' => $t - 60, 'ram' => 100],
]]);
check($report['expected'] === 10080 && $report['observed'] === 3 && $report['latest'] === $t + 120, 'duplicates, partial, off-grid and out-of-window points do not inflate coverage');
check($report['metrics']['ram'] === ['count' => 3, 'p50' => 55, 'p95' => 80, 'max' => 80], 'memory percentiles and peak use distinct valid samples');
check($report['metrics']['cpu']['max'] === 0 && $report['metrics']['cpu']['count'] === 1, 'recorded zero is preserved and invalid values are ignored');
check($report['metrics']['swap']['count'] === 2 && $report['metrics']['iowait']['max'] === null, 'missing values stay missing and duplicates can fill a missing field');
$month = SizingReport::range(30, $now);
$empty = SizingReport::summarize($month, []);
check($month['interval'] === '1h' && count($month['windows']) === 1 && $empty['expected'] === 720 && $empty['observed'] === 0, '30-day reports explicitly use 720 hourly buckets and handle empty data');
check(SizingReport::mountPaths(" /mnt/hdd \r\n\n/mnt/hdd\n/disk") === ['/mnt/hdd', '/disk'], 'mount labels deduplicate exact lines');
check(SizingReport::mountType('/mnt/hdd', ['/mnt/hdd']) === 'Remote (configured)'
    && SizingReport::mountType('/mnt/hdd/child', ['/mnt/hdd']) === 'Unclassified'
    && SizingReport::mountType('/', []) === 'Root filesystem', 'unknown mounts are not guessed as local or remote');
