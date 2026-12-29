<?php
/**
 * Stock History - every stock movement (purchases, sales, adjustments, transfers, losses, returns)
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();

inventory_ensure_schema();

$q       = trim($_GET['q'] ?? '');
$type    = trim($_GET['type'] ?? '');
$locId   = (int) ($_GET['loc'] ?? 0);
$from    = trim($_GET['from'] ?? '');
$to      = trim($_GET['to'] ?? '');
$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 30;

$where  = [];
$params = [];
if ($q !== '') {
    $where[]  = '(i.name LIKE ? OR i.sku LIKE ? OR t.notes LIKE ?)';
    $params[] = "%$q%";
    $params[] = "%$q%";
    $params[] = "%$q%";
}
if ($type !== '') {
    $where[]  = 't.transaction_type = ?';
    $params[] = $type;
}
if ($locId > 0) {
    $where[]  = 't.location_id = ?';
    $params[] = $locId;
}
if ($from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
    $where[]  = 't.transaction_date >= ?';
    $params[] = $from . ' 00:00:00';
}
if ($to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
    $where[]  = 't.transaction_date <= ?';
    $params[] = $to . ' 23:59:59';
}

$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$baseSql  = 'FROM inventory_transactions t
             LEFT JOIN items i ON i.item_id = t.item_id
             LEFT JOIN locations l ON l.location_id = t.location_id
             LEFT JOIN item_units u ON u.unit_id = i.unit_id
             LEFT JOIN users usr ON usr.user_id = t.user_id' . $whereSql;

$stmt = $pdo->prepare('SELECT COUNT(*) ' . $baseSql);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$pages = max(1, (int) ceil($total / $perPage));
if ($page > $pages) {
    $page = $pages;
}
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    'SELECT t.*, i.name AS item_name, i.sku, l.name AS location_name,
            u.symbol AS unit_symbol, usr.username
     ' . $baseSql . ' ORDER BY t.transaction_id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$types     = $pdo->query('SELECT DISTINCT transaction_type FROM inventory_transactions ORDER BY transaction_type')->fetchAll(PDO::FETCH_COLUMN);
$locations = $pdo->query('SELECT location_id, name FROM locations ORDER BY name ASC')->fetchAll();

// Totals for the summary strip (same filters as the list)
$sumStmt = $pdo->prepare(
    'SELECT
        COALESCE(SUM(CASE WHEN t.transaction_type IN (\'PURCHASE\',\'RETURN\') THEN t.quantity ELSE 0 END), 0) AS qty_in,
        COALESCE(SUM(CASE WHEN t.transaction_type IN (\'SALE\',\'LOSS\') THEN t.quantity ELSE 0 END), 0) AS qty_out,
        COALESCE(SUM(CASE WHEN t.transaction_type = \'TRANSFER\' THEN t.quantity ELSE 0 END), 0) AS qty_move
     ' . $baseSql
);
$sumStmt->execute($params);
$sum = $sumStmt->fetch() ?: ['qty_in' => 0, 'qty_out' => 0, 'qty_move' => 0];

/** Build a filter-preserving URL. */
function history_url(array $extra = []): string
{
    return url('stock-history') . '?' . http_build_query(array_merge($_GET, $extra));
}

$pageTitle = 'Stock History';
require_once __DIR__ . '/../includes/header.php';
$cur = (string) setting('currency_symbol', '₱');
?>

<?= flash_render() ?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h3 mb-0">&#128337; Stock History</h1>
        <div class="text-muted small">Every stock movement in one place</div>
    </div>
    <a href="<?= url('stock') ?>" class="btn btn-sm btn-outline-primary">&#128230; Back to Inventory</a>
</div>

<!-- Summary strip -->
<div class="row g-3 mb-4">
    <div class="col-4">
        <div class="card border-0 shadow-sm h-100 inv-kpi">
            <div class="card-body d-flex align-items-center gap-3 py-3">
                <div class="stat-icon bg-success-subtle text-success">&#11014;&#65039;</div>
                <div>
                    <div class="stat-value"><?= number_format((float) $sum['qty_in'], 2) ?></div>
                    <div class="stat-label">Stock in</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-4">
        <div class="card border-0 shadow-sm h-100 inv-kpi">
            <div class="card-body d-flex align-items-center gap-3 py-3">
                <div class="stat-icon bg-danger-subtle text-danger">&#11015;&#65039;</div>
                <div>
                    <div class="stat-value"><?= number_format((float) $sum['qty_out'], 2) ?></div>
                    <div class="stat-label">Stock out</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-4">
        <div class="card border-0 shadow-sm h-100 inv-kpi">
            <div class="card-body d-flex align-items-center gap-3 py-3">
                <div class="stat-icon bg-secondary-subtle text-secondary">&#128260;</div>
                <div>
                    <div class="stat-value"><?= number_format((float) $sum['qty_move'], 2) ?></div>
                    <div class="stat-label">Transferred</div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-3">
        <form method="get" action="<?= url('stock-history') ?>" class="row g-2 align-items-end">
            <div class="col-12 col-md-3">
                <label class="form-label small fw-semibold mb-1" for="q">Search</label>
                <input type="search" class="form-control form-control-sm" id="q" name="q"
                       placeholder="Item, SKU, notes..." value="<?= e($q) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1" for="type">Type</label>
                <select name="type" id="type" class="form-select form-select-sm">
                    <option value="">All types</option>
                    <?php foreach ($types as $t): ?>
                        <option value="<?= e($t) ?>" <?= $type === $t ? 'selected' : '' ?>><?= e($t) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1" for="loc">Location</label>
                <select name="loc" id="loc" class="form-select form-select-sm">
                    <option value="0">All locations</option>
                    <?php foreach ($locations as $l): ?>
                        <option value="<?= (int) $l['location_id'] ?>" <?= $locId === (int) $l['location_id'] ? 'selected' : '' ?>>
                            <?= e($l['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1" for="from">From</label>
                <input type="date" class="form-control form-control-sm" id="from" name="from" value="<?= e($from) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1" for="to">To</label>
                <input type="date" class="form-control form-control-sm" id="to" name="to" value="<?= e($to) ?>">
            </div>
            <div class="col-12 col-md-1">
                <button type="submit" class="btn btn-sm btn-primary w-100">Filter</button>
            </div>
        </form>
        <?php if ($q !== '' || $type !== '' || $locId > 0 || $from !== '' || $to !== ''): ?>
            <a href="<?= url('stock-history') ?>" class="btn btn-sm btn-link p-0 mt-2">Reset filters</a>
        <?php endif; ?>
    </div>
</div>

<div class="d-flex justify-content-between align-items-center mb-2">
    <span class="text-muted small">
        Showing <?= $total > 0 ? ($offset + 1) : 0 ?>&ndash;<?= min($offset + $perPage, $total) ?> of <?= $total ?> movements
    </span>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>When</th>
                    <th>Item</th>
                    <th>Type</th>
                    <th class="text-end">Quantity</th>
                    <th>Location</th>
                    <th class="text-end">Unit cost</th>
                    <th>By</th>
                    <th>Notes</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="8" class="text-center text-muted py-4">No stock movements found.</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td class="small text-nowrap"><?= e(date('M j, Y g:i A', strtotime($r['transaction_date']))) ?></td>
                    <td>
                        <div class="fw-semibold"><?= e($r['item_name'] ?? '(deleted item)') ?></div>
                        <div class="small text-muted"><?= e($r['sku'] ?? '') ?></div>
                    </td>
                    <td><span class="badge <?= e(stock_type_badge($r['transaction_type'])) ?>"><?= e($r['transaction_type']) ?></span></td>
                    <td class="text-end fw-semibold"><?= number_format((float) $r['quantity'], 2) ?> <?= e($r['unit_symbol'] ?? '') ?></td>
                    <td><?= e($r['location_name'] ?? '&mdash;') ?></td>
                    <td class="text-end"><?= (float) $r['unit_cost'] > 0 ? e($cur) . number_format((float) $r['unit_cost'], 2) : '&mdash;' ?></td>
                    <td class="small"><?= e($r['username'] ?? '&mdash;') ?></td>
                    <td class="small text-muted"><?= e($r['notes'] ?? '') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($pages > 1): ?>
<nav class="mt-4" aria-label="Stock history pages">
    <ul class="pagination pagination-sm justify-content-center flex-wrap">
        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
            <a class="page-link" href="<?= e(history_url(['page' => $page - 1])) ?>">&laquo;</a>
        </li>
        <?php for ($p = max(1, $page - 2); $p <= min($pages, $page + 2); $p++): ?>
            <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                <a class="page-link" href="<?= e(history_url(['page' => $p])) ?>"><?= $p ?></a>
            </li>
        <?php endfor; ?>
        <li class="page-item <?= $page >= $pages ? 'disabled' : '' ?>">
            <a class="page-link" href="<?= e(history_url(['page' => $page + 1])) ?>">&raquo;</a>
        </li>
    </ul>
</nav>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
