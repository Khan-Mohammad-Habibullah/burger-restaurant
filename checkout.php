<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$menu = load_menu();
$status = ordering_status();
$client = client_menu($menu);
$slots = pickup_slots();
$eatIn = setting('eat_in_enabled') === '1';
$takeAway = setting('take_away_enabled') === '1';
$requirePhone = setting('require_phone') === '1';

$errors = [];
$values = [
    'service' => $eatIn ? 'eat_in' : 'take_away',
    'table_no' => '',
    'pickup' => 'asap',
    'name' => '',
    'phone' => '',
    'notes' => '',
];

if (is_post()) {
    verify_csrf();
    $values['service'] = ($_POST['service'] ?? '') === 'take_away' ? 'take_away' : 'eat_in';
    $values['table_no'] = clean_text($_POST['table_no'] ?? '', 10);
    $values['pickup'] = is_string($_POST['pickup'] ?? null) ? $_POST['pickup'] : 'asap';
    $values['name'] = clean_text($_POST['name'] ?? '', 40);
    $values['phone'] = clean_text($_POST['phone'] ?? '', 20);
    $values['notes'] = clean_text($_POST['notes'] ?? '', 200, true);

    $rateKey = 'order:' . ip_hash();
    if (!empty($_POST['website'])) {
        // Hidden field that only bots fill in.
        $errors[] = 'Your order could not be sent. Reload the page and try again.';
    } elseif (too_many_attempts($rateKey, 8, 900)) {
        $errors[] = 'You have placed several orders in a short time. Please wait a few minutes or order at the counter.';
    } elseif (!$status['open']) {
        $errors[] = $status['message'];
    }

    if (!$errors) {
        if (($values['service'] === 'eat_in' && !$eatIn) || ($values['service'] === 'take_away' && !$takeAway)) {
            $errors[] = 'Choose eat here or take away.';
        }
        if ($values['table_no'] !== '' && !preg_match('/^[\p{L}\d][\p{L}\d \-]{0,9}$/u', $values['table_no'])) {
            $errors[] = 'Use only letters and numbers for the table number.';
        }
        if ($values['name'] === '') {
            $errors[] = 'Enter a name so we can call your order.';
        }
        if ($values['phone'] !== '' && !preg_match('/^\+?[\d][\d \-()]{5,18}$/', $values['phone'])) {
            $errors[] = 'Enter the phone number with digits only, for example 070 123 45 67.';
        } elseif ($values['phone'] === '' && $requirePhone) {
            $errors[] = 'Enter a phone number so we can reach you about the order.';
        }
        $pickupAt = null;
        if ($values['service'] === 'take_away' && $values['pickup'] !== 'asap') {
            $ts = clean_int($values['pickup'], 0, PHP_INT_MAX);
            if ($ts === null || !in_array($ts, $slots, true)) {
                $errors[] = 'That pickup time is no longer available. Choose another time.';
            } else {
                $pickupAt = $ts;
            }
        }
        $raw = (string)($_POST['cart'] ?? '');
        $lines = strlen($raw) <= 20000 ? json_decode($raw, true) : null;
        $priced = price_cart($lines, $menu);
        $errors = array_merge($errors, $priced['errors']);
    }

    if (!$errors) {
        $order = create_order($priced, [
            'service' => $values['service'],
            'table_no' => $values['service'] === 'eat_in' && $values['table_no'] !== '' ? $values['table_no'] : null,
            'pickup_at' => $values['service'] === 'take_away' ? $pickupAt : null,
            'name' => $values['name'],
            'phone' => $values['phone'] !== '' ? $values['phone'] : null,
            'notes' => $values['notes'] !== '' ? $values['notes'] : null,
        ]);
        record_attempt($rateKey);
        housekeeping();
        redirect('track.php?t=' . $order['token'] . '&new=1');
    }
}

$title = 'Checkout – ' . setting('name');
$bodyClass = 'page-checkout';
$noindex = true;
require __DIR__ . '/app/views/site_header.php';
?>
<main id="main" class="checkout">
  <p class="back-link"><a href="<?= e(url()) ?>">Back to the menu</a></p>
  <h1>Checkout</h1>

  <?php if ($errors): ?>
  <div class="form-errors" role="alert">
    <p>Please check your order:</p>
    <ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
  </div>
  <?php endif; ?>

  <?php if (!$status['open']): ?>
    <p class="closed-note"><?= e($status['message']) ?></p>
  <?php endif; ?>

  <div class="checkout-grid">
    <form method="post" class="checkout-form" data-checkout-form novalidate
          data-vat-eat-in="<?= (int)setting('vat_eat_in') ?>" data-vat-take-away="<?= (int)setting('vat_take_away') ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="cart" value="" data-cart-field>
      <div class="hp" aria-hidden="true"><label>Leave this empty <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

      <fieldset class="field-group">
        <legend>How would you like it?</legend>
        <div class="service-radios">
          <?php if ($eatIn): ?>
          <label class="service-radio">
            <input type="radio" name="service" value="eat_in" <?= $values['service'] === 'eat_in' ? 'checked' : '' ?>>
            <span><strong>Eat here</strong><small>We bring it to your table, or you collect it at the counter.</small></span>
          </label>
          <?php endif; ?>
          <?php if ($takeAway): ?>
          <label class="service-radio">
            <input type="radio" name="service" value="take_away" <?= $values['service'] === 'take_away' || !$eatIn ? 'checked' : '' ?>>
            <span><strong>Take away</strong><small>Packed to go. Pick it up at the counter.</small></span>
          </label>
          <?php endif; ?>
        </div>
      </fieldset>

      <div class="field" data-when="eat_in">
        <label for="table_no">Table number <span class="optional">optional</span></label>
        <input id="table_no" name="table_no" inputmode="numeric" maxlength="10" autocomplete="off" value="<?= e($values['table_no']) ?>" aria-describedby="table-help">
        <p class="help" id="table-help">You’ll find it on the table. Leave it empty to collect your food at the counter.</p>
      </div>

      <div class="field" data-when="take_away">
        <label for="pickup">Pickup time</label>
        <select id="pickup" name="pickup">
          <option value="asap">As soon as possible (about <?= (int)setting('prep_minutes') ?> min)</option>
          <?php foreach ($slots as $ts): ?>
          <option value="<?= $ts ?>" <?= (string)$ts === $values['pickup'] ? 'selected' : '' ?>><?= e(date('H:i', $ts)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="field">
        <label for="name">Your name</label>
        <input id="name" name="name" required maxlength="40" autocomplete="given-name" value="<?= e($values['name']) ?>" aria-describedby="name-help">
        <p class="help" id="name-help">We call this name with your order number.</p>
      </div>

      <div class="field">
        <label for="phone">Phone<?= $requirePhone ? '' : ' <span class="optional">optional</span>' ?></label>
        <input id="phone" name="phone" type="tel" maxlength="20" autocomplete="tel" <?= $requirePhone ? 'required' : '' ?> value="<?= e($values['phone']) ?>" aria-describedby="phone-help">
        <p class="help" id="phone-help">Only used if we need to reach you about this order.</p>
      </div>

      <div class="field">
        <label for="notes">Note to the kitchen <span class="optional">optional</span></label>
        <textarea id="notes" name="notes" rows="2" maxlength="200"><?= e($values['notes']) ?></textarea>
      </div>

      <button type="submit" class="btn btn-primary btn-wide btn-place" data-place-order <?= $status['open'] ? '' : 'disabled' ?>>
        <span>Place order</span><span class="btn-price" data-place-total></span>
      </button>
      <p class="pay-note"><?= e(setting('payment_note')) ?></p>
      <p class="fine-print">We keep your name and phone number for <?= (int)setting('retention_days') ?> days, then delete them. <a href="<?= e(url('privacy.php')) ?>">Privacy</a></p>
    </form>

    <aside class="ticket checkout-ticket" aria-labelledby="summary-title">
      <h2 id="summary-title" class="ticket-title">Your order</h2>
      <ul class="ticket-lines" data-summary-lines></ul>
      <p class="ticket-empty" data-summary-empty hidden>Your order is empty. <a href="<?= e(url()) ?>">Go to the menu</a></p>
      <div class="ticket-total"><span>Total</span><strong data-summary-total></strong></div>
      <p class="ticket-vat" data-summary-vat></p>
    </aside>
  </div>
</main>
<script type="application/json" id="menu-data"><?= json_for_html($client) ?></script>
<script src="<?= e(asset('js/cart.js')) ?>" defer></script>
<script src="<?= e(asset('js/checkout.js')) ?>" defer></script>
<?php require __DIR__ . '/app/views/site_footer.php'; ?>
