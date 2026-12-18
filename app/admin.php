<?php
/**
 * Helpers shared by the admin pages.
 */
declare(strict_types=1);
defined('APP') || exit;

require_once __DIR__ . '/uploads.php';

/** Used to keep sign-in timing the same whether or not a username exists. */
const DUMMY_HASH = '$2y$12$AIuMlI1.quY5ldl1mcMwOufiETIN59eWRam/J7xNHYqirWq5SpeAu';

function admin_header(string $title, string $active, array $admin): void
{
    $nav = [
        'orders' => ['admin/orders.php', 'Orders'],
        'dashboard' => ['admin/', 'Overview'],
        'burgers' => ['admin/burgers.php', 'Burgers'],
        'meals' => ['admin/meals.php', 'Meals'],
        'addons' => ['admin/addons.php', 'Add-ons'],
        'settings' => ['admin/settings.php', 'Settings'],
        'account' => ['admin/account.php', 'Account'],
    ];
    ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?> – <?= e(setting('name')) ?> admin</title>
<link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
</head>
<body class="admin" data-csrf="<?= e(csrf_token()) ?>" data-base="<?= e(base_path()) ?>">
<a class="skip-link" href="#main">Skip to content</a>
<header class="admin-bar">
  <a class="admin-brand" href="<?= e(url('admin/')) ?>"><?= e(setting('name')) ?></a>
  <nav class="admin-nav" aria-label="Admin">
    <?php foreach ($nav as $key => [$href, $label]): ?>
      <a href="<?= e(url($href)) ?>"<?= $key === $active ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="admin-user">
    <a href="<?= e(url()) ?>" target="_blank" rel="noopener">View site</a>
    <form method="post" action="<?= e(url('admin/logout.php')) ?>">
      <?= csrf_field() ?>
      <button type="submit" class="link-button">Sign out <?= e($admin['username']) ?></button>
    </form>
  </div>
</header>
<main class="admin-main" id="main">
<?php render_flashes(); ?>
<?php
}

function admin_footer(array $scripts = []): void
{
    echo "</main>\n";
    foreach ($scripts as $s) {
        echo '<script src="' . e(asset('js/' . $s)) . '" defer></script>' . "\n";
    }
    echo "</body>\n</html>\n";
}

function checkbox_group(string $name, array $options, array $selected): string
{
    $out = '<div class="check-grid">';
    foreach ($options as $value => $label) {
        $out .= '<label class="check"><input type="checkbox" name="' . e($name) . '[]" value="' . e($value) . '"'
            . (in_array($value, $selected, true) ? ' checked' : '') . '> ' . e($label) . '</label>';
    }
    return $out . '</div>';
}

/** Keep only allowed values from a posted checkbox list. */
function posted_list(string $name, array $allowed): array
{
    $raw = $_POST[$name] ?? [];
    if (!is_array($raw)) {
        return [];
    }
    return array_values(array_intersect(array_keys($allowed), array_filter($raw, 'is_string')));
}

/** Read kg CO2e typed by staff ("1.8" or "1,8") into grams. */
function parse_co2(string $text): ?int
{
    $text = str_replace(',', '.', trim($text));
    if ($text === '') {
        return null;
    }
    if (!preg_match('/^\d{1,2}(\.\d{1,3})?$/', $text)) {
        return -1;
    }
    return (int)round((float)$text * 1000);
}

function co2_input(?int $grams): string
{
    return $grams === null ? '' : rtrim(rtrim(number_format($grams / 1000, 2, '.', ''), '0'), '.');
}

/**
 * Handle the photo field of an item form. Returns [filename or null, error or null].
 */
function photo_from_form(?string $current): array
{
    $up = save_uploaded_image('photo');
    if ($up['error']) {
        return [$current, $up['error']];
    }
    if ($up['file']) {
        delete_image($current);
        return [$up['file'], null];
    }
    if (!empty($_POST['remove_photo'])) {
        delete_image($current);
        return [null, null];
    }
    return [$current, null];
}

function photo_field(?string $current, string $kind): string
{
    $out = '<div class="field"><label for="photo">Photo <span class="optional">optional</span></label>';
    if ($current && image_url($current)) {
        $out .= '<img class="photo-preview" src="' . e(image_url($current)) . '" alt="Current photo" width="160">';
        $out .= '<label class="check"><input type="checkbox" name="remove_photo" value="1"> Remove this photo</label>';
    }
    $out .= '<input id="photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp">';
    $out .= '<p class="help">JPG, PNG or WebP, up to 6 MB. Without a photo the site draws the ' . e($kind) . ' from its ingredients.</p></div>';
    return $out;
}

function admin_menu_json(): string
{
    return json_for_html(client_menu(load_menu()));
}
