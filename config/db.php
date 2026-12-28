<?php
/**
 * Inventory System - Database Configuration & App Constants
 * Author: Clarence Santiago
 */

declare(strict_types=1);

// ------------------------------------------------------------
// App settings
// ------------------------------------------------------------
define('APP_NAME', 'Inventory System');
define('APP_URL', '/inventory-system');        // folder name under htdocs
define('SESSION_TIMEOUT', 1800);               // 30 minutes of inactivity -> auto logout
define('DEV_MODE', true);                      // true = show password-reset link on screen (testing only;
                                               // set to false once the email API is connected)

// ------------------------------------------------------------
// Database settings (XAMPP defaults)
// ------------------------------------------------------------
define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'inventory_system');
define('DB_USER', 'root');
define('DB_PASS', '');

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    die('Database connection failed: ' . htmlspecialchars($e->getMessage()));
}
