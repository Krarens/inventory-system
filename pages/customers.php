<?php
/**
 * Customers - Master Data (shop-side records; no login accounts)
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();

$canManage = in_array($_SESSION['role'], ['admin', 'manager'], true);

$error    = '';
$editItem = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $custId  = (int) ($_POST['customer_id'] ?? 0);
        $name    = trim($_POST['name'] ?? '');
        $email   = trim($_POST['email'] ?? '');
        $phone   = trim($_POST['phone'] ?? '');
        $taxId   = trim($_POST['tax_id'] ?? '');
        $credit  = trim($_POST['credit_limit'] ?? '');
        $active  = isset($_POST['is_active']) ? 1 : 0;

        if ($name === '') {
            $error = 'Customer name is required.';
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } elseif ($credit !== '' && !is_numeric($credit)) {
            $error = 'Credit limit must be a number.';
        } else {
            $vals = [
                $name,
                $email === '' ? null : $email,
                $phone === '' ? null : $phone,
                $taxId === '' ? null : $taxId,
                $credit === '' ? null : (float) $credit,
                $active,
            ];
            if ($custId > 0) {
                $oldStmt = $pdo->prepare('SELECT name, email, phone, tax_id, credit_limit, is_active FROM customers WHERE customer_id = ?');
                $oldStmt->execute([$custId]);
                $old = $oldStmt->fetch() ?: [];

                $vals[] = $custId;
                $pdo->prepare(
                    'UPDATE customers SET name=?, email=?, phone=?, tax_id=?, credit_limit=?, is_active=? WHERE customer_id=?'
                )->execute($vals);

                $changes = log_diff(
                    [
                        'name'         => $old['name'] ?? null,
                        'email'        => $old['email'] ?? null,
                        'phone'        => $old['phone'] ?? null,
                        'tax_id'       => $old['tax_id'] ?? null,
                        'credit_limit' => $old['credit_limit'] ?? null,
                        'is_active'    => (int) ($old['is_active'] ?? 0) ? 'Yes' : 'No',
                    ],
                    [
                        'name'         => $name,
                        'email'        => $email,
                        'phone'        => $phone,
                        'tax_id'       => $taxId,
                        'credit_limit' => $credit,
                        'is_active'    => $active ? 'Yes' : 'No',
                    ],
                    [
                        'name'         => 'Name',
                        'email'        => 'Email',
                        'phone'        => 'Phone',
                        'tax_id'       => 'Tax ID',
                        'credit_limit' => 'Credit limit',
                        'is_active'    => 'Active',
                    ]
                );
                log_activity('UPDATE', 'CUSTOMERS', 'Updated customer: ' . $name, $changes);
                flash_set('success', 'Customer updated successfully.');
            } else {
                $pdo->prepare(
                    'INSERT INTO customers (name, email, phone, tax_id, credit_limit, is_active) VALUES (?,?,?,?,?,?)'
                )->execute($vals);
                log_activity('CREATE', 'CUSTOMERS', 'Created customer: ' . $name);
                flash_set('success', 'Customer created successfully.');
            }
            redirect(url('customers'));
        }
    } elseif ($action === 'delete') {
        $custId = (int) ($_POST['customer_id'] ?? 0);
        try {
            $pdo->prepare('DELETE FROM customers WHERE customer_id = ?')->execute([$custId]);
            log_activity('DELETE', 'CUSTOMERS', 'Deleted customer #' . $custId);
            flash_set('success', 'Customer deleted.');
        } catch (PDOException $ex) {
            flash_set('danger', 'This customer is used by sales orders and cannot be deleted.');
        }
        redirect(url('customers'));
    }
}

if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM customers WHERE customer_id = ?');
    $stmt->execute([(int) $_GET['edit']]);
    $editItem = $stmt->fetch() ?: null;
}

$customers = $pdo->query('SELECT * FROM customers ORDER BY name ASC')->fetchAll();

$pageTitle = 'Customers';
require_once __DIR__ . '/../includes/header.php';
?>

<?= flash_render() ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-0">&#128101; Customers</h1>
    <span class="badge rounded-pill bg-primary-subtle text-primary"><?= count($customers) ?> total</span>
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
                <span class="fw-semibold"><?= $editItem ? '&#9998; Edit Customer' : '&#10133; Add Customer' ?></span>
            </div>
            <div class="card-body p-3 p-sm-4">
                <form method="post" action="" novalidate>
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="customer_id" value="<?= (int) ($editItem['customer_id'] ?? 0) ?>">
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="name">Customer Name</label>
                        <input type="text" class="form-control" id="name" name="name" maxlength="100"
                               value="<?= e($editItem ? $editItem['name'] : ($_POST['name'] ?? '')) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="email">Email</label>
                        <input type="email" class="form-control" id="email" name="email" maxlength="100"
                               value="<?= e($editItem ? ($editItem['email'] ?? '') : ($_POST['email'] ?? '')) ?>">
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label fw-semibold" for="phone">Phone</label>
                            <input type="text" class="form-control" id="phone" name="phone" maxlength="20"
                                   value="<?= e($editItem ? ($editItem['phone'] ?? '') : ($_POST['phone'] ?? '')) ?>">
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold" for="tax_id">Tax ID</label>
                            <input type="text" class="form-control" id="tax_id" name="tax_id" maxlength="50"
                                   value="<?= e($editItem ? ($editItem['tax_id'] ?? '') : ($_POST['tax_id'] ?? '')) ?>">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="credit_limit">Credit Limit</label>
                        <input type="number" step="0.01" min="0" class="form-control" id="credit_limit" name="credit_limit"
                               value="<?= e((string) ($editItem['credit_limit'] ?? ($_POST['credit_limit'] ?? ''))) ?>"
                               placeholder="Optional">
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="is_active" name="is_active"
                            <?= (!$editItem || (int) $editItem['is_active'] === 1) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is_active">Active</label>
                    </div>
                    <button type="submit" class="btn btn-primary"><?= $editItem ? 'Save Changes' : 'Add Customer' ?></button>
                    <?php if ($editItem): ?>
                        <a href="<?= url('customers') ?>" class="btn btn-outline-secondary">Cancel</a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="col-12 <?= $canManage ? 'col-lg-8' : '' ?>">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3"><span class="fw-semibold">All Customers</span></div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!$customers): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">No customers yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($customers as $c): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($c['name']) ?></td>
                            <td class="small"><?= e($c['email'] ?? '&mdash;') ?></td>
                            <td><?= e($c['phone'] ?? '&mdash;') ?></td>
                            <td>
                                <?php if ((int) $c['is_active'] === 1): ?>
                                    <span class="badge bg-success">Active</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if ($canManage): ?>
                                    <a href="<?= url('customers') ?>?edit=<?= (int) $c['customer_id'] ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                                    <form method="post" action="" class="d-inline"
                                          onsubmit="return confirm('Delete this customer?');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="customer_id" value="<?= (int) $c['customer_id'] ?>">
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
