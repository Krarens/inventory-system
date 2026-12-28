<?php
/**
 * API: live user status list (polled by the dashboard every few seconds)
 * Returns JSON: { server_time, online, users: [...] }
 * last_login is formatted in 12-hour format with AM/PM (e.g. "Dec 29, 2026 3:45 PM")
 */
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['error' => 'Not logged in']);
    exit;
}

// The viewer is actively polling -> keep their "Last active" truly live
$pdo->prepare('UPDATE users SET last_login = NOW() WHERE user_id = ?')
    ->execute([$_SESSION['user_id']]);

$stmt  = $pdo->query('SELECT username, nickname, email, role, is_active, last_login, profile_picture FROM users ORDER BY is_active DESC, username ASC');
$users = $stmt->fetchAll();

$online = 0;
$out    = [];
foreach ($users as $u) {
    $isOnline = (int) $u['is_active'] === 1;
    if ($isOnline) {
        $online++;
    }
    $out[] = [
        'username'        => $u['username'],
        'nickname'        => $u['nickname'],
        'email'           => $u['email'],
        'role'            => $u['role'],
        'online'          => $isOnline,
        'profile_picture' => $u['profile_picture'],
        'last_login'      => $u['last_login'] ? date('M j, Y g:i:s A', strtotime($u['last_login'])) : null,
    ];
}

echo json_encode([
    'server_time' => date('M j, Y g:i:s A'),
    'online'      => $online,
    'users'       => $out,
]);