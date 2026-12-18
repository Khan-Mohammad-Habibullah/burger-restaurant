<?php
/**
 * Menu loading and server-side order pricing.
 * Prices sent by the browser are never trusted: every order is priced again here.
 */
declare(strict_types=1);
defined('APP') || exit;

const MAX_LINES = 30;
const MAX_QTY = 20;
const MAX_EXTRAS = 10;

function image_url(?string $file): ?string
{
    if (!$file || !preg_match('/^[a-f0-9]{32}\.(jpg|webp)$/', $file)) {
        return null;
    }
    return url('uploads/' . $file);
}

function load_menu(): array
{
    $burgers = [];
    foreach (all('SELECT * FROM burgers ORDER BY sort, name') as $b) {
        $burgers[(int)$b['id']] = [
            'id' => (int)$b['id'],
            'name' => $b['name'],
            'desc' => $b['description'],
            'price' => (int)$b['price'],
            'ingredients' => array_values(array_filter(array_map('trim', explode("\n", str_replace("\r", '', $b['ingredients']))), 'strlen')),
            'allergens' => csv_list($b['allergens']),
            'diet' => csv_list($b['diet']),
            'kcal' => $b['kcal'] !== null ? (int)$b['kcal'] : null,
            'co2e' => $b['co2e'] !== null ? (int)$b['co2e'] : null,
            'spicy' => (int)$b['spicy'],
            'image' => image_url($b['image']),
            'featured' => (bool)$b['featured'],
            'available' => (bool)$b['available'],
        ];
    }
    $meals = [];
    foreach (all('SELECT * FROM meals ORDER BY sort, name') as $m) {
        $bid = (int)$m['burger_id'];
        $meals[(int)$m['id']] = [
            'id' => (int)$m['id'],
            'name' => $m['name'],
            'desc' => $m['description'],
            'burger' => $bid,
            'price' => (int)$m['price'],
            'image' => image_url($m['image']),
            'available' => (bool)$m['available'] && !empty($burgers[$bid]['available']),
        ];
    }
    $addons = [];
    foreach (all('SELECT * FROM addons ORDER BY sort, name') as $a) {
        $addons[(int)$a['id']] = [
            'id' => (int)$a['id'],
            'name' => $a['name'],
            'kind' => $a['kind'],
            'desc' => $a['description'],
            'price' => (int)$a['price'],
            'upcharge' => (int)$a['meal_upcharge'],
            'allergens' => csv_list($a['allergens']),
            'diet' => csv_list($a['diet']),
            'kcal' => $a['kcal'] !== null ? (int)$a['kcal'] : null,
            'co2e' => $a['co2e'] !== null ? (int)$a['co2e'] : null,
            'image' => image_url($a['image']),
            'alone' => (bool)$a['sold_alone'],
            'available' => (bool)$a['available'],
        ];
    }
    return ['burgers' => $burgers, 'meals' => $meals, 'addons' => $addons];
}

/** The menu as sent to the browser (only what customers may see). */
function client_menu(array $menu): array
{
    $status = ordering_status();
    return [
        'currency' => setting('currency'),
        'ordering' => $status['open'],
        'service' => [
            'eat_in' => setting('eat_in_enabled') === '1',
            'take_away' => setting('take_away_enabled') === '1',
        ],
        'allergens' => allergen_names(),
        'burgers' => array_values($menu['burgers']),
        'meals' => array_values($menu['meals']),
        'addons' => array_values($menu['addons']),
    ];
}

function addon_ok(array $menu, $id, array $kinds): ?array
{
    $id = clean_int($id, 1, PHP_INT_MAX);
    $a = $id ? ($menu['addons'][$id] ?? null) : null;
    return ($a && $a['available'] && in_array($a['kind'], $kinds, true)) ? $a : null;
}

/**
 * Validate and price the cart lines sent by the browser.
 * Returns ['lines' => [...], 'total' => int, 'errors' => string[]]
 */
function price_cart($rawLines, array $menu): array
{
    $errors = [];
    $priced = [];
    $total = 0;
    if (!is_array($rawLines) || count($rawLines) === 0) {
        return ['lines' => [], 'total' => 0, 'errors' => ['Your order is empty. Add something from the menu first.']];
    }
    if (count($rawLines) > MAX_LINES) {
        return ['lines' => [], 'total' => 0, 'errors' => ['That order has too many lines. Please split it into two orders.']];
    }
    foreach (array_values($rawLines) as $raw) {
        if (!is_array($raw)) {
            $errors[] = 'One of the items could not be read. Remove it and add it again.';
            continue;
        }
        $kind = $raw['kind'] ?? '';
        $qty = clean_int($raw['qty'] ?? null, 1, MAX_QTY);
        if ($qty === null) {
            $errors[] = 'Choose between 1 and ' . MAX_QTY . ' of each item.';
            continue;
        }
        $id = clean_int($raw['id'] ?? null, 1, PHP_INT_MAX);
        $details = ['kind' => $kind, 'id' => $id];
        $notes = [];

        if ($kind === 'addon') {
            $a = $id ? ($menu['addons'][$id] ?? null) : null;
            if (!$a || !$a['available'] || !$a['alone']) {
                $errors[] = $a ? $a['name'] . ' is not available right now. Remove it from your order.' : 'An item in your order is no longer on the menu. Remove it and try again.';
                continue;
            }
            $unit = $a['price'];
            $name = $a['name'];
        } elseif ($kind === 'burger' || $kind === 'meal') {
            $meal = null;
            if ($kind === 'meal') {
                $meal = $id ? ($menu['meals'][$id] ?? null) : null;
                if (!$meal || !$meal['available']) {
                    $errors[] = $meal ? $meal['name'] . ' is not available right now. Remove it from your order.' : 'An item in your order is no longer on the menu. Remove it and try again.';
                    continue;
                }
                $burger = $menu['burgers'][$meal['burger']] ?? null;
            } else {
                $burger = $id ? ($menu['burgers'][$id] ?? null) : null;
            }
            if (!$burger || !$burger['available']) {
                $errors[] = $burger ? $burger['name'] . ' is sold out right now. Remove it from your order.' : 'An item in your order is no longer on the menu. Remove it and try again.';
                continue;
            }
            $unit = $meal ? $meal['price'] : $burger['price'];
            $name = $meal ? $meal['name'] : $burger['name'];

            if ($meal) {
                $side = addon_ok($menu, $raw['side'] ?? null, ['side']);
                $drink = addon_ok($menu, $raw['drink'] ?? null, ['drink']);
                if (!$side || !$drink) {
                    $errors[] = 'Choose a side and a drink for ' . $meal['name'] . '.';
                    continue;
                }
                $unit += $side['upcharge'] + $drink['upcharge'];
                $details['side'] = $side['id'];
                $details['drink'] = $drink['id'];
                $notes[] = $side['name'] . ', ' . $drink['name'];
            }

            // Removed ingredients must be real ingredients of this burger.
            $remove = [];
            foreach ((array)($raw['remove'] ?? []) as $ing) {
                if (is_string($ing) && in_array($ing, $burger['ingredients'], true) && !in_array($ing, $remove, true)) {
                    $remove[] = $ing;
                }
            }
            $details['remove'] = $remove;
            if ($remove) {
                $notes[] = 'No ' . implode(', no ', array_map('mb_strtolower', $remove));
            }

            $extras = [];
            foreach (array_slice((array)($raw['extras'] ?? []), 0, MAX_EXTRAS) as $eid) {
                $x = addon_ok($menu, $eid, ['topping', 'sauce']);
                if ($x && !isset($extras[$x['id']])) {
                    $extras[$x['id']] = $x;
                }
            }
            foreach ($extras as $x) {
                $unit += $x['price'];
            }
            $details['extras'] = array_keys($extras);
            if ($extras) {
                $notes[] = '+ ' . implode(', + ', array_map(fn($x) => $x['name'], $extras));
            }
        } else {
            $errors[] = 'One of the items could not be read. Remove it and add it again.';
            continue;
        }

        $lineTotal = $unit * $qty;
        $total += $lineTotal;
        $priced[] = [
            'kind' => $kind,
            'ref_id' => (int)$id,
            'name' => $name,
            'qty' => $qty,
            'unit_price' => $unit,
            'line_total' => $lineTotal,
            'notes' => implode('; ', $notes),
            'details' => $details,
        ];
    }
    if ($total > 5_000_000) {
        $errors[] = 'For orders this large, please call us.';
    }
    return ['lines' => $priced, 'total' => $total, 'errors' => array_values(array_unique($errors))];
}

/** Create the order in one transaction, with a daily ticket number (1, 2, 3 …). */
function create_order(array $priced, array $customer): array
{
    $now = time();
    $day = day_key($now);
    $rate = vat_rate_for($customer['service']);
    $token = random_token(24);
    $pdo = db();
    for ($attempt = 0; $attempt < 5; $attempt++) {
        try {
            $pdo->beginTransaction();
            $row = one('SELECT MAX(number) AS n FROM orders WHERE day = ?', [$day]);
            $number = (int)($row['n'] ?? 0) + 1;
            $orderId = insert_row('orders', [
                'day' => $day,
                'number' => $number,
                'token' => $token,
                'service' => $customer['service'],
                'table_no' => $customer['table_no'],
                'pickup_at' => $customer['pickup_at'],
                'customer_name' => $customer['name'],
                'phone' => $customer['phone'],
                'notes' => $customer['notes'],
                'total' => $priced['total'],
                'vat_rate' => $rate,
                'vat_amount' => vat_included($priced['total'], $rate),
                'status' => 'new',
                'ip_hash' => ip_hash(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            foreach ($priced['lines'] as $line) {
                insert_row('order_items', [
                    'order_id' => $orderId,
                    'kind' => $line['kind'],
                    'ref_id' => $line['ref_id'],
                    'name' => $line['name'],
                    'qty' => $line['qty'],
                    'unit_price' => $line['unit_price'],
                    'line_total' => $line['line_total'],
                    'details' => json_encode(['notes' => $line['notes']] + $line['details']),
                ]);
            }
            $pdo->commit();
            return ['id' => $orderId, 'number' => $number, 'token' => $token];
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            // Two orders took the same number at the same moment: try the next number.
            if ($attempt === 4 || !preg_match('/unique|duplicate/i', $e->getMessage())) {
                throw $e;
            }
            usleep(random_int(20000, 120000));
        }
    }
    throw new RuntimeException('Could not create order');
}

function order_items(int $orderId): array
{
    $items = all('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$orderId]);
    foreach ($items as &$it) {
        $it['details'] = json_decode((string)$it['details'], true) ?: [];
    }
    return $items;
}

function service_label(array $order): string
{
    if ($order['service'] === 'eat_in') {
        return $order['table_no'] ? 'Eat here, table ' . $order['table_no'] : 'Eat here, collect at counter';
    }
    return 'Take away, ' . ($order['pickup_at'] ? 'pickup ' . date('H:i', (int)$order['pickup_at']) : 'as soon as possible');
}
