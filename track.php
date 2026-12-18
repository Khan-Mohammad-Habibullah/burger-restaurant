<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$token = is_string($_GET['t'] ?? null) ? $_GET['t'] : '';
if (!preg_match('/^[a-f0-9]{48}$/', $token)) {
    not_found();
}
$order = one('SELECT * FROM orders WHERE token = ?', [$token]);
if (!$order) {
    not_found();
}

$thanks = false;
if (is_post()) {
    verify_csrf();
    $rating = clean_int($_POST['rating'] ?? null, 1, 5);
    if ($order['status'] === 'completed' && $order['rating'] === null && $rating !== null) {
        q('UPDATE orders SET rating = ?, feedback = ?, updated_at = ? WHERE id = ? AND rating IS NULL', [
            $rating, clean_text($_POST['feedback'] ?? '', 300, true) ?: null, time(), (int)$order['id'],
        ]);
    }
    redirect('track.php?t=' . $token . '&rated=1');
}
$thanks = isset($_GET['rated']);

$items = order_items((int)$order['id']);
$statuses = status_names();
$reorder = array_map(fn($it) => [
    'kind' => $it['details']['kind'] ?? $it['kind'],
    'id' => (int)($it['details']['id'] ?? $it['ref_id']),
    'qty' => (int)$it['qty'],
    'side' => $it['details']['side'] ?? null,
    'drink' => $it['details']['drink'] ?? null,
    'remove' => $it['details']['remove'] ?? [],
    'extras' => $it['details']['extras'] ?? [],
], $items);

$steps = ['new' => 'Received', 'preparing' => 'Being made', 'ready' => 'Ready'];
$stepIndex = ['new' => 0, 'preparing' => 1, 'ready' => 2, 'completed' => 3, 'cancelled' => -1][$order['status']] ?? 0;
$where = $order['status'] === 'ready'
    ? ($order['service'] === 'eat_in' && $order['table_no'] ? 'We’re bringing it to table ' . $order['table_no'] . ' now.' : 'Show your number at the counter to collect it.')
    : ($order['service'] === 'eat_in'
    ? ($order['table_no'] ? 'We’ll bring it to table ' . $order['table_no'] . '.' : 'Collect it at the counter when your number shows as ready.')
    : ($order['pickup_at'] ? 'Pick it up at the counter at ' . date('H:i', (int)$order['pickup_at']) . '.' : 'Pick it up at the counter when your number shows as ready.'));

$title = 'Order ' . $order['number'] . ' – ' . setting('name');
$bodyClass = 'page-track status-' . $order['status'];
$noindex = true;
require __DIR__ . '/app/views/site_header.php';
?>
<main id="main" class="track" data-track="<?= e($token) ?>" data-status="<?= e($order['status']) ?>" data-number="<?= (int)$order['number'] ?>" data-new="<?= isset($_GET['new']) ? '1' : '0' ?>">
  <section class="track-head" aria-live="polite">
    <p class="track-label">Order number</p>
    <p class="track-number"><?= (int)$order['number'] ?></p>
    <h1 class="track-status" data-status-text><?= e($order['status'] === 'ready' ? 'Your food is ready' : ($order['status'] === 'cancelled' ? 'This order was cancelled' : ($order['status'] === 'completed' ? 'Enjoy your meal' : 'Thanks, ' . $order['customer_name'] . '. We’ve got your order.'))) ?></h1>
    <p class="track-where" data-where><?= e($order['status'] === 'cancelled' ? 'Please ask at the counter if you have questions.' : $where) ?></p>
  </section>

  <?php if ($order['status'] !== 'cancelled'): ?>
  <ol class="steps" aria-label="Order progress">
    <?php $i = 0; foreach ($steps as $key => $label): ?>
      <li class="step <?= $i < $stepIndex ? 'is-done' : ($i === $stepIndex ? 'is-current' : '') ?>" data-step="<?= e($key) ?>">
        <span class="step-dot" aria-hidden="true"></span><span class="step-label"><?= e($label) ?></span>
      </li>
    <?php $i++; endforeach; ?>
  </ol>
  <p class="track-live" data-live-note>This page updates by itself. Keep it open.</p>
  <?php endif; ?>

  <div class="track-grid">
    <section class="ticket" aria-labelledby="t-items">
      <h2 class="ticket-title" id="t-items">Order <?= (int)$order['number'] ?></h2>
      <p class="ticket-meta"><?= e(service_label($order)) ?><br><?= e(date('j M Y, H:i', (int)$order['created_at'])) ?></p>
      <ul class="ticket-lines">
        <?php foreach ($items as $it): ?>
        <li class="ticket-line">
          <div class="tl-main"><span class="tl-name"><?= (int)$it['qty'] ?> × <?= e($it['name']) ?></span>
          <?php if (!empty($it['details']['notes'])): ?><span class="tl-notes"><?= e($it['details']['notes']) ?></span><?php endif; ?></div>
          <span class="tl-price"><?= e(money((int)$it['line_total'])) ?></span>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php if ($order['notes']): ?><p class="ticket-note">Note: <?= e($order['notes']) ?></p><?php endif; ?>
      <div class="ticket-total"><span>Total</span><strong><?= e(money((int)$order['total'])) ?></strong></div>
      <p class="ticket-vat">Includes <?= e(percent((int)$order['vat_rate'])) ?> VAT: <?= e(money((int)$order['vat_amount'])) ?></p>
      <?php if (setting('org_number') !== ''): ?><p class="ticket-vat"><?= e(setting('name')) ?>, org. no. <?= e(setting('org_number')) ?></p><?php endif; ?>
    </section>

    <section class="track-side">
      <?php if (in_array($order['status'], ['new', 'preparing', 'ready'], true)): ?>
      <p class="pay-note"><?= e(setting('payment_note')) ?></p>
      <?php endif; ?>

      <?php if ($order['status'] === 'completed'): ?>
        <?php if ($order['rating'] === null && !$thanks): ?>
        <form method="post" class="rating-form">
          <?= csrf_field() ?>
          <fieldset>
            <legend>How was it?</legend>
            <div class="stars">
              <?php for ($s = 5; $s >= 1; $s--): ?>
              <input type="radio" id="star<?= $s ?>" name="rating" value="<?= $s ?>" required>
              <label for="star<?= $s ?>" title="<?= $s ?> of 5"><span class="visually-hidden"><?= $s ?> of 5</span></label>
              <?php endfor; ?>
            </div>
          </fieldset>
          <label for="feedback" class="label-block">Anything we should know? <span class="optional">optional</span></label>
          <textarea id="feedback" name="feedback" rows="3" maxlength="300"></textarea>
          <button type="submit" class="btn btn-primary">Send feedback</button>
        </form>
        <?php else: ?>
        <p class="thanks">Thanks for your feedback. It goes straight to the kitchen.</p>
        <?php endif; ?>
      <?php endif; ?>

      <button type="button" class="btn btn-outline" data-reorder>Order the same again</button>
      <a class="btn btn-ghost" href="<?= e(url()) ?>">Back to the menu</a>
    </section>
  </div>
</main>
<script type="application/json" id="reorder-data"><?= json_for_html($reorder) ?></script>
<script src="<?= e(asset('js/cart.js')) ?>" defer></script>
<script src="<?= e(asset('js/track.js')) ?>" defer></script>
<?php require __DIR__ . '/app/views/site_footer.php'; ?>
