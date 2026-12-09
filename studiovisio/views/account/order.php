<?php
/**
 * order.php — one order: receipt, progress, and help on WhatsApp.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../../core/core.php';
require_login();
require_once __DIR__ . '/../../controllers/OrderController.php';
require_once __DIR__ . '/../layout/helpers.php';

$oc = new OrderController();
// Customers can only load their own orders (the query filters by owner);
// staff can open any.
$id = query_int('id');
$o = is_admin() ? $oc->getById($id) : $oc->getForCustomer($id, $_SESSION['customer_id']);
if (!$o) {
    http_response_code(404);
    flash('error', 'We could not find that order.');
    redirect(app_url('views/account/orders.php'));
}
$items = $oc->items($o['order_id']);
$steps = $o['fulfilment'] === 'pickup'
    ? ['paid' => 'Paid', 'processing' => 'Being mixed', 'ready' => 'Ready to collect', 'delivered' => 'Collected']
    : ['paid' => 'Paid', 'processing' => 'Being mixed', 'ready' => 'Out for delivery', 'delivered' => 'Delivered'];
$reached = array_search($o['status'], array_keys($steps), true);
$label = $o['invoice_no'] ?: $o['reference'];

$page_title = 'Order ' . $label;
require __DIR__ . '/../layout/header.php';
?>
<div class="wrap page" style="max-width:900px">
    <div class="breadcrumb no-print"><a href="<?php echo e(app_url('views/account/orders.php')); ?>">My orders</a> / <?php echo e($label); ?></div>
    <?php require __DIR__ . '/../layout/flash.php'; ?>
    <div class="panel panel-white">
        <div class="receipt-head">
            <div>
                <span class="eyebrow">Studio Visio · <?php echo $o['invoice_no'] ? 'Receipt' : 'Order not paid'; ?></span>
                <h1 style="margin-bottom:4px"><?php echo e($label); ?></h1>
                <div class="muted small"><?php echo e(date('j F Y, H:i', strtotime($o['paid_at'] ?? $o['created_at']))); ?></div>
            </div>
            <div><?php echo status_badge($o['status']); ?></div>
        </div>

        <?php if ($o['status'] === 'pending'): ?>
            <div class="notice" style="margin-top:16px">
                We have not received payment for this order. If you approved a Mobile Money prompt or your card was charged, check again: Paystack can take a minute to confirm.
                <form action="<?php echo e(app_url('actions/order_check.php')); ?>" method="post" style="margin-top:10px">
                    <?php echo csrf_field(); ?><input type="hidden" name="order_id" value="<?php echo (int) $o['order_id']; ?>">
                    <button class="btn btn-sm btn-dark" type="submit">Check payment</button>
                    <a class="btn btn-sm" href="<?php echo e(app_url('views/cart.php')); ?>">Back to cart</a>
                </form>
            </div>
        <?php elseif ($o['status'] !== 'cancelled'): ?>
            <ol class="timeline">
                <?php $i = 0; foreach ($steps as $label2): ?>
                    <li class="<?php echo $reached !== false && $i <= $reached ? 'done' : ''; ?>"><?php echo e($label2); ?></li>
                <?php $i++; endforeach; ?>
            </ol>
        <?php endif; ?>

        <div class="grid-2" style="margin-top:22px">
            <div>
                <h3>Customer</h3>
                <p class="small"><?php echo e($o['full_name']); ?><?php echo $o['company'] ? ' · ' . e($o['company']) : ''; ?><br><?php echo e($o['email']); ?><br><?php echo e($o['contact_phone']); ?></p>
            </div>
            <div>
                <h3><?php echo $o['fulfilment'] === 'pickup' ? 'Collect from' : 'Deliver to'; ?></h3>
                <p class="small"><?php echo $o['fulfilment'] === 'pickup' ? e(setting('studio_address')) . '<br>' . e(setting('studio_hours')) : e($o['delivery_address']) . '<br>' . e($o['city']); ?></p>
            </div>
        </div>

        <div class="table-wrap"><table class="table" style="margin-top:8px">
            <thead><tr><th>Item</th><th class="num">Price</th><th class="num">Qty</th><th class="num">Total</th></tr></thead>
            <tbody>
            <?php foreach ($items as $it): ?>
                <tr>
                    <td><?php if ($it['hex']): ?><span class="dot" style="background:<?php echo e($it['hex']); ?>"></span><?php endif; ?>
                        <strong><?php echo e($it['product_name']); ?></strong><br><span class="small muted"><?php echo e(item_options($it)); ?></span></td>
                    <td class="num"><?php echo money($it['unit_price']); ?></td>
                    <td class="num"><?php echo (int) $it['qty']; ?></td>
                    <td class="num"><?php echo money($it['line_total']); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr><td colspan="3">Items</td><td class="num"><?php echo money($o['subtotal']); ?></td></tr>
                <tr><td colspan="3">Delivery</td><td class="num"><?php echo $o['delivery_fee'] > 0 ? money($o['delivery_fee']) : 'Free'; ?></td></tr>
                <tr><td colspan="3">Total<?php echo $o['channel'] ? ' · paid by ' . e($o['channel'] === 'mobile_money' ? 'Mobile Money' : ucfirst(str_replace('_', ' ', $o['channel']))) : ''; ?></td><td class="num"><?php echo money($o['total']); ?></td></tr>
            </tfoot>
        </table></div>
        <?php if ($o['notes']): ?><p class="small" style="margin-top:12px"><strong>Notes:</strong> <?php echo e($o['notes']); ?></p><?php endif; ?>
        <p class="small muted" style="margin-top:12px">Payment reference <?php echo e($o['reference']); ?></p>

        <div class="btn-row no-print" style="margin-top:16px">
            <a class="btn btn-whatsapp" href="<?php echo e(whatsapp_url('Hello Studio Visio, about my order ' . $label . ': ')); ?>" target="_blank" rel="noopener">Ask about this order on WhatsApp</a>
            <?php if ($o['invoice_no']): ?><button class="btn" type="button" data-print>Print receipt</button><?php endif; ?>
            <?php if (is_admin()): ?><a class="btn" href="<?php echo e(app_url('views/admin/order.php?id=' . (int) $o['order_id'])); ?>">Open in dashboard</a><?php endif; ?>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../layout/footer.php'; ?>
