<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
require APP_ROOT . '/app/admin.php';
$admin = require_admin();

admin_header('Orders', 'orders', $admin);
$accepting = setting('accepting_orders') === '1';
?>
<div class="page-head">
  <h1>Orders</h1>
  <div class="page-actions">
    <button type="button" class="btn btn-outline" data-sound aria-pressed="false">Turn on sound for new orders</button>
    <button type="button" class="btn <?= $accepting ? 'btn-outline' : 'btn-danger' ?>" data-accepting="<?= $accepting ? '1' : '0' ?>">
      <?= $accepting ? 'Pause online orders' : 'Online orders paused: resume' ?>
    </button>
    <a class="btn btn-ghost" href="<?= e(url('board.php')) ?>" target="_blank" rel="noopener">Open customer screen</a>
  </div>
</div>
<p class="live-note" data-live-status role="status">Loading orders…</p>
<div class="kitchen" data-kitchen>
  <section class="lane" data-lane="new" aria-labelledby="l-new"><h2 id="l-new">New <span data-count="new"></span></h2><div class="lane-list"></div></section>
  <section class="lane" data-lane="preparing" aria-labelledby="l-prep"><h2 id="l-prep">Being made <span data-count="preparing"></span></h2><div class="lane-list"></div></section>
  <section class="lane" data-lane="ready" aria-labelledby="l-ready"><h2 id="l-ready">Ready <span data-count="ready"></span></h2><div class="lane-list"></div></section>
</div>
<?php admin_footer(['admin-orders.js']);
