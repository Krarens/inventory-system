<?php
/**
 * Inventory System - Shared helper functions
 */

declare(strict_types=1);

/** Escape output safely for HTML. */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/** Build an app URL. Example: url('auth/login.php') => /inventory-system/auth/login.php */
function url(string $path = ''): string
{
    return APP_URL . '/' . ltrim($path, '/');
}

/** Redirect to a URL and stop the script. */
function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

/** Store a one-time flash message (type: success | danger | warning | info). */
function flash_set(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

/** Get and clear the flash message. */
function flash_get(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

/** Render an avatar: profile photo when available, otherwise the name's initial. */
function avatar(?string $picture, string $name, string $class = 'user-avatar'): string
{
    if (!empty($picture)) {
        return '<span class="' . e($class) . ' avatar-photo"><img src="'
            . e(url('uploads/avatars/' . $picture)) . '" alt="avatar"></span>';
    }
    return '<span class="' . e($class) . '">' . e(strtoupper(substr((string) $name, 0, 1))) . '</span>';
}

/** Render the flash message box (Bootstrap alert). */
function flash_render(): string
{
    $flash = flash_get();
    if (!$flash) {
        return '';
    }
    return '<div class="alert alert-' . e($flash['type']) . ' alert-dismissible fade show" role="alert">'
        . e($flash['message'])
        . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
}
