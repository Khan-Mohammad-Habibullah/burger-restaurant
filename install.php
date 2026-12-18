<?php
/**
 * One-time setup. Creates the database, the first admin account and the config file.
 * Once the site is installed this page no longer exists (it answers "not found").
 */
declare(strict_types=1);
define('INSTALLER', true);
require __DIR__ . '/app/bootstrap.php';

if ($CONFIG !== null) {
    not_found();
}
require __DIR__ . '/app/seed.php';
require __DIR__ . '/app/uploads.php';
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

$checks = [
    ['PHP 8.0 or newer (you have ' . PHP_VERSION . ')', PHP_VERSION_ID >= 80000, true],
    ['Database support (PDO SQLite or PDO MySQL)', extension_loaded('pdo_sqlite') || extension_loaded('pdo_mysql'), true],
    ['The "data" folder can be written to', is_writable(APP_ROOT . '/data'), true],
    ['The "uploads" folder can be written to (for menu photos)', is_writable(APP_ROOT . '/uploads'), false],
    ['GD image extension (for menu photos)', uploads_supported(), false],
    ['The site is opened over HTTPS', is_https(), false],
];
$blocking = array_filter($checks, fn($c) => $c[2] && !$c[1]);

$errors = [];
$v = [
    'name' => 'Gnista Burgers', 'username' => '', 'driver' => extension_loaded('pdo_sqlite') ? 'sqlite' : 'mysql',
    'host' => 'localhost', 'port' => '3306', 'dbname' => '', 'dbuser' => '', 'sample' => '1',
];

if (is_post() && !$blocking) {
    verify_csrf();
    $v['name'] = clean_text($_POST['name'] ?? '', 60);
    $v['username'] = strtolower(clean_text($_POST['username'] ?? '', 30));
    $v['driver'] = ($_POST['driver'] ?? '') === 'mysql' ? 'mysql' : 'sqlite';
    $v['host'] = clean_text($_POST['host'] ?? '', 120);
    $v['port'] = clean_text($_POST['port'] ?? '3306', 5);
    $v['dbname'] = clean_text($_POST['dbname'] ?? '', 64);
    $v['dbuser'] = clean_text($_POST['dbuser'] ?? '', 64);
    $v['sample'] = !empty($_POST['sample']) ? '1' : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $password2 = is_string($_POST['password2'] ?? null) ? $_POST['password2'] : '';
    $dbpass = is_string($_POST['dbpass'] ?? null) ? $_POST['dbpass'] : '';

    if ($v['name'] === '') {
        $errors[] = 'Enter the restaurant name.';
    }
    if (!preg_match('/^[a-z0-9._-]{3,30}$/', $v['username'])) {
        $errors[] = 'Use 3–30 letters, numbers, dots, dashes or underscores for the username.';
    }
    if ($p = password_problem($password, $v['username'])) {
        $errors[] = $p;
    } elseif (!hash_equals($password, $password2)) {
        $errors[] = 'The two passwords are different. Type the same password twice.';
    }
    if ($v['driver'] === 'mysql' && ($v['host'] === '' || $v['dbname'] === '' || $v['dbuser'] === '')) {
        $errors[] = 'For MySQL, enter the server, database name and database user from your hosting control panel.';
    }
    if ($v['driver'] === 'sqlite' && !extension_loaded('pdo_sqlite')) {
        $errors[] = 'This server has no SQLite support. Choose MySQL instead.';
    }

    if (!$errors) {
        $db = $v['driver'] === 'mysql'
            ? ['driver' => 'mysql', 'host' => $v['host'], 'port' => (int)$v['port'] ?: 3306, 'name' => $v['dbname'], 'user' => $v['dbuser'], 'pass' => $dbpass]
            : ['driver' => 'sqlite', 'path' => 'data/db-' . random_token(8) . '.sqlite'];
        try {
            $pdo = connect_db($db);
            create_schema($pdo, $db['driver']);
            $existing = (int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
            if ($existing > 0) {
                $errors[] = 'This database already has a website in it. Use a new, empty database.';
            }
        } catch (Throwable $e) {
            error_log('[burger-site] install: ' . $e->getMessage());
            $errors[] = $db['driver'] === 'mysql'
                ? 'Could not connect to MySQL. Check the server, database name, user and password in your hosting control panel.'
                : 'Could not create the database file. Check that the "data" folder can be written to.';
        }
    }

    if (!$errors) {
        $CONFIG = [
            'installed' => true,
            'secret' => random_token(32),
            'db' => $db,
            'trusted_proxy_header' => '',
        ];
        $now = time();
        insert_row('admins', ['username' => $v['username'], 'password_hash' => hash_password($password), 'created_at' => $now, 'last_login_at' => null]);
        set_setting('name', $v['name']);
        if ($v['sample']) {
            seed_menu();
        }
        $php = "<?php\n// Created by install.php on " . date('Y-m-d H:i') . ". Keep this file private: it holds the database login and the site secret.\n"
            . "// To run install.php again, delete this file (and the database).\nreturn " . var_export($CONFIG, true) . ";\n";
        $path = config_path();
        $tmp = $path . '.' . random_token(4) . '.tmp';
        if (file_put_contents($tmp, $php, LOCK_EX) === false || !rename($tmp, $path)) {
            @unlink($tmp);
            $errors[] = 'Could not write data/config.php. Check that the "data" folder can be written to.';
        } else {
            @chmod($path, 0640);
            if ($db['driver'] === 'sqlite') {
                @chmod(sqlite_path($db), 0640);
            }
            $admin = one('SELECT * FROM admins WHERE username = ?', [$v['username']]);
            login_admin($admin);
            flash('success', 'Your site is live. Next: check the opening hours and VAT in Settings, then edit the menu.');
            redirect('admin/');
        }
    }
}
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Set up your burger website</title>
<meta name="robots" content="noindex">
<link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
</head>
<body class="admin install">
<main class="install-wrap">
  <h1>Set up your burger website</h1>
  <p>This takes a minute. You create the admin login now and change everything else later in the admin panel.</p>

  <ul class="checks">
    <?php foreach ($checks as [$label, $ok, $required]): ?>
    <li class="<?= $ok ? 'ok' : ($required ? 'bad' : 'warn') ?>"><?= $ok ? 'OK' : ($required ? 'Needed' : 'Recommended') ?>: <?= e($label) ?></li>
    <?php endforeach; ?>
  </ul>
  <?php if (!is_https()): ?>
  <p class="callout">Turn on HTTPS (a free SSL certificate in your hosting control panel) before you take real orders, so passwords and customer details are encrypted.</p>
  <?php endif; ?>

  <?php if ($blocking): ?>
    <p class="callout callout-bad">Fix the items marked "Needed" in your hosting control panel, then reload this page.</p>
  <?php else: ?>
  <?php if ($errors): ?>
    <div class="form-errors" role="alert"><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>
  <form method="post" class="form" autocomplete="off">
    <?= csrf_field() ?>
    <fieldset>
      <legend>Your restaurant</legend>
      <label for="name">Restaurant name</label>
      <input id="name" name="name" required maxlength="60" value="<?= e($v['name']) ?>">
      <label class="check"><input type="checkbox" name="sample" value="1" <?= $v['sample'] ? 'checked' : '' ?>> Add a sample menu to start from (you can edit or delete every item)</label>
    </fieldset>
    <fieldset>
      <legend>Admin login</legend>
      <label for="username">Username</label>
      <input id="username" name="username" required maxlength="30" autocomplete="username" value="<?= e($v['username']) ?>">
      <label for="password">Password</label>
      <input id="password" name="password" type="password" required minlength="10" maxlength="72" autocomplete="new-password" aria-describedby="pw-help">
      <p class="help" id="pw-help">At least 10 characters. A short sentence is easy to remember and hard to guess.</p>
      <label for="password2">Password again</label>
      <input id="password2" name="password2" type="password" required minlength="10" maxlength="72" autocomplete="new-password">
    </fieldset>
    <fieldset>
      <legend>Database</legend>
      <?php if (extension_loaded('pdo_sqlite')): ?>
      <label class="check"><input type="radio" name="driver" value="sqlite" <?= $v['driver'] === 'sqlite' ? 'checked' : '' ?>> Built-in database file (SQLite). Nothing to set up. Best for one restaurant.</label>
      <?php endif; ?>
      <?php if (extension_loaded('pdo_mysql')): ?>
      <label class="check"><input type="radio" name="driver" value="mysql" <?= $v['driver'] === 'mysql' ? 'checked' : '' ?>> MySQL or MariaDB from my hosting account</label>
      <div class="mysql-fields">
        <label for="host">Server</label><input id="host" name="host" value="<?= e($v['host']) ?>">
        <label for="port">Port</label><input id="port" name="port" inputmode="numeric" value="<?= e($v['port']) ?>">
        <label for="dbname">Database name</label><input id="dbname" name="dbname" value="<?= e($v['dbname']) ?>">
        <label for="dbuser">Database user</label><input id="dbuser" name="dbuser" value="<?= e($v['dbuser']) ?>">
        <label for="dbpass">Database password</label><input id="dbpass" name="dbpass" type="password" autocomplete="off">
      </div>
      <?php endif; ?>
    </fieldset>
    <button type="submit" class="btn btn-primary">Create my website</button>
  </form>
  <?php endif; ?>
</main>
</body>
</html>
