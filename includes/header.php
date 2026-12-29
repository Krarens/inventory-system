<?php
/**
 * Shared page header + top navbar
 * Set $pageTitle before including this file.
 */
if (!defined('APP_URL')) {
    require_once __DIR__ . '/auth.php';
}
$user = is_logged_in() ? current_user() : null;

// Fresh nickname / picture / email for the navbar pill
$navProfile = null;
if ($user) {
    $stmtNav = $pdo->prepare('SELECT nickname, profile_picture, email FROM users WHERE user_id = ?');
    $stmtNav->execute([$user['user_id']]);
    $navProfile = $stmtNav->fetch() ?: null;
}
$navDisplayName = ($navProfile && !empty($navProfile['nickname'])) ? $navProfile['nickname'] : ($user['username'] ?? '');
$navEmail       = (string) ($navProfile['email'] ?? '');
$appDisplayName = (string) setting('company_name', APP_NAME);
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= isset($pageTitle) ? e($pageTitle) . ' - ' : '' ?><?= e($appDisplayName) ?></title>
    <script>
        (function () {
            try {
                if (localStorage.getItem('theme') === 'dark') {
                    document.documentElement.setAttribute('data-bs-theme', 'dark');
                }
            } catch (e) {}
        })();
    </script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="<?= url('assets/css/style.css') ?>?v=<?= @filemtime(__DIR__ . '/../assets/css/style.css') ?: time() ?>">
</head>
<body>
<?php if ($user): ?>
<nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm">
    <div class="container-fluid px-2 px-sm-4 gap-1 gap-sm-2">
        <!-- Hamburger menu button (mobile) -->
        <button class="navbar-toggler order-1" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav"
                aria-controls="mainNav" aria-expanded="false" aria-label="Open menu">
            <span class="navbar-toggler-icon"></span>
        </button>

        <!-- Brand (display only - navigation is via the Dashboard button / hamburger menu) -->
        <span class="navbar-brand fw-bold order-2 me-auto d-flex align-items-center gap-1">
            &#128230; <span class="brand-text"><?= e($appDisplayName) ?></span>
        </span>

        <!-- Signed-in pill (always visible) -->
        <div class="dropdown order-3 order-lg-4">
            <button class="btn btn-outline-light dropdown-toggle d-flex align-items-center gap-2 py-1 px-2 signed-in-pill" data-bs-toggle="dropdown" data-bs-auto-close="outside">
                <?= avatar($navProfile['profile_picture'] ?? null, (string) $user['username'], 'navbar-avatar') ?>
                <span class="fw-semibold"><?= e($navDisplayName) ?></span>
                <span class="badge bg-light text-primary nav-role-badge"><?= e(ucfirst((string) $user['role'])) ?></span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end" style="min-width: 250px;">
                <li>
                    <div class="dropdown-item-text d-flex align-items-center gap-2">
                        <?= avatar($navProfile['profile_picture'] ?? null, (string) $user['username']) ?>
                        <div class="min-w-0">
                            <div class="fw-semibold text-truncate"><?= e($navDisplayName) ?></div>
                            <div class="small text-muted text-truncate"><?= e($navEmail !== '' ? $navEmail : 'No email set') ?></div>
                        </div>
                    </div>
                </li>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item" href="<?= url('profile') ?>">&#128100; Profile</a></li>
                <li>
                    <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#changePasswordModal">
                        &#128274; Change Password
                    </button>
                </li>
                <li>
                    <label class="dropdown-item d-flex align-items-center justify-content-between gap-3 mb-0" for="darkModeSwitch">
                        <span>&#127769; Dark Mode</span>
                        <span class="form-check form-switch m-0 pe-none">
                            <input class="form-check-input m-0" type="checkbox" role="switch" id="darkModeSwitch">
                        </span>
                    </label>
                </li>
                <?php if ((string) $user['role'] === 'admin'): ?>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="<?= url('settings') ?>">&#9881;&#65039; System Settings</a></li>
                    <li><a class="dropdown-item" href="<?= url('activity-log') ?>">&#128220; Activity Log</a></li>
                <?php endif; ?>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item text-danger" href="<?= url('logout') ?>">&#128682; Logout</a></li>
            </ul>
        </div>

        <!-- Collapsible navigation menu -->
        <div class="collapse navbar-collapse order-4 order-lg-3" id="mainNav">
            <ul class="navbar-nav ms-lg-auto mb-2 mb-lg-0">
                <li class="nav-section d-lg-none">Main</li>
                <li class="nav-item">
                    <a class="nav-link" href="<?= url('dashboard') ?>"><span class="nav-ico">&#127968;</span>Dashboard</a>
                </li>

                <!-- Desktop: Inventory dropdown -->
                <li class="nav-item dropdown d-none d-lg-block">
                    <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="nav-ico">&#128230;</span>Inventory
                    </a>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="<?= url('categories') ?>">&#128203; Categories</a></li>
                        <li><a class="dropdown-item" href="<?= url('units') ?>">&#128207; Units</a></li>
                        <li><a class="dropdown-item" href="<?= url('locations') ?>">&#127981; Locations</a></li>
                        <li><a class="dropdown-item" href="<?= url('suppliers') ?>">&#127970; Suppliers</a></li>
                        <li><a class="dropdown-item" href="<?= url('customers') ?>">&#128101; Customers</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="<?= url('items') ?>">&#128230; Items</a></li>
                    </ul>
                </li>

                <!-- Mobile: direct inventory links (same setup order as desktop) -->
                <li class="nav-section d-lg-none">Inventory</li>
                <li class="nav-item d-lg-none">
                    <a class="nav-link" href="<?= url('categories') ?>"><span class="nav-ico">&#128203;</span>Categories</a>
                </li>
                <li class="nav-item d-lg-none">
                    <a class="nav-link" href="<?= url('units') ?>"><span class="nav-ico">&#128207;</span>Units</a>
                </li>
                <li class="nav-item d-lg-none">
                    <a class="nav-link" href="<?= url('locations') ?>"><span class="nav-ico">&#127981;</span>Locations</a>
                </li>
                <li class="nav-item d-lg-none">
                    <a class="nav-link" href="<?= url('suppliers') ?>"><span class="nav-ico">&#127970;</span>Suppliers</a>
                </li>
                <li class="nav-item d-lg-none">
                    <a class="nav-link" href="<?= url('customers') ?>"><span class="nav-ico">&#128101;</span>Customers</a>
                </li>
                <li class="nav-item d-lg-none">
                    <a class="nav-link" href="<?= url('items') ?>"><span class="nav-ico">&#128230;</span>Items</a>
                </li>

                <?php if ((string) $user['role'] === 'admin'): ?>
                <li class="nav-section d-lg-none">Administration</li>
                <li class="nav-item">
                    <a class="nav-link" href="<?= url('users') ?>"><span class="nav-ico">&#128101;</span>Manage Users</a>
                </li>
                <li class="nav-item d-lg-none">
                    <a class="nav-link" href="<?= url('settings') ?>"><span class="nav-ico">&#9881;&#65039;</span>System Settings</a>
                </li>
                <li class="nav-item d-lg-none">
                    <a class="nav-link" href="<?= url('activity-log') ?>"><span class="nav-ico">&#128220;</span>Activity Log</a>
                </li>
                <?php endif; ?>
                <li class="nav-section d-lg-none">Account</li>
                <li class="nav-item d-lg-none">
                    <a class="nav-link" href="<?= url('profile') ?>"><span class="nav-ico">&#128100;</span>Profile</a>
                </li>
                <li class="nav-item d-lg-none">
                    <button type="button" class="nav-link w-100 text-start border-0 bg-transparent" style="cursor:pointer;"
                            data-bs-toggle="modal" data-bs-target="#changePasswordModal">
                        <span class="nav-ico">&#128274;</span>Change Password
                    </button>
                </li>
                <li class="nav-item d-lg-none">
                    <button type="button" class="nav-link w-100 text-start border-0 bg-transparent" id="darkModeSwitchMobile" style="cursor:pointer;">
                        <span class="nav-ico">&#127769;</span>Dark Mode
                    </button>
                </li>
                <li class="nav-item d-lg-none">
                    <a class="nav-link text-warning" href="<?= url('logout') ?>"><span class="nav-ico">&#8635;</span>Logout</a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<!-- Change Password modal (normal users change their password here via AJAX) -->
<div class="modal fade" id="changePasswordModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white">
                <span class="fw-semibold">&#128274; Change Password</span>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="cpAlert" class="alert d-none" role="alert"></div>
                <form id="cpForm" novalidate>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="cp_current">Current Password</label>
                        <div class="input-group">
                            <input type="password" class="form-control" id="cp_current" name="current_password" required>
                            <button type="button" class="btn btn-outline-secondary pw-toggle" data-target="cp_current"
                                    tabindex="-1" aria-label="Show password">&#128065;</button>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="cp_new">New Password</label>
                        <div class="input-group">
                            <input type="password" class="form-control" id="cp_new" name="new_password" minlength="8" required>
                            <button type="button" class="btn btn-outline-secondary pw-toggle" data-target="cp_new"
                                    tabindex="-1" aria-label="Show password">&#128065;</button>
                        </div>
                        <div class="form-text" id="cp_newHint">At least 8 characters.</div>
                    </div>
                    <div class="mb-4">
                        <label class="form-label fw-semibold" for="cp_confirm">Confirm New Password</label>
                        <div class="input-group">
                            <input type="password" class="form-control" id="cp_confirm" name="confirm_password" required>
                            <button type="button" class="btn btn-outline-secondary pw-toggle" data-target="cp_confirm"
                                    tabindex="-1" aria-label="Show password">&#128065;</button>
                        </div>
                        <div class="form-text" id="cp_confirmHint"></div>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary flex-fill" id="cpSubmit">Update Password</button>
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var sw  = document.getElementById('darkModeSwitch');
    var mob = document.getElementById('darkModeSwitchMobile');

    function isDark() {
        return document.documentElement.getAttribute('data-bs-theme') === 'dark';
    }

    function setTheme(dark) {
        if (dark) {
            document.documentElement.setAttribute('data-bs-theme', 'dark');
        } else {
            document.documentElement.removeAttribute('data-bs-theme');
        }
        try { localStorage.setItem('theme', dark ? 'dark' : 'light'); } catch (e) {}
        if (sw) sw.checked = dark;
        if (mob) mob.lastChild.textContent = dark ? 'Light Mode' : 'Dark Mode';
    }

    if (sw) {
        sw.checked = isDark();
        sw.addEventListener('change', function () { setTheme(sw.checked); });
    }
    if (mob) {
        mob.lastChild.textContent = isDark() ? 'Light Mode' : 'Dark Mode';
        mob.addEventListener('click', function (e) {
            e.preventDefault();
            setTheme(!isDark());
        });
    }
})();
</script>
<script>
(function () {
    // ---- Change Password modal (AJAX submit, no page reload) ----
    var modalEl = document.getElementById('changePasswordModal');
    if (!modalEl) return;

    var form    = document.getElementById('cpForm');
    var alertEl = document.getElementById('cpAlert');
    var submit  = document.getElementById('cpSubmit');

    function showAlert(type, msg) {
        alertEl.className = 'alert alert-' + type;
        alertEl.textContent = msg;
        alertEl.classList.remove('d-none');
    }
    function hideAlert() {
        alertEl.classList.add('d-none');
    }

    // Eye toggles (modal only)
    modalEl.querySelectorAll('.pw-toggle').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.getElementById(btn.dataset.target);
            if (!input) return;
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.innerHTML = show ? '&#128584;' : '&#128065;';
            input.focus();
        });
    });

    // Live hints
    var newPass     = document.getElementById('cp_new');
    var confirmPass = document.getElementById('cp_confirm');
    var newHint     = document.getElementById('cp_newHint');
    var confirmHint = document.getElementById('cp_confirmHint');

    function updateHints() {
        if (newPass.value.length >= 8) {
            newHint.textContent = '\u2713 At least 8 characters';
            newHint.className = 'form-text text-success';
        } else {
            newHint.textContent = 'At least 8 characters.';
            newHint.className = 'form-text';
        }
        if (confirmPass.value === '') {
            confirmHint.textContent = '';
            confirmHint.className = 'form-text';
        } else if (confirmPass.value === newPass.value) {
            confirmHint.textContent = '\u2713 Passwords match';
            confirmHint.className = 'form-text text-success';
        } else {
            confirmHint.textContent = '\u2717 Passwords do not match';
            confirmHint.className = 'form-text text-danger';
        }
    }
    newPass.addEventListener('input', updateHints);
    confirmPass.addEventListener('input', updateHints);

    // Reset the modal when it closes
    modalEl.addEventListener('hidden.bs.modal', function () {
        form.reset();
        hideAlert();
        updateHints();
        modalEl.querySelectorAll('.pw-toggle').forEach(function (btn) {
            var input = document.getElementById(btn.dataset.target);
            if (input) input.type = 'password';
            btn.innerHTML = '&#128065;';
        });
    });

    // AJAX submit
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        hideAlert();
        submit.disabled = true;

        var data = new FormData(form);
        data.append('ajax', '1');

        fetch(<?= json_encode(url('change-password')) ?>, {
            method: 'POST',
            body: data,
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(function (r) { return r.json(); })
        .then(function (res) {
            if (res.ok) {
                showAlert('success', res.message || 'Your password has been changed successfully!');
                form.reset();
                updateHints();
                setTimeout(function () {
                    var m = bootstrap.Modal.getInstance(modalEl);
                    if (m) m.hide();
                }, 1400);
            } else {
                showAlert('danger', res.error || 'Something went wrong. Please try again.');
            }
        })
        .catch(function () {
            showAlert('danger', 'Request failed. Please try again.');
        })
        .then(function () { submit.disabled = false; });
    });
})();
</script>
<?php endif; ?>
<main class="container py-4">
