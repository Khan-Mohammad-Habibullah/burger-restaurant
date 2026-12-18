<?php
/** Shared page head and top bar for customer pages. Expects $title; optional $bodyClass, $showCart, $description. */
defined('APP') || exit;
$status = $status ?? ordering_status();
$showCart = $showCart ?? false;
$siteName = setting('name');
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? $siteName) ?></title>
<meta name="description" content="<?= e($description ?? (setting('tagline') . ' ' . setting('intro'))) ?>">
<meta name="theme-color" content="#4A0F1B">
<link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
<link rel="preload" href="<?= e(url('assets/fonts/big-shoulders-display-latin-900-normal.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="<?= e(url('assets/fonts/atkinson-hyperlegible-next-latin-400-normal.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= e(asset('css/site.css')) ?>">
<?php if (!empty($noindex)): ?><meta name="robots" content="noindex"><?php endif; ?>
</head>
<body class="<?= e($bodyClass ?? '') ?>">
<a class="skip-link" href="#main">Skip to content</a>
<header class="topbar">
  <a class="brand" href="<?= e(url()) ?>">
    <svg class="brand-spark" viewBox="0 0 32 32" aria-hidden="true"><path d="M16 1.5 19.2 12.8 30.5 16 19.2 19.2 16 30.5 12.8 19.2 1.5 16 12.8 12.8Z"/></svg>
    <span><?= e($siteName) ?></span>
  </a>
  <p class="open-state <?= $status['open'] ? 'is-open' : 'is-closed' ?>"><?= e($status['open'] ? $status['message'] : 'Not taking online orders now') ?></p>
  <?php if ($showCart): ?>
  <button type="button" class="cart-button" data-open-cart aria-haspopup="dialog">
    <span class="cart-button-label">Your order</span>
    <span class="cart-count" data-cart-count>0</span>
    <span class="cart-total" data-cart-total></span>
  </button>
  <?php endif; ?>
</header>
