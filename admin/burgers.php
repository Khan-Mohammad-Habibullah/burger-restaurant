<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
require APP_ROOT . '/app/admin.php';
$admin = require_admin();

$allergens = allergen_names();
$diets = diet_names();
$errors = [];
$editing = null;

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $id = clean_int($_POST['id'] ?? null, 1, PHP_INT_MAX);
    $row = $id ? one('SELECT * FROM burgers WHERE id = ?', [$id]) : null;

    if ($action === 'delete' && $row) {
        $used = all('SELECT name FROM meals WHERE burger_id = ?', [$id]);
        if ($used) {
            flash('error', $row['name'] . ' is part of ' . implode(', ', array_column($used, 'name')) . '. Delete those meals or give them another burger first.');
        } else {
            q('DELETE FROM burgers WHERE id = ?', [$id]);
            delete_image($row['image']);
            flash('success', $row['name'] . ' was deleted.');
        }
        redirect('admin/burgers.php');
    }
    if ($action === 'toggle' && $row) {
        q('UPDATE burgers SET available = ?, updated_at = ? WHERE id = ?', [$row['available'] ? 0 : 1, time(), $id]);
        flash('success', $row['name'] . ($row['available'] ? ' is now marked sold out.' : ' is back on sale.'));
        redirect('admin/burgers.php');
    }
    if ($action === 'save') {
        $ingredients = array_values(array_filter(array_map(fn($l) => clean_text($l, 40), explode("\n", (string)($_POST['ingredients'] ?? ''))), 'strlen'));
        $data = [
            'name' => clean_text($_POST['name'] ?? '', 80),
            'description' => clean_text($_POST['description'] ?? '', 300, true),
            'price' => parse_money((string)($_POST['price'] ?? '')),
            'ingredients' => implode("\n", array_slice($ingredients, 0, 15)),
            'allergens' => implode(',', posted_list('allergens', $allergens)),
            'diet' => implode(',', posted_list('diet', $diets)),
            'kcal' => clean_int($_POST['kcal'] ?? '', 0, 5000),
            'co2e' => parse_co2((string)($_POST['co2e'] ?? '')),
            'spicy' => clean_int($_POST['spicy'] ?? '0', 0, 3, 0),
            'featured' => !empty($_POST['featured']) ? 1 : 0,
            'available' => !empty($_POST['available']) ? 1 : 0,
            'sort' => clean_int($_POST['sort'] ?? '0', -9999, 9999, 0),
        ];
        if ($data['name'] === '') {
            $errors[] = 'Enter a name for the burger.';
        }
        if ($data['price'] === null) {
            $errors[] = 'Enter the price as a number, for example 119 or 119.50.';
        }
        if (count($ingredients) === 0) {
            $errors[] = 'List at least one ingredient, one per line.';
        }
        if (count($ingredients) > 15) {
            $errors[] = 'List at most 15 ingredients.';
        }
        if (($_POST['kcal'] ?? '') !== '' && $data['kcal'] === null) {
            $errors[] = 'Enter calories as a whole number, or leave it empty.';
        }
        if ($data['co2e'] === -1) {
            $errors[] = 'Enter the climate impact in kg, for example 1.8, or leave it empty.';
        }
        [$photo, $photoError] = photo_from_form($row['image'] ?? null);
        if ($photoError) {
            $errors[] = $photoError;
        }
        if (!$errors) {
            $data['image'] = $photo;
            $data['updated_at'] = time();
            if ($row) {
                update_row('burgers', $id, $data);
                flash('success', $data['name'] . ' was saved.');
            } else {
                $data['created_at'] = time();
                insert_row('burgers', $data);
                flash('success', $data['name'] . ' was added to the menu.');
            }
            redirect('admin/burgers.php');
        }
        $editing = $data + ['id' => $id, 'image' => $row['image'] ?? null];
        if ($editing['co2e'] === -1) {
            $editing['co2e'] = null;
        }
    }
}

if ($editing === null && isset($_GET['edit'])) {
    $editing = one('SELECT * FROM burgers WHERE id = ?', [clean_int($_GET['edit'], 1, PHP_INT_MAX, 0)]);
    if (!$editing) {
        redirect('admin/burgers.php');
    }
}
if ($editing === null && isset($_GET['new'])) {
    $editing = ['id' => null, 'name' => '', 'description' => '', 'price' => null, 'ingredients' => '', 'allergens' => 'gluten',
        'diet' => '', 'kcal' => null, 'co2e' => null, 'spicy' => 0, 'featured' => 0, 'available' => 1, 'sort' => 0, 'image' => null];
}

admin_header('Burgers', 'burgers', $admin);

if ($editing !== null):
    $isNew = empty($editing['id']);
?>
<p class="back-link"><a href="<?= e(url('admin/burgers.php')) ?>">Back to burgers</a></p>
<h1><?= $isNew ? 'Add a burger' : 'Edit ' . e($editing['name']) ?></h1>
<?php if ($errors): ?><div class="form-errors" role="alert"><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<div class="edit-layout">
<form method="post" enctype="multipart/form-data" class="form item-form" data-art-form>
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">
  <input type="hidden" name="id" value="<?= e((string)($editing['id'] ?? '')) ?>">
  <div class="field"><label for="name">Name</label><input id="name" name="name" required maxlength="80" value="<?= e($editing['name']) ?>" data-art-name></div>
  <div class="field"><label for="description">Description</label><textarea id="description" name="description" rows="3" maxlength="300"><?= e($editing['description']) ?></textarea></div>
  <div class="field-row">
    <div class="field"><label for="price">Price (<?= e(setting('currency')) ?>, incl. VAT)</label><input id="price" name="price" required inputmode="decimal" value="<?= e(money_input($editing['price'] !== null ? (int)$editing['price'] : null)) ?>"></div>
    <div class="field"><label for="sort">Order on menu</label><input id="sort" name="sort" type="number" value="<?= (int)$editing['sort'] ?>"><p class="help">Lower numbers come first.</p></div>
  </div>
  <div class="field">
    <label for="ingredients">Ingredients, one per line, from the top of the burger down</label>
    <textarea id="ingredients" name="ingredients" rows="7" required data-art-ingredients><?= e($editing['ingredients']) ?></textarea>
    <p class="help">Don’t list the bun. Customers can tap any ingredient to leave it off, except the patty. Write “Beef patty” twice for a double.</p>
  </div>
  <fieldset class="field"><legend>Allergens</legend><?= checkbox_group('allergens', $allergens, csv_list($editing['allergens'])) ?></fieldset>
  <fieldset class="field"><legend>Diet</legend><?= checkbox_group('diet', $diets, csv_list($editing['diet'])) ?></fieldset>
  <div class="field-row">
    <div class="field"><label for="kcal">Calories (kcal) <span class="optional">optional</span></label><input id="kcal" name="kcal" inputmode="numeric" value="<?= e((string)($editing['kcal'] ?? '')) ?>"></div>
    <div class="field"><label for="co2e">Climate impact (kg CO₂e) <span class="optional">optional</span></label><input id="co2e" name="co2e" inputmode="decimal" value="<?= e(co2_input($editing['co2e'] !== null ? (int)$editing['co2e'] : null)) ?>"></div>
    <div class="field"><label for="spicy">Heat</label>
      <select id="spicy" name="spicy"><?php foreach (['Not spicy', 'Mild heat', 'Spicy', 'Very spicy'] as $n => $l): ?><option value="<?= $n ?>"<?= (int)$editing['spicy'] === $n ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
  </div>
  <?= photo_field($editing['image'], 'burger') ?>
  <label class="check"><input type="checkbox" name="available" value="1" <?= $editing['available'] ? 'checked' : '' ?>> On sale (untick to show it as sold out)</label>
  <label class="check"><input type="checkbox" name="featured" value="1" <?= $editing['featured'] ? 'checked' : '' ?>> Show at the top of the home page</label>
  <div class="form-actions"><button type="submit" class="btn btn-primary"><?= $isNew ? 'Add burger' : 'Save changes' ?></button>
    <a class="btn btn-ghost" href="<?= e(url('admin/burgers.php')) ?>">Cancel</a></div>
</form>
<aside class="art-preview" aria-label="Preview">
  <h2>Preview</h2>
  <div data-art-preview></div>
  <p class="help">This drawing is shown when there’s no photo. It follows the ingredient list.</p>
</aside>
</div>
<?php
else:
    $burgers = all('SELECT b.*, (SELECT COUNT(*) FROM meals m WHERE m.burger_id = b.id) AS meal_count FROM burgers b ORDER BY sort, name');
?>
<div class="page-head">
  <h1>Burgers</h1>
  <div class="page-actions"><a class="btn btn-primary" href="?new=1">Add a burger</a></div>
</div>
<?php if ($burgers): ?>
<div class="table-scroll">
<table class="table items-table">
  <thead><tr><th scope="col"><span class="visually-hidden">Picture</span></th><th scope="col">Name</th><th scope="col" class="num">Price</th><th scope="col">In meals</th><th scope="col">Status</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr></thead>
  <tbody>
  <?php foreach ($burgers as $b): ?>
    <tr>
      <td class="thumb" data-art="burger:<?= (int)$b['id'] ?>"><?php if ($b['image']): ?><img src="<?= e(image_url($b['image'])) ?>" alt="" width="64"><?php endif; ?></td>
      <td><strong><?= e($b['name']) ?></strong><?= $b['featured'] ? ' <span class="badge">On home page</span>' : '' ?></td>
      <td class="num"><?= e(money((int)$b['price'])) ?></td>
      <td><?= (int)$b['meal_count'] ?: '–' ?></td>
      <td><span class="badge <?= $b['available'] ? 'badge-ready' : 'badge-cancelled' ?>"><?= $b['available'] ? 'On sale' : 'Sold out' ?></span></td>
      <td class="row-actions">
        <a class="btn btn-small btn-outline" href="?edit=<?= (int)$b['id'] ?>">Edit</a>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
          <button type="submit" class="btn btn-small btn-ghost"><?= $b['available'] ? 'Mark sold out' : 'Put back on sale' ?></button></form>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
          <button type="submit" class="btn btn-small btn-danger-ghost" data-confirm="Delete <?= e($b['name']) ?>? This can’t be undone.">Delete</button></form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php else: ?>
<p class="empty">No burgers yet. <a href="?new=1">Add your first burger</a>.</p>
<?php endif; ?>
<?php endif; ?>
<script type="application/json" id="menu-data"><?= admin_menu_json() ?></script>
<?php admin_footer(['art.js', 'admin.js']);
