<?php
/**
 * order_check.php — "Check payment again" on an unpaid order (late MoMo approval, closed tab).
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../core/core.php';
require_login();
require_once __DIR__ . '/../controllers/OrderController.php';

$id = input_int($_POST, 'order_id', 1) ?? 0;
$back = app_url('views/account/order.php?id=' . $id);
require_post_csrf($back);
if (!throttle('pay_check', (string) $_SESSION['customer_id'], 30, 600)) {
    flash('error', 'Too many payment checks. Please wait a few minutes.');
    redirect($back);
}
$oc = new OrderController();
$order = $oc->getForCustomer($id, $_SESSION['customer_id']);
if (!$order) {
    flash('error', 'We could not find that order.');
    redirect(app_url('views/account/orders.php'));
}
$r = $oc->settle($order);
flash($r['status'] === 'paid' ? 'success' : ($r['status'] === 'error' ? 'error' : 'info'),
      $r['status'] === 'paid' ? 'Payment confirmed. Thank you!' : $r['message']);
redirect($back);
