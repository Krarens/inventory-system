<?php
/**
 * User Management (admin only)
 * Create accounts for manager / staff / viewer with a temporary password.
 * New users must set their personal email and change the temp password on first login.
 */
require_once __DIR__ . '/../includes/auth.php';
require_role(['admin']);

$error      = '';
$newAccount = null;
$userIdSelf = (int) $_SESSION['user_id'];
$allowRoles = ['manager', 'staff', 'viewer'];

// Older databases: add the "temporary password" column on first use
ensure_column('users', 'temp_password', 'VARCHAR(100) NULL AFTER password');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_user') {
        $username = trim($_POST['username'] ?? '');
        $role     = $_POST['role'] ?? 'staff';
        $tempPass = $_POST['temp_password'] ?? '';

        if ($username === '') {
            $error = 'Username is required.';
        } elseif (!preg_match('/^[A-Za-z0-9._-]{3,30}$/', $username)) {
            $error = 'Username must be 3-30 characters: letters, numbers, dots, dashes or underscores.';
        } elseif (!in_array($role, $allowRoles, true)) {
            $error = 'Please choose a valid role.';
        } elseif (strlen($tempPass) < 8) {
            $error = 'The temporary password must be at least 8 characters long.';
        } else {
            $check = $pdo->prepare('SELECT user_id FROM users WHERE username = ? LIMIT 1');
            $check->execute([$username]);
            if ($check->fetch()) {
                $error = 'That username is already taken. Please choose another.';
            } else {
                $pdo->prepare(
                    'INSERT INTO users (username, email, password, role, is_active, must_change_password)
                     VALUES (?, NULL, ?, ?, 0, 1)'
                )->execute([$username, password_hash($tempPass, PASSWORD_BCRYPT), $role]);

                // Remember the temporary password so the admin can look it up in
                // the user modal until the user sets their own password.
                $pdo->prepare('UPDATE users SET temp_password = ? WHERE user_id = ?')
                    ->execute([$tempPass, (int) $pdo->lastInsertId()]);

                $newAccount = ['username' => $username, 'role' => $role, 'password' => $tempPass];
                log_activity('CREATE', 'USERS', "Created account '{$username}' (" . ucfirst($role) . ')');
            }
        }
    } elseif (in_array($action, ['change_role', 'reset_password', 'force_logout', 'delete_user'], true)) {
        $targetId = (int) ($_POST['user_id'] ?? 0);

        $stmt = $pdo->prepare('SELECT user_id, username, role FROM users WHERE user_id = ?');
        $stmt->execute([$targetId]);
        $target = $stmt->fetch();

        if (!$target) {
            $error = 'User not found.';
        } elseif ((int) $target['user_id'] === $userIdSelf) {
            $error = 'You cannot modify your own account from this page.';
        } elseif ($target['role'] === 'admin') {
            $error = 'Admin accounts are protected and cannot be modified here.';
        } elseif ($action === 'change_role') {
            $newRole = $_POST['new_role'] ?? '';
            if (!in_array($newRole, $allowRoles, true)) {
                $error = 'Please choose a valid role.';
            } else {
                $pdo->prepare('UPDATE users SET role = ? WHERE user_id = ?')->execute([$newRole, $targetId]);
                log_activity('UPDATE', 'USERS', "Changed role of {$target['username']}: " . ucfirst((string) $target['role']) . ' → ' . ucfirst($newRole), [
                    log_change('Role', ucfirst((string) $target['role']), ucfirst($newRole)),
                ]);
                flash_set('success', $target['username'] . ' is now a ' . ucfirst($newRole) . '.');
                redirect(url('users'));
            }
        } elseif ($action === 'reset_password') {
            $temp = $_POST['new_password'] ?? '';
            if (strlen($temp) < 8) {
                $error = 'The temporary password must be at least 8 characters long.';
            } else {
                $pdo->prepare('UPDATE users SET password = ?, must_change_password = 1, temp_password = ? WHERE user_id = ?')
                    ->execute([password_hash($temp, PASSWORD_BCRYPT), $temp, $targetId]);
                log_activity('UPDATE', 'USERS', "Reset password for {$target['username']}", [
                    log_change('Password', '(hidden)', 'Reset to a new temporary password'),
                    log_change('Must change password on next login', 'No', 'Yes'),
                ]);
                flash_set('success', 'Password for ' . $target['username'] . ' was reset. Temporary password: ' . $temp . ' - they must change it on next login.');
                redirect(url('users'));
            }
        } elseif ($action === 'force_logout') {
            $pdo->prepare('UPDATE users SET is_active = 0 WHERE user_id = ?')->execute([$targetId]);
            log_activity('UPDATE', 'USERS', "Forced logout of {$target['username']}", [
                log_change('Account status', 'Active', 'Signed out (deactivated)'),
            ]);
            flash_set('success', $target['username'] . ' has been signed out.');
            redirect(url('users'));
        } elseif ($action === 'delete_user') {
            $pdo->prepare('DELETE FROM users WHERE user_id = ?')->execute([$targetId]);
            log_activity('DELETE', 'USERS', "Deleted account {$target['username']}", [
                log_change('Account', $target['username'] . ' (' . ucfirst((string) $target['role']) . ')', '(deleted)'),
            ]);
            flash_set('success', 'Account ' . $target['username'] . ' has been deleted.');
            redirect(url('users'));
        }
    }
}

$users = $pdo->query(
    "SELECT user_id, username, nickname, email, role, is_active, last_login, profile_picture, created_at,
            must_change_password, temp_password
     FROM users
     ORDER BY FIELD(role, 'admin', 'manager', 'staff', 'viewer'), username ASC"
)->fetchAll();

$roleColors = ['admin' => 'danger', 'manager' => 'warning', 'staff' => 'info', 'viewer' => 'secondary'];

$onlineCount = 0;
foreach ($users as $u) {
    if ((int) $u['is_active'] === 1) {
        $onlineCount++;
    }
}

$pageTitle = 'User Management';
require_once __DIR__ . '/../includes/header.php';
?>

<?= flash_render() ?>

<!-- Hero header -->
<div class="card border-0 shadow-sm dash-hero mb-4 overflow-hidden">
    <div class="card-body p-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <h1 class="h4 fw-bold mb-1">&#128101; User Management</h1>
            <p class="mb-0 small dash-hero-sub">
                Create accounts for managers, staff and viewers &middot; Admin only
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <span class="badge bg-light text-primary fs-6">&#128101; <?= count($users) ?> users</span>
            <span class="badge bg-light text-success fs-6">&#9679; <?= $onlineCount ?> online</span>
        </div>
    </div>
</div>

<?php if ($newAccount): ?>
    <div class="alert alert-success">
        <strong>Account created!</strong><br>
        Username: <code><?= e($newAccount['username']) ?></code> &middot;
        Role: <strong><?= e(ucfirst($newAccount['role'])) ?></strong> &middot;
        Temporary password: <code><?= e($newAccount['password']) ?></code><br>
        <span class="small">
            On first login they will be asked to set their personal email,
            then to choose their own password.
        </span>
    </div>
<?php endif; ?>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<!-- Mobile: open the create form in a modal instead of taking screen space -->
<div class="d-lg-none mb-3">
    <button type="button" class="btn btn-primary w-100 py-2 fw-semibold"
            data-bs-toggle="modal" data-bs-target="#createUserModal">
        &#10133; Create Account
    </button>
</div>

<div class="row g-4">
    <!-- Create account (desktop sidebar) -->
    <div class="col-12 col-lg-4 d-none d-lg-block">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <span class="fw-semibold">&#10133; Create Account</span>
            </div>
            <div class="card-body p-3 p-sm-4">
                <form method="post" action="" novalidate>
                    <input type="hidden" name="action" value="create_user">
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="username">Username</label>
                        <input type="text" class="form-control" id="username" name="username"
                               value="<?= e($_POST['username'] ?? '') ?>" maxlength="30"
                               placeholder="e.g. maria.staff" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="role">Role</label>
                        <select class="form-select" id="role" name="role" required>
                            <option value="manager" <?= (($_POST['role'] ?? '') === 'manager') ? 'selected' : '' ?>>Manager</option>
                            <option value="staff" <?= (($_POST['role'] ?? 'staff') === 'staff') ? 'selected' : '' ?>>Staff</option>
                            <option value="viewer" <?= (($_POST['role'] ?? '') === 'viewer') ? 'selected' : '' ?>>Viewer</option>
                        </select>
                        <div class="form-text">Role hierarchy: Admin &gt; Manager &gt; Staff &gt; Viewer</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="temp_password">Temporary Password</label>
                        <input type="text" class="form-control" id="temp_password" name="temp_password"
                               minlength="8" placeholder="e.g. account123" required>
                        <div class="form-text">
                            Share this with the user. On first login they must set their
                            personal email and choose their own password.
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Create Account</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Team member cards -->
    <div class="col-12 col-lg-8">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="fw-semibold">&#128101; Team Members</span>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <input type="search" class="form-control form-control-sm" id="memberSearch"
                           placeholder="Search name..." style="width: 170px;" aria-label="Search members">
                    <select id="roleFilter" class="form-select form-select-sm" style="width: auto;" aria-label="Filter by role">
                        <option value="all" selected>View all roles</option>
                        <option value="admin">Admin only</option>
                        <option value="manager">Manager only</option>
                        <option value="staff">Staff only</option>
                        <option value="viewer">Viewer only</option>
                    </select>
                    <span class="badge rounded-pill bg-primary-subtle text-primary" id="memberCount"><?= count($users) ?> total</span>
                </div>
            </div>
            <div class="card-body p-3 p-sm-4">
                <div class="row g-3">
                    <?php foreach ($users as $u): ?>
                        <?php $rc = $roleColors[$u['role']] ?? 'secondary'; ?>
                        <div class="col-12 col-md-6 member-col"
                             data-role="<?= e($u['role']) ?>"
                             data-username="<?= e($u['username']) ?>"
                             data-nickname="<?= e($u['nickname'] ?? '') ?>"
                             data-email="<?= e($u['email'] ?? '') ?>">
                            <div class="user-card border rounded-3 h-100 p-3 d-flex flex-column gap-2"
                                 role="button" tabindex="0" title="Click for details & actions"
                                 data-uid="<?= (int) $u['user_id'] ?>"
                                 data-username="<?= e($u['username']) ?>"
                                 data-nickname="<?= e($u['nickname'] ?? '') ?>"
                                 data-email="<?= e($u['email'] ?? '') ?>"
                                 data-role="<?= e($u['role']) ?>"
                                 data-online="<?= (int) $u['is_active'] === 1 ? '1' : '0' ?>"
                                 data-last="<?= $u['last_login'] ? e(date('M j, Y g:i A', strtotime($u['last_login']))) : '' ?>"
                                 data-created="<?= e(date('M j, Y', strtotime($u['created_at']))) ?>"
                                 data-temp="<?= e((string) ($u['temp_password'] ?? '')) ?>"
                                 data-mustchange="<?= (int) ($u['must_change_password'] ?? 0) === 1 ? '1' : '0' ?>"
                                 data-avatar="<?= e((string) ($u['profile_picture'] ?? '')) ?>"
                                 data-protected="<?= ($u['username'] === $_SESSION['username'] || $u['role'] === 'admin') ? '1' : '0' ?>">
                                <div class="d-flex align-items-center gap-3">
                                    <?= avatar($u['profile_picture'] ?? null, (string) $u['username'], 'user-avatar user-avatar-lg') ?>
                                    <div class="flex-grow-1 min-w-0">
                                        <div class="d-flex align-items-center gap-1">
                                            <span class="fw-semibold text-truncate"><?= e(!empty($u['nickname']) ? $u['nickname'] : $u['username']) ?></span>
                                            <?php if ($u['username'] === $_SESSION['username']): ?>
                                                <span class="badge bg-primary-subtle text-primary">you</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="small text-muted text-truncate"><?= e($u['email'] ?? 'Email not set yet') ?></div>
                                    </div>
                                </div>
                                <div class="d-flex flex-wrap align-items-center gap-2 mt-auto">
                                    <span class="badge bg-<?= e($rc) ?>"><?= e(ucfirst($u['role'])) ?></span>
                                    <?php if ((int) $u['is_active'] === 1): ?>
                                        <span class="badge bg-success">&#9679; Online</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">&#9675; Offline</span>
                                    <?php endif; ?>
                                    <span class="small text-muted ms-auto">Joined <?= e(date('M j, Y', strtotime($u['created_at']))) ?></span>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Create Account modal (mobile) -->
<div class="modal fade" id="createUserModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white">
                <span class="fw-semibold">&#10133; Create Account</span>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form method="post" action="" novalidate>
                    <input type="hidden" name="action" value="create_user">
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="m_username">Username</label>
                        <input type="text" class="form-control" id="m_username" name="username"
                               maxlength="30" placeholder="e.g. maria.staff" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="m_role">Role</label>
                        <select class="form-select" id="m_role" name="role" required>
                            <option value="manager">Manager</option>
                            <option value="staff" selected>Staff</option>
                            <option value="viewer">Viewer</option>
                        </select>
                        <div class="form-text">Role hierarchy: Admin &gt; Manager &gt; Staff &gt; Viewer</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="m_temp_password">Temporary Password</label>
                        <input type="text" class="form-control" id="m_temp_password" name="temp_password"
                               minlength="8" placeholder="e.g. account123" required>
                        <div class="form-text">
                            Share this with the user. On first login they must set their
                            personal email and choose their own password.
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Create Account</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- User detail / actions modal -->
<div class="modal fade" id="userModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white">
                <div class="d-flex align-items-center gap-2">
                    <span class="user-avatar" id="umAvatar">?</span>
                    <div>
                        <div class="fw-semibold" id="umName">User</div>
                        <div class="small text-white-75" id="umHandle">@user</div>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="small mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-1"><span class="text-muted">Email</span><span id="umEmail"></span></div>
                    <div class="d-flex justify-content-between align-items-center mb-1"><span class="text-muted">Nickname</span><span id="umNickname"></span></div>
                    <div class="d-flex justify-content-between align-items-center mb-1"><span class="text-muted">Role</span><span id="umRole" class="badge"></span></div>
                    <div class="d-flex justify-content-between align-items-center mb-1"><span class="text-muted">Status</span><span id="umStatus" class="badge"></span></div>
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="text-muted">Password</span>
                        <span class="d-inline-flex align-items-center gap-2">
                            <code id="umPassword" class="log-before d-none" style="text-decoration:none;"></code>
                            <span id="umPasswordNote" class="text-muted small"></span>
                            <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" id="umPassToggle"
                                    title="Show / hide the temporary password" aria-label="Show password">&#128065;</button>
                        </span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-1"><span class="text-muted">Last active</span><span id="umLast"></span></div>
                    <div class="d-flex justify-content-between align-items-center mb-1"><span class="text-muted">Joined</span><span id="umJoined"></span></div>
                    <div class="d-flex justify-content-between align-items-center"><span class="text-muted">Account ID</span><span id="umUid"></span></div>
                </div>

                <a id="umActivityLink" href="#" class="btn btn-sm btn-outline-primary w-100 mb-3">
                    &#128220; View this user's activity
                </a>

                <div id="umProtected" class="alert alert-info small d-none mb-0">
                    This account is protected (your own account or an admin)
                    and cannot be modified from here.
                </div>

                <div id="umActions" class="d-none">
                    <hr>
                    <!-- Change role -->
                    <form method="post" action="" class="d-flex gap-2 mb-3">
                        <input type="hidden" name="action" value="change_role">
                        <input type="hidden" name="user_id" id="umRoleUid">
                        <select class="form-select form-select-sm" name="new_role" id="umRoleSelect" required>
                            <option value="manager">Manager</option>
                            <option value="staff">Staff</option>
                            <option value="viewer">Viewer</option>
                        </select>
                        <button type="submit" class="btn btn-sm btn-primary text-nowrap">Change Role</button>
                    </form>

                    <!-- Reset password (set new temporary password) -->
                    <form method="post" action="" class="d-flex gap-2 mb-3">
                        <input type="hidden" name="action" value="reset_password">
                        <input type="hidden" name="user_id" id="umPassUid">
                        <input type="text" class="form-control form-control-sm" name="new_password" id="umNewPass"
                               minlength="8" placeholder="New temporary password (min 8)" required>
                        <button type="submit" class="btn btn-sm btn-warning text-nowrap">Reset Password</button>
                    </form>

                    <!-- Force logout -->
                    <form method="post" action="" class="d-inline">
                        <input type="hidden" name="action" value="force_logout">
                        <input type="hidden" name="user_id" id="umKickUid">
                        <button type="submit" class="btn btn-sm btn-outline-secondary">Force Logout</button>
                    </form>

                    <!-- Delete account -->
                    <form method="post" action="" class="d-inline float-end"
                          onsubmit="return confirm('Delete this account permanently? This cannot be undone.');">
                        <input type="hidden" name="action" value="delete_user">
                        <input type="hidden" name="user_id" id="umDelUid">
                        <button type="submit" class="btn btn-sm btn-outline-danger">Delete Account</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var modalEl = document.getElementById('userModal');
    if (!modalEl) return;
    var bsModal = null;

    var activityBase = <?= json_encode(url('activity-log')) ?>;
    var avatarBase   = <?= json_encode(url('uploads/avatars/')) ?>;

    // ---- Password: hidden by default, revealed only when the eye is clicked ----
    var passToggle = document.getElementById('umPassToggle');

    function paintPassword(revealed) {
        var secret = modalEl.dataset.secret || '';
        var pwdEl  = document.getElementById('umPassword');
        if (!secret) {
            pwdEl.classList.add('d-none');
            pwdEl.textContent = '';
            return;
        }
        pwdEl.textContent = revealed ? secret : '\u2022'.repeat(Math.max(8, secret.length));
        pwdEl.classList.remove('d-none');
        passToggle.innerHTML = revealed ? '&#128584;' : '&#128065;';
        passToggle.setAttribute('aria-label', revealed ? 'Hide password' : 'Show password');
    }

    if (passToggle) {
        passToggle.addEventListener('click', function () {
            modalEl.dataset.revealed = modalEl.dataset.revealed === '1' ? '0' : '1';
            paintPassword(modalEl.dataset.revealed === '1');
        });
    }

    // Always re-hide the password when the modal is closed
    modalEl.addEventListener('hidden.bs.modal', function () {
        modalEl.dataset.revealed = '0';
        paintPassword(false);
    });

    function openFor(card) {
        var d = card.dataset;

        var avatarEl = document.getElementById('umAvatar');
        if (d.avatar) {
            avatarEl.classList.add('avatar-photo');
            avatarEl.innerHTML = '';
            var img = document.createElement('img');
            img.src = avatarBase + encodeURIComponent(d.avatar);
            img.alt = '';
            avatarEl.appendChild(img);
        } else {
            avatarEl.classList.remove('avatar-photo');
            avatarEl.textContent = (d.username || '?').charAt(0).toUpperCase();
        }

        document.getElementById('umName').textContent = d.nickname || d.username;
        document.getElementById('umHandle').textContent = '@' + d.username;
        document.getElementById('umEmail').textContent = d.email || 'Not set';
        document.getElementById('umNickname').textContent = d.nickname || '\u2014';
        document.getElementById('umUid').textContent = '#' + d.uid;

        // Temporary password: masked by default, click the eye to reveal
        modalEl.dataset.secret   = d.temp || '';
        modalEl.dataset.revealed = '0';
        var pwdNote = document.getElementById('umPasswordNote');
        if (d.temp) {
            pwdNote.textContent = d.mustchange === '1' ? '(temporary \u2022 click to show)' : '(click to show)';
            passToggle.classList.remove('d-none');
        } else {
            pwdNote.textContent = 'Set by the user \u2014 not viewable';
            passToggle.classList.add('d-none');
        }
        paintPassword(false);

        document.getElementById('umActivityLink').href = activityBase + '?q=' + encodeURIComponent(d.username);

        var roleBadge = document.getElementById('umRole');
        roleBadge.textContent = d.role.charAt(0).toUpperCase() + d.role.slice(1);
        roleBadge.className = 'badge bg-' + ({ admin: 'danger', manager: 'warning', staff: 'info', viewer: 'secondary' }[d.role] || 'secondary');

        var st = document.getElementById('umStatus');
        st.textContent = d.online === '1' ? '\u25CF Online' : '\u25CB Offline';
        st.className = 'badge ' + (d.online === '1' ? 'bg-success' : 'bg-secondary');

        document.getElementById('umLast').textContent = d.last || '\u2014';
        document.getElementById('umJoined').textContent = d.created || '\u2014';

        var isProtected = d.protected === '1';
        document.getElementById('umProtected').classList.toggle('d-none', !isProtected);
        document.getElementById('umActions').classList.toggle('d-none', isProtected);

        if (!isProtected) {
            document.getElementById('umRoleUid').value = d.uid;
            document.getElementById('umPassUid').value = d.uid;
            document.getElementById('umKickUid').value = d.uid;
            document.getElementById('umDelUid').value = d.uid;
            document.getElementById('umRoleSelect').value = d.role;
        }

        if (!bsModal) bsModal = new bootstrap.Modal(modalEl);
        bsModal.show();
    }

    document.querySelectorAll('.user-card').forEach(function (card) {
        card.addEventListener('click', function () { openFor(card); });
        card.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); openFor(card); }
        });
    });

    // ---- Team member filter (role dropdown + name search) ----
    var filterSel = document.getElementById('roleFilter');
    var searchEl  = document.getElementById('memberSearch');
    var countEl   = document.getElementById('memberCount');

    function applyFilter() {
        var role  = filterSel ? filterSel.value : 'all';
        var query = (searchEl ? searchEl.value : '').trim().toLowerCase();
        var shown = 0;

        document.querySelectorAll('.member-col').forEach(function (col) {
            var text      = (col.dataset.nickname + ' ' + col.dataset.username + ' ' + col.dataset.email).toLowerCase();
            var matchRole = (role === 'all' || col.dataset.role === role);
            var matchText = (query === '' || text.indexOf(query) !== -1);
            var show      = matchRole && matchText;
            col.classList.toggle('d-none', !show);
            if (show) shown++;
        });

        if (countEl) {
            countEl.textContent = shown + ((role === 'all' && query === '') ? ' total' : ' shown');
        }
    }

    if (filterSel) filterSel.addEventListener('change', applyFilter);
    if (searchEl) searchEl.addEventListener('input', applyFilter);
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
