<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
require APP_ROOT . '/app/admin.php';
$admin = require_admin();

$allergens = allergen_names();
$diets = diet_names();
$kinds = addon_kinds();
$errors = [];
$editing = null;

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $id = clean_int($_POST['id'] ?? null, 1, PHP_INT_MAX);
    $row = $id ? one('SELECT * FROM addons WHERE id = ?', [$id]) : null;

    if ($action === 'delete' && $row) {
        q('DELETE FROM addons WHERE id = ?', [$id]);
        delete_image($row['image']);
        flash('success', $row['name'] . ' was deleted.');
        redirect('admin/addons.php');
    }
    if ($action === 'toggle' && $row) {
        q('UPDATE addons SET available = ?, updated_at = ? WHERE id = ?', [$row['available'] ? 0 : 1, time(), $id]);
        flash('success', $row['name'] . ($row['available'] ? ' is now marked sold out.' : ' is back on sale.'));
        redirect('admin/addons.php');
    }
    if ($action === 'save') {
        $kind = is_string($_POST['kind'] ?? null) && isset($kinds[$_POST['kind']]) ? $_POST['kind'] : '';
        $upcharge = trim((string)($_POST['meal_upcharge'] ?? '')) === '' ? 0 : parse_money((string)$_POST['meal_upcharge']);
        $data = [
            'name' => clean_text($_POST['name'] ?? '', 80),
            'kind' => $kind,
            'description' => clean_text($_POST['description'] ?? '', 200, true),
            'price' => parse_money((string)($_POST['price'] ?? '')),
            'meal_upcharge' => in_array($kind, ['side', 'drink'], true) ? $upcharge : 0,
            'allergens' => implode(',', posted_list('allergens', $allergens)),
            'diet' => implode(',', posted_list('diet', $diets)),
            'kcal' => clean_int($_POST['kcal'] ?? '', 0, 5000),
            'co2e' => parse_co2((string)($_POST['co2e'] ?? '')),
            'sold_alone' => !empty($_POST['sold_alone']) ? 1 : 0,
            'available' => !empty($_POST['available']) ? 1 : 0,
            'sort' => clean_int($_POST['sort'] ?? '0', -9999, 9999, 0),
        ];
        if ($data['name'] === '') {
            $errors[] = 'Enter a name for the add-on.';
        }
        if ($kind === '') {
            $errors[] = 'Choose what kind of add-on this is.';
        }
        if ($data['price'] === null) {
            $errors[] = 'Enter the price as a number, for example 15 or 15.50. Use 0 for free.';
        }
        if ($data['meal_upcharge'] === null) {
            $errors[] = 'Enter the extra cost in a meal as a number, or 0.';
        }
        if (($_POST['kcal'] ?? '') !== '' && $data['kcal'] === null) {
            $errors[] = 'Enter calories as a whole number, or leave it empty.';
        }
        if ($data['co2e'] === -1) {
            $errors[] = 'Enter the climate impact in kg, for example 0.3, or leave it empty.';
        }
        [$photo, $photoError] = photo_from_form($row['image'] ?? null);
        if ($photoError) {
            $errors[] = $photoError;
        }
        if (!$errors) {
            $data['image'] = $photo;
            $data['updated_at'] = time();
            if ($row) {
                update_row('addons', $id, $data);
                flash('success', $data['name'] . ' was saved.');
            } else {
                $data['created_at'] = time();
                insert_row('addons', $data);
                flash('success', $data['name'] . ' was added.');
            }
            redirect('admin/addons.php');
        }
        $editing = $data + ['id' => $id, 'image' => $row['image'] ?? null];
        if ($editing['co2e'] === -1) {
            $editing['co2e'] = null;
        }
    }
}

if ($editing === null && isset($_GET['edit'])) {
    $editing = one('SELECT * FROM addons WHERE id = ?', [clean_int($_GET['edit'], 1, PHP_INT_MAX, 0)]);
    if (!$editing) {
        redirect('admin/addons.php');
    }
}
if ($editing === null && isset($_GET['new'])) {
    $editing = ['id' => null, 'name' => '', 'kind' => 'topping', 'description' => '', 'price' => null, 'meal_upcharge' => 0, 'allergens' => '',
        'diet' => '', 'kcal' => null, 'co2e' => null, 'sold_alone' => 0, 'available' => 1, 'sort' => 0, 'image' => null];
}

admin_header('Add-ons', 'addons', $admin);

if ($editing !== null):
    $isNew = empty($editing['id']);
?>
<p class="back-link"><a href="<?= e(url('admin/addons.php')) ?>">Back to add-ons</a></p>
<h1><?= $isNew ? 'Add an add-on' : 'Edit ' . e($editing['name']) ?></h1>
<?php if ($errors): ?><div class="form-errors" role="alert"><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="form item-form">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">
  <input type="hidden" name="id" value="<?= e((string)($editing['id'] ?? '')) ?>">
  <div class="field"><label for="name">Name</label><input id="name" name="name" required maxlength="80" value="<?= e($editing['name']) ?>"></div>
  <fieldset class="field"><legend>Kind</legend>
    <?php foreach ($kinds as $k => $label): ?>
      <label class="check"><input type="radio" name="kind" value="<?= e($k) ?>" <?= $editing['kind'] === $k ? 'checked' : '' ?>> <?= e($label) ?></label>
    <?php endforeach; ?>
  </fieldset>
  <div class="field"><label for="description">Description <span class="optional">optional</span></label><textarea id="description" name="description" rows="2" maxlength="200"><?= e($editing['description']) ?></textarea></div>
  <div class="field-row">
    <div class="field"><label for="price">Price (<?= e(setting('currency')) ?>, incl. VAT)</label><input id="price" name="price" required inputmode="decimal" value="<?= e(money_input($editing['price'] !== null ? (int)$editing['price'] : null)) ?>">
      <p class="help">For toppings and sauces, this is what it adds to a burger.</p></div>
    <div class="field"><label for="meal_upcharge">Extra cost in a meal</label><input id="meal_upcharge" name="meal_upcharge" inputmode="decimal" value="<?= e(money_input((int)($editing['meal_upcharge'] ?? 0))) ?>">
      <p class="help">Sides and drinks only. Use 0 if it’s included in the meal price.</p></div>
    <div class="field"><label for="sort">Order</label><input id="sort" name="sort" type="number" value="<?= (int)$editing['sort'] ?>"></div>
  </div>
  <fieldset class="field"><legend>Allergens</legend><?= checkbox_group('allergens', $allergens, csv_list($editing['allergens'])) ?></fieldset>
  <fieldset class="field"><legend>Diet</legend><?= checkbox_group('diet', $diets, csv_list($editing['diet'])) ?></fieldset>
  <div class="field-row">
    <div class="field"><label for="kcal">Calories (kcal) <span class="optional">optional</span></label><input id="kcal" name="kcal" inputmode="numeric" value="<?= e((string)($editing['kcal'] ?? '')) ?>"></div>
    <div class="field"><label for="co2e">Climate impact (kg CO₂e) <span class="optional">optional</span></label><input id="co2e" name="co2e" inputmode="decimal" value="<?= e(co2_input($editing['co2e'] !== null ? (int)$editing['co2e'] : null)) ?>"></div>
  </div>
  <?= photo_field($editing['image'], 'item') ?>
  <label class="check"><input type="checkbox" name="sold_alone" value="1" <?= $editing['sold_alone'] ? 'checked' : '' ?>> Also sell it on its own under “Sides and drinks”</label>
  <label class="check"><input type="checkbox" name="available" value="1" <?= $editing['available'] ? 'checked' : '' ?>> On sale</label>
  <div class="form-actions"><button type="submit" class="btn btn-primary"><?= $isNew ? 'Add add-on' : 'Save changes' ?></button>
    <a class="btn btn-ghost" href="<?= e(url('admin/addons.php')) ?>">Cancel</a></div>
</form>
<?php
else:
    $addons = all('SELECT * FROM addons ORDER BY kind, sort, name');
    $groups = [];
    foreach ($addons as $a) {
        $groups[$a['kind']][] = $a;
    }
?>
<div class="page-head">
  <h1>Add-ons</h1>
  <div class="page-actions"><a class="btn btn-primary" href="?new=1">Add an add-on</a></div>
</div>
<p class="lead">Toppings and sauces can be added to any burger. Sides and drinks are the choices in a meal, and can also be sold on their own.</p>
<?php if (!$addons): ?><p class="empty">No add-ons yet. <a href="?new=1">Add one</a>, for example extra cheese or fries.</p><?php endif; ?>
<?php foreach ($kinds as $kind => $label): if (empty($groups[$kind])) continue; ?>
<section class="panel">
  <h2><?= e(explode(' (', $label)[0]) ?></h2>
  <div class="table-scroll">
  <table class="table items-table">
    <thead><tr><th scope="col">Name</th><th scope="col" class="num">Price</th><?php if (in_array($kind, ['side', 'drink'], true)): ?><th scope="col" class="num">In a meal</th><?php endif; ?><th scope="col">Sold alone</th><th scope="col">Status</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr></thead>
    <tbody>
    <?php foreach ($groups[$kind] as $a): ?>
      <tr>
        <td><strong><?= e($a['name']) ?></strong></td>
        <td class="num"><?= e(money((int)$a['price'])) ?></td>
        <?php if (in_array($kind, ['side', 'drink'], true)): ?><td class="num"><?= $a['meal_upcharge'] ? '+' . e(money((int)$a['meal_upcharge'])) : 'Included' ?></td><?php endif; ?>
        <td><?= $a['sold_alone'] ? 'Yes' : 'No' ?></td>
        <td><span class="badge <?= $a['available'] ? 'badge-ready' : 'badge-cancelled' ?>"><?= $a['available'] ? 'On sale' : 'Sold out' ?></span></td>
        <td class="row-actions">
          <a class="btn btn-small btn-outline" href="?edit=<?= (int)$a['id'] ?>">Edit</a>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
            <button type="submit" class="btn btn-small btn-ghost"><?= $a['available'] ? 'Mark sold out' : 'Put back on sale' ?></button></form>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
            <button type="submit" class="btn btn-small btn-danger-ghost" data-confirm="Delete <?= e($a['name']) ?>? This can’t be undone.">Delete</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</section>
<?php endforeach; ?>
<?php endif; ?>
<?php admin_footer(['admin.js']);
