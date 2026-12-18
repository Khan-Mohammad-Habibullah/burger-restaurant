<?php
/**
 * General helpers: escaping, URLs, money, input cleaning, flash messages.
 */
declare(strict_types=1);
defined('APP') || exit;

/** Escape text for HTML output. Use for every value printed into a page. */
function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

/** Web path of the site root, so the site works in a sub-folder too (e.g. /burger/). */
function base_path(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    $base = '/';
    $script = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '';
    $root = realpath(APP_ROOT) ?: '';
    $name = (string)($_SERVER['SCRIPT_NAME'] ?? '');
    if ($script !== '' && $root !== '' && str_starts_with(str_replace('\\', '/', $script), str_replace('\\', '/', $root))) {
        $rel = ltrim(substr(str_replace('\\', '/', $script), strlen(str_replace('\\', '/', $root))), '/');
        if ($rel !== '' && str_ends_with($name, $rel)) {
            $base = rtrim(substr($name, 0, strlen($name) - strlen($rel)), '/') . '/';
        }
    }
    return $base;
}

function url(string $path = ''): string
{
    return base_path() . ltrim($path, '/');
}

/** Cache-busting URL for files in /assets. */
function asset(string $path): string
{
    $file = APP_ROOT . '/assets/' . ltrim($path, '/');
    $v = is_file($file) ? (string)filemtime($file) : APP_VERSION;
    return url('assets/' . ltrim($path, '/')) . '?v=' . $v;
}

function redirect(string $path): void
{
    header('Location: ' . (preg_match('~^https?://~', $path) ? $path : url($path)), true, 303);
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Format an amount stored in öre/cents as "129 kr" or "129,50 kr". */
function money(int $minor): string
{
    $neg = $minor < 0;
    $minor = abs($minor);
    $whole = intdiv($minor, 100);
    $frac = $minor % 100;
    $text = number_format($whole, 0, ',', ' ');
    if ($frac !== 0) {
        $text .= ',' . str_pad((string)$frac, 2, '0', STR_PAD_LEFT);
    }
    $cur = function_exists('setting') ? (string)setting('currency') : 'kr';
    return ($neg ? '−' : '') . $text . "\u{00A0}" . $cur;
}

/** Parse "129", "129.50" or "129,50" into minor units. Returns null when invalid. */
function parse_money(string $text): ?int
{
    $text = str_replace([' ', "\u{00A0}"], '', trim($text));
    $text = str_replace(',', '.', $text);
    if ($text === '' || !preg_match('/^\d{1,6}(\.\d{1,2})?$/', $text)) {
        return null;
    }
    [$w, $f] = array_pad(explode('.', $text, 2), 2, '0');
    return (int)$w * 100 + (int)str_pad(substr($f, 0, 2), 2, '0');
}

/** Money value for a form input (e.g. 129 or 129.50). */
function money_input(?int $minor): string
{
    if ($minor === null) {
        return '';
    }
    return $minor % 100 === 0 ? (string)intdiv($minor, 100) : number_format($minor / 100, 2, '.', '');
}

/** Trim, strip control characters and cap the length of user text. */
function clean_text($value, int $max = 200, bool $multiline = false): string
{
    $value = is_string($value) ? $value : '';
    if (!mb_check_encoding($value, 'UTF-8')) {
        return '';
    }
    $value = $multiline
        ? preg_replace('/[^\P{C}\n]+/u', '', str_replace("\r\n", "\n", $value))
        : preg_replace('/\p{C}+/u', '', $value);
    $value = trim((string)$value);
    return mb_substr($value, 0, $max);
}

function clean_int($value, int $min, int $max, ?int $default = null): ?int
{
    if (is_int($value)) {
        $n = $value;
    } elseif (is_string($value) && preg_match('/^-?\d{1,9}$/', trim($value))) {
        $n = (int)trim($value);
    } else {
        return $default;
    }
    return ($n < $min || $n > $max) ? $default : $n;
}

/** Split a comma list stored in the database. */
function csv_list(?string $value): array
{
    if ($value === null || trim($value) === '') {
        return [];
    }
    return array_values(array_filter(array_map('trim', explode(',', $value)), fn($v) => $v !== ''));
}

function json_out($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** JSON that is safe to place inside a <script type="application/json"> tag. */
function json_for_html($data): string
{
    return json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
}

function flash(string $type, string $message): void
{
    ensure_session();
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return [];
    }
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function render_flashes(): void
{
    foreach (take_flashes() as $f) {
        $role = $f['type'] === 'error' ? 'alert' : 'status';
        echo '<div class="flash flash-' . e($f['type']) . '" role="' . $role . '">' . e($f['message']) . '</div>';
    }
}

/** The visitor's IP. Only trusts a proxy header if config says the site is behind one. */
function client_ip(): string
{
    global $CONFIG;
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    $header = $CONFIG['trusted_proxy_header'] ?? '';
    if ($header !== '' && !empty($_SERVER[$header])) {
        $first = trim(explode(',', (string)$_SERVER[$header])[0]);
        if (filter_var($first, FILTER_VALIDATE_IP)) {
            $ip = $first;
        }
    }
    return $ip;
}

/** Keyed hash of the IP: lets us rate-limit without storing the address itself. */
function ip_hash(): string
{
    global $CONFIG;
    return substr(hash_hmac('sha256', client_ip(), (string)($CONFIG['secret'] ?? 'x')), 0, 32);
}

function day_key(int $ts): int
{
    return (int)date('Ymd', $ts);
}

/** EU's 14 allergens (Regulation 1169/2011, Annex II). */
function allergen_names(): array
{
    return [
        'gluten' => 'Gluten', 'crustaceans' => 'Crustaceans', 'egg' => 'Egg', 'fish' => 'Fish',
        'peanuts' => 'Peanuts', 'soy' => 'Soy', 'milk' => 'Milk', 'nuts' => 'Tree nuts',
        'celery' => 'Celery', 'mustard' => 'Mustard', 'sesame' => 'Sesame', 'sulphites' => 'Sulphites',
        'lupin' => 'Lupin', 'molluscs' => 'Molluscs',
    ];
}

function diet_names(): array
{
    return ['vegetarian' => 'Vegetarian', 'vegan' => 'Vegan', 'halal' => 'Halal'];
}

function addon_kinds(): array
{
    return [
        'topping' => 'Topping (extra on a burger)',
        'sauce' => 'Sauce or dip',
        'side' => 'Side (can be the side in a meal)',
        'drink' => 'Drink (can be the drink in a meal)',
        'dessert' => 'Dessert',
    ];
}

function status_names(): array
{
    return [
        'new' => 'Received', 'preparing' => 'Being made', 'ready' => 'Ready',
        'completed' => 'Collected', 'cancelled' => 'Cancelled',
    ];
}

function not_found(): void
{
    http_response_code(404);
    $title = 'Page not found';
    if (is_file(APP_ROOT . '/404.php')) {
        require APP_ROOT . '/404.php';
    } else {
        echo 'Not found';
    }
    exit;
}
