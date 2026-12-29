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

/** Build a ZIP archive from ['path' => 'contents'] (stored entries, no ZipArchive needed). */
function zip_build(array $files): string
{
    $data = '';
    $central = '';
    $count = 0;

    foreach ($files as $name => $content) {
        $crc = crc32($content);
        $len = strlen($content);
        $offset = strlen($data);

        $data .= "PK\x03\x04"
            . pack('v', 20) . pack('v', 0) . pack('v', 0) . pack('v', 0) . pack('v', 0)
            . pack('V', $crc) . pack('V', $len) . pack('V', $len)
            . pack('v', strlen($name)) . pack('v', 0) . $name . $content;

        $central .= "PK\x01\x02"
            . pack('v', 20) . pack('v', 20) . pack('v', 0) . pack('v', 0) . pack('v', 0) . pack('v', 0)
            . pack('V', $crc) . pack('V', $len) . pack('V', $len)
            . pack('v', strlen($name)) . pack('v', 0) . pack('v', 0) . pack('v', 0) . pack('v', 0)
            . pack('V', 0) . pack('V', $offset) . $name;

        $count++;
    }

    return $data . $central
        . "PK\x05\x06" . pack('v', 0) . pack('v', 0) . pack('v', $count) . pack('v', $count)
        . pack('V', strlen($central)) . pack('V', strlen($data)) . pack('v', 0);
}

/** Excel column letter for a zero-based index (0 => A, 26 => AA). */
function xlsx_col(int $index): string
{
    $letters = '';
    $index++;
    while ($index > 0) {
        $mod = ($index - 1) % 26;
        $letters = chr(65 + $mod) . $letters;
        $index = intdiv($index - 1, 26);
    }
    return $letters;
}

/**
 * Build a styled .xlsx workbook (bold blue header, borders, auto column widths,
 * frozen header row + auto-filter) from a 2D array. $rows[0] is the header row.
 */
function xlsx_build(array $rows, string $sheetName = 'Sheet1'): string
{
    $esc = static function ($value): string {
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $value);
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    };

    $rows = $rows ?: [['']];
    $colCount = 1;
    foreach ($rows as $row) {
        $colCount = max($colCount, count($row));
    }

    // Column widths: wide enough for the content, capped for readability
    $widths = array_fill(0, $colCount, 10);
    foreach ($rows as $row) {
        foreach (array_values($row) as $i => $value) {
            $widths[$i] = min(60, max($widths[$i], mb_strlen((string) $value) + 2));
        }
    }

    $colsXml = '';
    foreach ($widths as $i => $w) {
        $colsXml .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $w . '" customWidth="1"/>';
    }

    $rowsXml = '';
    foreach ($rows as $r => $row) {
        $rowNum  = $r + 1;
        $styleId = $r === 0 ? 1 : 2; // 1 = header, 2 = body
        $cells   = '';
        foreach (array_values($row) as $c => $value) {
            $cells .= '<c r="' . xlsx_col($c) . $rowNum . '" t="inlineStr" s="' . $styleId . '">'
                    . '<is><t xml:space="preserve">' . $esc($value) . '</t></is></c>';
        }
        $height = $r === 0 ? ' ht="20" customHeight="1"' : '';
        $rowsXml .= '<row r="' . $rowNum . '"' . $height . '>' . $cells . '</row>';
    }

    $lastCol  = xlsx_col($colCount - 1);
    $lastRow  = count($rows);
    $safeName = substr(preg_replace('/[\\\\\\/?*\[\]:]/', '', $sheetName), 0, 31) ?: 'Sheet1';

    $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<dimension ref="A1:' . $lastCol . $lastRow . '"/>'
        . '<sheetViews><sheetView workbookViewId="0">'
        . '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>'
        . '</sheetView></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="15"/>'
        . '<cols>' . $colsXml . '</cols>'
        . '<sheetData>' . $rowsXml . '</sheetData>'
        . '<autoFilter ref="A1:' . $lastCol . '1"/>'
        . '</worksheet>';

    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts>'
        . '<fills count="3"><fill><patternFill patternType="none"/></fill>'
        . '<fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF0D6EFD"/><bgColor indexed="64"/></patternFill></fill></fills>'
        . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
        . '<border><left style="thin"><color rgb="FFD0D7DE"/></left><right style="thin"><color rgb="FFD0D7DE"/></right>'
        . '<top style="thin"><color rgb="FFD0D7DE"/></top><bottom style="thin"><color rgb="FFD0D7DE"/></bottom>'
        . '<diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">'
        . '<alignment vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1">'
        . '<alignment vertical="top" wrapText="1"/></xf></cellXfs>'
        . '</styleSheet>';

    $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
        . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets><sheet name="' . $esc($safeName) . '" sheetId="1" r:id="rId1"/></sheets></workbook>';

    $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
        . '</Relationships>';

    $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>';

    $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . '</Types>';

    return zip_build([
        '[Content_Types].xml'        => $contentTypes,
        '_rels/.rels'                => $rootRels,
        'xl/workbook.xml'            => $workbook,
        'xl/_rels/workbook.xml.rels' => $workbookRels,
        'xl/styles.xml'              => $styles,
        'xl/worksheets/sheet1.xml'   => $sheet,
    ]);
}

/**
 * Make sure a column exists on an already-installed database.
 * Older databases get the column added on first use (no manual ALTER needed).
 */
function ensure_column(string $table, string $column, string $definition): void
{
    global $pdo;

    static $done = [];
    $key = $table . '.' . $column;
    if (isset($done[$key])) {
        return;
    }
    $done[$key] = true;

    try {
        $pdo->query('SELECT `' . $column . '` FROM `' . $table . '` LIMIT 1');
    } catch (Throwable $e) {
        try {
            $pdo->exec('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $definition);
        } catch (Throwable $e2) {
            // Column could not be added -> callers degrade gracefully
        }
    }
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
