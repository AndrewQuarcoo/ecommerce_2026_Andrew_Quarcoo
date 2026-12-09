<?php
/**
 * cart_add.php — add one product (with its colour, finish and tin size)
 * from a product or colour page. Guests can shop; checkout asks them to
 * sign in and brings the cart along.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../core/core.php';
require_once __DIR__ . '/../controllers/CartController.php';

$back = $_POST['back'] ?? '';
$back = is_safe_local_url($back) ? $back : app_url('views/shop.php');
require_post_csrf($back);

if (!throttle('cart_add', client_ip(), 120, 600)) {
    flash('error', 'Too many requests. Please wait a few minutes.');
    redirect($back);
}
// Strict reads: "5abc" or an array is not a quantity or an id. Optional
// ids (finish, size) default to 0 when absent; the controller checks them.
$qty = array_key_exists('qty', $_POST) ? input_int($_POST, 'qty', 1, 999) : 1;
if ($qty === null) {
    flash('error', 'Quantity must be a whole number from 1 to 999.');
    redirect($back);
}
$r = (new CartController())->add(
    cart_owner(),
    input_int($_POST, 'product_id', 1) ?? 0,
    input_str($_POST, 'colour_code'),
    input_str($_POST, 'custom_hex'),
    array_key_exists('finish_id', $_POST) ? (input_int($_POST, 'finish_id', 1) ?? -1) : 0,
    array_key_exists('size_id', $_POST) ? (input_int($_POST, 'size_id', 1) ?? -1) : 0,
    $qty
);
if (!$r['success']) {
    flash('error', $r['error']);
    redirect($back);
}
flash('success', 'Added to your cart.');
redirect(($_POST['then'] ?? '') === 'cart' ? app_url('views/cart.php') : $back);
