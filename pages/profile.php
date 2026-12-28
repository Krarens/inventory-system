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
            flash_set('success', 'Your profile picture has been removed.');
            redirect(url('profile'));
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

$pageTitle = 'My Profile';
require_once __DIR__ . '/../includes/header.php';
?>

<?= flash_render() ?>

<div class="row g-4">
    <!-- Left: profile summary card -->
    <div class="col-12 col-lg-4">
        <div class="card border-0 shadow-sm h-100 text-center">
            <div class="card-body p-4">
                <div class="profile-avatar mx-auto mb-3">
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

                <a href="<?= url('change-password') ?>" class="btn btn-outline-primary btn-sm w-100">
                    &#128274; Change Password
                </a>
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

        <!-- Profile picture -->
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <span class="fw-semibold">&#128247; Profile Picture</span>
            </div>
            <div class="card-body p-3 p-sm-4">
                <form method="post" action="" enctype="multipart/form-data" novalidate>
                    <input type="hidden" name="action" value="upload_picture">
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="picture">Choose Image</label>
                        <input type="file" class="form-control" id="picture" name="picture"
                               accept="image/jpeg,image/png,image/gif,image/webp" required>
                        <div class="form-text">JPG, PNG, GIF or WebP &mdash; maximum 2 MB.</div>
                    </div>
                    <button type="submit" class="btn btn-primary">Upload Picture</button>
                </form>

                <?php if (!empty($me['profile_picture'])): ?>
                    <form method="post" action="" class="mt-3">
                        <input type="hidden" name="action" value="remove_picture">
                        <button type="submit" class="btn btn-outline-danger">Remove Current Picture</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
