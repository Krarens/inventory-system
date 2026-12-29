<?php
/**
 * Forgot Password (step 1)
 * The user enters their email. If it matches an account we create a
 * single-use reset token (valid 30 minutes, stored hashed).
 *
 * EMAIL API: connect your email API at the marked hook below to send
 * the reset link to the user's email. Until then, DEV_MODE shows the
 * link on screen so you can test the flow.
 */
require_once __DIR__ . '/../includes/auth.php';

if (is_logged_in()) {
    redirect(url('dashboard'));
}

$error   = '';
$sent    = false;
$devLink = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        $stmt = $pdo->prepare('SELECT user_id, username, email FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        // Same message whether or not the email exists (prevents account discovery)
        if ($user) {
            $token     = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);

            $pdo->prepare(
                'INSERT INTO password_resets (user_id, token_hash, expires_at)
                 VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))'
            )->execute([$user['user_id'], $tokenHash]);
            log_activity('UPDATE', 'AUTH', 'Requested password reset for ' . $user['username']);

            $resetLink = 'http://' . $_SERVER['HTTP_HOST'] . url('reset-password') . '?token=' . $token;

            // ==========================================================
            // EMAIL API HOOK - plug your email API in here later:
            //   send $resetLink to $user['email']
            //   e.g. $mailApi->send($user['email'], 'Password Reset', $resetLink);
            // After connecting the API, set DEV_MODE to false in config/db.php
            // ==========================================================

            if (defined('DEV_MODE') && DEV_MODE) {
                $devLink = $resetLink; // shown on screen during development
            }
        }

        $sent = true;
    }
}

$pageTitle = 'Forgot Password';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center align-items-center auth-screen">
    <div class="col-12 col-sm-10 col-md-7 col-lg-5 col-xl-4">
        <div class="card shadow border-0 login-card my-3">
            <div class="card-body p-3 p-sm-4">
                <h1 class="h4 mb-1">Forgot Password</h1>
                <p class="text-muted small">
                    Enter the email address linked to your account and we will prepare a
                    password reset link for you.
                </p>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger"><?= e($error) ?></div>
                <?php endif; ?>

                <?php if ($sent): ?>
                    <div class="alert alert-success">
                        If that email matches an account, a password reset link has been prepared.
                        The link expires in 30 minutes.
                    </div>
                    <?php if ($devLink !== ''): ?>
                        <div class="alert alert-warning small">
                            <strong>Development mode:</strong> email sending is not connected yet.
                            Use this link to test the flow:<br>
                            <a href="<?= e($devLink) ?>" class="text-break"><?= e($devLink) ?></a>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

                <form method="post" action="" novalidate>
                    <div class="mb-4">
                        <label class="form-label" for="email">Email Address</label>
                        <input type="email" class="form-control" id="email" name="email"
                               value="<?= e($_POST['email'] ?? '') ?>" placeholder="name@example.com" required autofocus>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Send Reset Link</button>
                </form>

                <div class="text-center mt-3">
                    <a href="<?= url('') ?>" class="small text-decoration-none">&larr; Back to login</a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
