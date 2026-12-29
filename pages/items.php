<?php
/**
 * Items - Master Data (products)
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();

$canManage = in_array($_SESSION['role'], ['admin', 'manager'], true);

$error    = '';
$editItem = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $itemId  = (int) ($_POST['item_id'] ?? 0);
        $sku     = trim($_POST['sku'] ?? '');
        $name    = trim($_POST['name'] ?? '');
        $desc    = trim($_POST['description'] ?? '');
        $catId   = ($_POST['category_id'] ?? '') !== '' ? (int) $_POST['category_id'] : null;
        $supId   = ($_POST['supplier_id'] ?? '') !== '' ? (int) $_POST['supplier_id'] : null;
        $unitId  = (int) ($_POST['unit_id'] ?? 0);
        $reorder = max(0, (int) ($_POST['reorder_point'] ?? 0));
        $maxStk  = max(0, (int) ($_POST['maximum_stock'] ?? 0));
        $cost    = (float) ($_POST['cost_price'] ?? 0);
        $sale    = (float) ($_POST['sale_price'] ?? 0);
        $active  = isset($_POST['is_active']) ? 1 : 0;

        if ($sku === '' || $name === '') {
            $error = 'SKU and item name are required.';
        } elseif ($unitId <= 0) {
            $error = 'Please choose a unit.';
        } elseif ($cost < 0 || $sale < 0) {
            $error = 'Prices cannot be negative.';
        } else {
            $chk = $pdo->prepare('SELECT item_id FROM items WHERE sku = ? AND item_id <> ? LIMIT 1');
            $chk->execute([$sku, $itemId]);
            if ($chk->fetch()) {
                $error = 'That SKU is already used by another item.';
            } else {
                $vals = [
                    $sku, $name, $desc === '' ? null : $desc,
                    $catId, $supId, $unitId,
                    $reorder, $maxStk, $cost, $sale, $active,
                ];
                if ($itemId > 0) {
                    $oldStmt = $pdo->prepare(
                        'SELECT sku, name, description, category_id, supplier_id, unit_id, reorder_point, maximum_stock, cost_price, sale_price, is_active
                         FROM items WHERE item_id = ?'
                    );
                    $oldStmt->execute([$itemId]);
                    $old = $oldStmt->fetch() ?: [];

                    // Lookup tables so the log shows names instead of raw IDs
                    $catNames = $pdo->query('SELECT category_id, name FROM categories')->fetchAll(PDO::FETCH_KEY_PAIR);
                    $supNames = $pdo->query('SELECT supplier_id, name FROM suppliers')->fetchAll(PDO::FETCH_KEY_PAIR);
                    $unitNames = $pdo->query('SELECT unit_id, name FROM item_units')->fetchAll(PDO::FETCH_KEY_PAIR);

                    $vals[] = $itemId;
                    $pdo->prepare(
                        'UPDATE items SET sku=?, name=?, description=?, category_id=?, supplier_id=?, unit_id=?, reorder_point=?, maximum_stock=?, cost_price=?, sale_price=?, is_active=? WHERE item_id=?'
                    )->execute($vals);

                    $changes = log_diff(
                        [
                            'sku'           => $old['sku'] ?? null,
                            'name'          => $old['name'] ?? null,
                            'description'   => $old['description'] ?? null,
                            'category_id'   => $catNames[$old['category_id'] ?? 0] ?? null,
                            'supplier_id'   => $supNames[$old['supplier_id'] ?? 0] ?? null,
                            'unit_id'       => $unitNames[$old['unit_id'] ?? 0] ?? null,
                            'reorder_point' => $old['reorder_point'] ?? null,
                            'maximum_stock' => $old['maximum_stock'] ?? null,
                            'cost_price'    => $old['cost_price'] ?? null,
                            'sale_price'    => $old['sale_price'] ?? null,
                            'is_active'     => (int) ($old['is_active'] ?? 0) ? 'Yes' : 'No',
                        ],
                        [
                            'sku'           => $sku,
                            'name'          => $name,
                            'description'   => $desc,
                            'category_id'   => $catId ? ($catNames[$catId] ?? '#' . $catId) : '',
                            'supplier_id'   => $supId ? ($supNames[$supId] ?? '#' . $supId) : '',
                            'unit_id'       => $unitNames[$unitId] ?? '#' . $unitId,
                            'reorder_point' => $reorder,
                            'maximum_stock' => $maxStk,
                            'cost_price'    => $cost,
                            'sale_price'    => $sale,
                            'is_active'     => $active ? 'Yes' : 'No',
                        ],
                        [
                            'sku'           => 'SKU',
                            'name'          => 'Name',
                            'description'   => 'Description',
                            'category_id'   => 'Category',
                            'supplier_id'   => 'Supplier',
                            'unit_id'       => 'Unit',
                            'reorder_point' => 'Reorder point',
                            'maximum_stock' => 'Maximum stock',
                            'cost_price'    => 'Cost price',
                            'sale_price'    => 'Sale price',
                            'is_active'     => 'Active',
                        ]
                    );
                    log_activity('UPDATE', 'ITEMS', 'Updated item: ' . $sku . ' - ' . $name, $changes);
                    flash_set('success', 'Item updated successfully.');
                } else {
                    $pdo->prepare(
                        'INSERT INTO items (sku, name, description, category_id, supplier_id, unit_id, reorder_point, maximum_stock, cost_price, sale_price, is_active) VALUES (?,?,?,?,?,?,?,?,?,?,?)'
                    )->execute($vals);
                    log_activity('CREATE', 'ITEMS', 'Created item: ' . $sku . ' - ' . $name);
                    flash_set('success', 'Item created successfully.');
                }
                redirect(url('items'));
            }
        }
    } elseif ($action === 'delete') {
        $itemId = (int) ($_POST['item_id'] ?? 0);
        try {
            $pdo->prepare('DELETE FROM items WHERE item_id = ?')->execute([$itemId]);
            log_activity('DELETE', 'ITEMS', 'Deleted item #' . $itemId);
            flash_set('success', 'Item deleted.');
        } catch (PDOException $ex) {
            flash_set('danger', 'This item is used by transactions or documents and cannot be deleted.');
        }
        redirect(url('items'));
    }
}

if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM items WHERE item_id = ?');
    $stmt->execute([(int) $_GET['edit']]);
    $editItem = $stmt->fetch() ?: null;
}

$categories = $pdo->query('SELECT category_id, name FROM categories ORDER BY name ASC')->fetchAll();
$suppliers  = $pdo->query('SELECT supplier_id, name FROM suppliers ORDER BY name ASC')->fetchAll();
$units      = $pdo->query('SELECT unit_id, name, symbol FROM item_units ORDER BY name ASC')->fetchAll();

// Search + category filter
$q         = trim($_GET['q'] ?? '');
$catFilter = (int) ($_GET['category'] ?? 0);

$sql    = 'SELECT i.*, c.name AS category_name, u.name AS unit_name, u.symbol AS unit_symbol, s.name AS supplier_name
           FROM items i
           LEFT JOIN categories c ON c.category_id = i.category_id
           LEFT JOIN item_units u ON u.unit_id = i.unit_id
           LEFT JOIN suppliers  s ON s.supplier_id = i.supplier_id
           WHERE 1=1';
$params = [];
if ($q !== '') {
    $sql      .= ' AND (i.name LIKE ? OR i.sku LIKE ?)';
    $params[]  = '%' . $q . '%';
    $params[]  = '%' . $q . '%';
}
if ($catFilter > 0) {
    $sql      .= ' AND i.category_id = ?';
    $params[]  = $catFilter;
}
$sql .= ' ORDER BY i.name ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$items = $stmt->fetchAll();

$val = function (string $key, $default = '') use ($editItem) {
    if ($editItem !== null && isset($editItem[$key])) {
        return $editItem[$key];
    }
    return $_POST[$key] ?? $default;
};

$pageTitle = 'Items';
require_once __DIR__ . '/../includes/header.php';
?>

<?= flash_render() ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-0">&#128230; Items</h1>
    <span class="badge rounded-pill bg-primary-subtle text-primary"><?= count($items) ?> listed</span>
</div>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<?php if (!$canManage): ?>
    <div class="alert alert-info small">You have view-only access to this page.</div>
<?php endif; ?>

<?php if ($canManage && !$units): ?>
    <div class="alert alert-warning">
        You need at least one <a href="<?= url('units') ?>" class="alert-link">Unit</a> before you can add items.
    </div>
<?php endif; ?>

<div class="row g-4">
    <?php if ($canManage): ?>
    <div class="col-12 col-lg-4">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <span class="fw-semibold"><?= $editItem ? '&#9998; Edit Item' : '&#10133; Add Item' ?></span>
            </div>
            <div class="card-body p-3 p-sm-4">
                <form method="post" action="" novalidate>
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="item_id" value="<?= (int) ($editItem['item_id'] ?? 0) ?>">
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label fw-semibold" for="sku">SKU</label>
                            <input type="text" class="form-control" id="sku" name="sku" maxlength="50"
                                   value="<?= e((string) $val('sku')) ?>" placeholder="e.g. ITM-001" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold" for="unit_id">Unit</label>
                            <select class="form-select" id="unit_id" name="unit_id" required>
                                <option value="">Select...</option>
                                <?php foreach ($units as $un): ?>
                                    <option value="<?= (int) $un['unit_id'] ?>" <?= ((int) $val('unit_id') === (int) $un['unit_id']) ? 'selected' : '' ?>>
                                        <?= e($un['name']) ?><?= $un['symbol'] ? ' (' . e($un['symbol']) . ')' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="name">Item Name</label>
                        <input type="text" class="form-control" id="name" name="name" maxlength="100"
                               value="<?= e((string) $val('name')) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="description">Description</label>
                        <textarea class="form-control" id="description" name="description" rows="2"><?= e((string) $val('description')) ?></textarea>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label fw-semibold" for="category_id">Category</label>
                            <select class="form-select" id="category_id" name="category_id">
                                <option value="">None</option>
                                <?php foreach ($categories as $c): ?>
                                    <option value="<?= (int) $c['category_id'] ?>" <?= ((int) $val('category_id') === (int) $c['category_id']) ? 'selected' : '' ?>>
                                        <?= e($c['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold" for="supplier_id">Supplier</label>
                            <select class="form-select" id="supplier_id" name="supplier_id">
                                <option value="">None</option>
                                <?php foreach ($suppliers as $s): ?>
                                    <option value="<?= (int) $s['supplier_id'] ?>" <?= ((int) $val('supplier_id') === (int) $s['supplier_id']) ? 'selected' : '' ?>>
                                        <?= e($s['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label fw-semibold" for="cost_price">Cost Price</label>
                            <input type="number" step="0.01" min="0" class="form-control" id="cost_price" name="cost_price"
                                   value="<?= e((string) $val('cost_price', '0.00')) ?>">
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold" for="sale_price">Sale Price</label>
                            <input type="number" step="0.01" min="0" class="form-control" id="sale_price" name="sale_price"
                                   value="<?= e((string) $val('sale_price', '0.00')) ?>">
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label fw-semibold" for="reorder_point">Reorder Point</label>
                            <input type="number" min="0" class="form-control" id="reorder_point" name="reorder_point"
                                   value="<?= (int) $val('reorder_point', 0) ?>">
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold" for="maximum_stock">Max Stock</label>
                            <input type="number" min="0" class="form-control" id="maximum_stock" name="maximum_stock"
                                   value="<?= (int) $val('maximum_stock', 0) ?>">
                        </div>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="is_active" name="is_active"
                            <?= (!$editItem || (int) $editItem['is_active'] === 1) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is_active">Active</label>
                    </div>
                    <button type="submit" class="btn btn-primary"><?= $editItem ? 'Save Changes' : 'Add Item' ?></button>
                    <?php if ($editItem): ?>
                        <a href="<?= url('items') ?>" class="btn btn-outline-secondary">Cancel</a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="col-12 <?= $canManage ? 'col-lg-8' : '' ?>">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3"><span class="fw-semibold">All Items</span></div>
            <div class="card-body p-3">
                <form method="get" action="<?= url('items') ?>" class="d-flex flex-wrap gap-2 mb-3">
                    <input type="search" name="q" class="form-control form-control-sm" style="max-width: 220px;"
                           placeholder="Search name or SKU..." value="<?= e($q) ?>">
                    <select name="category" class="form-select form-select-sm" style="width: auto;">
                        <option value="">All categories</option>
                        <?php foreach ($categories as $c): ?>
                            <option value="<?= (int) $c['category_id'] ?>" <?= $catFilter === (int) $c['category_id'] ? 'selected' : '' ?>>
                                <?= e($c['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                    <?php if ($q !== '' || $catFilter > 0): ?>
                        <a href="<?= url('items') ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
                    <?php endif; ?>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Item</th>
                            <th>Category</th>
                            <th>Unit</th>
                            <th class="text-end">Cost</th>
                            <th class="text-end">Sale</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!$items): ?>
                        <tr><td colspan="7" class="text-center text-muted py-4">No items found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($items as $it): ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e($it['name']) ?></div>
                                <div class="small text-muted"><?= e($it['sku']) ?></div>
                            </td>
                            <td><?= e($it['category_name'] ?? '&mdash;') ?></td>
                            <td><?= e($it['unit_name']) ?><?= $it['unit_symbol'] ? ' <span class="text-muted small">(' . e($it['unit_symbol']) . ')</span>' : '' ?></td>
                            <td class="text-end"><?= e((string) setting('currency_symbol', '₱')) ?><?= number_format((float) $it['cost_price'], 2) ?></td>
                            <td class="text-end"><?= e((string) setting('currency_symbol', '₱')) ?><?= number_format((float) $it['sale_price'], 2) ?></td>
                            <td>
                                <?php if ((int) $it['is_active'] === 1): ?>
                                    <span class="badge bg-success">Active</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if ($canManage): ?>
                                    <a href="<?= url('items') ?>?edit=<?= (int) $it['item_id'] ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                                    <form method="post" action="" class="d-inline"
                                          onsubmit="return confirm('Delete this item?');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="item_id" value="<?= (int) $it['item_id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
