<?php
/**
 * payment_callback.php — where the browser lands after Paystack's popup.
 *
 * Anyone can type this URL with any reference, so nothing here trusts the
 * request: the order must belong to the signed-in customer, and it is only
 * marked paid if Paystack's API confirms the payment (OrderController::settle).
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../core/core.php';
require_login();
require_once __DIR__ . '/../controllers/OrderController.php';

$ref = query_str('reference', '', 61);
if (!preg_match('/^[A-Za-z0-9._-]{6,60}$/', $ref)) {
    flash('error', 'Missing or malformed payment reference.');
    redirect(app_url('views/cart.php'));
}
if (!throttle('pay_check', (string) $_SESSION['customer_id'], 30, 600)) {
    flash('error', 'Too many payment checks. Please wait a few minutes.');
    redirect(app_url('views/account/orders.php'));
}
$oc = new OrderController();
$order = $oc->getByReferenceForCustomer($ref, $_SESSION['customer_id']);
if (!$order) {
    flash('error', 'We could not find that order.');
    redirect(app_url('views/account/orders.php'));
}
$r = $oc->settle($order);
if ($r['status'] === 'paid') {
    flash('success', 'Payment received. Thank you! The Design Studio will start mixing your paint.');
} else {
    flash($r['status'] === 'error' ? 'error' : 'info', $r['message']);
}
redirect(app_url('views/account/order.php?id=' . (int) $order['order_id']));
