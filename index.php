<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$menu = load_menu();
$status = ordering_status();
$client = client_menu($menu);
$allergenNames = allergen_names();
$dietNames = diet_names();

$featured = null;
foreach ($menu['burgers'] as $b) {
    if ($b['available'] && ($b['featured'] || $featured === null)) {
        $featured = $b;
        if ($b['featured']) {
            break;
        }
    }
}
$sides = array_filter($menu['addons'], fn($a) => $a['alone']);
$sideGroups = [
    'side' => 'Sides',
    'drink' => 'Drinks',
    'dessert' => 'Desserts',
    'sauce' => 'Dips',
    'topping' => 'Extras',
];

function co2_label(?int $grams): string
{
    if ($grams === null) {
        return '';
    }
    $level = $grams <= 500 ? 'low' : ($grams <= 1500 ? 'mid' : 'high');
    $kg = rtrim(rtrim(number_format($grams / 1000, 1, '.', ''), '0'), '.');
    return '<span class="co2 co2-' . $level . '" title="Climate impact">' . e($kg) . ' kg CO₂e</span>';
}

function item_row(string $kind, array $item, array $menu, array $allergenNames, array $dietNames): void
{
    if ($kind === 'meal') {
        $burger = $menu['burgers'][$item['burger']] ?? null;
        $allergens = $burger['allergens'] ?? [];
        $diet = $burger['diet'] ?? [];
        $kcal = null;
        $co2 = $burger['co2e'] ?? null;
    } else {
        $allergens = $item['allergens'];
        $diet = $item['diet'];
        $kcal = $item['kcal'];
        $co2 = $item['co2e'];
    }
    $soldOut = !$item['available'];
    $ref = $kind . ':' . $item['id'];
    ?>
    <li class="item<?= $soldOut ? ' is-sold-out' : '' ?>" data-item="<?= e($ref) ?>"
        data-allergens="<?= e(implode(',', $allergens)) ?>" data-diet="<?= e(implode(',', $diet)) ?>">
      <div class="item-art" data-art="<?= e($ref) ?>">
        <?php if (!empty($item['image'])): ?><img src="<?= e($item['image']) ?>" alt="" loading="lazy" width="240" height="200"><?php endif; ?>
      </div>
      <div class="item-body">
        <h3 class="item-name"><?= e($item['name']) ?></h3>
        <?php if ($item['desc'] !== ''): ?><p class="item-desc"><?= e($item['desc']) ?></p><?php endif; ?>
        <p class="item-meta">
          <?php foreach ($diet as $d): if (isset($dietNames[$d])): ?><span class="tag tag-<?= e($d) ?>"><?= e($dietNames[$d]) ?></span><?php endif; endforeach; ?>
          <?php if (!in_array('gluten', $allergens, true) && $kind !== 'addon'): ?><span class="tag tag-gf">Gluten-free</span><?php endif; ?>
          <?php if (!empty($item['spicy'])): ?><span class="tag tag-spicy"><?= (int)$item['spicy'] >= 2 ? 'Spicy' : 'Mild heat' ?></span><?php endif; ?>
          <?php if ($kcal): ?><span class="kcal"><?= (int)$kcal ?> kcal</span><?php endif; ?>
          <?= co2_label($co2) ?>
        </p>
        <?php if ($allergens): ?>
        <p class="item-allergens">Contains <?= e(implode(', ', array_map(fn($a) => mb_strtolower($allergenNames[$a] ?? $a), $allergens))) ?></p>
        <?php endif; ?>
      </div>
      <div class="item-buy">
        <span class="item-price"><?= $kind === 'meal' ? '<span class="from">from</span> ' : '' ?><?= e(money($item['price'])) ?></span>
        <?php if ($soldOut): ?>
          <span class="sold-out">Sold out</span>
        <?php else: ?>
          <button type="button" class="btn-add" data-open-item="<?= e($ref) ?>">Add<span class="visually-hidden"> <?= e($item['name']) ?></span></button>
        <?php endif; ?>
      </div>
    </li>
    <?php
}

$title = setting('name') . ' – order burgers online';
$showCart = true;
$bodyClass = 'page-menu';
require __DIR__ . '/app/views/site_header.php';
?>
<main id="main">
  <section class="hero" aria-labelledby="hero-title">
    <div class="hero-copy">
      <h1 id="hero-title"><?= e(setting('tagline')) ?></h1>
      <p class="hero-intro"><?= e(setting('intro')) ?></p>
      <?php if ($client['service']['eat_in'] && $client['service']['take_away']): ?>
      <div class="service-pick" role="group" aria-label="How would you like your food?">
        <button type="button" data-service="eat_in" aria-pressed="false">Eat here</button>
        <button type="button" data-service="take_away" aria-pressed="false">Take away</button>
      </div>
      <?php endif; ?>
      <?php if (!$status['open']): ?>
        <p class="closed-note" role="status"><?= e($status['message']) ?> You can still look through the menu.</p>
      <?php endif; ?>
      <a class="btn btn-primary hero-cta" href="#burgers">See the menu</a>
    </div>
    <?php if ($featured): ?>
    <figure class="hero-art">
      <div class="art-hero" data-art-hero="burger:<?= (int)$featured['id'] ?>">
        <?php if ($featured['image']): ?><img src="<?= e($featured['image']) ?>" alt="<?= e($featured['name']) ?>" width="600" height="500"><?php endif; ?>
      </div>
      <figcaption>
        <span class="hero-item-name"><?= e($featured['name']) ?></span>
        <span class="hero-item-price"><?= e(money($featured['price'])) ?></span>
        <button type="button" class="btn btn-outline" data-open-item="burger:<?= (int)$featured['id'] ?>">Build yours</button>
      </figcaption>
    </figure>
    <?php endif; ?>
  </section>

  <?php if (setting('notice') !== ''): ?>
  <p class="notice" role="note"><?= e(setting('notice')) ?></p>
  <?php endif; ?>

  <div class="menu-bar">
    <nav class="menu-nav" aria-label="Menu sections">
      <a href="#burgers">Burgers</a>
      <?php if ($menu['meals']): ?><a href="#meals">Meals</a><?php endif; ?>
      <?php if ($sides): ?><a href="#sides">Sides and drinks</a><?php endif; ?>
    </nav>
    <div class="filters" role="group" aria-label="Filter the menu">
      <button type="button" class="chip" data-filter-diet="vegetarian" aria-pressed="false">Vegetarian</button>
      <button type="button" class="chip" data-filter-diet="vegan" aria-pressed="false">Vegan</button>
      <button type="button" class="chip" data-filter-diet="gf" aria-pressed="false">Gluten-free</button>
      <details class="allergy-filter">
        <summary class="chip">Allergies<span data-allergy-count></span></summary>
        <div class="allergy-panel">
          <p>Hide anything that contains:</p>
          <?php foreach ($allergenNames as $code => $label): ?>
          <label><input type="checkbox" value="<?= e($code) ?>" data-filter-allergen> <?= e($label) ?></label>
          <?php endforeach; ?>
          <p class="allergy-help">Tell staff about serious allergies. Our kitchen handles all 14 allergens.</p>
        </div>
      </details>
    </div>
  </div>
  <p class="filter-status" data-filter-status hidden role="status"></p>

  <section class="menu-section" id="burgers" aria-labelledby="h-burgers">
    <h2 id="h-burgers">Burgers</h2>
    <?php if ($menu['burgers']): ?>
    <ul class="menu-list">
      <?php foreach ($menu['burgers'] as $b) { item_row('burger', $b, $menu, $allergenNames, $dietNames); } ?>
    </ul>
    <?php else: ?>
      <p class="empty">The menu is being updated. Check back soon.</p>
    <?php endif; ?>
  </section>

  <?php if ($menu['meals']): ?>
  <section class="menu-section" id="meals" aria-labelledby="h-meals">
    <h2 id="h-meals">Meals</h2>
    <p class="section-note">A burger with your choice of side and drink.</p>
    <ul class="menu-list">
      <?php foreach ($menu['meals'] as $m) { item_row('meal', $m, $menu, $allergenNames, $dietNames); } ?>
    </ul>
  </section>
  <?php endif; ?>

  <?php if ($sides): ?>
  <section class="menu-section" id="sides" aria-labelledby="h-sides">
    <h2 id="h-sides">Sides and drinks</h2>
    <?php foreach ($sideGroups as $kind => $label):
        $group = array_filter($sides, fn($a) => $a['kind'] === $kind);
        if (!$group) { continue; } ?>
      <h3 class="group-title"><?= e($label) ?></h3>
      <ul class="menu-list">
        <?php foreach ($group as $a) { item_row('addon', $a, $menu, $allergenNames, $dietNames); } ?>
      </ul>
    <?php endforeach; ?>
  </section>
  <?php endif; ?>
</main>

<dialog class="sheet item-sheet" id="item-dialog" aria-labelledby="item-title">
  <form method="dialog" class="sheet-inner" data-item-form>
    <button type="submit" class="sheet-close" value="cancel" aria-label="Close">×</button>
    <div class="item-sheet-art" data-item-art aria-hidden="true"></div>
    <div class="item-sheet-body">
      <h2 id="item-title" data-item-title></h2>
      <p class="item-sheet-desc" data-item-desc></p>
      <p class="item-sheet-meta" data-item-meta></p>
      <div data-item-options></div>
    </div>
    <div class="sheet-footer">
      <div class="qty" role="group" aria-label="Quantity">
        <button type="button" data-qty="-1" aria-label="One fewer">−</button>
        <output data-qty-value aria-live="polite">1</output>
        <button type="button" data-qty="1" aria-label="One more">+</button>
      </div>
      <button type="button" class="btn btn-primary btn-wide" data-add-to-order>Add to order</button>
    </div>
  </form>
</dialog>

<dialog class="sheet cart-sheet" id="cart-dialog" aria-labelledby="cart-title">
  <div class="sheet-inner">
    <form method="dialog"><button type="submit" class="sheet-close" aria-label="Close">×</button></form>
    <div class="ticket">
      <h2 id="cart-title" class="ticket-title">Your order</h2>
      <?php if ($client['service']['eat_in'] && $client['service']['take_away']): ?>
      <div class="service-pick service-pick-small" role="group" aria-label="How would you like your food?">
        <button type="button" data-service="eat_in" aria-pressed="false">Eat here</button>
        <button type="button" data-service="take_away" aria-pressed="false">Take away</button>
      </div>
      <?php endif; ?>
      <ul class="ticket-lines" data-cart-lines></ul>
      <p class="ticket-empty" data-cart-empty>Nothing here yet. Pick something from the menu.</p>
      <div class="ticket-total" data-cart-summary>
        <span>Total</span><strong data-cart-sum></strong>
      </div>
    </div>
    <div class="sheet-footer">
      <?php if ($status['open']): ?>
        <a class="btn btn-primary btn-wide" href="<?= e(url('checkout.php')) ?>" data-checkout-link>Go to checkout</a>
      <?php else: ?>
        <p class="closed-note"><?= e($status['message']) ?></p>
      <?php endif; ?>
    </div>
  </div>
</dialog>

<div class="toast" data-toast role="status" aria-live="polite"></div>

<script type="application/json" id="menu-data"><?= json_for_html($client) ?></script>
<script src="<?= e(asset('js/art.js')) ?>" defer></script>
<script src="<?= e(asset('js/cart.js')) ?>" defer></script>
<script src="<?= e(asset('js/menu.js')) ?>" defer></script>
<?php require __DIR__ . '/app/views/site_footer.php'; ?>
