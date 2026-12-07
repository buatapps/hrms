<?php

namespace App\Libraries;

/**
 * Parsing and summarising helpers for the performance log files written by
 * SlowRequestFilter (slow-requests.log) and the browser monitor
 * (client-slow.log).
 *
 * Kept free of CodeIgniter services so it can be unit tested directly.
 */
class PerformanceLog
{
    public const SLOW   = 'slow';
    public const CLIENT = 'client';

    public const SLOW_FILE   = 'slow-requests.log';
    public const CLIENT_FILE = 'client-slow.log';

    /** How many lines from the end of a log file are analysed. */
    public const MAX_LINES = 5000;

    /** Rows per page in the UI. */
    public const PER_PAGE = 50;

    /** Active files and rotated archives only. Prevents path traversal. */
    public const FILE_PATTERN = '/^(slow-requests|client-slow)(-\d{8}-\d{6})?\.log$/';

    public static function isAllowedFile(string $name): bool
    {
        return preg_match(self::FILE_PATTERN, $name) === 1;
    }

    public static function fileType(string $name): string
    {
        return str_starts_with($name, 'slow-requests') ? self::SLOW : self::CLIENT;
    }

    public static function activeFile(string $type): string
    {
        return $type === self::CLIENT ? self::CLIENT_FILE : self::SLOW_FILE;
    }

    public static function normalizeType(string $type): string
    {
        return $type === self::CLIENT ? self::CLIENT : self::SLOW;
    }

    /**
     * Parse a line from slow-requests.log.
     *
     * Example:
     * [2026-12-08 08:16:02] GET /employee dur=4.820s mem=182.4MB queries=37 qtime=3.910s status=200 user=12 ip=192.168.6.50
     */
    public static function parseSlow(string $line): ?array
    {
        $pattern = '~^\[(?<ts>[^\]]+)\]\s+(?<method>[A-Z]+)\s+(?<path>\S+)'
            . '\s+dur=(?<dur>[\d.]+)s\s+mem=(?<mem>[\d.]+)MB'
            . '\s+queries=(?<queries>\d+)\s+qtime=(?<qtime>[\d.]+)s'
            . '\s+status=(?<status>\d+)\s+user=(?<user>\S+)\s+ip=(?<ip>\S+)\s*$~';

        if (preg_match($pattern, $line, $m) !== 1) {
            return null;
        }

        return [
            'raw'     => $line,
            'ts_text' => $m['ts'],
            'ts'      => strtotime($m['ts']) ?: 0,
            'method'  => $m['method'],
            'path'    => $m['path'],
            'dur'     => (float) $m['dur'],
            'mem'     => (float) $m['mem'],
            'queries' => (int) $m['queries'],
            'qtime'   => (float) $m['qtime'],
            'status'  => (int) $m['status'],
            'user'    => $m['user'],
            'ip'      => $m['ip'],
            'value'   => (float) $m['dur'],
        ];
    }

    /**
     * Parse a line from client-slow.log.
     *
     * Example:
     * [2026-12-08 08:16:10] url=http://host/hrms/employee ttfb=1200ms dcl=1500ms load=4200ms longtask_total=700ms longtask_count=2 hung=no user=12 ip=192.168.6.50 ua=Mozilla/5.0 ... longtasks=[{"start":100,"dur":400}]
     */
    public static function parseClient(string $line): ?array
    {
        $pattern = '~^\[(?<ts>[^\]]+)\]\s+url=(?<url>\S+)'
            . '\s+ttfb=(?<ttfb>\d+)ms\s+dcl=(?<dcl>\d+)ms\s+load=(?<load>\d+)ms'
            . '\s+longtask_total=(?<lt>\d+)ms\s+longtask_count=(?<ltc>\d+)'
            . '\s+hung=(?<hung>yes|no)\s+user=(?<user>\S+)\s+ip=(?<ip>\S+)'
            . '\s+ua=(?<ua>.*?)\s+longtasks=(?<longtasks>\[.*\])\s*$~';

        if (preg_match($pattern, $line, $m) !== 1) {
            return null;
        }

        $tasks = json_decode($m['longtasks'], true);

        return [
            'raw'             => $line,
            'ts_text'         => $m['ts'],
            'ts'              => strtotime($m['ts']) ?: 0,
            'url'             => $m['url'],
            'ttfb'            => (int) $m['ttfb'],
            'dcl'             => (int) $m['dcl'],
            'load'            => (int) $m['load'],
            'long_task_total' => (int) $m['lt'],
            'long_task_count' => (int) $m['ltc'],
            'hung'            => $m['hung'] === 'yes',
            'user'            => $m['user'],
            'ip'              => $m['ip'],
            'ua'              => $m['ua'],
            'long_tasks'      => is_array($tasks) ? $tasks : [],
            'value'           => (int) $m['load'],
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $rows Already filtered rows.
     */
    public static function summarize(array $rows, string $type): array
    {
        $count    = count($rows);
        $sumValue = 0.0;
        $maxValue = 0.0;
        $over     = 0;
        $maxTtfb  = 0;
        $maxLoad  = 0;
        $longTask = 0;
        $paths    = [];

        foreach ($rows as $row) {
            $value     = (float) ($row['value'] ?? 0);
            $sumValue += $value;
            $maxValue  = max($maxValue, $value);

            if ($type === self::CLIENT) {
                if (! empty($row['hung'])) {
                    $over++;
                }

                $maxTtfb  = max($maxTtfb, (int) ($row['ttfb'] ?? 0));
                $maxLoad  = max($maxLoad, (int) ($row['load'] ?? 0));
                $longTask += (int) ($row['long_task_total'] ?? 0);
            } else {
                if ($value >= 5.0) {
                    $over++;
                }

                $path = (string) ($row['path'] ?? '-');
                if (! isset($paths[$path])) {
                    $paths[$path] = ['count' => 0, 'sum' => 0.0];
                }
                $paths[$path]['count']++;
                $paths[$path]['sum'] += $value;
            }
        }

        $topPath    = '-';
        $topPathAvg = 0.0;

        foreach ($paths as $path => $info) {
            $avg = $info['sum'] / max(1, $info['count']);
            if ($avg > $topPathAvg) {
                $topPathAvg = $avg;
                $topPath    = $path;
            }
        }

        return [
            'count'         => $count,
            'avg'           => $count > 0 ? $sumValue / $count : 0.0,
            'max'           => $maxValue,
            'over'          => $over,
            'top_path'      => $topPath,
            'top_path_avg'  => $topPathAvg,
            'max_ttfb'      => $maxTtfb,
            'max_load'      => $maxLoad,
            'long_task_total' => $longTask,
        ];
    }
}
