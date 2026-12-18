<?php
declare(strict_types=1);
if (!defined('APP')) {
    require __DIR__ . '/app/bootstrap.php';
    http_response_code(404);
}
$title = 'Page not found – ' . setting('name');
$noindex = true;
require __DIR__ . '/app/views/site_header.php';
?>
<main id="main" class="prose">
  <h1>We couldn’t find that page</h1>
  <p>The link may be old or mistyped. If you were looking for an order, use the link you got after ordering.</p>
  <p><a class="btn btn-primary" href="<?= e(url()) ?>">Go to the menu</a></p>
</main>
<?php require __DIR__ . '/app/views/site_footer.php'; ?>
