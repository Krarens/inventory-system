<?php
/**
 * Categories - Master Data
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();

$canManage = in_array($_SESSION['role'], ['admin', 'manager'], true);

$error    = '';
$editItem = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $catId  = (int) ($_POST['category_id'] ?? 0);
        $name   = trim($_POST['name'] ?? '');
        $desc   = trim($_POST['description'] ?? '');
        $sort   = (int) ($_POST['sort_order'] ?? 0);
        $active = isset($_POST['is_active']) ? 1 : 0;

        if ($name === '') {
            $error = 'Category name is required.';
        } else {
            if ($catId > 0) {
                $oldStmt = $pdo->prepare('SELECT name, description, sort_order, is_active FROM categories WHERE category_id = ?');
                $oldStmt->execute([$catId]);
                $old = $oldStmt->fetch() ?: [];

                $pdo->prepare('UPDATE categories SET name = ?, description = ?, sort_order = ?, is_active = ? WHERE category_id = ?')
                    ->execute([$name, $desc === '' ? null : $desc, $sort, $active, $catId]);

                $changes = log_diff(
                    [
                        'name'        => $old['name'] ?? null,
                        'description' => $old['description'] ?? null,
                        'sort_order'  => $old['sort_order'] ?? null,
                        'is_active'   => (int) ($old['is_active'] ?? 0) ? 'Yes' : 'No',
                    ],
                    [
                        'name'        => $name,
                        'description' => $desc,
                        'sort_order'  => $sort,
                        'is_active'   => $active ? 'Yes' : 'No',
                    ],
                    ['name' => 'Name', 'description' => 'Description', 'sort_order' => 'Sort order', 'is_active' => 'Active']
                );
                log_activity('UPDATE', 'CATEGORIES', 'Updated category: ' . $name, $changes);
                flash_set('success', 'Category updated successfully.');
            } else {
                $pdo->prepare('INSERT INTO categories (name, description, sort_order, is_active) VALUES (?, ?, ?, ?)')
                    ->execute([$name, $desc === '' ? null : $desc, $sort, $active]);
                log_activity('CREATE', 'CATEGORIES', 'Created category: ' . $name);
                flash_set('success', 'Category created successfully.');
            }
            redirect(url('categories'));
        }
    } elseif ($action === 'delete') {
        $catId = (int) ($_POST['category_id'] ?? 0);
        $pdo->prepare('DELETE FROM categories WHERE category_id = ?')->execute([$catId]);
        log_activity('DELETE', 'CATEGORIES', 'Deleted category #' . $catId);
        flash_set('success', 'Category deleted.');
        redirect(url('categories'));
    }
}

// Edit mode (?edit=ID)
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM categories WHERE category_id = ?');
    $stmt->execute([(int) $_GET['edit']]);
    $editItem = $stmt->fetch() ?: null;
}

$categories = $pdo->query(
    'SELECT c.*, (SELECT COUNT(*) FROM items i WHERE i.category_id = c.category_id) AS item_count
     FROM categories c
     ORDER BY c.sort_order ASC, c.name ASC'
)->fetchAll();

$pageTitle = 'Categories';
require_once __DIR__ . '/../includes/header.php';
?>

<?= flash_render() ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-0">&#128203; Categories</h1>
    <span class="badge rounded-pill bg-primary-subtle text-primary"><?= count($categories) ?> total</span>
</div>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<?php if (!$canManage): ?>
    <div class="alert alert-info small">You have view-only access to this page.</div>
<?php endif; ?>

<div class="row g-4">
    <?php if ($canManage): ?>
    <!-- Create / Edit form -->
    <div class="col-12 col-lg-4">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <span class="fw-semibold">
                    <?= $editItem ? '&#9998; Edit Category' : '&#10133; Add Category' ?>
                </span>
            </div>
            <div class="card-body p-3 p-sm-4">
                <form method="post" action="" novalidate>
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="category_id" value="<?= (int) ($editItem['category_id'] ?? 0) ?>">
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="name">Name</label>
                        <input type="text" class="form-control" id="name" name="name" maxlength="100"
                               value="<?= e($editItem ? $editItem['name'] : ($_POST['name'] ?? '')) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="description">Description</label>
                        <textarea class="form-control" id="description" name="description" rows="2"><?= e($editItem ? ($editItem['description'] ?? '') : ($_POST['description'] ?? '')) ?></textarea>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label fw-semibold" for="sort_order">Sort Order</label>
                            <input type="number" class="form-control" id="sort_order" name="sort_order"
                                   value="<?= (int) ($editItem['sort_order'] ?? ($_POST['sort_order'] ?? 0)) ?>">
                        </div>
                        <div class="col-6 d-flex align-items-end">
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" id="is_active" name="is_active"
                                    <?= (!$editItem || (int) $editItem['is_active'] === 1) ? 'checked' : '' ?>>
                                <label class="form-check-label" for="is_active">Active</label>
                            </div>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary"><?= $editItem ? 'Save Changes' : 'Add Category' ?></button>
                    <?php if ($editItem): ?>
                        <a href="<?= url('categories') ?>" class="btn btn-outline-secondary">Cancel</a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- List -->
    <div class="col-12 <?= $canManage ? 'col-lg-8' : '' ?>">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3"><span class="fw-semibold">All Categories</span></div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Name</th>
                            <th>Description</th>
                            <th class="text-center">Items</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!$categories): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">No categories yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($categories as $c): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($c['name']) ?></td>
                            <td class="small text-muted"><?= e($c['description'] ?? '') ?></td>
                            <td class="text-center"><?= (int) $c['item_count'] ?></td>
                            <td>
                                <?php if ((int) $c['is_active'] === 1): ?>
                                    <span class="badge bg-success">Active</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if ($canManage): ?>
                                    <a href="<?= url('categories') ?>?edit=<?= (int) $c['category_id'] ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                                    <form method="post" action="" class="d-inline"
                                          onsubmit="return confirm('Delete this category?');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="category_id" value="<?= (int) $c['category_id'] ?>">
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
