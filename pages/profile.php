<?php
/**
 * My Profile
 * View account info, change nickname, upload / remove profile picture.
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();

$userId = (int) $_SESSION['user_id'];

$stmt = $pdo->prepare('SELECT * FROM users WHERE user_id = ?');
$stmt->execute([$userId]);
$me = $stmt->fetch();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_nickname') {
        $nickname = trim($_POST['nickname'] ?? '');

        if ($nickname !== '' && (mb_strlen($nickname) < 2 || mb_strlen($nickname) > 30)) {
            $error = 'Nickname must be between 2 and 30 characters.';
        } elseif ($nickname !== '' && !preg_match('/^[\p{L}\p{N} ._-]+$/u', $nickname)) {
            $error = 'Nickname may only contain letters, numbers, spaces, dots, dashes and underscores.';
        } else {
            $pdo->prepare('UPDATE users SET nickname = ? WHERE user_id = ?')
                ->execute([$nickname === '' ? null : $nickname, $userId]);
            log_activity('UPDATE', 'PROFILE', 'Changed nickname: ' . ($me['nickname'] ?: '(none)') . ' → ' . ($nickname === '' ? '(none)' : $nickname), [
                log_change('Nickname', $me['nickname'] ?? null, $nickname),
            ]);
            flash_set('success', 'Your nickname has been updated.');
            redirect(url('profile'));
        }
    } elseif ($action === 'upload_picture') {
        if (empty($_FILES['picture']) || $_FILES['picture']['error'] !== UPLOAD_ERR_OK) {
            $error = 'Please choose an image file to upload.';
        } elseif ($_FILES['picture']['size'] > 2 * 1024 * 1024) {
            $error = 'The image is too large. Maximum size is 2 MB.';
        } else {
            $file    = $_FILES['picture'];
            $info    = @getimagesize($file['tmp_name']);
            $allowed = [
                IMAGETYPE_JPEG => 'jpg',
                IMAGETYPE_PNG  => 'png',
                IMAGETYPE_GIF  => 'gif',
                IMAGETYPE_WEBP => 'webp',
            ];

            if ($info === false || !isset($allowed[$info[2]])) {
                $error = 'Only JPG, PNG, GIF or WebP images are allowed.';
            } else {
                $ext = $allowed[$info[2]];
                $dir = __DIR__ . '/../uploads/avatars';
                if (!is_dir($dir)) {
                    mkdir($dir, 0775, true);
                }
                $fileName = 'user' . $userId . '_' . bin2hex(random_bytes(6)) . '.' . $ext;

                if (move_uploaded_file($file['tmp_name'], $dir . '/' . $fileName)) {
                    // Remove the old picture file
                    if (!empty($me['profile_picture']) && is_file($dir . '/' . $me['profile_picture'])) {
                        @unlink($dir . '/' . $me['profile_picture']);
                    }
                    $pdo->prepare('UPDATE users SET profile_picture = ? WHERE user_id = ?')
                        ->execute([$fileName, $userId]);
                    log_activity('UPDATE', 'PROFILE', 'Updated profile picture', [
                        log_change('Profile picture', $me['profile_picture'] ?? null, $fileName),
                    ]);
                    flash_set('success', 'Your profile picture has been updated.');
                    redirect(url('profile'));
                } else {
                    $error = 'Could not save the image. Please try again.';
                }
            }
        }
    } elseif ($action === 'remove_picture') {
        if (!empty($me['profile_picture'])) {
            $path = __DIR__ . '/../uploads/avatars/' . $me['profile_picture'];
            if (is_file($path)) {
                @unlink($path);
            }
            $pdo->prepare('UPDATE users SET profile_picture = NULL WHERE user_id = ?')
                ->execute([$userId]);
            log_activity('UPDATE', 'PROFILE', 'Removed profile picture', [
                log_change('Profile picture', $me['profile_picture'], '(removed)'),
            ]);
            flash_set('success', 'Your profile picture has been removed.');
            redirect(url('profile'));
        }
    } elseif ($action === 'update_email') {
        $email = trim($_POST['email'] ?? '');

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } else {
            $chk = $pdo->prepare('SELECT user_id FROM users WHERE email = ? AND user_id <> ? LIMIT 1');
            $chk->execute([$email, $userId]);

            if ($chk->fetch()) {
                $error = 'That email is already used by another account.';
            } else {
                $pdo->prepare('UPDATE users SET email = ? WHERE user_id = ?')->execute([$email, $userId]);
                log_activity('UPDATE', 'PROFILE', 'Changed email: ' . ($me['email'] ?: '(none)') . ' → ' . $email, [
                    log_change('Email', $me['email'] ?? null, $email),
                ]);
                flash_set('success', 'Your email address has been updated.');
                redirect(url('profile'));
            }
        }
    }

    // Reload user data (to display validation errors with current values)
    $stmt = $pdo->prepare('SELECT * FROM users WHERE user_id = ?');
    $stmt->execute([$userId]);
    $me = $stmt->fetch();
}

$displayName = !empty($me['nickname']) ? $me['nickname'] : $me['username'];
$roleColors  = ['admin' => 'danger', 'manager' => 'warning', 'staff' => 'info', 'viewer' => 'secondary'];
$rc          = $roleColors[$me['role']] ?? 'secondary';

// Recent activity (last few log entries for this user)
$recentLogs = [];
try {
    $stmt = $pdo->prepare('SELECT action, module, description, created_at FROM activity_logs WHERE user_id = ? ORDER BY log_id DESC LIMIT 4');
    $stmt->execute([$userId]);
    $recentLogs = $stmt->fetchAll();
} catch (Throwable $e) {
    $recentLogs = [];
}

$pageTitle = 'My Profile';
require_once __DIR__ . '/../includes/header.php';
?>

<?= flash_render() ?>

<div class="row g-4">
    <!-- Left: profile summary card -->
    <div class="col-12 col-lg-4">
        <div class="card border-0 shadow-sm text-center">
            <div class="card-body p-4">
                <div class="profile-avatar mx-auto mb-3" id="profileAvatar">
                    <?php if (!empty($me['profile_picture'])): ?>
                        <img src="<?= e(url('uploads/avatars/' . $me['profile_picture'])) ?>" alt="Profile picture">
                    <?php else: ?>
                        <?= e(strtoupper(substr((string) $me['username'], 0, 1))) ?>
                    <?php endif; ?>
                </div>
                <h1 class="h5 fw-bold mb-1"><?= e($displayName) ?></h1>
                <div class="text-muted small mb-2">@<?= e($me['username']) ?></div>
                <span class="badge bg-<?= e($rc) ?>"><?= e(ucfirst($me['role'])) ?></span>
                <?php if ((int) $me['is_active'] === 1): ?>
                    <span class="badge bg-success">&#9679; Online</span>
                <?php else: ?>
                    <span class="badge bg-secondary">&#9675; Offline</span>
                <?php endif; ?>

                <hr>

                <div class="text-start small">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Email</span>
                        <span class="text-truncate ms-2"><?= $me['email'] ? e($me['email']) : 'Not set' ?></span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Member since</span>
                        <span><?= e(date('M j, Y', strtotime($me['created_at']))) ?></span>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span class="text-muted">Last active</span>
                        <span><?= $me['last_login'] ? e(date('M j, Y g:i A', strtotime($me['last_login']))) : '&mdash;' ?></span>
                    </div>
                </div>

                <hr>

                <button type="button" class="btn btn-outline-primary btn-sm w-100" data-bs-toggle="modal" data-bs-target="#changePasswordModal">
                    &#128274; Change Password
                </button>
            </div>
        </div>

        <!-- Recent activity -->
        <div class="card border-0 shadow-sm mt-4">
            <div class="card-header bg-white py-3">
                <span class="fw-semibold">&#128337; Recent Activity</span>
            </div>
            <div class="card-body p-3">
                <?php if (!$recentLogs): ?>
                    <div class="small text-muted">No activity recorded yet.</div>
                <?php endif; ?>
                <?php foreach ($recentLogs as $rl): ?>
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2 small">
                        <div class="text-truncate">
                            <span class="fw-semibold"><?= e($rl['action']) ?></span>
                            <span class="text-muted"><?= e($rl['description'] ?? $rl['module']) ?></span>
                        </div>
                        <div class="text-muted text-nowrap"><?= e(date('M j, g:i A', strtotime($rl['created_at']))) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Right: edit forms -->
    <div class="col-12 col-lg-8">
        <?php if ($error !== ''): ?>
            <div class="alert alert-danger"><?= e($error) ?></div>
        <?php endif; ?>

        <!-- Nickname -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white py-3">
                <span class="fw-semibold">&#9998; Edit Nickname</span>
            </div>
            <div class="card-body p-3 p-sm-4">
                <form method="post" action="" novalidate>
                    <input type="hidden" name="action" value="update_nickname">
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="nickname">Nickname</label>
                        <input type="text" class="form-control" id="nickname" name="nickname"
                               value="<?= e($me['nickname'] ?? '') ?>" maxlength="30" placeholder="e.g. Boss Clarence">
                        <div class="form-text">
                            Shown around the app instead of your username. Leave empty to use your username.
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary">Save Nickname</button>
                </form>
            </div>
        </div>

        <!-- Email -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white py-3">
                <span class="fw-semibold">&#9993; Email Address</span>
            </div>
            <div class="card-body p-3 p-sm-4">
                <form method="post" action="" novalidate>
                    <input type="hidden" name="action" value="update_email">
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="email">Personal Email</label>
                        <input type="email" class="form-control" id="email" name="email" maxlength="100"
                               value="<?= e($me['email'] ?? '') ?>" placeholder="name@example.com" required>
                        <div class="form-text">
                            Used for account security (e.g. password resets). Visible only to you and admins.
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary">Save Email</button>
                </form>
            </div>
        </div>

        <!-- Profile picture -->
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <span class="fw-semibold">&#128247; Profile Picture</span>
            </div>
            <div class="card-body p-3 p-sm-4">
                <form method="post" action="" enctype="multipart/form-data" novalidate id="pictureForm">
                    <input type="hidden" name="action" value="upload_picture">
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="picture">Choose Image</label>
                        <input type="file" class="form-control" id="picture" name="picture"
                               accept="image/jpeg,image/png,image/gif,image/webp" required>
                        <div class="form-text">JPG, PNG, GIF or WebP &mdash; maximum 2 MB. The preview updates instantly.</div>
                    </div>
                </form>

                <div class="d-flex gap-2">
                    <button type="submit" form="pictureForm" class="btn btn-primary flex-fill">Upload Picture</button>
                    <?php if (!empty($me['profile_picture'])): ?>
                        <form method="post" action=""
                              onsubmit="return confirm('Remove your current profile picture?');">
                            <input type="hidden" name="action" value="remove_picture">
                            <button type="submit" class="btn btn-outline-danger">Remove Picture</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    // Live avatar preview when a new image is chosen
    var input  = document.getElementById('picture');
    var avatar = document.getElementById('profileAvatar');
    if (!input || !avatar) return;

    input.addEventListener('change', function () {
        var file = input.files && input.files[0];
        if (!file || !file.type || file.type.indexOf('image/') !== 0) return;

        var reader = new FileReader();
        reader.onload = function (ev) {
            avatar.innerHTML = '';
            var img = document.createElement('img');
            img.src = ev.target.result;
            img.alt = 'Profile picture preview';
            avatar.appendChild(img);
        };
        reader.readAsDataURL(file);
    });
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
