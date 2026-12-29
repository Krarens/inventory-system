<?php
/**
 * Inventory System - stock helpers
 *
 * Every stock movement goes through stock_move() / stock_transfer():
 *  - it updates inventory_balances (current_quantity per item + location)
 *  - it writes a row in inventory_transactions (the audit trail)
 *  - it refuses movements that would push stock below zero
 *  - it writes an entry in the activity log (who moved what)
 */

declare(strict_types=1);

/** Readable label for a transaction type. */
function stock_type_label(string $type): string
{
    $map = [
        'PURCHASE'   => 'Purchase (stock in)',
        'SALE'       => 'Sale (stock out)',
        'ADJUSTMENT' => 'Adjustment',
        'TRANSFER'   => 'Transfer',
        'RETURN'     => 'Return (stock in)',
        'LOSS'       => 'Loss / damage',
    ];
    return $map[$type] ?? ucfirst(strtolower($type));
}

/** Bootstrap badge colour per transaction type. */
function stock_type_badge(string $type): string
{
    $map = [
        'PURCHASE'   => 'bg-success-subtle text-success-emphasis',
        'RETURN'     => 'bg-info-subtle text-info-emphasis',
        'ADJUSTMENT' => 'bg-warning-subtle text-warning-emphasis',
        'SALE'       => 'bg-primary-subtle text-primary-emphasis',
        'LOSS'       => 'bg-danger-subtle text-danger-emphasis',
        'TRANSFER'   => 'bg-secondary-subtle text-secondary-emphasis',
    ];
    return $map[$type] ?? 'bg-secondary-subtle text-secondary-emphasis';
}

/** Make sure the inventory tables/columns exist on older databases. */
function inventory_ensure_schema(): void
{
    ensure_column('inventory_balances', 'reserved_quantity', 'DECIMAL(12,2) DEFAULT 0.00');
    ensure_column('inventory_balances', 'last_stock_take', 'DATE NULL');
    ensure_column('inventory_transactions', 'reference_type', "ENUM('PO','GRN','SO','INVOICE','RETURN','ADJUSTMENT','TRANSFER') NULL");
    ensure_column('inventory_transactions', 'reference_id', 'INT NULL');
    ensure_column('inventory_transactions', 'notes', 'TEXT NULL');
}

/** Current stock for one item at one location (0 when there is no balance row yet). */
function stock_on_hand(int $itemId, int $locationId): float
{
    global $pdo;

    $stmt = $pdo->prepare('SELECT current_quantity FROM inventory_balances WHERE item_id = ? AND location_id = ?');
    $stmt->execute([$itemId, $locationId]);
    $qty = $stmt->fetchColumn();

    return $qty === false ? 0.0 : (float) $qty;
}

/** Total stock for an item across every location. */
function stock_total(int $itemId): float
{
    global $pdo;

    $stmt = $pdo->prepare('SELECT COALESCE(SUM(current_quantity), 0) FROM inventory_balances WHERE item_id = ?');
    $stmt->execute([$itemId]);

    return (float) $stmt->fetchColumn();
}

/** Map of item_id => total quantity on hand (for list pages). */
function stock_totals_by_item(): array
{
    global $pdo;

    $out = [];
    foreach ($pdo->query('SELECT item_id, SUM(current_quantity) AS qty FROM inventory_balances GROUP BY item_id') as $row) {
        $out[(int) $row['item_id']] = (float) $row['qty'];
    }
    return $out;
}

/** Map of location_id => item_id => quantity (for the stock grid). */
function stock_by_location(): array
{
    global $pdo;

    $out = [];
    foreach ($pdo->query('SELECT location_id, item_id, current_quantity FROM inventory_balances') as $row) {
        $out[(int) $row['location_id']][(int) $row['item_id']] = (float) $row['current_quantity'];
    }
    return $out;
}

/**
 * Move stock for one item at one location.
 *
 * $direction : 'in'  -> adds the quantity
 *              'out' -> subtracts the quantity (fails when there is not enough)
 * $type      : PURCHASE | SALE | ADJUSTMENT | TRANSFER | RETURN | LOSS
 * $qty       : positive number (for ADJUSTMENT the sign of $qty is respected)
 *
 * Returns ['ok' => bool, 'error' => string, 'transaction_id' => int, 'before' => float, 'after' => float]
 */
function stock_move(int $itemId, int $locationId, string $direction, string $type, float $qty, float $unitCost = 0.0, ?string $notes = null, ?string $referenceType = null, ?int $referenceId = null): array
{
    global $pdo;

    inventory_ensure_schema();

    $qty = round($qty, 2);
    if ($qty == 0.0) {
        return ['ok' => false, 'error' => 'Quantity cannot be zero.', 'transaction_id' => 0, 'before' => 0.0, 'after' => 0.0];
    }

    // The signed change applied to the balance
    if ($type === 'ADJUSTMENT') {
        $delta = $qty;                       // caller passes a signed number
    } elseif ($direction === 'out') {
        $delta = -abs($qty);
    } else {
        $delta = abs($qty);
    }

    $item = $pdo->prepare('SELECT item_id, sku, name FROM items WHERE item_id = ?');
    $item->execute([$itemId]);
    $itemRow = $item->fetch();
    if (!$itemRow) {
        return ['ok' => false, 'error' => 'Item not found.', 'transaction_id' => 0, 'before' => 0.0, 'after' => 0.0];
    }

    $loc = $pdo->prepare('SELECT location_id, name FROM locations WHERE location_id = ?');
    $loc->execute([$locationId]);
    $locRow = $loc->fetch();
    if (!$locRow) {
        return ['ok' => false, 'error' => 'Location not found.', 'transaction_id' => 0, 'before' => 0.0, 'after' => 0.0];
    }

    $before = stock_on_hand($itemId, $locationId);
    $after  = round($before + $delta, 2);

    if ($after < 0) {
        return [
            'ok'    => false,
            'error' => 'Not enough stock for ' . $itemRow['sku'] . ' at ' . $locRow['name']
                     . ' (on hand: ' . rtrim(rtrim(number_format($before, 2, '.', ''), '0'), '.') . ').',
            'transaction_id' => 0, 'before' => $before, 'after' => $before,
        ];
    }

    $started = !$pdo->inTransaction();
    if ($started) {
        $pdo->beginTransaction();
    }

    try {
        $pdo->prepare(
            'INSERT INTO inventory_balances (item_id, location_id, current_quantity)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE current_quantity = VALUES(current_quantity)'
        )->execute([$itemId, $locationId, $after]);

        $pdo->prepare(
            'INSERT INTO inventory_transactions
                (item_id, location_id, transaction_type, quantity, unit_cost, reference_type, reference_id, user_id, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $itemId, $locationId, $type, abs($qty), $unitCost,
            $referenceType, $referenceId, (int) ($_SESSION['user_id'] ?? 0),
            ($notes === null || trim($notes) === '') ? null : $notes,
        ]);

        $txId = (int) $pdo->lastInsertId();

        if ($started) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($started && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'Could not save the stock movement: ' . $e->getMessage(), 'transaction_id' => 0, 'before' => $before, 'after' => $before];
    }

    log_activity(
        'UPDATE',
        'INVENTORY',
        $type . ': ' . $itemRow['sku'] . ' ' . ($delta >= 0 ? '+' : '') . $delta . ' at ' . $locRow['name'],
        [
            log_change('Item', $itemRow['sku'] . ' - ' . $itemRow['name'], $itemRow['sku'] . ' - ' . $itemRow['name']),
            log_change('Location', $locRow['name'], $locRow['name']),
            log_change('Type', stock_type_label($type), stock_type_label($type)),
            log_change('Quantity', number_format($before, 2), number_format($after, 2)),
        ]
    );

    return ['ok' => true, 'error' => '', 'transaction_id' => $txId, 'before' => $before, 'after' => $after];
}

/**
 * Move stock from one location to another (an out + an in transaction).
 * Returns ['ok' => bool, 'error' => string].
 */
function stock_transfer(int $itemId, int $fromLocationId, int $toLocationId, float $qty, ?string $notes = null): array
{
    if ($fromLocationId === $toLocationId) {
        return ['ok' => false, 'error' => 'The source and destination locations must be different.'];
    }

    $out = stock_move($itemId, $fromLocationId, 'out', 'TRANSFER', $qty, 0.0, $notes);
    if (!$out['ok']) {
        return ['ok' => false, 'error' => $out['error']];
    }

    $in = stock_move($itemId, $toLocationId, 'in', 'TRANSFER', $qty, 0.0, $notes);
    if (!$in['ok']) {
        return ['ok' => false, 'error' => $in['error']];
    }

    return ['ok' => true, 'error' => ''];
}
