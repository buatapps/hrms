<?php

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;

/**
 * Receives lightweight performance reports from the browser.
 *
 * The endpoint is intentionally quiet: it only writes a line when a page is
 * actually slow (hung load, slow TTFB, or long main-thread tasks), and it is
 * rate limited per session so a single tab cannot flood the log.
 */
class Diagnostics extends BaseController
{
    public const LOG_FILE = 'client-slow.log';

    /**
     * POST /diagnostics/client-slow
     */
    public function clientSlow(): ResponseInterface
    {
        if (strtoupper($this->request->getMethod()) !== 'POST') {
            return $this->response->setStatusCode(405)->setJSON(['ok' => false]);
        }

        if (! function_exists('logged_in') || ! logged_in()) {
            return $this->response->setStatusCode(403)->setJSON(['ok' => false]);
        }

        $payload = null;

        try {
            $payload = $this->request->getJSON(true);
        } catch (\Throwable $e) {
            $payload = null;
        }

        if (! is_array($payload)) {
            $raw     = (string) $this->request->getBody();
            $payload = json_decode($raw, true);
        }

        if (! is_array($payload)) {
            return $this->response->setStatusCode(400)->setJSON(['ok' => false]);
        }

        $url   = $this->clean($payload['url'] ?? '', 500);
        $ttfb  = (int) ($payload['ttfb'] ?? 0);
        $dcl   = (int) ($payload['dcl'] ?? 0);
        $load  = (int) ($payload['load'] ?? 0);
        $hung  = ! empty($payload['hung']);

        $longTasks = [];

        if (isset($payload['longTasks']) && is_array($payload['longTasks'])) {
            foreach (array_slice($payload['longTasks'], 0, 20) as $task) {
                if (! is_array($task)) {
                    continue;
                }

                $longTasks[] = [
                    'start' => (int) ($task['start'] ?? 0),
                    'dur'   => (int) ($task['dur'] ?? 0),
                ];
            }
        }

        $longTaskTotal = (int) ($payload['longTaskTotal'] ?? 0);

        if ($longTaskTotal === 0) {
            foreach ($longTasks as $task) {
                $longTaskTotal += $task['dur'];
            }
        }

        // Only store genuinely slow page loads.
        $isSlow = $hung
            || $load >= 3000
            || $dcl >= 3000
            || $ttfb >= 1500
            || $longTaskTotal >= 500;

        if (! $isSlow) {
            return $this->response->setJSON(['ok' => true, 'logged' => false]);
        }

        // Rate limit: at most one entry every 5 seconds per session.
        $session = session();
        $last    = (int) $session->get('diagnostics_last_report');

        if ($last > 0 && (time() - $last) < 5) {
            return $this->response->setJSON(['ok' => true, 'logged' => false, 'reason' => 'throttled']);
        }

        $session->set('diagnostics_last_report', time());

        $line = sprintf(
            "[%s] url=%s ttfb=%dms dcl=%dms load=%dms longtask_total=%dms longtask_count=%d hung=%s user=%s ip=%s ua=%s longtasks=%s\n",
            date('Y-m-d H:i:s'),
            $url,
            $ttfb,
            $dcl,
            $load,
            $longTaskTotal,
            count($longTasks),
            $hung ? 'yes' : 'no',
            function_exists('user_id') ? (user_id() ?? '-') : '-',
            $this->request->getIPAddress(),
            $this->clean($_SERVER['HTTP_USER_AGENT'] ?? '', 250),
            json_encode($longTasks)
        );

        $path = WRITEPATH . 'logs/' . self::LOG_FILE;

        if (is_file($path) && filesize($path) > 5 * 1024 * 1024) {
            @rename($path, WRITEPATH . 'logs/client-slow-' . date('Ymd-His') . '.log');
        }

        @file_put_contents($path, $line, FILE_APPEND | LOCK_EX);

        return $this->response->setJSON(['ok' => true, 'logged' => true]);
    }

    private function clean($value, int $max): string
    {
        $value = is_scalar($value) ? (string) $value : '';

        // Keep the log single-line and bounded.
        $value = preg_replace('/[\r\n\t]+/', ' ', $value) ?? '';

        return mb_substr($value, 0, $max);
    }

    /**
     * GET /diagnostics/health
     *
     * Cheap endpoint to prove the server/DB are responsive while a user
     * reports a freeze. Requires an authenticated session.
     */
    public function health(): ResponseInterface
    {
        $dbOk    = false;
        $dbError = null;

        try {
            $db = \Config\Database::connect();
            $db->query('SELECT 1');
            $dbOk = true;
        } catch (\Throwable $e) {
            $dbError = $e->getMessage();
        }

        return $this->response->setJSON([
            'ok'                 => $dbOk,
            'time'               => date('c'),
            'environment'        => ENVIRONMENT,
            'php'                => PHP_VERSION,
            'db'                 => $dbOk,
            'db_error'           => $dbError,
            'memory_limit'       => ini_get('memory_limit'),
            'max_execution_time' => ini_get('max_execution_time'),
        ]);
    }
}
