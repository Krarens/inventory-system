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

/** Get a system setting value (cached per request). */
function setting(string $key, ?string $default = null): ?string
{
    global $pdo;

    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach ($pdo->query('SELECT setting_key, setting_value FROM settings') as $row) {
                $cache[$row['setting_key']] = $row['setting_value'];
            }
        } catch (Throwable $e) {
            $cache = []; // settings table missing -> fall back to defaults
        }
    }

    return (array_key_exists($key, $cache) && $cache[$key] !== null && $cache[$key] !== '')
        ? $cache[$key]
        : $default;
}

/** Normalise an "empty" value for display inside before/after change rows. */
function log_show_value($value): string
{
    if ($value === null) {
        return '(none)';
    }
    $value = trim((string) $value);
    return $value === '' ? '(none)' : $value;
}

/** Build one before/after change row for log_activity(). */
function log_change(string $field, $before, $after): array
{
    return [
        'field'  => $field,
        'before' => log_show_value($before),
        'after'  => log_show_value($after),
    ];
}

/**
 * Build a list of before → after rows by comparing two records.
 * Only the fields that actually changed are returned.
 * $labels maps array keys to human friendly names.
 */
function log_diff(array $before, array $after, array $labels = []): array
{
    $rows = [];
    foreach ($after as $key => $newValue) {
        $oldValue = $before[$key] ?? null;
        $old = log_show_value($oldValue);
        $new = log_show_value($newValue);
        if ($old === $new) {
            continue;
        }
        $rows[] = [
            'field'  => $labels[$key] ?? ucfirst(str_replace('_', ' ', (string) $key)),
            'before' => $old,
            'after'  => $new,
        ];
    }
    return $rows;
}

/**
 * Fallback for older log entries written before change tracking existed:
 * extracts "field: before → after" pairs out of the description text.
 */
function log_changes_from_string(string $description): array
{
    $rows = [];
    $description = trim($description);
    if ($description === '' || strpos($description, "\u{2192}") === false) {
        return $rows; // no "→" arrow = nothing to compare
    }

    $prefix = '';
    $body   = $description;
    if (preg_match('/^([^:]+):\s*(.+)$/us', $description, $m) && strpos($m[2], "\u{2192}") !== false) {
        $prefix = trim($m[1]);
        $body   = trim($m[2]);
    }

    foreach (preg_split('/;\s*/u', $body) as $part) {
        if (preg_match('/^(.+?):\s*(.*?)\s*\x{2192}\s*(.*)$/u', trim($part), $m)) {
            $field  = ucfirst(str_replace('_', ' ', trim($m[1])));
            $rows[] = log_change($field, $m[2], $m[3]);
        }
    }

    // Single "before → after" value without a field name (e.g. "Changed nickname: a → b")
    if (!$rows && $prefix !== '') {
        $pieces = array_map('trim', explode("\u{2192}", $body, 2));
        $field  = ucfirst(preg_replace('/^(Changed|Updated|Set)\s+/i', '', $prefix));
        $rows[] = log_change($field === '' ? 'Value' : $field, $pieces[0] ?? '', $pieces[1] ?? '');
    }

    return $rows;
}

/**
 * Record an activity for the audit log (never breaks the app on failure).
 * $changes = list of ['field' => ..., 'before' => ..., 'after' => ...] rows
 * (see log_change() / log_diff()) stored as JSON so the log detail modal
 * can show exactly what was modified.
 */
function log_activity(string $action, string $module, string $description, array $changes = []): void
{
    global $pdo;

    $json = $changes
        ? json_encode(array_values($changes), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        : null;

    $insert = static function (bool $withChanges) use ($pdo, $action, $module, $description, $json): void {
        $columns = ['user_id', 'username', 'action', 'module', 'description'];
        $values  = [$_SESSION['user_id'] ?? null, $_SESSION['username'] ?? null, $action, $module, $description];
        if ($withChanges) {
            $columns[] = 'changes_json';
            $values[]  = $json;
        }
        $columns[] = 'ip_address';
        $values[]  = $_SERVER['REMOTE_ADDR'] ?? null;

        $pdo->prepare(
            'INSERT INTO activity_logs (' . implode(', ', $columns) . ') VALUES ('
            . implode(', ', array_fill(0, count($values), '?')) . ')'
        )->execute($values);
    };

    try {
        $insert(true);
    } catch (Throwable $e) {
        // Databases created from the older schema lack changes_json -> add it once, then retry.
        try {
            $pdo->exec('ALTER TABLE activity_logs ADD COLUMN changes_json TEXT NULL AFTER description');
            $insert(true);
        } catch (Throwable $e2) {
            try {
                $insert(false);
            } catch (Throwable $e3) {
                // Logging must never interrupt the request
            }
        }
    }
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
