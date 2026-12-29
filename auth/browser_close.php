<?php
/**
 * Browser-close logout endpoint
 * Called automatically by the page (navigator.sendBeacon / fetch keepalive)
 * when the tab or browser window is closed, so the account is marked OFFLINE
 * right away instead of waiting for the 30-minute inactivity timeout.
 */
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: text/plain; charset=utf-8');

if (is_logged_in()) {
    log_activity('LOGOUT', 'AUTH', 'Signed out (browser closed)');
    perform_logout();
}

echo 'ok';