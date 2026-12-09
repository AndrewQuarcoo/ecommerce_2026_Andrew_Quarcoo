<?php
/**
 * header.php — top of every page. Set $page_title (and optionally
 * $page_class, $nav) before including it.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../../controllers/CartController.php';
$cartCount = (new CartController())->count(cart_owner());
$nav = $nav ?? '';
$navLink = function ($key, $href, $label) use ($nav) {
    return '<a href="' . e(app_url($href)) . '"' . ($nav === $key ? ' class="on" aria-current="page"' : '') . '>' . $label . '</a>';
};
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo e(($page_title ?? '') !== '' ? $page_title . ' · Studio Visio' : 'Studio Visio · Paint, colour and the Design Studio'); ?></title>
<meta name="description" content="Studio Visio sells paint mixed to any colour, with a visualiser that shows the colour on your own wall before you buy.">
<link rel="icon" href="<?php echo e(app_url('images/ui/favicon.svg')); ?>" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?php echo e(app_url('css/style.css')); ?>?v=5">
</head>
<body class="<?php echo e($page_class ?? ''); ?>">
<a class="skip" href="#main">Skip to content</a>
<div class="announce">Free delivery in Accra on orders over <?php echo money(setting('free_delivery_over', '0')); ?> &nbsp;·&nbsp; Pay with Mobile Money or card</div>
<header class="site-header">
    <div class="header-inner">
        <a class="logo" href="<?php echo e(app_url('index.php')); ?>" aria-label="Studio Visio home">
            <span class="logo-mark" aria-hidden="true"><i></i><i></i><i></i><i></i></span>
            <span class="logo-word">STUDIO VISIO</span>
        </a>
        <nav class="site-nav" id="site-nav" aria-label="Main">
            <?php echo $navLink('shop', 'views/shop.php', 'Shop'); ?>
            <?php echo $navLink('colours', 'views/colours.php', 'Colours'); ?>
            <?php echo $navLink('visualiser', 'views/visualiser.php', 'Try on your wall'); ?>
            <?php echo $navLink('calculator', 'views/calculator.php', 'Paint calculator'); ?>
            <?php echo $navLink('studio', 'views/studio.php', 'Design Studio'); ?>
        </nav>
        <div class="header-actions">
            <details class="search-menu">
                <summary aria-label="Search"><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="m15.5 15.5 5 5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></summary>
                <form class="search-pop" action="<?php echo e(app_url('views/shop.php')); ?>" method="get" role="search">
                    <input type="search" name="q" placeholder="Search colours and products" aria-label="Search" value="<?php echo e(query_str('q')); ?>">
                    <button class="btn btn-dark btn-sm" type="submit">Search</button>
                </form>
            </details>
            <details class="account-menu">
                <summary aria-label="Account"><svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><circle cx="12" cy="12" r="10" fill="none" stroke="currentColor" stroke-width="1.8"/><circle cx="12" cy="10" r="3.2" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M6.2 18.4c1.4-2 3.4-3 5.8-3s4.4 1 5.8 3" fill="none" stroke="currentColor" stroke-width="1.8"/></svg></summary>
                <div class="menu">
                    <?php if (is_logged_in()): ?>
                        <p class="menu-head"><?php echo e($_SESSION['customer_name']); ?></p>
                        <?php if (is_admin()): ?><a href="<?php echo e(app_url('views/admin/index.php')); ?>">Studio dashboard</a><?php endif; ?>
                        <a href="<?php echo e(app_url('views/account/orders.php')); ?>">My orders</a>
                        <a href="<?php echo e(app_url('views/account/requests.php')); ?>">Colour matches</a>
                        <a href="<?php echo e(app_url('views/account/profile.php')); ?>">My details</a>
                        <form action="<?php echo e(app_url('actions/logout.php')); ?>" method="post"><?php echo csrf_field(); ?><button type="submit">Sign out</button></form>
                    <?php else: ?>
                        <a href="<?php echo e(app_url('views/login.php')); ?>">Sign in</a>
                        <a href="<?php echo e(app_url('views/register.php')); ?>">Create an account</a>
                    <?php endif; ?>
                </div>
            </details>
            <a class="cart-link" href="<?php echo e(app_url('views/cart.php')); ?>" aria-label="Cart, <?php echo $cartCount; ?> items">
                <svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path d="M2 3h3l2.4 11.2a1.5 1.5 0 0 0 1.5 1.2h8.9a1.5 1.5 0 0 0 1.5-1.1L21 7H6.2" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><circle cx="9.5" cy="19.5" r="1.5" fill="currentColor"/><circle cx="17.5" cy="19.5" r="1.5" fill="currentColor"/></svg>
                <span class="badge" data-cart-count><?php echo $cartCount; ?></span>
            </a>
            <button class="nav-toggle" type="button" aria-controls="site-nav" aria-expanded="false" aria-label="Menu"><span></span><span></span><span></span></button>
        </div>
    </div>
</header>
<main id="main">
