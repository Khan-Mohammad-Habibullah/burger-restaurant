<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
require APP_ROOT . '/app/admin.php';
$admin = require_admin();

$id = clean_int($_GET['id'] ?? null, 1, PHP_INT_MAX);
$order = $id ? one('SELECT * FROM orders WHERE id = ?', [$id]) : null;
if (!$order) {
    not_found();
}
$statusNames = status_names();
if (is_post()) {
    verify_csrf();
    $status = $_POST['status'] ?? '';
    if (is_string($status) && isset($statusNames[$status])) {
        q('UPDATE orders SET status = ?, updated_at = ? WHERE id = ?', [$status, time(), $id]);
        flash('success', 'Order ' . $order['number'] . ' is now marked ' . strtolower($statusNames[$status]) . '.');
    }
    redirect('admin/order.php?id=' . $id);
}
$items = order_items($id);
admin_header('Order ' . $order['number'], 'orders', $admin);
?>
<p class="back-link no-print"><a href="<?= e(url('admin/orders.php')) ?>">Back to orders</a></p>
<div class="order-detail">
  <section class="panel print-ticket">
    <h1>Order <?= (int)$order['number'] ?></h1>
    <p class="big-service"><?= e(service_label($order)) ?></p>
    <dl class="facts">
      <dt>Name</dt><dd><?= e($order['customer_name']) ?></dd>
      <?php if ($order['phone']): ?><dt>Phone</dt><dd><a href="tel:<?= e(preg_replace('/[^\d+]/', '', $order['phone'])) ?>"><?= e($order['phone']) ?></a></dd><?php endif; ?>
      <dt>Placed</dt><dd><?= e(date('j M Y, H:i', (int)$order['created_at'])) ?></dd>
      <dt>Status</dt><dd><span class="badge badge-<?= e($order['status']) ?>"><?= e($statusNames[$order['status']]) ?></span></dd>
      <?php if ($order['rating']): ?><dt>Rating</dt><dd><?= (int)$order['rating'] ?> / 5<?= $order['feedback'] ? ': “' . e($order['feedback']) . '”' : '' ?></dd><?php endif; ?>
    </dl>
    <table class="table">
      <thead><tr><th scope="col">Item</th><th scope="col" class="num">Qty</th><th scope="col" class="num">Price</th></tr></thead>
      <tbody>
      <?php foreach ($items as $it): ?>
        <tr><td><strong><?= e($it['name']) ?></strong><?php if (!empty($it['details']['notes'])): ?><br><span class="muted"><?= e($it['details']['notes']) ?></span><?php endif; ?></td>
          <td class="num"><?= (int)$it['qty'] ?></td><td class="num"><?= e(money((int)$it['line_total'])) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr><th scope="row" colspan="2">Total</th><td class="num"><strong><?= e(money((int)$order['total'])) ?></strong></td></tr>
        <tr><td colspan="2">VAT <?= e(percent((int)$order['vat_rate'])) ?> included</td><td class="num"><?= e(money((int)$order['vat_amount'])) ?></td></tr>
        <tr><td colspan="2">Excluding VAT</td><td class="num"><?= e(money((int)$order['total'] - (int)$order['vat_amount'])) ?></td></tr>
      </tfoot>
    </table>
    <?php if ($order['notes']): ?><p class="kt-note">Note: <?= e($order['notes']) ?></p><?php endif; ?>
  </section>
  <section class="panel no-print">
    <h2>Change status</h2>
    <form method="post" class="status-buttons">
      <?= csrf_field() ?>
      <?php foreach ($statusNames as $key => $label): if ($key === $order['status']) continue; ?>
        <button type="submit" name="status" value="<?= e($key) ?>" class="btn <?= $key === 'cancelled' ? 'btn-danger' : 'btn-outline' ?>"<?= $key === 'cancelled' ? ' data-confirm="Cancel this order?"' : '' ?>><?= e($label) ?></button>
      <?php endforeach; ?>
    </form>
    <button type="button" class="btn btn-ghost" data-print>Print ticket</button>
    <p class="help">Customers see the new status on their order page within a few seconds.</p>
  </section>
</div>
<?php admin_footer(['admin.js']);
