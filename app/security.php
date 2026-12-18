<?php
/**
 * Security: HTTP headers, sessions, CSRF protection, rate limiting and admin login.
 */
declare(strict_types=1);
defined('APP') || exit;

const SESSION_NAME = 'bsid';
const ADMIN_IDLE_SECONDS = 4 * 3600;      // log out after 4 hours without activity
const ADMIN_MAX_SECONDS = 14 * 3600;      // and always after 14 hours (one long shift)

function is_https(): bool
{
    global $CONFIG;
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443) {
        return true;
    }
    // Behind a load balancer that terminates TLS (only if configured to trust it)
    if (!empty($CONFIG['trusted_proxy_header']) && strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
        return true;
    }
    return false;
}

function send_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    // Strict Content Security Policy: no inline scripts or styles, no third-party code.
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data: blob:; font-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'; object-src 'none'");
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Resource-Policy: same-origin');
    if (is_https()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
    header_remove('X-Powered-By');
}

/** Start the session only when needed (checkout, ratings, admin), so menu visitors get no cookie. */
function ensure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.cookie_httponly', '1');
    if (PHP_VERSION_ID < 80400) { // these settings are fixed defaults from PHP 8.4
        ini_set('session.sid_length', '48');
        ini_set('session.sid_bits_per_character', '6');
    }
    ini_set('session.gc_maxlifetime', (string)ADMIN_MAX_SECONDS);
    session_name(SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => base_path(),
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function has_session_cookie(): bool
{
    return isset($_COOKIE[SESSION_NAME]) && is_string($_COOKIE[SESSION_NAME]);
}

function random_token(int $bytes = 32): string
{
    return bin2hex(random_bytes($bytes));
}

function csrf_token(): string
{
    ensure_session();
    if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
        $_SESSION['csrf'] = random_token(32);
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

/** Reject any POST that does not carry the session's CSRF token (form field or X-CSRF-Token header). */
function verify_csrf(): void
{
    ensure_session();
    $sent = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $known = $_SESSION['csrf'] ?? '';
    if (!is_string($sent) || !is_string($known) || $known === '' || !hash_equals($known, $sent)) {
        http_response_code(400);
        if (str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') || isset($_SERVER['HTTP_X_CSRF_TOKEN'])) {
            json_out(['error' => 'Your session expired. Reload the page and try again.'], 400);
        }
        exit('Your session expired or the form was sent from another site. Go back, reload the page and try again.');
    }
}

/* ---------- Rate limiting (stored in the database, keyed by hashed IP or username) ---------- */

function too_many_attempts(string $key, int $max, int $windowSeconds): bool
{
    $row = one('SELECT COUNT(*) AS n FROM attempts WHERE akey = ? AND created_at > ?', [$key, time() - $windowSeconds]);
    return (int)($row['n'] ?? 0) >= $max;
}

function record_attempt(string $key): void
{
    q('INSERT INTO attempts (akey, created_at) VALUES (?, ?)', [$key, time()]);
}

function clear_attempts(string $key): void
{
    q('DELETE FROM attempts WHERE akey = ?', [$key]);
}

/* ---------- Admin authentication ---------- */

function ua_hash(): string
{
    return substr(hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 16);
}

/** A fingerprint of the password hash: changing a password logs out every other session. */
function password_key(string $hash): string
{
    global $CONFIG;
    return substr(hash_hmac('sha256', $hash, (string)($CONFIG['secret'] ?? '')), 0, 24);
}

function current_admin(): ?array
{
    static $cached = false;
    if ($cached !== false) {
        return $cached;
    }
    $cached = null;
    if (!has_session_cookie()) {
        return null;
    }
    ensure_session();
    $id = $_SESSION['admin_id'] ?? null;
    if (!is_int($id)) {
        return null;
    }
    $now = time();
    $expired = ($now - (int)($_SESSION['admin_seen'] ?? 0)) > ADMIN_IDLE_SECONDS
        || ($now - (int)($_SESSION['admin_since'] ?? 0)) > ADMIN_MAX_SECONDS
        || !hash_equals((string)($_SESSION['admin_ua'] ?? ''), ua_hash());
    $admin = $expired ? null : one('SELECT id, username, password_hash FROM admins WHERE id = ?', [$id]);
    if (!$admin || !hash_equals((string)($_SESSION['admin_pwk'] ?? ''), password_key($admin['password_hash']))) {
        logout_admin();
        return null;
    }
    $_SESSION['admin_seen'] = $now;
    unset($admin['password_hash']);
    $cached = $admin;
    return $admin;
}

function require_admin(): array
{
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow');
    $admin = current_admin();
    if (!$admin) {
        if (str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
            json_out(['error' => 'Signed out. Reload the page and sign in again.'], 401);
        }
        redirect('admin/login.php');
    }
    return $admin;
}

function login_admin(array $admin): void
{
    ensure_session();
    session_regenerate_id(true);
    $_SESSION = [];
    $_SESSION['admin_id'] = (int)$admin['id'];
    $_SESSION['admin_since'] = time();
    $_SESSION['admin_seen'] = time();
    $_SESSION['admin_ua'] = ua_hash();
    $_SESSION['admin_pwk'] = password_key($admin['password_hash']);
    q('UPDATE admins SET last_login_at = ? WHERE id = ?', [time(), (int)$admin['id']]);
}

function logout_admin(): void
{
    ensure_session();
    $_SESSION = [];
    session_regenerate_id(true);
}

/** Returns an error message, or null when the password is strong enough. */
function password_problem(string $password, string $username = ''): ?string
{
    if (mb_strlen($password) < 10) {
        return 'Use at least 10 characters for the password.';
    }
    if (strlen($password) > 72) {
        return 'Use at most 72 characters for the password.';
    }
    if ($username !== '' && stripos($password, $username) !== false) {
        return "The password can't contain the username.";
    }
    $common = ['password', '1234567890', 'qwertyuiop', 'burger', 'admin', 'letmein', 'welcome', 'restaurant'];
    foreach ($common as $c) {
        if (stripos($password, $c) !== false && mb_strlen($password) < 16) {
            return 'That password is too easy to guess. Try a short sentence instead.';
        }
    }
    return null;
}

function hash_password(string $password): string
{
    // bcrypt works on every PHP host, so the database can move between hosts safely.
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
}
