<?php
/**
 * Logout: mark the user offline (is_active = 0) and end the session
 */
require_once __DIR__ . '/../includes/auth.php';

if (is_logged_in()) {
    log_activity('LOGOUT', 'AUTH', 'Signed out');
    perform_logout();
    flash_set('success', 'You have been logged out successfully. See you again!');
}

redirect(url(''));
