<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
$title = 'Privacy – ' . setting('name');
require __DIR__ . '/app/views/site_header.php';
$days = (int)setting('retention_days');
?>
<main id="main" class="prose">
  <h1>Privacy</h1>
  <p>This page explains what <?= e(setting('name')) ?> stores when you order on this website, and why.</p>
  <h2>What we store</h2>
  <ul>
    <li><strong>Your order:</strong> what you ordered, eat here or take away, table number or pickup time, and the total. We keep this for our bookkeeping.</li>
    <li><strong>Your name, and your phone number if you give it:</strong> so we can call your order and reach you if something is wrong. We delete them <?= $days ?> days after the order.</li>
    <li><strong>Your note to the kitchen and any feedback:</strong> deleted after <?= $days ?> days.</li>
    <li><strong>A scrambled version of your IP address:</strong> to stop automated abuse such as fake orders. We can’t turn it back into your address, and we delete it after two days.</li>
  </ul>
  <h2>Cookies and tracking</h2>
  <p>We don’t use advertising, analytics or tracking cookies, and the site loads no code or fonts from other companies. When you check out, your browser gets one security cookie that protects the order form. It’s deleted when you close the browser. Your basket is saved only in your own browser.</p>
  <h2>Who sees your data</h2>
  <p>Only our staff, to prepare your order. We don’t sell or share it.</p>
  <h2>Your rights</h2>
  <p>Under the GDPR you can ask to see, correct or delete your data.<?php if (setting('email') !== ''): ?> Email us at <a href="mailto:<?= e(setting('email')) ?>"><?= e(setting('email')) ?></a>.<?php else: ?> Ask us in the restaurant.<?php endif; ?> You can also complain to the Swedish Authority for Privacy Protection (IMY).</p>
</main>
<?php require __DIR__ . '/app/views/site_footer.php'; ?>
