<?php
/**
 * Restaurant settings (stored in the database) and opening-hours logic.
 */
declare(strict_types=1);
defined('APP') || exit;

function default_settings(): array
{
    $week = [];
    foreach (range(1, 7) as $d) {
        $week[(string)$d] = ['open' => '11:00', 'close' => $d >= 5 ? '23:00' : '22:00', 'closed' => false];
    }
    return [
        'name' => 'Gnista Burgers',
        'tagline' => 'Smash burgers, made when you order.',
        'intro' => 'Order from your table or for pickup. No app, no account.',
        'address' => 'Example Street 1, 411 00 Gothenburg',
        'phone' => '',
        'email' => '',
        'org_number' => '',
        'currency' => 'kr',
        'timezone' => 'Europe/Stockholm',
        // Sweden from 1 April 2026 to 31 December 2027: 12% eating in, 6% take-away. Check with Skatteverket.
        'vat_eat_in' => '1200',
        'vat_take_away' => '600',
        'accepting_orders' => '1',
        'eat_in_enabled' => '1',
        'take_away_enabled' => '1',
        'prep_minutes' => '15',
        'last_order_minutes' => '15',
        'require_phone' => '0',
        'payment_note' => 'Pay at the counter with card or Swish.',
        'notice' => '',
        'retention_days' => '30',
        'hours' => json_encode($week),
        'last_housekeeping' => '0',
    ];
}

function all_settings(bool $refresh = false): array
{
    static $cache = null;
    if ($cache === null || $refresh) {
        $cache = default_settings();
        try {
            foreach (all('SELECT skey, svalue FROM settings') as $row) {
                $cache[$row['skey']] = $row['svalue'];
            }
        } catch (Throwable $e) {
            // Not installed yet: defaults are fine.
        }
    }
    return $cache;
}

function setting(string $key): string
{
    return (string)(all_settings()[$key] ?? '');
}

function set_setting(string $key, string $value): void
{
    if (one('SELECT skey FROM settings WHERE skey = ?', [$key])) {
        q('UPDATE settings SET svalue = ? WHERE skey = ?', [$value, $key]);
    } else {
        q('INSERT INTO settings (skey, svalue) VALUES (?, ?)', [$key, $value]);
    }
    all_settings(true);
}

function opening_hours(): array
{
    $hours = json_decode(setting('hours'), true);
    $defaults = json_decode(default_settings()['hours'], true);
    if (!is_array($hours)) {
        return $defaults;
    }
    foreach ($defaults as $d => $def) {
        $h = $hours[$d] ?? $def;
        $valid = fn($t) => is_string($t) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t);
        $hours[$d] = [
            'open' => $valid($h['open'] ?? null) ? $h['open'] : $def['open'],
            'close' => $valid($h['close'] ?? null) ? $h['close'] : $def['close'],
            'closed' => !empty($h['closed']),
        ];
    }
    return $hours;
}

/** Opening and closing timestamps for the business day that starts on the given date. */
function day_window(int $dayStart): ?array
{
    $hours = opening_hours()[(string)date('N', $dayStart)];
    if ($hours['closed']) {
        return null;
    }
    $date = date('Y-m-d', $dayStart);
    $open = strtotime($date . ' ' . $hours['open']);
    $close = strtotime($date . ' ' . $hours['close']);
    if ($close <= $open) {
        $close = strtotime('+1 day', $close); // closes after midnight
    }
    return [$open, $close];
}

/** The opening window we are inside right now, or null when closed. */
function current_window(?int $now = null): ?array
{
    $now = $now ?? time();
    $today = strtotime('today', $now);
    foreach ([strtotime('-1 day', $today), $today] as $start) {
        $w = day_window($start);
        if ($w && $now >= $w[0] && $now < $w[1]) {
            return $w;
        }
    }
    return null;
}

function next_opening(?int $now = null): ?int
{
    $now = $now ?? time();
    $today = strtotime('today', $now);
    for ($i = 0; $i < 8; $i++) {
        $w = day_window(strtotime("+$i day", $today));
        if ($w && $w[0] > $now) {
            return $w[0];
        }
    }
    return null;
}

/**
 * Whether customers can place an order now, with a message when they can't.
 * Returns ['open' => bool, 'message' => string, 'closes' => ?int]
 */
function ordering_status(?int $now = null): array
{
    $now = $now ?? time();
    $window = current_window($now);
    $lastCall = $window ? $window[1] - (int)setting('last_order_minutes') * 60 : null;
    if (setting('accepting_orders') !== '1') {
        return ['open' => false, 'message' => 'Online ordering is paused right now. You can still order at the counter.', 'closes' => null];
    }
    if ($window && $now < $lastCall) {
        return ['open' => true, 'message' => 'Open until ' . date('H:i', $window[1]), 'closes' => $window[1], 'last_call' => $lastCall];
    }
    $next = next_opening($now);
    if ($next === null) {
        return ['open' => false, 'message' => 'Closed', 'closes' => null];
    }
    $when = date('Ymd', $next) === date('Ymd', $now) ? 'at ' . date('H:i', $next)
        : (date('Ymd', $next) === date('Ymd', strtotime('+1 day', $now)) ? 'tomorrow at ' . date('H:i', $next)
        : 'on ' . date('l', $next) . ' at ' . date('H:i', $next));
    $prefix = $window ? 'The kitchen has stopped taking online orders for today. ' : 'Closed now. ';
    return ['open' => false, 'message' => $prefix . 'We open ' . $when . '.', 'closes' => null];
}

/** Pickup times (every 15 minutes) customers can choose for take-away today. */
function pickup_slots(?int $now = null): array
{
    $now = $now ?? time();
    $status = ordering_status($now);
    if (!$status['open']) {
        return [];
    }
    $earliest = $now + (int)setting('prep_minutes') * 60 + 5 * 60;
    $slot = (int)(ceil($earliest / 900) * 900);
    $slots = [];
    while ($slot <= $status['closes'] - 5 * 60 && count($slots) < 48) {
        $slots[] = $slot;
        $slot += 900;
    }
    return $slots;
}

function vat_rate_for(string $service): int
{
    return (int)setting($service === 'eat_in' ? 'vat_eat_in' : 'vat_take_away');
}

/** VAT contained in a VAT-inclusive amount. Rate in basis points (1200 = 12%). */
function vat_included(int $total, int $rateBp): int
{
    if ($rateBp <= 0) {
        return 0;
    }
    return (int)round($total - $total * 10000 / (10000 + $rateBp));
}

function percent(int $bp): string
{
    return rtrim(rtrim(number_format($bp / 100, 2, ',', ''), '0'), ',') . '%';
}

/** Periodic clean-up: old rate-limit rows, and personal data after the retention period (GDPR). */
function housekeeping(bool $force = false): void
{
    $now = time();
    if (!$force && $now - (int)setting('last_housekeeping') < 3600) {
        return;
    }
    set_setting('last_housekeeping', (string)$now);
    q('DELETE FROM attempts WHERE created_at < ?', [$now - 2 * 86400]);
    q('UPDATE orders SET ip_hash = NULL WHERE ip_hash IS NOT NULL AND created_at < ?', [$now - 2 * 86400]);
    $days = max(1, (int)setting('retention_days'));
    q("UPDATE orders SET customer_name = 'Guest', phone = NULL, notes = NULL, feedback = NULL
       WHERE created_at < ? AND (customer_name <> 'Guest' OR phone IS NOT NULL OR notes IS NOT NULL OR feedback IS NOT NULL)",
        [$now - $days * 86400]);
    // Orders nobody collected are closed after a day so they leave the kitchen board.
    q("UPDATE orders SET status = 'completed', updated_at = ? WHERE status IN ('new','preparing','ready') AND created_at < ?",
        [$now, $now - 86400]);
}
