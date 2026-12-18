<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
require APP_ROOT . '/app/admin.php';
$admin = require_admin();

$days = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
$errors = [];

if (is_post()) {
    verify_csrf();
    $text = [
        'name' => 60, 'tagline' => 90, 'intro' => 160, 'address' => 120, 'phone' => 30, 'email' => 120,
        'org_number' => 20, 'currency' => 6, 'payment_note' => 160, 'notice' => 200,
    ];
    $new = [];
    foreach ($text as $key => $max) {
        $new[$key] = clean_text($_POST[$key] ?? '', $max);
    }
    if ($new['name'] === '') {
        $errors[] = 'Enter the restaurant name.';
    }
    if ($new['currency'] === '') {
        $new['currency'] = 'kr';
    }
    if ($new['email'] !== '' && !filter_var($new['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Check the email address.';
    }
    foreach (['eat_in_enabled', 'take_away_enabled', 'accepting_orders', 'require_phone'] as $flag) {
        $new[$flag] = !empty($_POST[$flag]) ? '1' : '0';
    }
    if ($new['eat_in_enabled'] === '0' && $new['take_away_enabled'] === '0') {
        $errors[] = 'Turn on at least one of eat here or take away.';
    }
    $nums = ['prep_minutes' => [1, 180], 'last_order_minutes' => [0, 180], 'retention_days' => [1, 365]];
    foreach ($nums as $key => [$min, $max]) {
        $n = clean_int($_POST[$key] ?? '', $min, $max);
        if ($n === null) {
            $errors[] = 'Enter a number from ' . $min . ' to ' . $max . ' for ' . str_replace('_', ' ', $key) . '.';
        } else {
            $new[$key] = (string)$n;
        }
    }
    foreach (['vat_eat_in', 'vat_take_away'] as $key) {
        $v = str_replace(',', '.', trim((string)($_POST[$key] ?? '')));
        if (!preg_match('/^\d{1,2}(\.\d{1,2})?$/', $v)) {
            $errors[] = 'Enter VAT as a percentage, for example 12 or 6.';
        } else {
            $new[$key] = (string)(int)round((float)$v * 100);
        }
    }
    $tz = (string)($_POST['timezone'] ?? '');
    if (!in_array($tz, timezone_identifiers_list(), true)) {
        $errors[] = 'Choose a time zone from the list.';
    } else {
        $new['timezone'] = $tz;
    }
    $hours = [];
    foreach ($days as $n => $label) {
        $open = (string)($_POST['open'][$n] ?? '');
        $close = (string)($_POST['close'][$n] ?? '');
        $closed = !empty($_POST['closed'][$n]);
        $valid = fn($t) => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t);
        if (!$closed && (!$valid($open) || !$valid($close) || $open === $close)) {
            $errors[] = 'Check the opening hours for ' . $label . ' (use 24-hour times like 11:00 and 22:00).';
        }
        $hours[(string)$n] = ['open' => $valid($open) ? $open : '11:00', 'close' => $valid($close) ? $close : '22:00', 'closed' => $closed];
    }
    $new['hours'] = json_encode($hours);

    if (!$errors) {
        foreach ($new as $k => $v) {
            set_setting($k, $v);
        }
        flash('success', 'Settings saved.');
        redirect('admin/settings.php');
    }
}

$s = all_settings();
if ($errors) {
    $s = array_merge($s, $new ?? []);
}
$hours = json_decode((string)$s['hours'], true) ?: opening_hours();
$vat = fn($bp) => rtrim(rtrim(number_format(((int)$bp) / 100, 2, '.', ''), '0'), '.');
$timezones = array_filter(timezone_identifiers_list(), fn($t) => str_starts_with($t, 'Europe/') || str_starts_with($t, 'Asia/') || str_starts_with($t, 'America/') || $t === 'UTC');

admin_header('Settings', 'settings', $admin);
?>
<h1>Settings</h1>
<?php if ($errors): ?><div class="form-errors" role="alert"><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<form method="post" class="form settings-form">
  <?= csrf_field() ?>
  <section class="panel">
    <h2>Online ordering</h2>
    <label class="check"><input type="checkbox" name="accepting_orders" value="1" <?= $s['accepting_orders'] === '1' ? 'checked' : '' ?>> Take online orders (untick to pause, for example when the kitchen is full)</label>
    <label class="check"><input type="checkbox" name="eat_in_enabled" value="1" <?= $s['eat_in_enabled'] === '1' ? 'checked' : '' ?>> Customers can order to eat here</label>
    <label class="check"><input type="checkbox" name="take_away_enabled" value="1" <?= $s['take_away_enabled'] === '1' ? 'checked' : '' ?>> Customers can order take away</label>
    <label class="check"><input type="checkbox" name="require_phone" value="1" <?= $s['require_phone'] === '1' ? 'checked' : '' ?>> Ask for a phone number on every order</label>
    <div class="field-row">
      <div class="field"><label for="prep_minutes">Usual preparation time (minutes)</label><input id="prep_minutes" name="prep_minutes" type="number" min="1" max="180" value="<?= e($s['prep_minutes']) ?>"></div>
      <div class="field"><label for="last_order_minutes">Stop online orders this many minutes before closing</label><input id="last_order_minutes" name="last_order_minutes" type="number" min="0" max="180" value="<?= e($s['last_order_minutes']) ?>"></div>
    </div>
    <div class="field"><label for="payment_note">How customers pay</label><input id="payment_note" name="payment_note" maxlength="160" value="<?= e($s['payment_note']) ?>">
      <p class="help">Shown at checkout and on the order page.</p></div>
    <div class="field"><label for="notice">Notice on the menu page <span class="optional">optional</span></label><input id="notice" name="notice" maxlength="200" value="<?= e($s['notice']) ?>">
      <p class="help">For example: “The grill closes at 21:30 on Sunday.” Leave empty to hide it.</p></div>
  </section>

  <section class="panel">
    <h2>Opening hours</h2>
    <p class="help">Online orders are only taken inside these hours. For a closing time after midnight, enter for example 11:00 to 02:00.</p>
    <table class="table hours-table">
      <thead><tr><th scope="col">Day</th><th scope="col">Opens</th><th scope="col">Closes</th><th scope="col">Closed all day</th></tr></thead>
      <tbody>
      <?php foreach ($days as $n => $label): $h = $hours[(string)$n] ?? ['open' => '11:00', 'close' => '22:00', 'closed' => false]; ?>
        <tr>
          <th scope="row"><?= e($label) ?></th>
          <td><input type="time" name="open[<?= $n ?>]" value="<?= e($h['open']) ?>" aria-label="<?= e($label) ?> opens"></td>
          <td><input type="time" name="close[<?= $n ?>]" value="<?= e($h['close']) ?>" aria-label="<?= e($label) ?> closes"></td>
          <td><input type="checkbox" name="closed[<?= $n ?>]" value="1" <?= !empty($h['closed']) ? 'checked' : '' ?> aria-label="Closed on <?= e($label) ?>"></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <div class="field"><label for="timezone">Time zone</label>
      <select id="timezone" name="timezone"><?php foreach ($timezones as $t): ?><option<?= $t === $s['timezone'] ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select></div>
  </section>

  <section class="panel">
    <h2>VAT</h2>
    <p class="help">Prices on the menu include VAT. In Sweden from 1 April 2026 to 31 December 2027, food eaten in the restaurant has 12% VAT and take-away food has 6%. Check current rates with Skatteverket or your accountant.</p>
    <div class="field-row">
      <div class="field"><label for="vat_eat_in">VAT for eat here (%)</label><input id="vat_eat_in" name="vat_eat_in" inputmode="decimal" value="<?= e($vat($s['vat_eat_in'])) ?>"></div>
      <div class="field"><label for="vat_take_away">VAT for take away (%)</label><input id="vat_take_away" name="vat_take_away" inputmode="decimal" value="<?= e($vat($s['vat_take_away'])) ?>"></div>
      <div class="field"><label for="currency">Currency shown after prices</label><input id="currency" name="currency" maxlength="6" value="<?= e($s['currency']) ?>"></div>
    </div>
  </section>

  <section class="panel">
    <h2>Restaurant details</h2>
    <div class="field"><label for="name">Restaurant name</label><input id="name" name="name" required maxlength="60" value="<?= e($s['name']) ?>"></div>
    <div class="field"><label for="tagline">Headline on the home page</label><input id="tagline" name="tagline" maxlength="90" value="<?= e($s['tagline']) ?>"></div>
    <div class="field"><label for="intro">Line under the headline</label><input id="intro" name="intro" maxlength="160" value="<?= e($s['intro']) ?>"></div>
    <div class="field"><label for="address">Address</label><input id="address" name="address" maxlength="120" value="<?= e($s['address']) ?>"></div>
    <div class="field-row">
      <div class="field"><label for="phone">Phone</label><input id="phone" name="phone" type="tel" maxlength="30" value="<?= e($s['phone']) ?>"></div>
      <div class="field"><label for="email">Email</label><input id="email" name="email" type="email" maxlength="120" value="<?= e($s['email']) ?>"></div>
      <div class="field"><label for="org_number">Organisation number</label><input id="org_number" name="org_number" maxlength="20" value="<?= e($s['org_number']) ?>"></div>
    </div>
  </section>

  <section class="panel">
    <h2>Privacy</h2>
    <div class="field"><label for="retention_days">Delete customer names, phone numbers and notes after (days)</label>
      <input id="retention_days" name="retention_days" type="number" min="1" max="365" value="<?= e($s['retention_days']) ?>">
      <p class="help">Orders and totals stay for your bookkeeping; only personal details are removed.</p></div>
  </section>

  <div class="form-actions sticky-actions"><button type="submit" class="btn btn-primary">Save settings</button></div>
</form>
<?php admin_footer();
