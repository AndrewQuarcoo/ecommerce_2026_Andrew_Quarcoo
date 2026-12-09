<?php
/**
 * admin_top.php — opens an admin page: guard, header and side navigation.
 * Set $admin_nav and $page_title first; close with admin_bottom.php.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../../controllers/RequestController.php';
require_once __DIR__ . '/../../controllers/OrderController.php';
require_once __DIR__ . '/helpers.php';
$openRequests = (new RequestController())->countOpen();
$toFulfil = (new OrderController())->countToFulfil();
$nav = '';
$page_class = 'admin';
require __DIR__ . '/header.php';
$an = function ($key, $href, $label, $count = 0) use ($admin_nav) {
    return '<a href="' . e(app_url($href)) . '"' . ($admin_nav === $key ? ' class="on"' : '') . '>' . $label
         . ($count ? ' <span class="count">' . (int) $count . '</span>' : '') . '</a>';
};
?>
<div class="wrap admin-layout">
    <nav class="admin-nav" aria-label="Studio dashboard">
        <h4>Design Studio</h4>
        <?php echo $an('dashboard', 'views/admin/index.php', 'Dashboard'); ?>
        <?php echo $an('orders', 'views/admin/orders.php', 'Orders', $toFulfil); ?>
        <?php echo $an('requests', 'views/admin/requests.php', 'Colour matches', $openRequests); ?>
        <?php echo $an('customers', 'views/admin/customers.php', 'Customers'); ?>
        <h4>Catalogue</h4>
        <?php echo $an('colours', 'views/admin/colours.php', 'Colours'); ?>
        <?php echo $an('products', 'views/admin/products.php', 'Products'); ?>
        <?php echo $an('categories', 'views/admin/categories.php', 'Categories'); ?>
        <?php echo $an('pricing', 'views/admin/pricing.php', 'Pricing &amp; settings'); ?>
        <h4>Security</h4>
        <?php echo $an('security', 'views/admin/security.php', 'Security log'); ?>
    </nav>
    <div>
        <?php require __DIR__ . '/flash.php'; ?>
