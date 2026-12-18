<?php
/** Shared footer for customer pages. */
defined('APP') || exit;
$days = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
$hours = opening_hours();
$today = (int)date('N');
?>
<footer class="site-footer">
  <div class="footer-col">
    <h2 class="footer-name"><?= e(setting('name')) ?></h2>
    <?php if (setting('address') !== ''): ?><p><?= e(setting('address')) ?></p><?php endif; ?>
    <?php if (setting('phone') !== ''): ?><p><a href="tel:<?= e(preg_replace('/[^\d+]/', '', setting('phone'))) ?>"><?= e(setting('phone')) ?></a></p><?php endif; ?>
    <?php if (setting('email') !== ''): ?><p><a href="mailto:<?= e(setting('email')) ?>"><?= e(setting('email')) ?></a></p><?php endif; ?>
  </div>
  <div class="footer-col">
    <h2>Opening hours</h2>
    <table class="hours">
      <?php foreach ($days as $n => $label): $h = $hours[(string)$n]; ?>
      <tr<?= $n === $today ? ' class="is-today"' : '' ?>>
        <th scope="row"><?= e($label) ?></th>
        <td><?= $h['closed'] ? 'Closed' : e($h['open'] . '–' . $h['close']) ?></td>
      </tr>
      <?php endforeach; ?>
    </table>
  </div>
  <div class="footer-col">
    <h2>More</h2>
    <p><a href="<?= e(url('board.php')) ?>">Order screen</a></p>
    <p><a href="<?= e(url('privacy.php')) ?>">Privacy</a></p>
    <?php if (setting('org_number') !== ''): ?><p class="org">Org. no. <?= e(setting('org_number')) ?></p><?php endif; ?>
  </div>
</footer>
</body>
</html>
