<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Logs web requests that take longer than the configured threshold so we can
 * find slow pages without having to reproduce them manually.
 *
 * The filter also emits a "Server-Timing" response header on every request so
 * the browser DevTools waterfall shows how much time was spent on the server.
 */
class SlowRequestFilter implements FilterInterface
{
    /**
     * Requests slower than this (in seconds) are written to the slow log.
     */
    public const THRESHOLD_SECONDS = 2.0;

    public const LOG_FILE = 'slow-requests.log';

    protected static int $queryCount = 0;

    protected static float $queryTime = 0.0;

    /**
     * Registered as a "DBQuery" event listener in Config\Events.
     *
     * @param mixed $query
     */
    public static function recordQuery($query): void
    {
        self::$queryCount++;

        try {
            self::$queryTime += (float) $query->getDuration();
        } catch (\Throwable $e) {
            // Never let profiling break the request.
        }
    }

    /**
     * @param RequestInterface $request
     * @param array|null       $arguments
     *
     * @return void
     */
    public function before(RequestInterface $request, $arguments = null)
    {
        self::$queryCount = 0;
        self::$queryTime  = 0.0;
    }

    /**
     * @param RequestInterface  $request
     * @param ResponseInterface $response
     * @param array|null        $arguments
     *
     * @return void
     */
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        try {
            $start    = (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true));
            $duration = microtime(true) - $start;

            // Expose the server-side duration to the browser (DevTools > Timing).
            $timing = sprintf('app;dur=%.1f', $duration * 1000);
            $existing = $response->getHeaderLine('Server-Timing');
            $response->setHeader(
                'Server-Timing',
                $existing !== '' ? $existing . ', ' . $timing : $timing
            );

            if ($duration < self::THRESHOLD_SECONDS) {
                return;
            }

            $line = sprintf(
                "[%s] %s %s dur=%.3fs mem=%.1fMB queries=%d qtime=%.3fs status=%d user=%s ip=%s\n",
                date('Y-m-d H:i:s'),
                strtoupper($request->getMethod()),
                (string) $request->getUri()->getPath(),
                $duration,
                memory_get_peak_usage(true) / 1048576,
                self::$queryCount,
                self::$queryTime,
                $response->getStatusCode(),
                $this->currentUserId(),
                $request->getIPAddress()
            );

            $path = WRITEPATH . 'logs/' . self::LOG_FILE;

            // Rotate when the file grows beyond 5 MB.
            if (is_file($path) && filesize($path) > 5 * 1024 * 1024) {
                @rename($path, WRITEPATH . 'logs/slow-requests-' . date('Ymd-His') . '.log');
            }

            @file_put_contents($path, $line, FILE_APPEND | LOCK_EX);
        } catch (\Throwable $e) {
            // Profiling must never break the response.
        }
    }

    private function currentUserId(): string
    {
        try {
            if (function_exists('user_id')) {
                $id = user_id();

                return $id === null ? '-' : (string) $id;
            }
        } catch (\Throwable $e) {
            // Auth may not be ready (e.g. during installation).
        }

        return '-';
    }
}
