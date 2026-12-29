<?php
/**
 * Locations - Master Data
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();

$canManage = in_array($_SESSION['role'], ['admin', 'manager'], true);
$types     = ['warehouse', 'shelf', 'cooler', 'rack', 'freezer', 'other'];

$error    = '';
$editItem = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $locId  = (int) ($_POST['location_id'] ?? 0);
        $name   = trim($_POST['name'] ?? '');
        $code   = trim($_POST['code'] ?? '');
        $type   = $_POST['type'] ?? 'warehouse';
        $active = isset($_POST['is_active']) ? 1 : 0;

        if ($name === '') {
            $error = 'Location name is required.';
        } elseif (!in_array($type, $types, true)) {
            $error = 'Please choose a valid location type.';
        } else {
            $chk = $pdo->prepare('SELECT location_id FROM locations WHERE name = ? AND location_id <> ? LIMIT 1');
            $chk->execute([$name, $locId]);

            if ($chk->fetch()) {
                $error = 'That location name already exists.';
            } else {
                if ($locId > 0) {
                    $oldStmt = $pdo->prepare('SELECT name, code, type, is_active FROM locations WHERE location_id = ?');
                    $oldStmt->execute([$locId]);
                    $old = $oldStmt->fetch() ?: [];

                    $pdo->prepare('UPDATE locations SET name = ?, code = ?, type = ?, is_active = ? WHERE location_id = ?')
                        ->execute([$name, $code === '' ? null : $code, $type, $active, $locId]);

                    $changes = log_diff(
                        [
                            'name'      => $old['name'] ?? null,
                            'code'      => $old['code'] ?? null,
                            'type'      => $old['type'] ?? null,
                            'is_active' => (int) ($old['is_active'] ?? 0) ? 'Yes' : 'No',
                        ],
                        [
                            'name'      => $name,
                            'code'      => $code,
                            'type'      => $type,
                            'is_active' => $active ? 'Yes' : 'No',
                        ],
                        ['name' => 'Name', 'code' => 'Code', 'type' => 'Type', 'is_active' => 'Active']
                    );
                    log_activity('UPDATE', 'LOCATIONS', 'Updated location: ' . $name, $changes);
                    flash_set('success', 'Location updated successfully.');
                } else {
                    $pdo->prepare('INSERT INTO locations (name, code, type, is_active) VALUES (?, ?, ?, ?)')
                        ->execute([$name, $code === '' ? null : $code, $type, $active]);
                    log_activity('CREATE', 'LOCATIONS', 'Created location: ' . $name);
                    flash_set('success', 'Location created successfully.');
                }
                redirect(url('locations'));
            }
        }
    } elseif ($action === 'delete') {
        $locId = (int) ($_POST['location_id'] ?? 0);
        try {
            $pdo->prepare('DELETE FROM locations WHERE location_id = ?')->execute([$locId]);
            log_activity('DELETE', 'LOCATIONS', 'Deleted location #' . $locId);
            flash_set('success', 'Location deleted.');
        } catch (PDOException $ex) {
            flash_set('danger', 'This location is in use and cannot be deleted.');
        }
        redirect(url('locations'));
    }
}

// Edit mode (?edit=ID)
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM locations WHERE location_id = ?');
    $stmt->execute([(int) $_GET['edit']]);
    $editItem = $stmt->fetch() ?: null;
}

$locations = $pdo->query('SELECT * FROM locations ORDER BY name ASC')->fetchAll();

$pageTitle = 'Locations';
require_once __DIR__ . '/../includes/header.php';
?>

<?= flash_render() ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-0">&#127981; Locations</h1>
    <span class="badge rounded-pill bg-primary-subtle text-primary"><?= count($locations) ?> total</span>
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
                <span class="fw-semibold"><?= $editItem ? '&#9998; Edit Location' : '&#10133; Add Location' ?></span>
            </div>
            <div class="card-body p-3 p-sm-4">
                <form method="post" action="" novalidate>
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="location_id" value="<?= (int) ($editItem['location_id'] ?? 0) ?>">
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="name">Location Name</label>
                        <input type="text" class="form-control" id="name" name="name" maxlength="50"
                               value="<?= e($editItem ? $editItem['name'] : ($_POST['name'] ?? '')) ?>"
                               placeholder="e.g. Main Warehouse, Shelf A" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="code">Code</label>
                        <input type="text" class="form-control" id="code" name="code" maxlength="20"
                               value="<?= e($editItem ? ($editItem['code'] ?? '') : ($_POST['code'] ?? '')) ?>"
                               placeholder="e.g. WH-01">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="type">Type</label>
                        <select class="form-select" id="type" name="type" required>
                            <?php foreach ($types as $t): ?>
                                <option value="<?= e($t) ?>" <?= (($editItem['type'] ?? ($_POST['type'] ?? 'warehouse')) === $t) ? 'selected' : '' ?>>
                                    <?= e(ucfirst($t)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="is_active" name="is_active"
                            <?= (!$editItem || (int) $editItem['is_active'] === 1) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is_active">Active</label>
                    </div>
                    <button type="submit" class="btn btn-primary"><?= $editItem ? 'Save Changes' : 'Add Location' ?></button>
                    <?php if ($editItem): ?>
                        <a href="<?= url('locations') ?>" class="btn btn-outline-secondary">Cancel</a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="col-12 <?= $canManage ? 'col-lg-8' : '' ?>">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3"><span class="fw-semibold">All Locations</span></div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Name</th>
                            <th>Code</th>
                            <th>Type</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!$locations): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">No locations yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($locations as $l): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($l['name']) ?></td>
                            <td><?= e($l['code'] ?? '&mdash;') ?></td>
                            <td><span class="badge bg-info-subtle text-info"><?= e(ucfirst($l['type'])) ?></span></td>
                            <td>
                                <?php if ((int) $l['is_active'] === 1): ?>
                                    <span class="badge bg-success">Active</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if ($canManage): ?>
                                    <a href="<?= url('locations') ?>?edit=<?= (int) $l['location_id'] ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                                    <form method="post" action="" class="d-inline"
                                          onsubmit="return confirm('Delete this location?');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="location_id" value="<?= (int) $l['location_id'] ?>">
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
