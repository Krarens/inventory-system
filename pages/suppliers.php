<?php
/**
 * Suppliers - Master Data
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();

$canManage = in_array($_SESSION['role'], ['admin', 'manager'], true);

$error    = '';
$editItem = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $supId   = (int) ($_POST['supplier_id'] ?? 0);
        $name    = trim($_POST['name'] ?? '');
        $contact = trim($_POST['contact_person'] ?? '');
        $phone   = trim($_POST['phone'] ?? '');
        $email   = trim($_POST['email'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $website = trim($_POST['website'] ?? '');
        $rating  = (float) ($_POST['rating'] ?? 5);
        $active  = isset($_POST['is_active']) ? 1 : 0;

        if ($name === '') {
            $error = 'Supplier name is required.';
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } elseif ($rating < 0 || $rating > 5) {
            $error = 'Rating must be between 0 and 5.';
        } else {
            $vals = [
                $name,
                $contact === '' ? null : $contact,
                $phone === '' ? null : $phone,
                $email === '' ? null : $email,
                $address === '' ? null : $address,
                $website === '' ? null : $website,
                $rating,
                $active,
            ];
            if ($supId > 0) {
                $oldStmt = $pdo->prepare('SELECT name, contact_person, phone, email, address, website, rating, is_active FROM suppliers WHERE supplier_id = ?');
                $oldStmt->execute([$supId]);
                $old = $oldStmt->fetch() ?: [];

                $vals[] = $supId;
                $pdo->prepare(
                    'UPDATE suppliers SET name=?, contact_person=?, phone=?, email=?, address=?, website=?, rating=?, is_active=? WHERE supplier_id=?'
                )->execute($vals);

                $changes = log_diff(
                    [
                        'name'           => $old['name'] ?? null,
                        'contact_person' => $old['contact_person'] ?? null,
                        'phone'          => $old['phone'] ?? null,
                        'email'          => $old['email'] ?? null,
                        'address'        => $old['address'] ?? null,
                        'website'        => $old['website'] ?? null,
                        'rating'         => $old['rating'] ?? null,
                        'is_active'      => (int) ($old['is_active'] ?? 0) ? 'Yes' : 'No',
                    ],
                    [
                        'name'           => $name,
                        'contact_person' => $contact,
                        'phone'          => $phone,
                        'email'          => $email,
                        'address'        => $address,
                        'website'        => $website,
                        'rating'         => $rating,
                        'is_active'      => $active ? 'Yes' : 'No',
                    ],
                    [
                        'name'           => 'Name',
                        'contact_person' => 'Contact person',
                        'phone'          => 'Phone',
                        'email'          => 'Email',
                        'address'        => 'Address',
                        'website'        => 'Website',
                        'rating'         => 'Rating',
                        'is_active'      => 'Active',
                    ]
                );
                log_activity('UPDATE', 'SUPPLIERS', 'Updated supplier: ' . $name, $changes);
                flash_set('success', 'Supplier updated successfully.');
            } else {
                $pdo->prepare(
                    'INSERT INTO suppliers (name, contact_person, phone, email, address, website, rating, is_active) VALUES (?,?,?,?,?,?,?,?)'
                )->execute($vals);
                log_activity('CREATE', 'SUPPLIERS', 'Created supplier: ' . $name);
                flash_set('success', 'Supplier created successfully.');
            }
            redirect(url('suppliers'));
        }
    } elseif ($action === 'delete') {
        $supId = (int) ($_POST['supplier_id'] ?? 0);
        try {
            $pdo->prepare('DELETE FROM suppliers WHERE supplier_id = ?')->execute([$supId]);
            log_activity('DELETE', 'SUPPLIERS', 'Deleted supplier #' . $supId);
            flash_set('success', 'Supplier deleted.');
        } catch (PDOException $ex) {
            flash_set('danger', 'This supplier is used by purchase orders and cannot be deleted.');
        }
        redirect(url('suppliers'));
    }
}

if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM suppliers WHERE supplier_id = ?');
    $stmt->execute([(int) $_GET['edit']]);
    $editItem = $stmt->fetch() ?: null;
}

$suppliers = $pdo->query('SELECT * FROM suppliers ORDER BY name ASC')->fetchAll();

$pageTitle = 'Suppliers';
require_once __DIR__ . '/../includes/header.php';
?>

<?= flash_render() ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-0">&#127970; Suppliers</h1>
    <span class="badge rounded-pill bg-primary-subtle text-primary"><?= count($suppliers) ?> total</span>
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
                <span class="fw-semibold"><?= $editItem ? '&#9998; Edit Supplier' : '&#10133; Add Supplier' ?></span>
            </div>
            <div class="card-body p-3 p-sm-4">
                <form method="post" action="" novalidate>
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="supplier_id" value="<?= (int) ($editItem['supplier_id'] ?? 0) ?>">
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="name">Supplier Name</label>
                        <input type="text" class="form-control" id="name" name="name" maxlength="100"
                               value="<?= e($editItem ? $editItem['name'] : ($_POST['name'] ?? '')) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="contact_person">Contact Person</label>
                        <input type="text" class="form-control" id="contact_person" name="contact_person" maxlength="100"
                               value="<?= e($editItem ? ($editItem['contact_person'] ?? '') : ($_POST['contact_person'] ?? '')) ?>">
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label fw-semibold" for="phone">Phone</label>
                            <input type="text" class="form-control" id="phone" name="phone" maxlength="20"
                                   value="<?= e($editItem ? ($editItem['phone'] ?? '') : ($_POST['phone'] ?? '')) ?>">
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold" for="rating">Rating (0-5)</label>
                            <input type="number" step="0.01" min="0" max="5" class="form-control" id="rating" name="rating"
                                   value="<?= e((string) ($editItem['rating'] ?? ($_POST['rating'] ?? '5.00'))) ?>">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="email">Email</label>
                        <input type="email" class="form-control" id="email" name="email" maxlength="100"
                               value="<?= e($editItem ? ($editItem['email'] ?? '') : ($_POST['email'] ?? '')) ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="address">Address</label>
                        <textarea class="form-control" id="address" name="address" rows="2"><?= e($editItem ? ($editItem['address'] ?? '') : ($_POST['address'] ?? '')) ?></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="website">Website</label>
                        <input type="text" class="form-control" id="website" name="website" maxlength="255"
                               value="<?= e($editItem ? ($editItem['website'] ?? '') : ($_POST['website'] ?? '')) ?>">
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="is_active" name="is_active"
                            <?= (!$editItem || (int) $editItem['is_active'] === 1) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is_active">Active</label>
                    </div>
                    <button type="submit" class="btn btn-primary"><?= $editItem ? 'Save Changes' : 'Add Supplier' ?></button>
                    <?php if ($editItem): ?>
                        <a href="<?= url('suppliers') ?>" class="btn btn-outline-secondary">Cancel</a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="col-12 <?= $canManage ? 'col-lg-8' : '' ?>">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3"><span class="fw-semibold">All Suppliers</span></div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Name</th>
                            <th>Contact</th>
                            <th>Phone</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!$suppliers): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">No suppliers yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($suppliers as $s): ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e($s['name']) ?></div>
                                <div class="small text-muted"><?= e($s['email'] ?? '') ?></div>
                            </td>
                            <td><?= e($s['contact_person'] ?? '&mdash;') ?></td>
                            <td><?= e($s['phone'] ?? '&mdash;') ?></td>
                            <td>
                                <?php if ((int) $s['is_active'] === 1): ?>
                                    <span class="badge bg-success">Active</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if ($canManage): ?>
                                    <a href="<?= url('suppliers') ?>?edit=<?= (int) $s['supplier_id'] ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                                    <form method="post" action="" class="d-inline"
                                          onsubmit="return confirm('Delete this supplier?');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="supplier_id" value="<?= (int) $s['supplier_id'] ?>">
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
