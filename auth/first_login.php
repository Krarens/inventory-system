<?php
/**
 * First-login flow: the account has no personal email yet (email IS NULL).
 * Asks for the personal email once; afterwards it is used for account security.
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();

$userId = (int) $_SESSION['user_id'];

$stmt = $pdo->prepare('SELECT * FROM users WHERE user_id = ?');
$stmt->execute([$userId]);
$user = $stmt->fetch();

// Email already set? Not a first login anymore.
if (!empty($user['email'])) {
    redirect(url('dashboard'));
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email        = trim($_POST['email'] ?? '');
    $emailConfirm = trim($_POST['email_confirm'] ?? '');

    if ($email === '' || $emailConfirm === '') {
        $error = 'Please fill in both email fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address (example: name@example.com).';
    } elseif ($email !== $emailConfirm) {
        $error = 'The two email addresses do not match.';
    } else {
        // Make sure nobody else is using this email
        $check = $pdo->prepare('SELECT user_id FROM users WHERE email = ? AND user_id <> ? LIMIT 1');
        $check->execute([$email, $userId]);

        if ($check->fetch()) {
            $error = 'That email is already used by another account. Please use a different one.';
        } else {
            $pdo->prepare('UPDATE users SET email = ? WHERE user_id = ?')
                ->execute([$email, $userId]);
            log_activity('UPDATE', 'AUTH', 'Set personal email: ' . $email);

            // Still using a temporary password? Force the password change next
            if (!empty($_SESSION['must_change_password'])) {
                flash_set('warning', 'Email saved. Now please set your own password.');
                redirect(url('change-password'));
            }

            flash_set('success', 'Your personal email has been saved successfully!');
            redirect(url('dashboard'));
        }
    }
}

$pageTitle = 'Set Your Email';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center align-items-center auth-screen">
    <div class="col-12 col-sm-10 col-md-8 col-lg-6 col-xl-5">
        <div class="card shadow border-0 login-card my-3 overflow-hidden">
            <!-- Hero header banner -->
            <div class="auth-banner text-center">
                <div class="auth-avatar"><?= e(strtoupper(substr((string) $user['username'], 0, 1))) ?></div>
                <h1 class="h4 mb-1 text-white fw-bold">Welcome, <?= e($user['username']) ?>! &#128075;</h1>
                <p class="mb-0 small text-white-75">One quick step before you start</p>
            </div>

            <div class="card-body p-3 p-sm-4">
                <!-- Step badge -->
                <div class="text-center mb-3">
                    <span class="badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle">
                        Step 1 of 1 &mdash; Account Setup
                    </span>
                </div>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger"><?= e($error) ?></div>
                <?php endif; ?>

                <!-- Why we ask for the email -->
                <div class="alert alert-primary d-flex align-items-start gap-2 small mb-4">
                    <span class="fs-5 lh-1">&#128274;</span>
                    <div>
                        <strong>Why we ask for your email</strong><br>
                        Your personal email keeps your account secure &mdash;
                        you will use it to change your password later.
                        It is stored privately and is never shown to other users.
                    </div>
                </div>

                <form method="post" action="" novalidate>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="email">Personal Email</label>
                        <input type="email" class="form-control" id="email" name="email"
                               value="<?= e($_POST['email'] ?? '') ?>" placeholder="name@example.com" required autofocus>
                    </div>
                    <div class="mb-4">
                        <label class="form-label fw-semibold" for="email_confirm">Confirm Email</label>
                        <input type="email" class="form-control" id="email_confirm" name="email_confirm"
                               value="<?= e($_POST['email_confirm'] ?? '') ?>" placeholder="Re-type your email" required>
                    </div>
                    <button type="submit" class="btn btn-primary w-100 py-2">
                        Save &amp; Continue &rarr;
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
