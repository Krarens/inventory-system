<?php
/**
 * Dashboard (landing page after login)
 * Phase 1: account info + who is online/offline
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();

$userId = (int) $_SESSION['user_id'];

$stmt = $pdo->prepare('SELECT user_id, username, nickname, email, role, is_active, last_login, created_at FROM users WHERE user_id = ?');
$stmt->execute([$userId]);
$me = $stmt->fetch();

$displayName = !empty($me['nickname']) ? $me['nickname'] : $me['username'];

// All users with their online/offline status
$stmt  = $pdo->query('SELECT username, nickname, email, role, is_active, last_login, profile_picture FROM users ORDER BY is_active DESC, username ASC');
$users = $stmt->fetchAll();

$onlineCount = 0;
foreach ($users as $u) {
    if ((int) $u['is_active'] === 1) {
        $onlineCount++;
    }
}

// Quick stats for the dashboard cards
$totalItems = (int) $pdo->query('SELECT COUNT(*) FROM items')->fetchColumn();
$totalTx    = (int) $pdo->query('SELECT COUNT(*) FROM inventory_transactions')->fetchColumn();

$roleColors = ['admin' => 'danger', 'manager' => 'warning', 'staff' => 'info', 'viewer' => 'secondary'];

$pageTitle = 'Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<?= flash_render() ?>

<!-- Welcome hero -->
<div class="card border-0 shadow-sm dash-hero mb-4 overflow-hidden">
    <div class="card-body p-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <h1 class="h4 fw-bold mb-1">Welcome back, <?= e($displayName) ?>! &#128075;</h1>
            <p class="mb-0 small dash-hero-sub">
                <span id="liveDateTime"><?= date('l, F j, Y') ?> &middot; <?= date('g:i:s A') ?></span>
                &middot; You are signed in as <strong><?= e(ucfirst($me['role'])) ?></strong>
            </p>
        </div>
    </div>
</div>

<!-- Quick stats -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-primary-subtle text-primary">&#128101;</div>
                <div>
                    <div class="stat-value"><?= count($users) ?></div>
                    <div class="stat-label">Total Users</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-success-subtle text-success">&#9889;</div>
                <div>
                    <div class="stat-value"><?= $onlineCount ?></div>
                    <div class="stat-label">Online Now</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-warning-subtle text-warning">&#128230;</div>
                <div>
                    <div class="stat-value"><?= $totalItems ?></div>
                    <div class="stat-label">Items</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-info-subtle text-info">&#128200;</div>
                <div>
                    <div class="stat-value"><?= $totalTx ?></div>
                    <div class="stat-label">Transactions</div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Left: User Status card -->
    <div class="col-12 col-lg-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <span class="fw-semibold">&#128101; User Status</span>
                <span class="badge rounded-pill bg-success-subtle text-success" id="onlineCountBadge">&#9679; <?= $onlineCount ?> online</span>
            </div>
            <div class="card-body p-3" id="userStatusList">
                <?php foreach ($users as $u): ?>
                    <?php $rc = $roleColors[$u['role']] ?? 'secondary'; ?>
                    <div class="user-item d-flex align-items-center gap-3 p-2 px-3 rounded-3 mb-2">
                        <?= avatar($u['profile_picture'] ?? null, (string) $u['username']) ?>
                        <div class="flex-grow-1 min-w-0">
                            <div class="d-flex align-items-center gap-1">
                                <span class="fw-semibold text-truncate"><?= e(!empty($u['nickname']) ? $u['nickname'] : $u['username']) ?></span>
                                <?php if ($u['username'] === $me['username']): ?>
                                    <span class="badge bg-primary-subtle text-primary">you</span>
                                <?php endif; ?>
                            </div>
                            <div class="small text-muted text-truncate"><?= e($u['email'] ?? 'No email set') ?></div>
                            <div class="small text-muted">
                                Last active: <span class="last-active"><?= $u['last_login'] ? e(date('M j, g:i:s A', strtotime($u['last_login']))) : '&mdash;' ?></span>
                            </div>
                        </div>
                        <div class="text-end flex-shrink-0">
                            <?php if ((int) $u['is_active'] === 1): ?>
                                <span class="badge bg-success">&#9679; Online</span>
                            <?php else: ?>
                                <span class="badge bg-secondary">&#9675; Offline</span>
                            <?php endif; ?>
                            <div class="mt-1">
                                <span class="badge bg-<?= e($rc) ?>"><?= e(ucfirst($u['role'])) ?></span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Right: What's coming next -->
    <div class="col-12 col-lg-8">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3">
                <span class="fw-semibold">&#128640; What&rsquo;s Coming Next</span>
            </div>
            <div class="card-body p-3 p-sm-4">
                <p class="text-muted small mb-3">
                    Inventory modules are being built in phases &mdash; they will go live one by one.
                </p>
                <div class="row g-3">
                    <?php
                    $modules = [
                        ['&#128203;', 'Categories &amp; Units'],
                        ['&#127981;', 'Suppliers &amp; Locations'],
                        ['&#128230;', 'Items Master Data'],
                        ['&#128179;', 'Purchasing (PO &amp; GRN)'],
                        ['&#128181;', 'Sales Orders &amp; Invoices'],
                        ['&#128260;', 'Returns &amp; Reports'],
                    ];
                    foreach ($modules as $m): ?>
                        <div class="col-12 col-sm-6">
                            <div class="module-tile d-flex align-items-center gap-3 p-3 rounded-3 h-100">
                                <span class="fs-4"><?= $m[0] ?></span>
                                <div class="flex-grow-1">
                                    <div class="fw-semibold small"><?= $m[1] ?></div>
                                    <div class="text-muted" style="font-size:.78rem;">Coming soon</div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    // ---- Live clock in the hero banner (12-hour format with AM/PM) ----
    function tickClock() {
        var el = document.getElementById('liveDateTime');
        if (!el) return;
        var now = new Date();
        var datePart = now.toLocaleDateString('en-US', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });
        var timePart = now.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', second: '2-digit', hour12: true });
        el.textContent = datePart + ' \u00B7 ' + timePart;
    }
    tickClock();
    setInterval(tickClock, 1000);

    // ---- Auto-refresh the User Status card (no page reload needed) ----
    var apiUrl     = <?= json_encode(url('api/user_status.php')) ?>;
    var avatarDir  = <?= json_encode(url('uploads/avatars/')) ?>;
    var meUsername = <?= json_encode($me['username']) ?>;
    var listEl     = document.getElementById('userStatusList');
    var badgeEl    = document.getElementById('onlineCountBadge');

    function esc(s) {
        return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function renderUsers(data) {
        if (typeof data.online === 'number' && badgeEl) {
            badgeEl.innerHTML = '&#9679; ' + data.online + ' online';
        }
        if (!Array.isArray(data.users) || !listEl) return;

        listEl.innerHTML = data.users.map(function (u) {
            var roleCls = { admin: 'danger', manager: 'warning', staff: 'info', viewer: 'secondary' }[u.role] || 'secondary';
            var roleLabel = u.role ? u.role.charAt(0).toUpperCase() + u.role.slice(1) : '';
            var statusBadge = u.online
                ? '<span class="badge bg-success">&#9679; Online</span>'
                : '<span class="badge bg-secondary">&#9675; Offline</span>';
            var you = (u.username === meUsername)
                ? ' <span class="badge bg-primary-subtle text-primary">you</span>' : '';
            var lastActive = u.last_login ? esc(u.last_login) : '&mdash;';
            var avatarHtml = u.profile_picture
                ? '<span class="user-avatar avatar-photo"><img src="' + esc(avatarDir + u.profile_picture) + '" alt="avatar"></span>'
                : '<span class="user-avatar">' + esc((u.username || '?').charAt(0).toUpperCase()) + '</span>';
            return '<div class="user-item d-flex align-items-center gap-3 p-2 px-3 rounded-3 mb-2">' +
                avatarHtml +
                '<div class="flex-grow-1 min-w-0">' +
                    '<div class="d-flex align-items-center gap-1">' +
                        '<span class="fw-semibold text-truncate">' + esc(u.nickname || u.username) + '</span>' + you +
                    '</div>' +
                    '<div class="small text-muted text-truncate">' + esc(u.email || 'No email set') + '</div>' +
                    '<div class="small text-muted">Last active: <span class="last-active">' + lastActive + '</span></div>' +
                '</div>' +
                '<div class="text-end flex-shrink-0">' + statusBadge +
                    '<div class="mt-1"><span class="badge bg-' + roleCls + '">' + esc(roleLabel) + '</span></div>' +
                '</div>' +
            '</div>';
        }).join('');
    }

    function refreshUsers() {
        fetch(apiUrl, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
            .then(renderUsers)
            .catch(function () { /* keep the last rendered list on any error */ });
    }

    setInterval(refreshUsers, 5000); // refresh user status every 5 seconds (near real-time)
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
