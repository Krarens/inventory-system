<?php
/**
 * Shared page header + top navbar
 * Set $pageTitle before including this file.
 */
if (!defined('APP_URL')) {
    require_once __DIR__ . '/auth.php';
}
$user = is_logged_in() ? current_user() : null;

// Fresh nickname / picture for the navbar pill
$navProfile = null;
if ($user) {
    $stmtNav = $pdo->prepare('SELECT nickname, profile_picture FROM users WHERE user_id = ?');
    $stmtNav->execute([$user['user_id']]);
    $navProfile = $stmtNav->fetch() ?: null;
}
$navDisplayName = ($navProfile && !empty($navProfile['nickname'])) ? $navProfile['nickname'] : ($user['username'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= isset($pageTitle) ? e($pageTitle) . ' - ' : '' ?><?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="<?= url('assets/css/style.css') ?>">
</head>
<body class="bg-light">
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
            &#128230; <span class="brand-text"><?= e(APP_NAME) ?></span>
        </span>

        <!-- Signed-in pill (always visible) -->
        <div class="dropdown order-3 order-lg-4">
            <button class="btn btn-outline-light dropdown-toggle d-flex align-items-center gap-2 py-1 px-2 signed-in-pill" data-bs-toggle="dropdown">
                <?= avatar($navProfile['profile_picture'] ?? null, (string) $user['username'], 'navbar-avatar') ?>
                <span class="text-start lh-1">
                    <span class="d-block signed-in-label">Signed in as</span>
                    <span class="d-block fw-semibold"><?= e($navDisplayName) ?></span>
                </span>
                <span class="badge bg-light text-primary ms-1 nav-role-badge"><?= e(ucfirst((string) $user['role'])) ?></span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><a class="dropdown-item" href="<?= url('profile') ?>">&#128100; Profile</a></li>
                <?php if ((string) $user['role'] === 'admin'): ?>
                    <li><a class="dropdown-item" href="<?= url('users') ?>">&#128101; Manage Users</a></li>
                <?php endif; ?>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item text-danger" href="<?= url('logout') ?>">Logout</a></li>
            </ul>
        </div>

        <!-- Collapsible navigation menu -->
        <div class="collapse navbar-collapse order-4 order-lg-3" id="mainNav">
            <ul class="navbar-nav ms-lg-auto mb-2 mb-lg-0">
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
                <li class="nav-item">
                    <a class="nav-link" href="<?= url('users') ?>"><span class="nav-ico">&#128101;</span>Users</a>
                </li>
                <?php endif; ?>
                <li class="nav-item">
                    <a class="nav-link" href="<?= url('profile') ?>"><span class="nav-ico">&#128100;</span>Profile</a>
                </li>
                <li class="nav-item d-lg-none">
                    <a class="nav-link text-warning" href="<?= url('logout') ?>"><span class="nav-ico">&#8635;</span>Logout</a>
                </li>
            </ul>
        </div>
    </div>
</nav>
<?php endif; ?>
<main class="container py-4">