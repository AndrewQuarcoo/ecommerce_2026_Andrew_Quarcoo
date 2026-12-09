<?php
/**
 * checkout.php — delivery or pickup, contact phone, then pay with Paystack.
 * CSP_PAYSTACK lets this page (only) load Paystack's popup.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
define('CSP_PAYSTACK', true);
require_once __DIR__ . '/../core/core.php';
require_login();
require_once __DIR__ . '/../controllers/OrderController.php';
require_once __DIR__ . '/../controllers/CustomerController.php';
require_once __DIR__ . '/layout/helpers.php';

$oc = new OrderController();
// A payment that went through but never reached us (closed tab, Mobile
// Money approved late): find it before offering to take the money again.
$recovered = $oc->settleRecent($_SESSION['customer_id']);
if ($recovered) {
    flash('success', 'We found a payment you had already made, so your order is confirmed.');
    redirect(app_url('views/account/order.php?id=' . $recovered[0]));
}

$owner = cart_owner();
$q = $oc->quote($owner, 'delivery');
if (!$q['lines']) {
    flash('info', 'Your cart is empty.');
    redirect(app_url('views/cart.php'));
}
if ($q['blocked']) {
    redirect(app_url('views/cart.php'));
}
$pickupQuote = $oc->quote($owner, 'pickup');
$me = (new CustomerController())->getById($_SESSION['customer_id']);
$ready = paystack_configured();

$page_title = 'Checkout';
require __DIR__ . '/layout/header.php';
?>
<div class="wrap page">
    <?php $crumbs = [['Cart', app_url('views/cart.php')], ['Checkout', null]]; require __DIR__ . '/layout/breadcrumbs.php'; ?>
    <div class="page-head"><h1>Checkout</h1></div>
    <?php require __DIR__ . '/layout/flash.php'; ?>
    <form id="checkout" class="split" action="<?php echo e(app_url('actions/checkout_start.php')); ?>" method="post" novalidate data-validate
          data-key="<?php echo e($ready ? PAYSTACK_PUBLIC_KEY : ''); ?>">
        <?php echo csrf_field(); ?>
        <div>
            <div class="panel panel-white">
                <h2>How would you like it?</h2>
                <div class="pills" style="margin-bottom:16px">
                    <label class="pill"><input type="radio" name="fulfilment" value="delivery" checked data-fee="<?php echo e($q['delivery_fee']); ?>"><span>Deliver to me<small><?php echo $q['delivery_fee'] > 0 ? money($q['delivery_fee']) . ', next working day in Accra' : 'Free, next working day in Accra'; ?></small></span></label>
                    <label class="pill"><input type="radio" name="fulfilment" value="pickup" data-fee="0"><span>Collect from the Design Studio<small>Free · <?php echo e(setting('studio_address')); ?></small></span></label>
                </div>
                <div class="form-grid">
                    <div class="field" data-for="phone">
                        <label for="phone">Phone number</label>
                        <input type="tel" id="phone" name="phone" data-rule="phone" required value="<?php echo e($me['phone']); ?>" autocomplete="tel">
                        <div class="hint">For the rider, or to tell you it is ready to collect.</div>
                    </div>
                    <div class="field" data-for="city" data-delivery>
                        <label for="city">Town or area</label>
                        <input type="text" id="city" name="city" data-rule="place" maxlength="60" value="<?php echo e($me['city']); ?>" autocomplete="address-level2">
                    </div>
                    <div class="field span-2" data-for="address" data-delivery>
                        <label for="address">Delivery address or landmark</label>
                        <input type="text" id="address" name="address" data-rule="address" maxlength="255" value="<?php echo e($me['address'] ?? ''); ?>" placeholder="House number, street, or nearest landmark" autocomplete="street-address">
                    </div>
                    <div class="field span-2" data-for="notes">
                        <label for="notes">Notes for the studio (optional)</label>
                        <textarea id="notes" name="notes" data-rule="?note" maxlength="500" placeholder="Site name, gate code, a time that suits you…"></textarea>
                    </div>
                </div>
            </div>
            <div class="panel panel-white">
                <h2>Your order</h2>
                <?php foreach ($q['lines'] as $l): ?>
                    <div class="summary-row"><span><?php echo (int) $l['qty']; ?> × <?php echo e($l['product_name']); ?><br><span class="small muted"><?php echo e(line_options($l)); ?></span></span><span><?php echo money($l['unit_price'] * $l['qty']); ?></span></div>
                <?php endforeach; ?>
            </div>
        </div>
        <aside class="panel summary sticky">
            <h2>Pay</h2>
            <div class="summary-row"><span>Items</span><span><?php echo money($q['subtotal']); ?></span></div>
            <div class="summary-row"><span>Delivery</span><span id="fee"><?php echo $q['delivery_fee'] > 0 ? money($q['delivery_fee']) : 'Free'; ?></span></div>
            <div class="summary-row total"><span>Total</span><span id="total" data-delivery="<?php echo e($q['total']); ?>" data-pickup="<?php echo e($pickupQuote['total']); ?>"><?php echo money($q['total']); ?></span></div>
            <div class="field-error" id="pay-error" role="alert"></div>
            <?php if ($ready): ?>
                <button class="btn btn-primary btn-block" type="submit" id="pay">Pay <?php echo money($q['total']); ?></button>
                <p class="small muted" style="margin-top:10px">You will choose Mobile Money or card in Paystack's secure window. We never see your card or PIN.</p>
            <?php else: ?>
                <p class="notice">Online payment is not set up on this server yet. Please <a href="<?php echo e(whatsapp_url('Hello, I would like to order paint.')); ?>">order on WhatsApp</a> for now.</p>
            <?php endif; ?>
            <div class="pay-methods"><span>MTN MoMo</span><span>Telecel Cash</span><span>AT Money</span><span>Visa</span><span>Mastercard</span></div>
        </aside>
    </form>
</div>
<?php if ($ready): ?>
<script src="https://js.paystack.co/v1/inline.js"></script>
<script src="<?php echo e(app_url('js/checkout.js')); ?>?v=2"></script>
<?php endif; ?>
<?php require __DIR__ . '/layout/footer.php'; ?>
