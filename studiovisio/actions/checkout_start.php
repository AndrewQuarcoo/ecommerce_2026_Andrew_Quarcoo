<?php
/**
 * checkout_start.php — JSON: validate the checkout form, write a pending
 * order for the cart and return what Paystack's popup needs. The amount
 * comes from the order just written, never from the page.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../core/core.php';
require_once __DIR__ . '/../controllers/OrderController.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'POST only.'], 405);
}
if (!is_logged_in()) {
    json_out(['ok' => false, 'error' => 'Please sign in again.', 'login' => app_url('views/login.php')], 401);
}
if (!verify_csrf()) {
    json_out(['ok' => false, 'error' => 'Your session expired. Refresh the page and try again.'], 403);
}
if (!throttle('checkout', (string) $_SESSION['customer_id'], 20, 3600)) {
    json_out(['ok' => false, 'error' => 'Too many payment attempts. Please wait a while or WhatsApp the studio.'], 429);
}
if (!paystack_configured()) {
    json_out(['ok' => false, 'error' => 'Online payment is not set up on this server yet.'], 503);
}
$oc = new OrderController();
// Paid a moment ago in a popup that was then closed? Settle that order
// rather than open a second payment for the same cart.
$paid = $oc->settleRecent((int) $_SESSION['customer_id']);
if ($paid) {
    flash('success', 'We found the payment you just made, so your order is confirmed.');
    json_out(['ok' => false, 'paid' => app_url('views/account/order.php?id=' . $paid[0])]);
}
$d = [];
foreach (['fulfilment', 'phone', 'address', 'city', 'notes'] as $f) {
    $d[$f] = input_str($_POST, $f);       // validated and cleaned in startCheckout
}
$r = $oc->startCheckout((int) $_SESSION['customer_id'], $d);
if (!$r['success']) {
    json_out(['ok' => false, 'errors' => $r['errors']], 422);
}
$o = $r['order'];
json_out([
    'ok'        => true,
    'reference' => $o['reference'],
    'amount'    => (int) round($o['total'] * 100),   // pesewas
    'email'     => $o['email'],
    'currency'  => PAYSTACK_CURRENCY,
    'callback'  => app_url('actions/payment_callback.php?reference=' . rawurlencode($o['reference'])),
]);
