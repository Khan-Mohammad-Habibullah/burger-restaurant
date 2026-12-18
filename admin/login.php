<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
require APP_ROOT . '/app/admin.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
if (current_admin()) {
    redirect('admin/orders.php');
}

$error = null;
$username = '';
if (is_post()) {
    verify_csrf();
    $username = strtolower(clean_text($_POST['username'] ?? '', 30));
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $ipKey = 'login:ip:' . ip_hash();
    $userKey = 'login:user:' . substr(hash('sha256', $username), 0, 32);

    if (too_many_attempts($ipKey, 5, 900) || too_many_attempts($userKey, 10, 900)) {
        $error = 'Too many failed sign-ins. Wait 15 minutes, then try again.';
    } else {
        $admin = $username !== '' ? one('SELECT * FROM admins WHERE username = ?', [$username]) : null;
        $ok = password_verify($password, $admin['password_hash'] ?? DUMMY_HASH) && $admin !== null;
        if ($ok) {
            if (password_needs_rehash($admin['password_hash'], PASSWORD_BCRYPT, ['cost' => 12])) {
                $admin['password_hash'] = hash_password($password);
                q('UPDATE admins SET password_hash = ? WHERE id = ?', [$admin['password_hash'], (int)$admin['id']]);
            }
            clear_attempts($ipKey);
            clear_attempts($userKey);
            login_admin($admin);
            housekeeping();
            redirect('admin/orders.php');
        }
        record_attempt($ipKey);
        record_attempt($userKey);
        $error = 'That username and password don’t match. Check them and try again.';
    }
}
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Sign in – <?= e(setting('name')) ?></title>
<link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
</head>
<body class="admin login">
<main class="login-wrap" id="main">
  <h1><?= e(setting('name')) ?></h1>
  <p>Sign in to manage orders and the menu.</p>
  <?php render_flashes(); ?>
  <?php if ($error): ?><p class="form-errors" role="alert"><?= e($error) ?></p><?php endif; ?>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <label for="username">Username</label>
    <input id="username" name="username" required autocomplete="username" autocapitalize="none" value="<?= e($username) ?>" autofocus>
    <label for="password">Password</label>
    <input id="password" name="password" type="password" required autocomplete="current-password">
    <button type="submit" class="btn btn-primary btn-wide">Sign in</button>
  </form>
  <p class="login-foot"><a href="<?= e(url()) ?>">Back to the website</a></p>
</main>
</body>
</html>
