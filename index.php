<?php
/**
 * Inventory System - Entry point (front controller)
 * Shows the login page directly at /inventory-system/ (clean URL, no file path)
 * so the browser address bar never exposes internal file paths.
 */
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    redirect(url('dashboard'));
}

// Render the login page without redirecting (keeps the URL at /inventory-system/)
require __DIR__ . '/auth/login.php';
