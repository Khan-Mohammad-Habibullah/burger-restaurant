<?php
/**
 * Loaded at the top of every page.
 */
declare(strict_types=1);

define('APP', true);
define('APP_ROOT', dirname(__DIR__));
define('APP_VERSION', '1.0.0');

// Never show PHP errors to visitors; they go to the server's error log instead.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');
date_default_timezone_set('Europe/Stockholm');

if (PHP_VERSION_ID < 80000) {
    http_response_code(500);
    exit('This website needs PHP 8.0 or newer. You can change the PHP version in your hosting control panel.');
}

require __DIR__ . '/helpers.php';
require __DIR__ . '/security.php';
require __DIR__ . '/db.php';
require __DIR__ . '/settings.php';
require __DIR__ . '/menu.php';

$CONFIG = load_config();

send_security_headers();

if ($CONFIG === null) {
    if (!defined('INSTALLER')) {
        header('Location: ' . url('install.php'), true, 302);
        exit;
    }
} else {
    date_default_timezone_set(setting('timezone') ?: 'Europe/Stockholm');
}

set_exception_handler(function (Throwable $e) {
    error_log('[burger-site] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    echo 'Something went wrong on our side. Please try again in a minute.';
});
