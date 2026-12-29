<?php
/**
 * Activity / Audit Log (admin only)
 * Filters: search / action / module / date range · pagination · CSV export
 * Card view with clickable detail modal.
 */
require_once __DIR__ . '/../includes/auth.php';
require_role(['admin']);

$q        = trim($_GET['q'] ?? '');
$module   = trim($_GET['module'] ?? '');
$action   = trim($_GET['action'] ?? '');
$dateFrom = trim($_GET['from'] ?? '');
$dateTo   = trim($_GET['to'] ?? '');
$page     = max(1, (int) ($_GET['page'] ?? 1));
$perPage  = 25;

$where  = [];
$params = [];
if ($module !== '') { $where[] = 'a.module = ?';  $params[] = $module; }
if ($action !== '') { $where[] = 'a.action = ?';  $params[] = $action; }
if ($q !== '') {
    $where[]  = '(a.description LIKE ? OR a.username LIKE ? OR u.nickname LIKE ?)';
    $params[] = "%$q%";
    $params[] = "%$q%";
    $params[] = "%$q%";
}
if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $where[]  = 'a.created_at >= ?';
    $params[] = $dateFrom . ' 00:00:00';
}
if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $where[]  = 'a.created_at <= ?';
    $params[] = $dateTo . ' 23:59:59';
}

$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$baseSql  = 'FROM activity_logs a LEFT JOIN users u ON u.user_id = a.user_id' . $whereSql;

/**
 * Before/after rows for one log entry.
 * New entries store them as JSON (changes_json); older entries only have the
 * description, so the pairs are parsed out of text like "field: old → new".
 */
function log_change_rows(array $log): array
{
    $json = $log['changes_json'] ?? null;
    if (is_string($json) && $json !== '') {
        $decoded = json_decode($json, true);
        if (is_array($decoded)) {
            $rows = [];
            foreach ($decoded as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $rows[] = [
                    'field'  => (string) ($row['field'] ?? ''),
                    'before' => (string) ($row['before'] ?? ''),
                    'after'  => (string) ($row['after'] ?? ''),
                ];
            }
            if ($rows) {
                return $rows;
            }
        }
    }
    return log_changes_from_string((string) ($log['description'] ?? ''));
}

/** One-line rendering of the change rows (used by the CSV export). */
function log_change_text(array $rows): string
{
    return implode('; ', array_map(
        static fn (array $r): string => $r['field'] . ': ' . $r['before'] . ' → ' . $r['after'],
        $rows
    ));
}

// ---- CSV export (customisable columns + scope, reuses the current filters) ----
$exportColumns = [
    'log_id'      => 'Log ID',
    'created_at'  => 'Date & Time',
    'username'    => 'Username',
    'nickname'    => 'Nickname',
    'role'        => 'Role',
    'action'      => 'Action',
    'module'      => 'Module',
    'description' => 'Description',
    'changes'     => 'Changes (before → after)',
    'ip_address'  => 'IP Address',
];

// Prefix for the downloaded file name: "<Company name>_activity log_<date>"
$companyPrefix = trim(preg_replace('/\s+/', ' ', preg_replace('/[\\\\\\/:*?"<>|]+/', '', (string) setting('company_name', APP_NAME))));
if ($companyPrefix === '') {
    $companyPrefix = 'Inventory System';
}

if (($_GET['export'] ?? '') === 'csv') {
    // Columns chosen in the export dialog (nothing ticked -> export them all)
    $picked = $_GET['cols'] ?? [];
    if (!is_array($picked)) {
        $picked = [];
    }
    $picked = array_values(array_intersect(array_keys($exportColumns), $picked));
    if (!$picked) {
        $picked = array_keys($exportColumns);
    }

    $scope       = ($_GET['scope'] ?? 'filtered') === 'all' ? 'all' : 'filtered';
    $onlyChanges = ($_GET['only_changes'] ?? '') === '1';

    $exportSql = 'SELECT a.*, u.nickname, u.role AS user_role
                  FROM activity_logs a LEFT JOIN users u ON u.user_id = a.user_id'
               . ($scope === 'all' ? '' : $whereSql)
               . ' ORDER BY a.log_id DESC';
    $stmt = $pdo->prepare($exportSql);
    $stmt->execute($scope === 'all' ? [] : $params);

    $exportRows = [];
    foreach ($stmt as $row) {
        $changeRows = log_change_rows($row);
        if ($onlyChanges && !$changeRows) {
            continue; // only entries that actually have before/after values
        }
        $exportRows[] = ['row' => $row, 'changes' => $changeRows];
    }

    // Build the table once (header row + data rows) - shared by both formats
    $table = [array_map(static fn (string $c): string => $exportColumns[$c], $picked)];
    foreach ($exportRows as $item) {
        $row  = $item['row'];
        $line = [];
        foreach ($picked as $col) {
            switch ($col) {
                case 'log_id':      $line[] = (string) $row['log_id']; break;
                case 'created_at':  $line[] = date('Y-m-d H:i:s', strtotime((string) $row['created_at'])); break;
                case 'username':    $line[] = (string) $row['username']; break;
                case 'nickname':    $line[] = (string) $row['nickname']; break;
                case 'role':        $line[] = $row['user_role'] ? ucfirst((string) $row['user_role']) : ''; break;
                case 'action':      $line[] = (string) $row['action']; break;
                case 'module':      $line[] = (string) $row['module']; break;
                case 'description': $line[] = (string) $row['description']; break;
                case 'changes':     $line[] = log_change_text($item['changes']); break;
                case 'ip_address':  $line[] = (string) $row['ip_address']; break;
            }
        }
        $table[] = $line;
    }

    // File name: "<Company name>_activity log_<date>"
    $baseName = $companyPrefix . '_activity log_' . date('Y-m-d');

    $format = strtolower((string) ($_GET['format'] ?? 'xlsx')) === 'csv' ? 'csv' : 'xlsx';

    header('Cache-Control: no-store');

    if ($format === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $baseName . '.csv"');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows ₱ / → correctly
        foreach ($table as $line) {
            fputcsv($out, $line);
        }
        fclose($out);
    } else {
        // Styled Excel workbook: bold blue header, borders, sized columns,
        // frozen header row and a filter on the header
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $baseName . '.xlsx"');
        echo xlsx_build($table, 'Activity Log');
    }

    // Leave a trail of the export itself (added after the rows were read)
    $count = count($exportRows);
    log_activity(
        'EXPORT',
        'ACTIVITY_LOG',
        'Exported ' . $count . ' activity log ' . ($count === 1 ? 'entry' : 'entries') . ' to ' . strtoupper($format)
    );
    exit;
}

// ---- Count + pagination ----
$stmt = $pdo->prepare('SELECT COUNT(*) ' . $baseSql);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$grandTotal = (int) $pdo->query('SELECT COUNT(*) FROM activity_logs')->fetchColumn();
$pages = max(1, (int) ceil($total / $perPage));
if ($page > $pages) {
    $page = $pages;
}
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    'SELECT a.*, u.nickname, u.role AS user_role ' . $baseSql . ' ORDER BY a.log_id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset
);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$modules = $pdo->query('SELECT DISTINCT module FROM activity_logs ORDER BY module ASC')->fetchAll(PDO::FETCH_COLUMN);
$actions = $pdo->query('SELECT DISTINCT action FROM activity_logs ORDER BY action ASC')->fetchAll(PDO::FETCH_COLUMN);

// Colour-coded actions (Bootstrap 5.3 subtle badges adapt to dark mode)
$actionStyles = [
    'CREATE' => 'bg-success-subtle text-success-emphasis',
    'UPDATE' => 'bg-info-subtle text-info-emphasis',
    'DELETE' => 'bg-danger-subtle text-danger-emphasis',
    'LOGIN'  => 'bg-secondary-subtle text-secondary-emphasis',
    'LOGOUT' => 'bg-secondary-subtle text-secondary-emphasis',
    'EXPORT' => 'bg-primary-subtle text-primary-emphasis',
];

/** Build a filter-preserving URL (used for pagination / export links). */
function log_filter_url(array $extra = []): string
{
    $query = array_merge($_GET, $extra);
    unset($query['export']);
    return url('activity-log') . '?' . http_build_query($query);
}

$pageTitle = 'Activity Log';
require_once __DIR__ . '/../includes/header.php';
?>

<?= flash_render() ?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <h1 class="h3 mb-0">&#128220; Activity Log</h1>
    <button type="button" class="btn btn-sm btn-outline-success" data-bs-toggle="modal" data-bs-target="#exportModal">
        &#11015; Export CSV
    </button>
</div>

<!-- Export dialog: pick the columns + the scope of the export -->
<div class="modal fade" id="exportModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content border-0 shadow" method="get" action="<?= url('activity-log') ?>">
            <input type="hidden" name="export" value="csv">
            <!-- keep the filters that are currently active -->
            <input type="hidden" name="q" value="<?= e($q) ?>">
            <input type="hidden" name="module" value="<?= e($module) ?>">
            <input type="hidden" name="action" value="<?= e($action) ?>">
            <input type="hidden" name="from" value="<?= e($dateFrom) ?>">
            <input type="hidden" name="to" value="<?= e($dateTo) ?>">

            <div class="modal-header bg-primary text-white">
                <span class="fw-semibold">&#11015; Export Activity Log</span>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <div class="text-muted small mb-1">Export scope</div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="scope" id="expScopeFiltered" value="filtered" checked>
                        <label class="form-check-label" for="expScopeFiltered">
                            Current filters <span class="text-muted small">(<?= $total ?> <?= $total === 1 ? 'entry' : 'entries' ?>)</span>
                        </label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="scope" id="expScopeAll" value="all">
                        <label class="form-check-label" for="expScopeAll">
                            Everything <span class="text-muted small">(<?= $grandTotal ?> entries)</span>
                        </label>
                    </div>
                </div>

                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" name="only_changes" value="1" id="expOnlyChanges">
                    <label class="form-check-label" for="expOnlyChanges">
                        Only entries that have <strong>before → after</strong> details
                    </label>
                </div>

                <div class="mb-3">
                    <div class="text-muted small mb-1">File format</div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="format" id="expFmtXlsx" value="xlsx" checked>
                        <label class="form-check-label" for="expFmtXlsx">
                            Excel <span class="text-muted small">(.xlsx &mdash; styled header, sized columns, filterable)</span>
                        </label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="format" id="expFmtCsv" value="csv">
                        <label class="form-check-label" for="expFmtCsv">
                            CSV <span class="text-muted small">(.csv &mdash; plain text)</span>
                        </label>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="text-muted small">Columns to include</span>
                    <span>
                        <button type="button" class="btn btn-sm btn-link p-0 me-2" id="expAll">All</button>
                        <button type="button" class="btn btn-sm btn-link p-0" id="expNone">None</button>
                    </span>
                </div>
                <div class="row g-2 border rounded-3 p-2">
                    <?php foreach ($exportColumns as $colKey => $colLabel): ?>
                        <div class="col-6">
                            <div class="form-check">
                                <input class="form-check-input exp-col" type="checkbox"
                                       name="cols[]" value="<?= e($colKey) ?>" id="exp_<?= e($colKey) ?>" checked>
                                <label class="form-check-label" for="exp_<?= e($colKey) ?>"><?= e($colLabel) ?></label>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="form-text mt-2">
                    Nothing ticked = every column is exported. Dates are written as <code>YYYY-MM-DD HH:MM:SS</code>.<br>
                    Saved as <code><?= e($companyPrefix) ?>_activity log_<?= date('Y-m-d') ?></code>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success">&#11015; Download</button>
            </div>
        </form>
    </div>
</div>

<!-- Filters -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-3">
        <form method="get" action="<?= url('activity-log') ?>" class="row g-2 align-items-end" id="logFilterForm">
            <div class="col-12 col-md-4">
                <label class="form-label fw-semibold small mb-1" for="fq">Search</label>
                <input type="search" class="form-control form-control-sm" id="fq" name="q"
                       placeholder="User, description..." value="<?= e($q) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label fw-semibold small mb-1" for="faction">Action</label>
                <select name="action" id="faction" class="form-select form-select-sm">
                    <option value="">All actions</option>
                    <?php foreach ($actions as $act): ?>
                        <option value="<?= e($act) ?>" <?= $action === $act ? 'selected' : '' ?>><?= e($act) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label fw-semibold small mb-1" for="fmodule">Module</label>
                <select name="module" id="fmodule" class="form-select form-select-sm">
                    <option value="">All modules</option>
                    <?php foreach ($modules as $m): ?>
                        <option value="<?= e($m) ?>" <?= $module === $m ? 'selected' : '' ?>><?= e($m) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label fw-semibold small mb-1" for="ffrom">From</label>
                <input type="date" class="form-control form-control-sm" id="ffrom" name="from" value="<?= e($dateFrom) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label fw-semibold small mb-1" for="fto">To</label>
                <input type="date" class="form-control form-control-sm" id="fto" name="to" value="<?= e($dateTo) ?>">
            </div>
            <div class="col-12 col-md-2 d-flex align-items-end gap-2">
                <input type="hidden" name="page" value="1">
                <!-- Fallback for browsers with JavaScript disabled; filters apply automatically otherwise -->
                <noscript>
                    <button type="submit" class="btn btn-sm btn-primary w-100">Filter</button>
                </noscript>
            </div>
        </form>
        <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
            <span class="text-muted" style="font-size:.75rem;">Filters apply automatically as you search or change an option.</span>
            <?php if ($q !== '' || $module !== '' || $action !== '' || $dateFrom !== '' || $dateTo !== ''): ?>
                <a href="<?= url('activity-log') ?>" class="btn btn-sm btn-link p-0">Reset filters</a>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Result count -->
<div class="d-flex justify-content-between align-items-center mb-2">
    <span class="text-muted small">
        Showing <?= $total > 0 ? ($offset + 1) : 0 ?>&ndash;<?= min($offset + $perPage, $total) ?> of <?= $total ?> entries
    </span>
</div>

<?php if (!$logs): ?>
    <div class="card border-0 shadow-sm">
        <div class="card-body text-center text-muted py-4">No activity found.</div>
    </div>
<?php endif; ?>

<!-- Card list (click a card to see full details) -->
<div class="d-flex flex-column gap-2">
    <?php foreach ($logs as $log): ?>
        <?php
        $style       = $actionStyles[$log['action']] ?? 'bg-secondary-subtle text-secondary-emphasis';
        $displayUser = !empty($log['nickname']) ? $log['nickname'] . ' (' . $log['username'] . ')' : ($log['username'] ?: '—');
        $when        = date('M j, Y g:i:s A', strtotime($log['created_at']));
        $changeRows  = log_change_rows($log);
        $roleLabel   = $log['user_role'] ? ucfirst((string) $log['user_role']) : '—';
        ?>
        <div class="card border rounded-3 log-item user-item p-3"
             role="button" tabindex="0"
             data-when="<?= e($when) ?>"
             data-ts="<?= e(date('c', strtotime($log['created_at']))) ?>"
             data-user="<?= e($displayUser) ?>"
             data-username="<?= e($log['username'] ?? '') ?>"
             data-nickname="<?= e($log['nickname'] ?? '') ?>"
             data-role="<?= e($roleLabel) ?>"
             data-ip="<?= e($log['ip_address'] ?? '') ?>"
             data-action="<?= e($log['action']) ?>"
             data-action-style="<?= e($style) ?>"
             data-module="<?= e($log['module']) ?>"
             data-desc="<?= e($log['description'] ?? '') ?>"
             data-changes="<?= e(json_encode($changeRows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="badge <?= e($style) ?>"><?= e($log['action']) ?></span>
                <span class="badge log-module"><?= e($log['module']) ?></span>
                <span class="small text-muted ms-auto"><?= e($when) ?></span>
            </div>
            <div class="mt-2 fw-semibold text-truncate"><?= e($log['description'] ?: '(no description)') ?></div>
            <div class="small text-muted mt-1 d-flex flex-wrap align-items-center gap-2">
                <span>&#128100; <?= e($displayUser) ?></span>
                <?php if ($changeRows): ?>
                    <span class="badge log-change-count"><?= count($changeRows) ?> change<?= count($changeRows) === 1 ? '' : 's' ?></span>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php if ($pages > 1): ?>
<nav class="mt-4" aria-label="Activity log pages">
    <ul class="pagination pagination-sm justify-content-center flex-wrap">
        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
            <a class="page-link" href="<?= e(log_filter_url(['page' => $page - 1])) ?>">&laquo;</a>
        </li>
        <?php for ($p = max(1, $page - 2); $p <= min($pages, $page + 2); $p++): ?>
            <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                <a class="page-link" href="<?= e(log_filter_url(['page' => $p])) ?>"><?= $p ?></a>
            </li>
        <?php endfor; ?>
        <li class="page-item <?= $page >= $pages ? 'disabled' : '' ?>">
            <a class="page-link" href="<?= e(log_filter_url(['page' => $page + 1])) ?>">&raquo;</a>
        </li>
    </ul>
</nav>
<?php endif; ?>

<!-- Log detail modal -->
<div class="modal fade" id="logModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white">
                <span class="fw-semibold">&#128220; Log Detail</span>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                    <span id="logmAction" class="badge">ACTION</span>
                    <span id="logmModuleBadge" class="badge log-module">MODULE</span>
                    <span id="logmWhen" class="small text-muted ms-auto"></span>
                </div>

                <div class="mb-3">
                    <div class="text-muted small mb-1">Description</div>
                    <div id="logmDesc" class="p-2 rounded-3 border" style="white-space: pre-wrap; word-break: break-word;"></div>
                </div>

                <!-- Before / after values of everything that was modified -->
                <div id="logmChangesWrap" class="mb-3 d-none">
                    <div class="text-muted small mb-1">What changed</div>
                    <div class="table-responsive rounded-3 border">
                        <table class="table table-sm align-middle mb-0 log-changes">
                            <thead>
                                <tr>
                                    <th scope="col">Field</th>
                                    <th scope="col">Before</th>
                                    <th scope="col">After</th>
                                </tr>
                            </thead>
                            <tbody id="logmChanges"></tbody>
                        </table>
                    </div>
                </div>

                <div id="logmNoChanges" class="alert alert-secondary py-2 px-3 small mb-3 d-none">
                    No field-level details were recorded for this entry (older log entries only store the description).
                </div>

                <div class="border-top pt-3 small">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Performed by</span><span id="logmUser" class="fw-semibold"></span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Role</span><span id="logmRole"></span>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span class="text-muted">IP address</span><span id="logmIp"></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    // Filters apply automatically: dropdowns / dates submit on change,
    // the search box submits once typing pauses.
    var filterForm = document.getElementById('logFilterForm');
    if (!filterForm) return;

    function applyFilters() {
        var pageInput = filterForm.querySelector('input[name="page"]');
        if (pageInput) pageInput.value = '1'; // start from the first page
        filterForm.submit();
    }

    ['faction', 'fmodule', 'ffrom', 'fto'].forEach(function (id) {
        var field = document.getElementById(id);
        if (field) field.addEventListener('change', applyFilters);
    });

    var searchBox = document.getElementById('fq');
    if (searchBox) {
        var timer = null;
        searchBox.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(applyFilters, 450);
        });
        // Pressing Enter applies immediately (cancels the pending pause timer)
        searchBox.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                clearTimeout(timer);
                applyFilters();
            }
        });
    }
})();
</script>

<script>
(function () {
    // Export dialog: quickly tick / untick every column
    var cols = document.querySelectorAll('.exp-col');
    var allBtn  = document.getElementById('expAll');
    var noneBtn = document.getElementById('expNone');
    if (allBtn)  allBtn.addEventListener('click', function () { cols.forEach(function (c) { c.checked = true; }); });
    if (noneBtn) noneBtn.addEventListener('click', function () { cols.forEach(function (c) { c.checked = false; }); });
})();
</script>

<script>
(function () {
    var modalEl = document.getElementById('logModal');
    if (!modalEl) return;
    var bsModal = null;

    function openLog(card) {
        var d = card.dataset;
        var act = document.getElementById('logmAction');
        act.textContent = d.action;
        act.className = 'badge ' + (d.actionStyle || 'bg-secondary-subtle text-secondary-emphasis');

        document.getElementById('logmModuleBadge').textContent = d.module;
        document.getElementById('logmWhen').textContent = d.when;
        document.getElementById('logmUser').textContent = d.user;
        document.getElementById('logmRole').textContent = d.role || '—';
        document.getElementById('logmIp').textContent = d.ip || '—';
        document.getElementById('logmDesc').textContent = d.desc || '(no description)';

        // Before → after table
        var rows = [];
        try { rows = JSON.parse(d.changes || '[]') || []; } catch (err) { rows = []; }
        renderChanges(rows, d.action);

        if (!bsModal) bsModal = new bootstrap.Modal(modalEl);
        bsModal.show();
    }

    function cell(text, className) {
        var td = document.createElement('td');
        if (className) {
            var span = document.createElement('span');
            span.className = className;
            span.textContent = text || '(none)';
            td.appendChild(span);
        } else {
            td.textContent = text || '(none)';
        }
        return td;
    }

    function renderChanges(rows, action) {
        var tbody = document.getElementById('logmChanges');
        var wrap  = document.getElementById('logmChangesWrap');
        var empty = document.getElementById('logmNoChanges');
        if (!tbody || !wrap) return;

        tbody.innerHTML = '';
        if (!rows.length) {
            wrap.classList.add('d-none');
            // Sign-in / sign-out entries never carry field changes - don't nag about it
            var hasFieldChanges = (action !== 'LOGIN' && action !== 'LOGOUT');
            if (empty) empty.classList.toggle('d-none', !hasFieldChanges);
            return;
        }
        if (empty) empty.classList.add('d-none');
        wrap.classList.remove('d-none');

        rows.forEach(function (row) {
            var tr = document.createElement('tr');
            var field = document.createElement('td');
            field.className = 'fw-semibold';
            field.textContent = row.field || '';
            tr.appendChild(field);
            tr.appendChild(cell(row.before, 'log-before'));
            tr.appendChild(cell(row.after, 'log-after'));
            tbody.appendChild(tr);
        });
    }

    document.querySelectorAll('.log-item').forEach(function (card) {
        card.addEventListener('click', function () { openLog(card); });
        card.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); openLog(card); }
        });
    });
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
