<?php
/**
 * Inventory System - Authentication & Session handling
 *
 * Online/offline rule (per project requirement):
 *   users.is_active = 1  -> account is currently ONLINE (logged in)
 *   users.is_active = 0  -> account is OFFLINE
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/inventory.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/** Is somebody currently logged in? */
function is_logged_in(): bool
{
    return isset($_SESSION['user_id']);
}

/** Currently logged-in user data from the session. */
function current_user(): array
{
    return [
        'user_id'  => $_SESSION['user_id']  ?? null,
        'username' => $_SESSION['username'] ?? null,
        'role'     => $_SESSION['role']     ?? null,
    ];
}

/** Guard: page requires a logged-in user. Also enforces the inactivity timeout. */
function require_login(): void
{
    global $pdo;

    if (!is_logged_in()) {
        redirect(url(''));
    }

    // Users created with a temporary password must change it before using the app
    if (!empty($_SESSION['must_change_password'])) {
        $script  = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $allowed = ['change_password.php', 'first_login.php', 'logout.php'];
        if (!in_array($script, $allowed, true)) {
            redirect(url('change-password'));
        }
    }

    // Auto logout after SESSION_TIMEOUT of inactivity
    if (isset($_SESSION['last_activity']) && (time() - (int) $_SESSION['last_activity']) > SESSION_TIMEOUT) {
        perform_logout();
        flash_set('warning', 'You were logged out automatically due to inactivity.');
        redirect(url(''));
    }

    $_SESSION['last_activity'] = time();

    // Keep last_login fresh so a stale session can be detected/reclaimed
    $pdo->prepare('UPDATE users SET last_login = NOW() WHERE user_id = ?')
        ->execute([$_SESSION['user_id']]);
}

/** Guard: page requires one of the given roles (e.g. ['admin', 'manager']). */
function require_role(array $roles): void
{
    require_login();
    if (!in_array($_SESSION['role'], $roles, true)) {
        http_response_code(403);
        die('403 Forbidden - You do not have permission to open this page.');
    }
}

/** Log the current user out: mark them offline, destroy the session, start a fresh one. */
function perform_logout(): void
{
    global $pdo;

    if (is_logged_in()) {
        $pdo->prepare('UPDATE users SET is_active = 0 WHERE user_id = ?')
            ->execute([$_SESSION['user_id']]);
    }

    $_SESSION = [];
    session_destroy();
    session_start();            // fresh session so flash messages still work
    session_regenerate_id(true);
}
