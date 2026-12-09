<?php
/**
 * cart_update.php — change a line's quantity.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../core/core.php';
require_once __DIR__ . '/../controllers/CartController.php';

$back = app_url('views/cart.php');
require_post_csrf($back);
$r = (new CartController())->setQty(cart_owner(), input_int($_POST, 'cart_id', 1) ?? 0, input_int($_POST, 'qty', 1, 999));
if (!$r['success']) {
    flash('error', $r['error']);
}
redirect($back);
