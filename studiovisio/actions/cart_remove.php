<?php
/**
 * cart_remove.php — remove one line, or empty the cart (all=1).
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../core/core.php';
require_once __DIR__ . '/../controllers/CartController.php';

$back = app_url('views/cart.php');
require_post_csrf($back);
$cc = new CartController();
if (!empty($_POST['all'])) {
    $cc->clear(cart_owner());
    flash('success', 'Your cart is empty.');
} else {
    $cc->remove(cart_owner(), input_int($_POST, 'cart_id', 1) ?? 0);
    flash('success', 'Removed from your cart.');
}
redirect($back);
