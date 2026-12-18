<?php
/** Public: order numbers for the screen in the restaurant. No names or other personal data. */
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$since = time() - 3 * 3600;
$rows = all("SELECT number, status FROM orders WHERE status IN ('new','preparing','ready') AND created_at > ? ORDER BY created_at", [$since]);
$out = ['preparing' => [], 'ready' => []];
foreach ($rows as $r) {
    $out[$r['status'] === 'ready' ? 'ready' : 'preparing'][] = (int)$r['number'];
}
json_out($out);
