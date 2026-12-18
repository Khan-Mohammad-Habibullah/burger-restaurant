<?php
/** Admin: live orders for the kitchen screen (GET), and status changes (POST). */
declare(strict_types=1);
require dirname(__DIR__, 2) . '/app/bootstrap.php';
require APP_ROOT . '/app/admin.php';
$_SERVER['HTTP_ACCEPT'] = 'application/json';
$admin = require_admin();

if (is_post()) {
    verify_csrf();
    $body = json_decode((string)file_get_contents('php://input'), true);
    $body = is_array($body) ? $body : $_POST;
    $action = $body['action'] ?? '';
    if ($action === 'status') {
        $id = clean_int($body['id'] ?? null, 1, PHP_INT_MAX);
        $status = $body['status'] ?? '';
        if (!$id || !is_string($status) || !isset(status_names()[$status])) {
            json_out(['error' => 'Unknown order or status.'], 422);
        }
        q('UPDATE orders SET status = ?, updated_at = ? WHERE id = ?', [$status, time(), $id]);
        json_out(['ok' => true]);
    }
    if ($action === 'accepting') {
        set_setting('accepting_orders', !empty($body['value']) ? '1' : '0');
        json_out(['ok' => true, 'accepting' => setting('accepting_orders') === '1']);
    }
    json_out(['error' => 'Unknown action.'], 422);
}

$rows = all("SELECT * FROM orders WHERE status IN ('new','preparing','ready') AND created_at > ? ORDER BY created_at", [time() - 86400]);
$orders = [];
foreach ($rows as $o) {
    $items = array_map(fn($it) => [
        'qty' => (int)$it['qty'],
        'name' => $it['name'],
        'notes' => (string)($it['details']['notes'] ?? ''),
    ], order_items((int)$o['id']));
    $orders[] = [
        'id' => (int)$o['id'],
        'number' => (int)$o['number'],
        'status' => $o['status'],
        'service' => $o['service'],
        'table' => $o['table_no'],
        'pickup' => $o['pickup_at'] ? date('H:i', (int)$o['pickup_at']) : null,
        'name' => $o['customer_name'],
        'phone' => $o['phone'],
        'notes' => $o['notes'],
        'total' => money((int)$o['total']),
        'placed' => date('H:i', (int)$o['created_at']),
        'age' => (int)floor((time() - (int)$o['created_at']) / 60),
    ] + ['items' => $items];
}
json_out(['orders' => $orders, 'accepting' => setting('accepting_orders') === '1', 'time' => date('H:i:s')]);
