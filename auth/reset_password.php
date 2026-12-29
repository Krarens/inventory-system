<?php
/**
 * Reset Password (step 2)
 * Opened from the link in the email: /reset-password?token=xxxx
 * Validates the single-use token, then saves the new password.
 */
require_once __DIR__ . '/../includes/auth.php';

if (is_logged_in()) {
    redirect(url('dashboard'));
}

$token  = trim($_GET['token'] ?? $_POST['token'] ?? '');
$error  = '';
$reset  = null;

// Validate the token first
if ($token === '') {
    $error = 'This reset link is invalid.';
} else {
    $tokenHash = hash('sha256', $token);
    $stmt = $pdo->prepare(
        'SELECT * FROM password_resets
         WHERE token_hash = ? AND used = 0 AND expires_at > NOW()
         ORDER BY reset_id DESC LIMIT 1'
    );
    $stmt->execute([$tokenHash]);
    $reset = $stmt->fetch();

    if (!$reset) {
        $error = 'This reset link is invalid, expired or has already been used. Please request a new one.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $reset) {
    $new     = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (strlen($new) < 8) {
        $error = 'The new password must be at least 8 characters long.';
    } elseif ($new !== $confirm) {
        $error = 'The passwords do not match.';
    } else {
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE users SET password = ?, temp_password = NULL WHERE user_id = ?')
                ->execute([password_hash($new, PASSWORD_BCRYPT), $reset['user_id']]);

            $pdo->prepare('UPDATE password_resets SET used = 1 WHERE reset_id = ?')
                ->execute([$reset['reset_id']]);

            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }

        log_activity('UPDATE', 'AUTH', 'Password reset via reset link');
        flash_set('success', 'Your password has been reset successfully! You can now log in with your new password.');
        redirect(url(''));
    }
}

$pageTitle = 'Reset Password';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center align-items-center auth-screen">
    <div class="col-12 col-sm-10 col-md-7 col-lg-5 col-xl-4">
        <div class="card shadow border-0 login-card my-3">
            <div class="card-body p-3 p-sm-4">
                <h1 class="h4 mb-3">Reset Password</h1>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger"><?= e($error) ?></div>
                    <div class="text-center">
                        <a href="<?= url('forgot-password') ?>" class="small">Request a new reset link</a>
                    </div>
                <?php endif; ?>

                <?php if ($reset): ?>
                    <form method="post" action="" novalidate>
                        <input type="hidden" name="token" value="<?= e($token) ?>">
                        <div class="mb-3">
                            <label class="form-label" for="new_password">New Password</label>
                            <input type="password" class="form-control" id="new_password" name="new_password" minlength="8" required autofocus>
                            <div class="form-text">At least 8 characters.</div>
                        </div>
                        <div class="mb-4">
                            <label class="form-label" for="confirm_password">Confirm New Password</label>
                            <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">Save New Password</button>
                    </form>
                <?php endif; ?>

                <div class="text-center mt-3">
                    <a href="<?= url('') ?>" class="small text-decoration-none">&larr; Back to login</a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
