<?php
/** Public: the status of one order, looked up by its secret token. */
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$token = is_string($_GET['t'] ?? null) ? $_GET['t'] : '';
if (!preg_match('/^[a-f0-9]{48}$/', $token)) {
    json_out(['error' => 'Not found'], 404);
}
$order = one('SELECT number, status, updated_at FROM orders WHERE token = ?', [$token]);
if (!$order) {
    json_out(['error' => 'Not found'], 404);
}
json_out([
    'number' => (int)$order['number'],
    'status' => $order['status'],
    'label' => status_names()[$order['status']] ?? $order['status'],
    'updated' => (int)$order['updated_at'],
]);
