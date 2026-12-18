<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
$noindex = true;
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Orders – <?= e(setting('name')) ?></title>
<meta name="robots" content="noindex">
<link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('css/site.css')) ?>">
</head>
<body class="page-board">
<main class="board" data-board>
  <header class="board-head">
    <span class="brand"><svg class="brand-spark" viewBox="0 0 32 32" aria-hidden="true"><path d="M16 1.5 19.2 12.8 30.5 16 19.2 19.2 16 30.5 12.8 19.2 1.5 16 12.8 12.8Z"/></svg><?= e(setting('name')) ?></span>
    <span class="board-clock" data-clock></span>
  </header>
  <section class="board-col" aria-labelledby="b-prep">
    <h1 id="b-prep">Being made</h1>
    <ul class="board-numbers" data-list="preparing" aria-live="polite"></ul>
  </section>
  <section class="board-col board-ready" aria-labelledby="b-ready">
    <h1 id="b-ready">Ready to collect</h1>
    <ul class="board-numbers" data-list="ready" aria-live="polite"></ul>
  </section>
</main>
<script src="<?= e(asset('js/board.js')) ?>" defer></script>
</body>
</html>
