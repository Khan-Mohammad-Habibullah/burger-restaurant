<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
require APP_ROOT . '/app/admin.php';
$admin = require_admin();
housekeeping();

$todayStart = strtotime('today');
$weekStart = strtotime('-6 days', $todayStart);
$today = one("SELECT COUNT(*) AS n, COALESCE(SUM(total), 0) AS revenue,
    COALESCE(SUM(CASE WHEN service = 'eat_in' THEN 1 ELSE 0 END), 0) AS eat_in
    FROM orders WHERE created_at >= ? AND status <> 'cancelled'", [$todayStart]);
$active = one("SELECT COUNT(*) AS n FROM orders WHERE status IN ('new','preparing','ready') AND created_at > ?", [time() - 86400]);
$rating = one('SELECT AVG(rating) AS avg, COUNT(rating) AS n FROM orders WHERE rating IS NOT NULL AND created_at >= ?', [strtotime('-30 days')]);

$days = [];
for ($i = 6; $i >= 0; $i--) {
    $start = strtotime("-$i days", $todayStart);
    $row = one("SELECT COUNT(*) AS n, COALESCE(SUM(total), 0) AS revenue FROM orders WHERE created_at >= ? AND created_at < ? AND status <> 'cancelled'",
        [$start, strtotime('+1 day', $start)]);
    $days[] = ['label' => date('D j M', $start), 'n' => (int)$row['n'], 'revenue' => (int)$row['revenue']];
}
$top = all("SELECT i.name, SUM(i.qty) AS qty, SUM(i.line_total) AS revenue FROM order_items i
    JOIN orders o ON o.id = i.order_id WHERE o.created_at >= ? AND o.status <> 'cancelled'
    GROUP BY i.name ORDER BY qty DESC LIMIT 8", [$weekStart]);
$feedback = all('SELECT number, rating, feedback, created_at FROM orders WHERE rating IS NOT NULL ORDER BY updated_at DESC LIMIT 6');

$page = clean_int($_GET['page'] ?? '1', 1, 10000, 1);
$per = 25;
$history = all('SELECT * FROM orders ORDER BY created_at DESC LIMIT ' . ($per + 1) . ' OFFSET ' . (($page - 1) * $per));
$hasMore = count($history) > $per;
$history = array_slice($history, 0, $per);
$statusNames = status_names();

admin_header('Overview', 'dashboard', $admin);
?>
<div class="page-head"><h1>Overview</h1></div>
<?php if (!is_https()): ?>
<p class="callout">This site is not using HTTPS. Turn on SSL in your hosting control panel before taking real orders.</p>
<?php endif; ?>

<div class="stats">
  <div class="stat"><span class="stat-value"><?= (int)$today['n'] ?></span><span class="stat-label">orders today</span></div>
  <div class="stat"><span class="stat-value"><?= e(money((int)$today['revenue'])) ?></span><span class="stat-label">sales today, incl. VAT</span></div>
  <div class="stat"><span class="stat-value"><?= (int)$today['eat_in'] ?> / <?= (int)$today['n'] - (int)$today['eat_in'] ?></span><span class="stat-label">eat here / take away</span></div>
  <div class="stat"><a class="stat-value" href="<?= e(url('admin/orders.php')) ?>"><?= (int)$active['n'] ?></a><span class="stat-label">orders in the kitchen now</span></div>
  <div class="stat"><span class="stat-value"><?= $rating['n'] ? e(number_format((float)$rating['avg'], 1, ',', '')) . ' / 5' : '–' ?></span><span class="stat-label">rating, last 30 days (<?= (int)$rating['n'] ?>)</span></div>
</div>

<div class="two-col">
  <section class="panel">
    <h2>Last 7 days</h2>
    <table class="table">
      <thead><tr><th scope="col">Day</th><th scope="col" class="num">Orders</th><th scope="col" class="num">Sales</th></tr></thead>
      <tbody>
      <?php foreach ($days as $d): ?>
        <tr><td><?= e($d['label']) ?></td><td class="num"><?= $d['n'] ?></td><td class="num"><?= e(money($d['revenue'])) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </section>
  <section class="panel">
    <h2>Best sellers this week</h2>
    <?php if ($top): ?>
    <table class="table">
      <thead><tr><th scope="col">Item</th><th scope="col" class="num">Sold</th><th scope="col" class="num">Sales</th></tr></thead>
      <tbody>
      <?php foreach ($top as $t): ?>
        <tr><td><?= e($t['name']) ?></td><td class="num"><?= (int)$t['qty'] ?></td><td class="num"><?= e(money((int)$t['revenue'])) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php else: ?><p class="empty">No orders this week yet.</p><?php endif; ?>
  </section>
</div>

<section class="panel">
  <h2>Customer feedback</h2>
  <?php if ($feedback): ?>
  <ul class="feedback">
    <?php foreach ($feedback as $f): ?>
    <li><span class="fb-stars" aria-label="<?= (int)$f['rating'] ?> of 5"><?= str_repeat('★', (int)$f['rating']) . str_repeat('☆', 5 - (int)$f['rating']) ?></span>
      Order <?= (int)$f['number'] ?>, <?= e(date('j M', (int)$f['created_at'])) ?><?php if ($f['feedback']): ?><q><?= e($f['feedback']) ?></q><?php endif; ?></li>
    <?php endforeach; ?>
  </ul>
  <?php else: ?><p class="empty">Customers can rate their order on the order page once it’s collected.</p><?php endif; ?>
</section>

<section class="panel">
  <h2>All orders</h2>
  <?php if ($history): ?>
  <div class="table-scroll">
  <table class="table">
    <thead><tr><th scope="col">No.</th><th scope="col">Placed</th><th scope="col">Name</th><th scope="col">How</th><th scope="col">Status</th><th scope="col" class="num">Total</th></tr></thead>
    <tbody>
    <?php foreach ($history as $o): ?>
      <tr>
        <td><a href="<?= e(url('admin/order.php?id=' . (int)$o['id'])) ?>"><?= (int)$o['number'] ?></a></td>
        <td><?= e(date('j M H:i', (int)$o['created_at'])) ?></td>
        <td><?= e($o['customer_name']) ?></td>
        <td><?= e(service_label($o)) ?></td>
        <td><span class="badge badge-<?= e($o['status']) ?>"><?= e($statusNames[$o['status']] ?? $o['status']) ?></span></td>
        <td class="num"><?= e(money((int)$o['total'])) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <nav class="pager" aria-label="Order pages">
    <?php if ($page > 1): ?><a href="?page=<?= $page - 1 ?>">Newer orders</a><?php endif; ?>
    <?php if ($hasMore): ?><a href="?page=<?= $page + 1 ?>">Older orders</a><?php endif; ?>
  </nav>
  <?php else: ?><p class="empty">No orders yet. They appear here as soon as customers order.</p><?php endif; ?>
</section>
<?php admin_footer();
