<?php
/**
 * Change password (while logged in)
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();

$userId = (int) $_SESSION['user_id'];
$error  = '';
$forced = !empty($_SESSION['must_change_password']);
$isAjax = ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax'] ?? '') === '1');

// The standalone page is only for the forced (temporary password) flow.
// Everyone else changes their password from the modal (AJAX) and gets
// bounced to the dashboard if they open this URL directly.
if (!$forced && !$isAjax) {
    redirect(url('dashboard'));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current = $_POST['current_password'] ?? '';
    $new     = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    $stmt = $pdo->prepare('SELECT password, must_change_password FROM users WHERE user_id = ?');
    $stmt->execute([$userId]);
    $user = $stmt->fetch();

    if ($current === '' || $new === '' || $confirm === '') {
        $error = 'Please fill in all password fields.';
    } elseif (!password_verify($current, $user['password'])) {
        $error = 'Your current password is incorrect.';
    } elseif (strlen($new) < 8) {
        $error = 'The new password must be at least 8 characters long.';
    } elseif ($new !== $confirm) {
        $error = 'The new passwords do not match.';
    } elseif ($new === $current) {
        $error = 'The new password must be different from your current password.';
    } else {
        // The user now knows their own password -> drop the stored temporary one
        $pdo->prepare('UPDATE users SET password = ?, must_change_password = 0, temp_password = NULL WHERE user_id = ?')
            ->execute([password_hash($new, PASSWORD_BCRYPT), $userId]);

        unset($_SESSION['must_change_password']);
        log_activity('UPDATE', 'AUTH', 'Changed own password');

        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true, 'message' => 'Your password has been changed successfully!']);
            exit;
        }

        flash_set('success', 'Your password has been changed successfully!');
        redirect(url('dashboard'));
    }
}

if ($isAjax && $error !== '') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => $error]);
    exit;
}

$pageTitle = 'Change Password';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-12 col-sm-10 col-md-8 col-lg-6 col-xl-5">
        <div class="card shadow border-0 login-card my-3">
            <div class="card-body p-3 p-sm-4">
                <h1 class="h4 mb-3"><?= $forced ? 'Set Your Own Password' : 'Change Password' ?></h1>

                <?php if ($forced): ?>
                    <div class="alert alert-warning small">
                        You are using a <strong>temporary password</strong>.
                        Please set your own password to continue.
                    </div>
                <?php endif; ?>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger"><?= e($error) ?></div>
                <?php endif; ?>

                <form method="post" action="" novalidate id="pwPageForm">
                    <div class="mb-3">
                        <label class="form-label" for="current_password">Current Password</label>
                        <div class="input-group">
                            <input type="password" class="form-control" id="current_password" name="current_password" required>
                            <button type="button" class="btn btn-outline-secondary pw-toggle" data-target="current_password"
                                    tabindex="-1" aria-label="Show password">&#128065;</button>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="new_password">New Password</label>
                        <div class="input-group">
                            <input type="password" class="form-control" id="new_password" name="new_password" minlength="8" required>
                            <button type="button" class="btn btn-outline-secondary pw-toggle" data-target="new_password"
                                    tabindex="-1" aria-label="Show password">&#128065;</button>
                        </div>
                        <div class="form-text" id="newPassHint">At least 8 characters.</div>
                    </div>
                    <div class="mb-4">
                        <label class="form-label" for="confirm_password">Confirm New Password</label>
                        <div class="input-group">
                            <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                            <button type="button" class="btn btn-outline-secondary pw-toggle" data-target="confirm_password"
                                    tabindex="-1" aria-label="Show password">&#128065;</button>
                        </div>
                        <div class="form-text" id="confirmHint"></div>
                    </div>
                    <button type="submit" class="btn btn-primary">Update Password</button>
                    <?php if (!$forced): ?>
                        <a href="<?= url('dashboard') ?>" class="btn btn-secondary">Cancel</a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    // Show / hide password toggles (page form only - the modal has its own handler)
    document.querySelectorAll('#pwPageForm .pw-toggle').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.getElementById(btn.dataset.target);
            if (!input) return;
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.innerHTML = show ? '&#128584;' : '&#128065;';
            input.focus();
        });
    });

    // Live password hints
    var newPass     = document.getElementById('new_password');
    var confirmPass = document.getElementById('confirm_password');
    var newHint     = document.getElementById('newPassHint');
    var confirmHint = document.getElementById('confirmHint');

    function updateHints() {
        if (newPass && newHint) {
            if (newPass.value.length >= 8) {
                newHint.textContent = '\u2713 At least 8 characters';
                newHint.className = 'form-text text-success';
            } else {
                newHint.textContent = 'At least 8 characters.';
                newHint.className = 'form-text';
            }
        }
        if (confirmPass && confirmHint && newPass) {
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
    }

    if (newPass) newPass.addEventListener('input', updateHints);
    if (confirmPass) confirmPass.addEventListener('input', updateHints);
    updateHints();
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
