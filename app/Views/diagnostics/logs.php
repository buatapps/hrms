<?= $this->extend('layout/index') ?>

<?= $this->section('content') ?>
<?php
/** @var string $type */
/** @var string $file */
/** @var bool $fileExists */
/** @var int $fileSize */
/** @var array $files */
/** @var array $filters */
/** @var array $rows */
/** @var array $summary */
/** @var int $total */
/** @var int $page */
/** @var int $pages */
/** @var int $perPage */
/** @var bool $isActiveFile */

$isClient = $type === 'client';
$baseLogs = base_url('diagnostics/logs');

// Build a URL that keeps the current filters, overriding only what is given.
$buildUrl = static function (array $overrides = []) use ($baseLogs): string {
    $query = array_merge($_GET, $overrides);

    foreach ($query as $key => $value) {
        if ($value === null || $value === '') {
            unset($query[$key]);
        }
    }

    return $baseLogs . ($query === [] ? '' : '?' . http_build_query($query));
};

$humanBytes = static function (int $bytes): string {
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 1) . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    }

    return $bytes . ' B';
};

$durBadge = static function (float $seconds): string {
    $class = $seconds >= 5 ? 'bg-danger' : ($seconds >= 2 ? 'bg-warning text-dark' : 'bg-secondary');

    return '<span class="badge ' . $class . '">' . number_format($seconds, 3) . ' s</span>';
};

$msBadge = static function (int $ms, int $dangerAt, int $warnAt): string {
    $class = $ms >= $dangerAt ? 'bg-danger' : ($ms >= $warnAt ? 'bg-warning text-dark' : 'bg-secondary');

    return '<span class="badge ' . $class . '">' . number_format($ms) . ' ms</span>';
};

$statusBadge = static function (int $code): string {
    $class = $code >= 500 ? 'bg-danger' : ($code >= 400 ? 'bg-warning text-dark' : 'bg-success');

    return '<span class="badge ' . $class . '">' . $code . '</span>';
};

$from = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
$to   = $total > 0 ? min($total, $page * $perPage) : 0;

$pageStart = max(1, $page - 3);
$pageEnd   = min($pages, $page + 3);
?>
<div class="container-fluid">

    <div class="row">
        <div class="col-12">
            <div class="page-title-box d-flex flex-wrap align-items-center justify-content-between">
                <div>
                    <h4 class="page-title mb-1">Performance Logs</h4>
                    <p class="text-muted mb-0">
                        Request lambat (&gt; 2 detik) dan laporan browser. Maksimal
                        <?= number_format(\App\Libraries\PerformanceLog::MAX_LINES) ?> baris terakhir per file.
                    </p>
                </div>
                <ol class="breadcrumb m-0">
                    <li class="breadcrumb-item"><a href="<?= base_url('dashboard'); ?>">Dashboard</a></li>
                    <li class="breadcrumb-item active">Performance</li>
                </ol>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12">
            <ul class="nav nav-tabs mb-3">
                <li class="nav-item">
                    <a class="nav-link <?= $type === 'slow' ? 'active' : '' ?>"
                       href="<?= $buildUrl(['type' => 'slow', 'file' => '', 'page' => '', 'min' => '', 'q' => '', 'status' => '', 'user' => '', 'hung' => '']); ?>">
                        Slow Requests
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $isClient ? 'active' : '' ?>"
                       href="<?= $buildUrl(['type' => 'client', 'file' => '', 'page' => '', 'min' => '', 'q' => '', 'status' => '', 'user' => '', 'hung' => '']); ?>">
                        Client Reports
                    </a>
                </li>
            </ul>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <?php if ($isClient): ?>
            <div class="col-xl col-md-4 col-6">
                <div class="card mb-0 h-100"><div class="card-body py-3">
                    <p class="text-muted mb-1 small">Total laporan</p>
                    <h4 class="mb-0"><?= number_format($summary['count']); ?></h4>
                </div></div>
            </div>
            <div class="col-xl col-md-4 col-6">
                <div class="card mb-0 h-100"><div class="card-body py-3">
                    <p class="text-muted mb-1 small">Halaman hang</p>
                    <h4 class="mb-0 text-danger"><?= number_format($summary['over']); ?></h4>
                </div></div>
            </div>
            <div class="col-xl col-md-4 col-6">
                <div class="card mb-0 h-100"><div class="card-body py-3">
                    <p class="text-muted mb-1 small">TTFB maks</p>
                    <h4 class="mb-0"><?= number_format($summary['max_ttfb']); ?> <small class="text-muted">ms</small></h4>
                </div></div>
            </div>
            <div class="col-xl col-md-4 col-6">
                <div class="card mb-0 h-100"><div class="card-body py-3">
                    <p class="text-muted mb-1 small">Load maks</p>
                    <h4 class="mb-0"><?= number_format($summary['max_load']); ?> <small class="text-muted">ms</small></h4>
                </div></div>
            </div>
            <div class="col-xl col-md-4 col-6">
                <div class="card mb-0 h-100"><div class="card-body py-3">
                    <p class="text-muted mb-1 small">Total long task</p>
                    <h4 class="mb-0"><?= number_format($summary['long_task_total']); ?> <small class="text-muted">ms</small></h4>
                </div></div>
            </div>
        <?php else: ?>
            <div class="col-xl col-md-4 col-6">
                <div class="card mb-0 h-100"><div class="card-body py-3">
                    <p class="text-muted mb-1 small">Total request</p>
                    <h4 class="mb-0"><?= number_format($summary['count']); ?></h4>
                </div></div>
            </div>
            <div class="col-xl col-md-4 col-6">
                <div class="card mb-0 h-100"><div class="card-body py-3">
                    <p class="text-muted mb-1 small">&gt; 5 detik</p>
                    <h4 class="mb-0 text-danger"><?= number_format($summary['over']); ?></h4>
                </div></div>
            </div>
            <div class="col-xl col-md-4 col-6">
                <div class="card mb-0 h-100"><div class="card-body py-3">
                    <p class="text-muted mb-1 small">Durasi maks</p>
                    <h4 class="mb-0"><?= number_format($summary['max'], 3); ?> <small class="text-muted">s</small></h4>
                </div></div>
            </div>
            <div class="col-xl col-md-4 col-6">
                <div class="card mb-0 h-100"><div class="card-body py-3">
                    <p class="text-muted mb-1 small">Rata-rata</p>
                    <h4 class="mb-0"><?= number_format($summary['avg'], 3); ?> <small class="text-muted">s</small></h4>
                </div></div>
            </div>
            <div class="col-xl col-md-4 col-12">
                <div class="card mb-0 h-100"><div class="card-body py-3">
                    <p class="text-muted mb-1 small">Path paling lambat (rata-rata)</p>
                    <h4 class="mb-0 text-truncate" title="<?= esc($summary['top_path']); ?>">
                        <?= esc($summary['top_path']); ?>
                    </h4>
                    <small class="text-muted"><?= number_format($summary['top_path_avg'], 3); ?> s</small>
                </div></div>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-body">

            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div id="healthBadge">
                    <span class="badge bg-secondary">Cek health...</span>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <a href="<?= $buildUrl(['page' => 1]); ?>" class="btn btn-sm btn-outline-secondary">Refresh</a>
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" id="autoRefresh">
                        <label class="form-check-label small" for="autoRefresh">Auto 15s</label>
                    </div>
                    <?php if ($fileExists): ?>
                        <a class="btn btn-sm btn-outline-primary"
                           href="<?= base_url('diagnostics/logs/download'); ?>?file=<?= rawurlencode($file); ?>">
                            Download
                        </a>
                        <?php if ($isActiveFile): ?>
                            <form method="post" action="<?= base_url('diagnostics/logs/clear'); ?>" class="d-inline"
                                  onsubmit="return confirm('Arsipkan log aktif? Data tidak dihapus, hanya diganti nama.');">
                                <?= csrf_field(); ?>
                                <input type="hidden" name="type" value="<?= esc($type); ?>">
                                <input type="hidden" name="file" value="<?= esc($file); ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger">Arsipkan</button>
                            </form>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>

            <form method="get" action="<?= $baseLogs; ?>" class="row gy-2 gx-2 align-items-end mb-3">
                <input type="hidden" name="type" value="<?= esc($type); ?>">

                <div class="col-xl-3 col-md-6">
                    <label class="form-label small mb-1">File log</label>
                    <select name="file" class="form-select form-select-sm">
                        <?php if ($files === []): ?>
                            <option value="">Belum ada file</option>
                        <?php endif; ?>
                        <?php foreach ($files as $available): ?>
                            <option value="<?= esc($available['name']); ?>"
                                <?= $available['name'] === $filters['file'] ? 'selected' : ''; ?>>
                                <?= esc($available['name']); ?><?= $available['active'] ? ' (aktif)' : ''; ?>
                                — <?= $humanBytes($available['size']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-xl-2 col-md-6">
                    <label class="form-label small mb-1">
                        Min <?= $isClient ? 'load (ms)' : 'durasi (detik)'; ?>
                    </label>
                    <input type="number" min="0" step="<?= $isClient ? '1' : '0.001'; ?>"
                           class="form-control form-control-sm" name="min"
                           value="<?= esc($filters['min']); ?>">
                </div>

                <div class="col-xl-3 col-md-6">
                    <label class="form-label small mb-1"><?= $isClient ? 'Cari URL' : 'Cari path'; ?></label>
                    <input type="text" class="form-control form-control-sm" name="q"
                           placeholder="<?= $isClient ? 'employee' : '/employee'; ?>"
                           value="<?= esc($filters['q']); ?>">
                </div>

                <?php if (! $isClient): ?>
                    <div class="col-xl-1 col-md-6">
                        <label class="form-label small mb-1">Status</label>
                        <input type="text" class="form-control form-control-sm" name="status"
                               placeholder="200" value="<?= esc($filters['status']); ?>">
                    </div>
                <?php endif; ?>

                <div class="col-xl-1 col-md-6">
                    <label class="form-label small mb-1">User</label>
                    <input type="text" class="form-control form-control-sm" name="user"
                           value="<?= esc($filters['user']); ?>">
                </div>

                <?php if ($isClient): ?>
                    <div class="col-xl-2 col-md-6">
                        <div class="form-check mt-4">
                            <input class="form-check-input" type="checkbox" name="hung" value="1"
                                   id="hungFilter" <?= $filters['hung'] ? 'checked' : ''; ?>>
                            <label class="form-check-label small" for="hungFilter">Hanya hang</label>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="col-xl-2 col-md-6">
                    <label class="form-label small mb-1">Urutkan</label>
                    <select name="sort" class="form-select form-select-sm">
                        <option value="time" <?= $filters['sort'] === 'time' ? 'selected' : ''; ?>>Terbaru</option>
                        <option value="value" <?= $filters['sort'] === 'value' ? 'selected' : ''; ?>>
                            <?= $isClient ? 'Load terbesar' : 'Durasi terbesar'; ?>
                        </option>
                    </select>
                </div>

                <div class="col-12">
                    <button type="submit" class="btn btn-sm btn-primary">Terapkan</button>
                    <a href="<?= $baseLogs; ?>?type=<?= esc($type); ?>" class="btn btn-sm btn-light">Reset</a>
                </div>
            </form>

            <div class="text-muted small mb-2">
                File: <code><?= esc($file); ?></code>
                <?php if ($fileExists): ?>
                    — <?= $humanBytes($fileSize); ?>
                    <?php if ($fileMtime > 0): ?>, terakhir diubah <?= date('d M Y H:i:s', $fileMtime); ?><?php endif; ?>
                <?php endif; ?>
                <span class="ms-2">
                    Menampilkan <?= number_format($from); ?>–<?= number_format($to); ?>
                    dari <?= number_format($total); ?> baris cocok.
                </span>
            </div>

            <div class="table-responsive">
                <table class="table table-sm table-striped table-hover align-middle mb-0">
                    <thead class="table-light">
                        <?php if ($isClient): ?>
                            <tr>
                                <th>Waktu</th>
                                <th>URL</th>
                                <th class="text-end">TTFB</th>
                                <th class="text-end">DCL</th>
                                <th class="text-end">Load</th>
                                <th>Long task</th>
                                <th>Hung</th>
                                <th>User</th>
                                <th>IP</th>
                                <th>UA</th>
                            </tr>
                        <?php else: ?>
                            <tr>
                                <th>Waktu</th>
                                <th>Method</th>
                                <th>Path</th>
                                <th class="text-end">Durasi</th>
                                <th class="text-end">Query</th>
                                <th class="text-end">QTime</th>
                                <th>Status</th>
                                <th>User</th>
                                <th>IP</th>
                            </tr>
                        <?php endif; ?>
                    </thead>
                    <tbody>
                        <?php if ($total === 0): ?>
                            <tr>
                                <td colspan="<?= $isClient ? 10 : 9; ?>">
                                    <?php if (! $fileExists): ?>
                                        <div class="alert alert-info mb-0">
                                            File <code><?= esc($file); ?></code> belum dibuat. Log akan muncul otomatis
                                            <?= $isClient
                                                ? 'saat browser pengguna melaporkan halaman lambat/hang.'
                                                : 'saat ada request yang lebih lambat dari 2 detik.'; ?>
                                        </div>
                                    <?php else: ?>
                                        <div class="alert alert-info mb-0">
                                            Tidak ada baris yang cocok dengan filter.
                                            <a href="<?= $baseLogs; ?>?type=<?= esc($type); ?>">Reset filter</a>.
                                        </div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($rows as $row): ?>
                                <?php if ($isClient): ?>
                                    <tr>
                                        <td class="text-nowrap small"><?= esc($row['ts_text']); ?></td>
                                        <td style="max-width: 320px;">
                                            <span class="text-break small"><?= esc($row['url']); ?></span>
                                        </td>
                                        <td class="text-end"><?= $msBadge($row['ttfb'], 1500, 800); ?></td>
                                        <td class="text-end"><?= $msBadge($row['dcl'], 3000, 1500); ?></td>
                                        <td class="text-end"><?= $msBadge($row['load'], 3000, 1500); ?></td>
                                        <td class="small">
                                            <?php if ($row['long_task_count'] > 0): ?>
                                                <details>
                                                    <summary class="text-nowrap">
                                                        <?= number_format($row['long_task_total']); ?> ms /
                                                        <?= number_format($row['long_task_count']); ?>x
                                                    </summary>
                                                    <pre class="small mb-0 mt-1"><?= esc(json_encode($row['long_tasks'], JSON_PRETTY_PRINT)); ?></pre>
                                                </details>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($row['hung']): ?>
                                                <span class="badge bg-danger">ya</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">tidak</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= esc($row['user']); ?></td>
                                        <td class="small"><?= esc($row['ip']); ?></td>
                                        <td class="small text-muted" style="max-width: 220px;"
                                            title="<?= esc($row['ua']); ?>">
                                            <?= esc(mb_strimwidth($row['ua'], 0, 70, '…')); ?>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <tr>
                                        <td class="text-nowrap small"><?= esc($row['ts_text']); ?></td>
                                        <td><span class="badge bg-light text-dark border"><?= esc($row['method']); ?></span></td>
                                        <td style="max-width: 380px;">
                                            <code class="small"><?= esc($row['path']); ?></code>
                                        </td>
                                        <td class="text-end"><?= $durBadge($row['dur']); ?></td>
                                        <td class="text-end"><?= number_format($row['queries']); ?></td>
                                        <td class="text-end small">
                                            <?= number_format($row['qtime'], 3); ?> s
                                        </td>
                                        <td><?= $statusBadge($row['status']); ?></td>
                                        <td><?= esc($row['user']); ?></td>
                                        <td class="small"><?= esc($row['ip']); ?></td>
                                    </tr>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($pages > 1): ?>
                <nav class="mt-3" aria-label="Pagination">
                    <ul class="pagination pagination-sm justify-content-center mb-0">
                        <li class="page-item <?= $page <= 1 ? 'disabled' : ''; ?>">
                            <a class="page-link" href="<?= $buildUrl(['page' => max(1, $page - 1)]); ?>">«</a>
                        </li>
                        <?php for ($p = $pageStart; $p <= $pageEnd; $p++): ?>
                            <li class="page-item <?= $p === $page ? 'active' : ''; ?>">
                                <a class="page-link" href="<?= $buildUrl(['page' => $p]); ?>"><?= $p; ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?= $page >= $pages ? 'disabled' : ''; ?>">
                            <a class="page-link" href="<?= $buildUrl(['page' => min($pages, $page + 1)]); ?>">»</a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>

        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        // Health badge (DB + environment) on page open.
        var badge = document.getElementById('healthBadge');

        if (badge) {
            fetch('<?= base_url('diagnostics/health'); ?>', {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin'
            }).then(function (response) {
                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }
                return response.json();
            }).then(function (data) {
                var db = data.db
                    ? '<span class="badge bg-success">DB OK</span>'
                    : '<span class="badge bg-danger">DB gagal</span>';
                badge.innerHTML = db
                    + ' <span class="badge bg-light text-dark border">' + data.environment + '</span>'
                    + ' <span class="badge bg-light text-dark border">PHP ' + data.php + '</span>'
                    + ' <span class="badge bg-light text-dark border">memory ' + data.memory_limit + '</span>';
            }).catch(function () {
                badge.innerHTML = '<span class="badge bg-danger">Health check gagal</span>';
            });
        }

        // Optional auto refresh, off by default, paused when the tab is hidden.
        var toggle = document.getElementById('autoRefresh');
        var timer = null;
        var storageKey = 'hrms-performance-auto-refresh';

        function stopTimer() {
            if (timer !== null) {
                clearInterval(timer);
                timer = null;
            }
        }

        function startTimer() {
            stopTimer();
            timer = setInterval(function () {
                if (document.visibilityState === 'visible') {
                    window.location.reload();
                }
            }, 15000);
        }

        if (toggle) {
            toggle.checked = window.localStorage.getItem(storageKey) === '1';

            if (toggle.checked) {
                startTimer();
            }

            toggle.addEventListener('change', function () {
                window.localStorage.setItem(storageKey, toggle.checked ? '1' : '0');

                if (toggle.checked) {
                    startTimer();
                } else {
                    stopTimer();
                }
            });

            window.addEventListener('beforeunload', stopTimer);
        }
    });
</script>

<?= $this->endSection() ?>
