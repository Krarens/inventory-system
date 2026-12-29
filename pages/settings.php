<?php
/**
 * System Settings (admin only)
 * Global settings: company name, currency, low-stock threshold, tax rate.
 */
require_once __DIR__ . '/../includes/auth.php';
require_role(['admin']);

$error = '';

// Supported currencies: choosing one sets BOTH the code and the symbol
$currencies = [
    'PHP' => '₱',
    'USD' => '$',
    'EUR' => '€',
    'GBP' => '£',
    'JPY' => '¥',
    'AUD' => 'A$',
    'CAD' => 'C$',
    'SGD' => 'S$',
];

$defaults = [
    'company_name'        => 'Inventory System',
    'currency_code'       => 'PHP',
    'low_stock_threshold' => '5',
    'default_tax_rate'    => '0',
];

// Friendly names shown in the Activity Log "before → after" table
$settingLabels = [
    'company_name'        => 'Company name',
    'currency_code'       => 'Currency',
    'low_stock_threshold' => 'Low stock threshold',
    'default_tax_rate'    => 'Tax rate (%)',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'save';
    $upsert = $pdo->prepare(
        'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );

    if ($action === 'reset_defaults') {
        $oldValues = [
            'company_name'        => (string) setting('company_name', $defaults['company_name']),
            'currency_code'       => (string) setting('currency_code', $defaults['currency_code']),
            'low_stock_threshold' => (string) setting('low_stock_threshold', $defaults['low_stock_threshold']),
            'default_tax_rate'    => (string) setting('default_tax_rate', $defaults['default_tax_rate']),
        ];

        $values = [
            'company_name'        => $defaults['company_name'],
            'currency_symbol'     => $currencies[$defaults['currency_code']],
            'currency_code'       => $defaults['currency_code'],
            'low_stock_threshold' => $defaults['low_stock_threshold'],
            'default_tax_rate'    => $defaults['default_tax_rate'],
        ];
        foreach ($values as $k => $v) {
            $upsert->execute([$k, $v]);
        }

        $changeRows = [];
        foreach ($settingLabels as $k => $label) {
            $changeRows[] = log_change($label, $oldValues[$k], $values[$k]);
        }
        $changeRows = array_values(array_filter($changeRows, static fn (array $c): bool => $c['before'] !== $c['after']));

        log_activity('UPDATE', 'SETTINGS', 'Reset system settings to defaults', $changeRows);
        flash_set('success', 'Settings have been reset to their defaults.');
        redirect(url('settings'));
    }

    $company   = trim($_POST['company_name'] ?? '');
    $code      = strtoupper(trim($_POST['currency_code'] ?? ''));
    $threshold = trim($_POST['low_stock_threshold'] ?? '');
    $taxRate   = trim($_POST['default_tax_rate'] ?? '');

    if ($company === '') {
        $error = 'Company / system name is required.';
    } elseif (!isset($currencies[$code])) {
        $error = 'Please choose a valid currency from the list.';
    } elseif (!preg_match('/^\d+$/', $threshold)) {
        $error = 'Low stock threshold must be a whole number (0 or more).';
    } elseif (!is_numeric($taxRate) || (float) $taxRate < 0 || (float) $taxRate > 100) {
        $error = 'Tax rate must be a number between 0 and 100.';
    } else {
        // Snapshot the old values first (for the "before → after" audit entry)
        $oldValues = [
            'company_name'        => (string) setting('company_name', $defaults['company_name']),
            'currency_code'       => (string) setting('currency_code', $defaults['currency_code']),
            'low_stock_threshold' => (string) setting('low_stock_threshold', $defaults['low_stock_threshold']),
            'default_tax_rate'    => (string) setting('default_tax_rate', $defaults['default_tax_rate']),
        ];

        $values = [
            'company_name'        => $company,
            'currency_symbol'     => $currencies[$code],
            'currency_code'       => $code,
            'low_stock_threshold' => (string) ((int) $threshold),
            'default_tax_rate'    => (string) ((float) $taxRate),
        ];
        foreach ($values as $k => $v) {
            $upsert->execute([$k, $v]);
        }

        $changes = [];
        $changeRows = [];
        foreach (['company_name', 'currency_code', 'low_stock_threshold', 'default_tax_rate'] as $k) {
            if ($oldValues[$k] !== $values[$k]) {
                $changes[]    = $k . ': ' . $oldValues[$k] . ' → ' . $values[$k];
                $changeRows[] = log_change($settingLabels[$k], $oldValues[$k], $values[$k]);
            }
        }
        $desc = $changes ? 'Updated settings: ' . implode('; ', $changes) : 'Saved settings (no changes)';
        log_activity('UPDATE', 'SETTINGS', mb_substr($desc, 0, 250), $changeRows);

        flash_set('success', 'System settings saved successfully.');
        redirect(url('settings'));
    }
}

$s = [
    'company_name'        => (string) setting('company_name', $defaults['company_name']),
    'currency_code'       => (string) setting('currency_code', $defaults['currency_code']),
    'low_stock_threshold' => (string) setting('low_stock_threshold', $defaults['low_stock_threshold']),
    'default_tax_rate'    => (string) setting('default_tax_rate', $defaults['default_tax_rate']),
];

if (!isset($currencies[$s['currency_code']])) {
    $s['currency_code'] = $defaults['currency_code'];
}

// Who touched the settings last? (from the Activity Log)
$lastUpdate = null;
try {
    $lastUpdate = $pdo->query(
        "SELECT username, created_at FROM activity_logs WHERE module = 'SETTINGS' ORDER BY log_id DESC LIMIT 1"
    )->fetch();
} catch (Throwable $e) {
    $lastUpdate = null;
}

$pageTitle = 'System Settings';
require_once __DIR__ . '/../includes/header.php';
?>

<?= flash_render() ?>

<div class="mx-auto" style="max-width: 720px;">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="h3 mb-0">&#9881;&#65039; System Settings</h1>
        <span class="badge rounded-pill bg-primary-subtle text-primary">Admin only</span>
    </div>

    <?php if ($error !== ''): ?>
        <div class="alert alert-danger"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white py-3"><span class="fw-semibold">Global Settings</span></div>
        <div class="card-body p-3 p-sm-4">
            <form method="post" action="" novalidate>
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="company_name">Company / System Name</label>
                    <input type="text" class="form-control" id="company_name" name="company_name" maxlength="100"
                           value="<?= e($_POST['company_name'] ?? $s['company_name']) ?>" required>
                    <div class="form-text">Shown on the login page, in the navbar and in the browser title.</div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="currency_code">Currency</label>
                    <select class="form-select" id="currency_code" name="currency_code" required>
                        <?php foreach ($currencies as $cc => $sym): ?>
                            <option value="<?= e($cc) ?>" <?= $s['currency_code'] === $cc ? 'selected' : '' ?>>
                                <?= e($cc) ?> (<?= e($sym) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">Sets both the currency code and its symbol for prices.</div>
                </div>
                <div class="row g-3 mb-2">
                    <div class="col-6">
                        <label class="form-label fw-semibold" for="low_stock_threshold">Low Stock Threshold</label>
                        <input type="number" min="0" step="1" class="form-control" id="low_stock_threshold" name="low_stock_threshold"
                               value="<?= e($_POST['low_stock_threshold'] ?? $s['low_stock_threshold']) ?>" required>
                        <div class="form-text">Alerts when stock hits or drops below this.</div>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold" for="default_tax_rate">Default Tax Rate (%)</label>
                        <input type="number" step="0.01" min="0" max="100" class="form-control" id="default_tax_rate" name="default_tax_rate"
                               value="<?= e($_POST['default_tax_rate'] ?? $s['default_tax_rate']) ?>" required>
                    </div>
                </div>

                <div class="d-flex justify-content-end gap-2 mt-4 flex-wrap">
                    <button type="submit" name="action" value="save" class="btn btn-primary order-2">Save Settings</button>
                    <button type="submit" name="action" value="reset_defaults" class="btn btn-outline-secondary order-1"
                            onclick="return confirm('Reset all settings to their defaults?');">Reset to Defaults</button>
                </div>
            </form>

            <?php if ($lastUpdate): ?>
                <div class="text-muted small mt-3">
                    Last updated by <strong><?= e($lastUpdate['username'] ?? 'system') ?></strong>
                    on <?= e(date('M j, Y g:i A', strtotime($lastUpdate['created_at']))) ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
