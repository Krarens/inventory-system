<?php
/**
 * Units - Master Data (item_units)
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();

$canManage = in_array($_SESSION['role'], ['admin', 'manager'], true);

$error    = '';
$editItem = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $unitId  = (int) ($_POST['unit_id'] ?? 0);
        $name    = trim($_POST['name'] ?? '');
        $symbol  = trim($_POST['symbol'] ?? '');
        $decimal = isset($_POST['is_decimal']) ? 1 : 0;
        $active  = isset($_POST['is_active']) ? 1 : 0;

        if ($name === '') {
            $error = 'Unit name is required.';
        } else {
            // Name must be unique
            $chk = $pdo->prepare('SELECT unit_id FROM item_units WHERE name = ? AND unit_id <> ? LIMIT 1');
            $chk->execute([$name, $unitId]);

            if ($chk->fetch()) {
                $error = 'That unit name already exists.';
            } else {
                if ($unitId > 0) {
                    $oldStmt = $pdo->prepare('SELECT name, symbol, is_decimal, is_active FROM item_units WHERE unit_id = ?');
                    $oldStmt->execute([$unitId]);
                    $old = $oldStmt->fetch() ?: [];

                    $pdo->prepare('UPDATE item_units SET name = ?, symbol = ?, is_decimal = ?, is_active = ? WHERE unit_id = ?')
                        ->execute([$name, $symbol === '' ? null : $symbol, $decimal, $active, $unitId]);

                    $changes = log_diff(
                        [
                            'name'       => $old['name'] ?? null,
                            'symbol'     => $old['symbol'] ?? null,
                            'is_decimal' => (int) ($old['is_decimal'] ?? 0) ? 'Yes' : 'No',
                            'is_active'  => (int) ($old['is_active'] ?? 0) ? 'Yes' : 'No',
                        ],
                        [
                            'name'       => $name,
                            'symbol'     => $symbol,
                            'is_decimal' => $decimal ? 'Yes' : 'No',
                            'is_active'  => $active ? 'Yes' : 'No',
                        ],
                        ['name' => 'Name', 'symbol' => 'Symbol', 'is_decimal' => 'Allows decimals', 'is_active' => 'Active']
                    );
                    log_activity('UPDATE', 'UNITS', 'Updated unit: ' . $name, $changes);
                    flash_set('success', 'Unit updated successfully.');
                } else {
                    $pdo->prepare('INSERT INTO item_units (name, symbol, is_decimal, is_active) VALUES (?, ?, ?, ?)')
                        ->execute([$name, $symbol === '' ? null : $symbol, $decimal, $active]);
                    log_activity('CREATE', 'UNITS', 'Created unit: ' . $name);
                    flash_set('success', 'Unit created successfully.');
                }
                redirect(url('units'));
            }
        }
    } elseif ($action === 'delete') {
        $unitId = (int) ($_POST['unit_id'] ?? 0);
        try {
            $pdo->prepare('DELETE FROM item_units WHERE unit_id = ?')->execute([$unitId]);
            log_activity('DELETE', 'UNITS', 'Deleted unit #' . $unitId);
            flash_set('success', 'Unit deleted.');
        } catch (PDOException $ex) {
            flash_set('danger', 'This unit is being used by one or more items and cannot be deleted.');
        }
        redirect(url('units'));
    }
}

// Edit mode (?edit=ID)
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM item_units WHERE unit_id = ?');
    $stmt->execute([(int) $_GET['edit']]);
    $editItem = $stmt->fetch() ?: null;
}

$units = $pdo->query(
    'SELECT u.*, (SELECT COUNT(*) FROM items i WHERE i.unit_id = u.unit_id) AS item_count
     FROM item_units u
     ORDER BY u.name ASC'
)->fetchAll();

$pageTitle = 'Units';
require_once __DIR__ . '/../includes/header.php';
?>

<?= flash_render() ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-0">&#128207; Units</h1>
    <span class="badge rounded-pill bg-primary-subtle text-primary"><?= count($units) ?> total</span>
</div>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<?php if (!$canManage): ?>
    <div class="alert alert-info small">You have view-only access to this page.</div>
<?php endif; ?>

<div class="row g-4">
    <?php if ($canManage): ?>
    <div class="col-12 col-lg-4">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <span class="fw-semibold"><?= $editItem ? '&#9998; Edit Unit' : '&#10133; Add Unit' ?></span>
            </div>
            <div class="card-body p-3 p-sm-4">
                <form method="post" action="" novalidate>
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="unit_id" value="<?= (int) ($editItem['unit_id'] ?? 0) ?>">
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="name">Unit Name</label>
                        <input type="text" class="form-control" id="name" name="name" maxlength="20"
                               value="<?= e($editItem ? $editItem['name'] : ($_POST['name'] ?? '')) ?>"
                               placeholder="e.g. pieces, kilogram, liter" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="symbol">Symbol</label>
                        <input type="text" class="form-control" id="symbol" name="symbol" maxlength="10"
                               value="<?= e($editItem ? ($editItem['symbol'] ?? '') : ($_POST['symbol'] ?? '')) ?>"
                               placeholder="e.g. pc, kg, L">
                    </div>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" id="is_decimal" name="is_decimal"
                            <?= ($editItem && (int) $editItem['is_decimal'] === 1) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is_decimal">Allows decimal quantities (like kg)</label>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="is_active" name="is_active"
                            <?= (!$editItem || (int) $editItem['is_active'] === 1) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is_active">Active</label>
                    </div>
                    <button type="submit" class="btn btn-primary"><?= $editItem ? 'Save Changes' : 'Add Unit' ?></button>
                    <?php if ($editItem): ?>
                        <a href="<?= url('units') ?>" class="btn btn-outline-secondary">Cancel</a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- List -->
    <div class="col-12 <?= $canManage ? 'col-lg-8' : '' ?>">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3"><span class="fw-semibold">All Units</span></div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Name</th>
                            <th>Symbol</th>
                            <th>Decimal</th>
                            <th class="text-center">Items</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!$units): ?>
                        <tr><td colspan="6" class="text-center text-muted py-4">No units yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($units as $u): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($u['name']) ?></td>
                            <td><?= e($u['symbol'] ?? '&mdash;') ?></td>
                            <td><?= (int) $u['is_decimal'] === 1 ? 'Yes' : 'No' ?></td>
                            <td class="text-center"><?= (int) $u['item_count'] ?></td>
                            <td>
                                <?php if ((int) $u['is_active'] === 1): ?>
                                    <span class="badge bg-success">Active</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if ($canManage): ?>
                                    <a href="<?= url('units') ?>?edit=<?= (int) $u['unit_id'] ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                                    <form method="post" action="" class="d-inline"
                                          onsubmit="return confirm('Delete this unit?');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="unit_id" value="<?= (int) $u['unit_id'] ?>">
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
