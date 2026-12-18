<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
require APP_ROOT . '/app/admin.php';
$admin = require_admin();

$burgers = all('SELECT id, name, price FROM burgers ORDER BY sort, name');
$burgerIds = array_map(fn($b) => (int)$b['id'], $burgers);
$errors = [];
$editing = null;

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $id = clean_int($_POST['id'] ?? null, 1, PHP_INT_MAX);
    $row = $id ? one('SELECT * FROM meals WHERE id = ?', [$id]) : null;

    if ($action === 'delete' && $row) {
        q('DELETE FROM meals WHERE id = ?', [$id]);
        delete_image($row['image']);
        flash('success', $row['name'] . ' was deleted.');
        redirect('admin/meals.php');
    }
    if ($action === 'toggle' && $row) {
        q('UPDATE meals SET available = ?, updated_at = ? WHERE id = ?', [$row['available'] ? 0 : 1, time(), $id]);
        flash('success', $row['name'] . ($row['available'] ? ' is now marked sold out.' : ' is back on sale.'));
        redirect('admin/meals.php');
    }
    if ($action === 'save') {
        $data = [
            'name' => clean_text($_POST['name'] ?? '', 80),
            'description' => clean_text($_POST['description'] ?? '', 300, true),
            'burger_id' => clean_int($_POST['burger_id'] ?? null, 1, PHP_INT_MAX),
            'price' => parse_money((string)($_POST['price'] ?? '')),
            'available' => !empty($_POST['available']) ? 1 : 0,
            'sort' => clean_int($_POST['sort'] ?? '0', -9999, 9999, 0),
        ];
        if ($data['name'] === '') {
            $errors[] = 'Enter a name for the meal.';
        }
        if (!in_array($data['burger_id'], $burgerIds, true)) {
            $errors[] = 'Choose which burger is in the meal.';
        }
        if ($data['price'] === null) {
            $errors[] = 'Enter the price as a number, for example 159 or 159.50.';
        }
        [$photo, $photoError] = photo_from_form($row['image'] ?? null);
        if ($photoError) {
            $errors[] = $photoError;
        }
        if (!$errors) {
            $data['image'] = $photo;
            $data['updated_at'] = time();
            if ($row) {
                update_row('meals', $id, $data);
                flash('success', $data['name'] . ' was saved.');
            } else {
                $data['created_at'] = time();
                insert_row('meals', $data);
                flash('success', $data['name'] . ' was added to the menu.');
            }
            redirect('admin/meals.php');
        }
        $editing = $data + ['id' => $id, 'image' => $row['image'] ?? null];
    }
}

if ($editing === null && isset($_GET['edit'])) {
    $editing = one('SELECT * FROM meals WHERE id = ?', [clean_int($_GET['edit'], 1, PHP_INT_MAX, 0)]);
    if (!$editing) {
        redirect('admin/meals.php');
    }
}
if ($editing === null && isset($_GET['new'])) {
    $editing = ['id' => null, 'name' => '', 'description' => '', 'burger_id' => null, 'price' => null, 'available' => 1, 'sort' => 0, 'image' => null];
}

$sides = all("SELECT name, meal_upcharge FROM addons WHERE kind = 'side' AND available = 1 ORDER BY sort, name");
$drinks = all("SELECT name, meal_upcharge FROM addons WHERE kind = 'drink' AND available = 1 ORDER BY sort, name");

admin_header('Meals', 'meals', $admin);

if ($editing !== null):
    $isNew = empty($editing['id']);
?>
<p class="back-link"><a href="<?= e(url('admin/meals.php')) ?>">Back to meals</a></p>
<h1><?= $isNew ? 'Add a meal' : 'Edit ' . e($editing['name']) ?></h1>
<?php if (!$burgers): ?>
  <p class="callout">Add a burger first. A meal is a burger with a side and a drink.</p>
<?php else: ?>
<?php if ($errors): ?><div class="form-errors" role="alert"><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="form item-form">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">
  <input type="hidden" name="id" value="<?= e((string)($editing['id'] ?? '')) ?>">
  <div class="field"><label for="name">Name</label><input id="name" name="name" required maxlength="80" value="<?= e($editing['name']) ?>"></div>
  <div class="field"><label for="burger_id">Burger in this meal</label>
    <select id="burger_id" name="burger_id" required>
      <option value="">Choose a burger</option>
      <?php foreach ($burgers as $b): ?><option value="<?= (int)$b['id'] ?>"<?= (int)$editing['burger_id'] === (int)$b['id'] ? ' selected' : '' ?>><?= e($b['name']) ?> (<?= e(money((int)$b['price'])) ?> alone)</option><?php endforeach; ?>
    </select>
  </div>
  <div class="field"><label for="description">Description</label><textarea id="description" name="description" rows="2" maxlength="300"><?= e($editing['description']) ?></textarea></div>
  <div class="field-row">
    <div class="field"><label for="price">Meal price (<?= e(setting('currency')) ?>, incl. VAT)</label><input id="price" name="price" required inputmode="decimal" value="<?= e(money_input($editing['price'] !== null ? (int)$editing['price'] : null)) ?>"></div>
    <div class="field"><label for="sort">Order on menu</label><input id="sort" name="sort" type="number" value="<?= (int)$editing['sort'] ?>"></div>
  </div>
  <div class="callout callout-info">
    <p>Customers pick one side and one drink. The meal price includes them; some cost extra:</p>
    <p><strong>Sides:</strong> <?= $sides ? e(implode(', ', array_map(fn($s) => $s['name'] . ($s['meal_upcharge'] ? ' (+' . money((int)$s['meal_upcharge']) . ')' : ''), $sides))) : 'none yet' ?><br>
    <strong>Drinks:</strong> <?= $drinks ? e(implode(', ', array_map(fn($s) => $s['name'] . ($s['meal_upcharge'] ? ' (+' . money((int)$s['meal_upcharge']) . ')' : ''), $drinks))) : 'none yet' ?></p>
    <p>Change these under <a href="<?= e(url('admin/addons.php')) ?>">Add-ons</a>.</p>
  </div>
  <?= photo_field($editing['image'], 'meal') ?>
  <label class="check"><input type="checkbox" name="available" value="1" <?= $editing['available'] ? 'checked' : '' ?>> On sale</label>
  <div class="form-actions"><button type="submit" class="btn btn-primary"><?= $isNew ? 'Add meal' : 'Save changes' ?></button>
    <a class="btn btn-ghost" href="<?= e(url('admin/meals.php')) ?>">Cancel</a></div>
</form>
<?php endif; ?>
<?php
else:
    $meals = all('SELECT m.*, b.name AS burger_name, b.price AS burger_price FROM meals m LEFT JOIN burgers b ON b.id = m.burger_id ORDER BY m.sort, m.name');
?>
<div class="page-head">
  <h1>Meals</h1>
  <div class="page-actions"><a class="btn btn-primary" href="?new=1">Add a meal</a></div>
</div>
<?php if ($meals): ?>
<div class="table-scroll">
<table class="table items-table">
  <thead><tr><th scope="col"><span class="visually-hidden">Picture</span></th><th scope="col">Name</th><th scope="col">Burger</th><th scope="col" class="num">Price</th><th scope="col">Status</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr></thead>
  <tbody>
  <?php foreach ($meals as $m): ?>
    <tr>
      <td class="thumb" data-art="meal:<?= (int)$m['id'] ?>"><?php if ($m['image']): ?><img src="<?= e(image_url($m['image'])) ?>" alt="" width="64"><?php endif; ?></td>
      <td><strong><?= e($m['name']) ?></strong></td>
      <td><?= e($m['burger_name'] ?? 'Missing burger') ?></td>
      <td class="num"><?= e(money((int)$m['price'])) ?></td>
      <td><span class="badge <?= $m['available'] ? 'badge-ready' : 'badge-cancelled' ?>"><?= $m['available'] ? 'On sale' : 'Sold out' ?></span></td>
      <td class="row-actions">
        <a class="btn btn-small btn-outline" href="?edit=<?= (int)$m['id'] ?>">Edit</a>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
          <button type="submit" class="btn btn-small btn-ghost"><?= $m['available'] ? 'Mark sold out' : 'Put back on sale' ?></button></form>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
          <button type="submit" class="btn btn-small btn-danger-ghost" data-confirm="Delete <?= e($m['name']) ?>? This can’t be undone.">Delete</button></form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php else: ?>
<p class="empty">No meals yet. <a href="?new=1">Add a meal</a> to let customers get a burger with a side and a drink.</p>
<?php endif; ?>
<?php endif; ?>
<script type="application/json" id="menu-data"><?= admin_menu_json() ?></script>
<?php admin_footer(['art.js', 'admin.js']);
