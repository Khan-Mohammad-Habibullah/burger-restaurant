<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
require APP_ROOT . '/app/admin.php';
$admin = require_admin();

$errors = [];
if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $str = fn($k) => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';

    if ($action === 'password') {
        $me = one('SELECT * FROM admins WHERE id = ?', [(int)$admin['id']]);
        if (!password_verify($str('current'), $me['password_hash'])) {
            $errors[] = 'Your current password is not right.';
        } elseif ($p = password_problem($str('new'), $me['username'])) {
            $errors[] = $p;
        } elseif (!hash_equals($str('new'), $str('new2'))) {
            $errors[] = 'The two new passwords are different.';
        } else {
            $hash = hash_password($str('new'));
            q('UPDATE admins SET password_hash = ? WHERE id = ?', [$hash, (int)$me['id']]);
            $me['password_hash'] = $hash;
            login_admin($me); // new session; every other device is signed out
            flash('success', 'Password changed. Other devices signed in with this account are now signed out.');
            redirect('admin/account.php');
        }
    }
    if ($action === 'add') {
        $u = strtolower(clean_text($_POST['username'] ?? '', 30));
        if (!preg_match('/^[a-z0-9._-]{3,30}$/', $u)) {
            $errors[] = 'Use 3–30 letters, numbers, dots, dashes or underscores for the username.';
        } elseif (one('SELECT id FROM admins WHERE username = ?', [$u])) {
            $errors[] = 'That username is taken. Choose another.';
        } elseif ($p = password_problem($str('password'), $u)) {
            $errors[] = $p;
        } else {
            insert_row('admins', ['username' => $u, 'password_hash' => hash_password($str('password')), 'created_at' => time(), 'last_login_at' => null]);
            flash('success', $u . ' can now sign in. Give them the password in person, not by email.');
            redirect('admin/account.php');
        }
    }
    if ($action === 'remove') {
        $id = clean_int($_POST['id'] ?? null, 1, PHP_INT_MAX);
        if ($id === (int)$admin['id']) {
            $errors[] = "You can't remove your own account while signed in with it.";
        } elseif ($id && ($row = one('SELECT username FROM admins WHERE id = ?', [$id]))) {
            q('DELETE FROM admins WHERE id = ?', [$id]);
            flash('success', $row['username'] . ' was removed and can no longer sign in.');
            redirect('admin/account.php');
        }
    }
}

$staff = all('SELECT id, username, created_at, last_login_at FROM admins ORDER BY username');
admin_header('Account', 'account', $admin);
?>
<h1>Account</h1>
<?php if ($errors): ?><div class="form-errors" role="alert"><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<div class="two-col">
  <section class="panel">
    <h2>Change your password</h2>
    <form method="post" class="form">
      <?= csrf_field() ?><input type="hidden" name="action" value="password">
      <input type="text" name="username" value="<?= e($admin['username']) ?>" autocomplete="username" hidden>
      <label for="current">Current password</label><input id="current" name="current" type="password" required autocomplete="current-password">
      <label for="new">New password</label><input id="new" name="new" type="password" required minlength="10" maxlength="72" autocomplete="new-password">
      <label for="new2">New password again</label><input id="new2" name="new2" type="password" required minlength="10" maxlength="72" autocomplete="new-password">
      <button type="submit" class="btn btn-primary">Change password</button>
    </form>
  </section>
  <section class="panel">
    <h2>Staff who can sign in</h2>
    <table class="table">
      <thead><tr><th scope="col">Username</th><th scope="col">Last signed in</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr></thead>
      <tbody>
      <?php foreach ($staff as $st): ?>
        <tr>
          <td><?= e($st['username']) ?><?= (int)$st['id'] === (int)$admin['id'] ? ' (you)' : '' ?></td>
          <td><?= $st['last_login_at'] ? e(date('j M Y H:i', (int)$st['last_login_at'])) : 'Never' ?></td>
          <td><?php if ((int)$st['id'] !== (int)$admin['id']): ?>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="id" value="<?= (int)$st['id'] ?>">
              <button type="submit" class="btn btn-small btn-danger-ghost" data-confirm="Remove <?= e($st['username']) ?>? They will no longer be able to sign in.">Remove</button></form>
          <?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <h3>Add a staff login</h3>
    <form method="post" class="form" autocomplete="off">
      <?= csrf_field() ?><input type="hidden" name="action" value="add">
      <label for="su">Username</label><input id="su" name="username" required maxlength="30">
      <label for="sp">Password</label><input id="sp" name="password" type="password" required minlength="10" maxlength="72" autocomplete="new-password">
      <p class="help">Every staff login can change the menu, settings and orders. Remove logins when people leave.</p>
      <button type="submit" class="btn btn-outline">Add staff login</button>
    </form>
  </section>
</div>
<?php admin_footer(['admin.js']);
