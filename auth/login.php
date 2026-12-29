<?php
/**
 * Login page
 * Validation: an account that is currently ONLINE (is_active = 1) cannot be
 * logged in from another session until it logs out or its session times out.
 */
require_once __DIR__ . '/../includes/auth.php';

// Already logged in? Go straight to the dashboard
if (is_logged_in()) {
    redirect(url('dashboard'));
}

/** Finish login: create session, mark user online, route to the right page. */
function complete_login(array $user): void
{
    global $pdo;

    session_regenerate_id(true);

    $_SESSION['user_id']              = (int) $user['user_id'];
    $_SESSION['username']             = $user['username'];
    $_SESSION['role']                 = $user['role'];
    $_SESSION['last_activity']        = time();
    $_SESSION['must_change_password'] = (int) ($user['must_change_password'] ?? 0);

    // Mark as ONLINE
    $pdo->prepare('UPDATE users SET is_active = 1, last_login = NOW() WHERE user_id = ?')
        ->execute([$user['user_id']]);

    log_activity('LOGIN', 'AUTH', 'Signed in');

    // First login: no personal email yet -> ask for it first
    if (empty($user['email'])) {
        redirect(url('first-login'));
    }

    // Account created with a temporary password -> must change it first
    if ((int) ($user['must_change_password'] ?? 0) === 1) {
        flash_set('warning', 'Please change your temporary password to continue.');
        redirect(url('change-password'));
    }

    flash_set('success', 'Welcome back, ' . $user['username'] . '!');
    redirect(url('dashboard'));
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim($_POST['username'] ?? '');
    $password   = $_POST['password'] ?? '';

    if ($identifier === '' || $password === '') {
        $error = 'Please enter both your username/nickname and password.';
    } else {
        // Sign in with either the username OR the nickname.
        // Nicknames are not unique, so every matching account is checked
        // against the password and the first successful match wins.
        $stmt = $pdo->prepare(
            "SELECT * FROM users
             WHERE username = ? OR (nickname IS NOT NULL AND nickname <> '' AND nickname = ?)
             ORDER BY user_id ASC LIMIT 20"
        );
        $stmt->execute([$identifier, $identifier]);
        $candidates = $stmt->fetchAll();

        $user = null;
        foreach ($candidates as $candidate) {
            if (password_verify($password, $candidate['password'])) {
                $user = $candidate;
                break;
            }
        }

        if (!$user) {
            $error = 'Invalid username, nickname or password. Please try again.';
        } elseif ((int) $user['is_active'] === 1) {
            // Account is currently marked as ONLINE.
            // Allow login only when the previous session is stale (browser closed / crashed).
            $lastLogin = $user['last_login'] ? strtotime($user['last_login']) : 0;
            $isStale   = $lastLogin === 0 || (time() - $lastLogin) > SESSION_TIMEOUT;

            if ($isStale) {
                complete_login($user); // previous session timed out -> reclaim the account
            } else {
                $minutes = (int) (SESSION_TIMEOUT / 60);
                $error = 'This account is currently logged in on another session. '
                       . 'Please log out from that session first - or it will release '
                       . 'automatically after ' . $minutes . ' minutes of inactivity.';
            }
        } else {
            complete_login($user);
        }
    }
}

$pageTitle = 'Login';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center align-items-center auth-screen">
    <div class="col-12 col-sm-10 col-md-7 col-lg-5 col-xl-4">
        <div class="card shadow border-0 login-card my-3">
            <div class="card-body p-3 p-sm-4">
                <div class="text-center mb-4">
                    <div class="fs-1">&#128230;</div>
                    <h1 class="h4 mb-1"><?= e((string) setting('company_name', APP_NAME)) ?></h1>
                    <p class="text-muted small mb-0">Please sign in to continue</p>
                </div>

                <?= flash_render() ?>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger"><?= e($error) ?></div>
                <?php endif; ?>

                <form method="post" action="" novalidate>
                    <div class="mb-3">
                        <label class="form-label" for="username">Username or Nickname</label>
                        <input type="text" class="form-control" id="username" name="username"
                               value="<?= e($_POST['username'] ?? '') ?>"
                               placeholder="e.g. Admin or Krarens" required autofocus>
                        <div class="form-text">You can sign in with your username or your nickname.</div>
                    </div>
                    <div class="mb-4">
                        <label class="form-label" for="password">Password</label>
                        <input type="password" class="form-control" id="password" name="password" required>
                    </div>
                    <button type="submit" class="btn btn-primary w-100 py-2">Login</button>
                    <div class="d-flex align-items-center my-3">
                        <hr class="flex-grow-1 my-0">
                        <span class="px-2 small text-muted">or</span>
                        <hr class="flex-grow-1 my-0">
                    </div>
                    <a href="<?= url('forgot-password') ?>" class="btn btn-outline-primary w-100 py-2">
                        Forgot password?
                    </a>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
