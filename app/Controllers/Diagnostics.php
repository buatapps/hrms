<?php

namespace App\Controllers;

use App\Libraries\PerformanceLog;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Receives lightweight performance reports from the browser and renders the
 * admin-only "Performance Logs" page.
 *
 * The client endpoint is intentionally quiet: it only writes a line when a
 * page is actually slow (hung load, slow TTFB, or long main-thread tasks),
 * and it is rate limited per session so a single tab cannot flood the log.
 */
class Diagnostics extends BaseController
{
    public const LOG_FILE      = PerformanceLog::CLIENT_FILE;
    public const SLOW_LOG_FILE = PerformanceLog::SLOW_FILE;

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

    /**
     * GET /diagnostics/logs
     *
     * Superadmin-only page to browse slow-requests.log and client-slow.log.
     */
    public function logs()
    {
        if (! $this->isSuperadmin()) {
            return redirect()->to(base_url('dashboard'))->with('danger', 'Halaman ini hanya untuk superadmin.');
        }

        $type = PerformanceLog::normalizeType(strtolower($this->getString('type')));
        $activeName = PerformanceLog::activeFile($type);

        $requested = basename($this->getString('file'));
        $file = $activeName;

        if ($requested !== ''
            && PerformanceLog::isAllowedFile($requested)
            && PerformanceLog::fileType($requested) === $type
        ) {
            $file = $requested;
        }

        $filters = [
            'type'   => $type,
            'file'   => $file,
            'min'    => $this->getString('min'),
            'q'      => $this->getString('q'),
            'status' => $this->getString('status'),
            'user'   => $this->getString('user'),
            'hung'   => $this->getString('hung') === '1',
            'sort'   => $this->getString('sort') === 'value' ? 'value' : 'time',
        ];

        $path      = WRITEPATH . 'logs/' . $file;
        $fileExists = is_file($path);
        $lines     = $fileExists ? $this->tailLines($path, PerformanceLog::MAX_LINES) : [];

        $rows = [];

        foreach ($lines as $line) {
            $row = $type === PerformanceLog::CLIENT
                ? PerformanceLog::parseClient($line)
                : PerformanceLog::parseSlow($line);

            if ($row === null) {
                continue;
            }

            if ($filters['min'] !== '' && (float) $row['value'] < (float) $filters['min']) {
                continue;
            }

            if ($filters['q'] !== '') {
                $haystack = $type === PerformanceLog::CLIENT ? $row['url'] : $row['path'];
                if (stripos($haystack, $filters['q']) === false) {
                    continue;
                }
            }

            if ($type === PerformanceLog::SLOW
                && $filters['status'] !== ''
                && (string) $row['status'] !== $filters['status']
            ) {
                continue;
            }

            if ($filters['user'] !== '' && (string) $row['user'] !== $filters['user']) {
                continue;
            }

            if ($type === PerformanceLog::CLIENT && $filters['hung'] && empty($row['hung'])) {
                continue;
            }

            $rows[] = $row;
        }

        usort($rows, static function (array $a, array $b) use ($filters): int {
            if ($filters['sort'] === 'value') {
                return ($b['value'] ?? 0) <=> ($a['value'] ?? 0);
            }

            return ($b['ts'] ?? 0) <=> ($a['ts'] ?? 0);
        });

        $summary = PerformanceLog::summarize($rows, $type);

        $total = count($rows);
        $pages = max(1, (int) ceil($total / PerformanceLog::PER_PAGE));
        $page  = max(1, min($pages, (int) ($this->getString('page') ?: '1')));
        $slice = array_slice($rows, ($page - 1) * PerformanceLog::PER_PAGE, PerformanceLog::PER_PAGE);

        return view('diagnostics/logs', [
            'title'       => 'Performance Logs',
            'type'        => $type,
            'file'        => $file,
            'fileExists'  => $fileExists,
            'fileSize'    => $fileExists ? (int) @filesize($path) : 0,
            'fileMtime'   => $fileExists ? (int) @filemtime($path) : 0,
            'files'       => $this->availableFiles($type),
            'filters'     => $filters,
            'rows'        => $slice,
            'summary'     => $summary,
            'total'       => $total,
            'page'        => $page,
            'pages'       => $pages,
            'perPage'     => PerformanceLog::PER_PAGE,
            'isActiveFile' => $file === $activeName,
        ]);
    }

    /**
     * GET /diagnostics/logs/download?file=...
     */
    public function logsDownload()
    {
        if (! $this->isSuperadmin()) {
            return redirect()->to(base_url('dashboard'))->with('danger', 'Halaman ini hanya untuk superadmin.');
        }

        $file = basename($this->getString('file'));

        if (! PerformanceLog::isAllowedFile($file)) {
            return redirect()->to(base_url('diagnostics/logs'))->with('danger', 'File log tidak valid.');
        }

        $path = WRITEPATH . 'logs/' . $file;

        if (! is_file($path)) {
            return redirect()->to(base_url('diagnostics/logs'))->with('danger', 'File log tidak ditemukan.');
        }

        return $this->response->download($path, null);
    }

    /**
     * POST /diagnostics/logs/clear
     *
     * Archives (renames) the active log file instead of deleting it.
     */
    public function logsClear()
    {
        if (! $this->isSuperadmin()) {
            return redirect()->to(base_url('dashboard'))->with('danger', 'Halaman ini hanya untuk superadmin.');
        }

        // The global CSRF filter is disabled in this app, so verify the token
        // manually for this admin action.
        try {
            service('security')->verify($this->request);
        } catch (\Throwable $e) {
            return redirect()->to(base_url('diagnostics/logs'))->with('danger', 'Token keamanan tidak valid. Silakan coba lagi.');
        }

        $type   = PerformanceLog::normalizeType(strtolower((string) $this->request->getPost('type')));
        $active = PerformanceLog::activeFile($type);
        $posted = basename((string) $this->request->getPost('file'));

        if ($posted !== $active) {
            return redirect()->to(base_url('diagnostics/logs?type=' . $type))
                ->with('danger', 'Hanya file log aktif yang dapat diarsipkan.');
        }

        $path = WRITEPATH . 'logs/' . $active;

        if (! is_file($path)) {
            return redirect()->to(base_url('diagnostics/logs?type=' . $type))
                ->with('info', 'File log sudah kosong, tidak ada yang perlu diarsipkan.');
        }

        $archive = preg_replace('/\.log$/', '', $active) . '-' . date('Ymd-His') . '.log';

        if (! @rename($path, WRITEPATH . 'logs/' . $archive)) {
            return redirect()->to(base_url('diagnostics/logs?type=' . $type))
                ->with('danger', 'Gagal mengarsipkan log. Periksa izin tulis folder writable/logs.');
        }

        return redirect()->to(base_url('diagnostics/logs?type=' . $type))
            ->with('success', 'Log diarsipkan sebagai ' . $archive . '.');
    }

    /**
     * GET /diagnostics/health
     *
     * Cheap endpoint to prove the server/DB are responsive while a user
     * reports a freeze. Superadmin only.
     */
    public function health(): ResponseInterface
    {
        if (! $this->isSuperadmin()) {
            return $this->response->setStatusCode(403)->setJSON(['ok' => false, 'error' => 'forbidden']);
        }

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

    private function isSuperadmin(): bool
    {
        try {
            return function_exists('in_groups') && in_groups('superadmin');
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function getString(string $key): string
    {
        $value = $this->request->getGet($key);

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * Read (at most) the last $maxLines lines without loading the whole file.
     *
     * @return list<string>
     */
    private function tailLines(string $path, int $maxLines): array
    {
        if ($maxLines < 1 || ! is_file($path) || ! is_readable($path)) {
            return [];
        }

        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return [];
        }

        $size   = (int) filesize($path);
        $chunk  = 65536;
        $pos    = $size;
        $buffer = '';
        $lines  = [];

        while ($pos > 0) {
            $read = min($chunk, $pos);
            $pos -= $read;

            fseek($handle, $pos);
            $buffer = (string) fread($handle, $read) . $buffer;

            $lines = preg_split('/\r\n|\r|\n/', $buffer) ?: [];

            if (count($lines) > $maxLines) {
                break;
            }
        }

        fclose($handle);

        $lines = array_values(array_filter($lines, static fn ($line): bool => trim($line) !== ''));

        if (count($lines) > $maxLines) {
            $lines = array_slice($lines, -$maxLines);
        }

        return $lines;
    }

    /**
     * @return list<array{name:string,size:int,time:int,active:bool}>
     */
    private function availableFiles(string $type): array
    {
        $prefix = $type === PerformanceLog::CLIENT ? 'client-slow' : 'slow-requests';
        $active = PerformanceLog::activeFile($type);

        // Always offer the active file, even before it exists, so the selector
        // never silently jumps to an archive.
        $files = [
            $active => [
                'name'   => $active,
                'size'   => 0,
                'time'   => 0,
                'active' => true,
            ],
        ];

        foreach (glob(WRITEPATH . 'logs/' . $prefix . '*.log') ?: [] as $path) {
            $name = basename($path);

            if (! PerformanceLog::isAllowedFile($name) || PerformanceLog::fileType($name) !== $type) {
                continue;
            }

            $files[$name] = [
                'name'   => $name,
                'size'   => (int) @filesize($path),
                'time'   => (int) @filemtime($path),
                'active' => $name === $active,
            ];
        }

        $files = array_values($files);

        usort($files, static function (array $a, array $b): int {
            if ($a['active'] !== $b['active']) {
                return $a['active'] ? -1 : 1;
            }

            return $b['time'] <=> $a['time'];
        });

        return $files;
    }

    private function clean($value, int $max): string
    {
        $value = is_scalar($value) ? (string) $value : '';

        // Keep the log single-line and bounded.
        $value = preg_replace('/[\r\n\t]+/', ' ', $value) ?? '';

        return mb_substr($value, 0, $max);
    }
}
