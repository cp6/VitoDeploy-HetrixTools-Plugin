<?php

declare(strict_types=1);

namespace App\Vito\Plugins\Cp6\VitoDeployHetrixToolsPlugin;

final class SizingReport
{
    public const FIELDS = ['cpu', 'ram', 'swap', 'iowait', 'steal'];

    /** @return array{from: int, to: int, step: int, interval: string, windows: list<array{int, int}>} */
    public static function range(int $days, int $now): array
    {
        if (! in_array($days, [7, 30], true)) {
            throw new \InvalidArgumentException('Choose a 7-day or 30-day report.');
        }

        $to = intdiv($now, 3600) * 3600;
        $from = $to - $days * 86400;
        $step = $days === 7 ? 60 : 3600;
        $interval = $step === 60 ? '1m' : '1h';
        $windows = [];
        for ($start = $from; $start < $to; $start = $end) {
            $end = min($to, $start + 4320 * $step);
            $windows[] = [$start, $end];
        }

        return compact('from', 'to', 'step', 'interval', 'windows');
    }

    public static function summarize(array $range, iterable $batches): array
    {
        $points = [];
        foreach ($batches as $batch) {
            foreach ($batch as $row) {
                if (! is_array($row) || ! is_int($time = $row['timestamp'] ?? null)
                    || $time < $range['from'] || $time >= $range['to']
                    || $time % $range['step'] !== 0 || ($row['partial'] ?? false) === true) {
                    continue;
                }

                foreach (self::FIELDS as $field) {
                    $value = $row[$field] ?? null;
                    if ((is_int($value) || is_float($value)) && is_finite((float) $value)
                        && $value >= 0 && $value <= 100) {
                        $points[$time][$field] ??= $value;
                    }
                }
            }
        }

        $metrics = [];
        foreach (self::FIELDS as $field) {
            $values = array_column($points, $field);
            sort($values, SORT_NUMERIC);
            $count = count($values);
            $metrics[$field] = [
                'count' => $count,
                'p50' => $count ? $values[(int) ceil($count * 0.5) - 1] : null,
                'p95' => $count ? $values[(int) ceil($count * 0.95) - 1] : null,
                'max' => $count ? $values[$count - 1] : null,
            ];
        }

        return [
            'from' => $range['from'],
            'to' => $range['to'],
            'interval' => $range['interval'],
            'expected' => intdiv($range['to'] - $range['from'], $range['step']),
            'observed' => count($points),
            'latest' => $points === [] ? null : max(array_keys($points)),
            'metrics' => $metrics,
        ];
    }

    /** @return list<string> */
    public static function mountPaths(string $value): array
    {
        return array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/u', $value) ?: []), fn (string $path): bool => $path !== '')));
    }

    public static function mountType(string $mount, array $remotePaths): string
    {
        if (in_array($mount, $remotePaths, true)) {
            return 'Remote (configured)';
        }

        return $mount === '/' ? 'Root filesystem' : 'Unclassified';
    }
}
