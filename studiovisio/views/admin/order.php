<?php
/**
 * order.php — one order for the studio: the mixing sheet, contact, status.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../../core/core.php';
require_admin();
require_once __DIR__ . '/../../controllers/OrderController.php';

$oc = new OrderController();
$o = $oc->getById(query_int('id'));
if (!$o) {
    flash('error', 'Order not found.');
    redirect(app_url('views/admin/orders.php'));
}
$items = $oc->items($o['order_id']);
$label = $o['invoice_no'] ?: $o['reference'];
$phone = preg_replace('/^0/', '233', preg_replace('/\D/', '', $o['contact_phone']));
$admin_nav = 'orders';
$page_title = 'Order ' . $label;
require __DIR__ . '/../layout/admin_top.php';
?>
<div class="breadcrumb"><a href="<?php echo e(app_url('views/admin/orders.php')); ?>">Orders</a> / <?php echo e($label); ?></div>
<div class="receipt-head">
    <div><h1 style="margin-bottom:4px"><?php echo e($label); ?></h1>
        <div class="muted small">Paid <?php echo $o['paid_at'] ? e(date('j F Y, H:i', strtotime($o['paid_at']))) : '– not paid'; ?> · ref <?php echo e($o['reference']); ?><?php echo $o['channel'] ? ' · ' . e($o['channel'] === 'mobile_money' ? 'Mobile Money' : ucfirst($o['channel'])) : ''; ?></div></div>
    <?php if ($o['status'] !== 'pending'): ?>
    <form class="inline-form" action="<?php echo e(app_url('actions/admin/order_status.php')); ?>" method="post">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="order_id" value="<?php echo (int) $o['order_id']; ?>">
        <select name="status" aria-label="Status">
            <?php foreach (ORDER_STATUSES as $k => $l): if ($k !== $o['status'] && !in_array($k, ORDER_TRANSITIONS[$o['status']], true)) continue; ?><option value="<?php echo $k; ?>" <?php echo $o['status'] === $k ? 'selected' : ''; ?>><?php echo e($l); ?></option><?php endforeach; ?>
        </select>
        <button class="btn btn-sm btn-primary" type="submit">Update status</button>
    </form>
    <?php else: echo status_badge('pending'); endif; ?>
</div>
<div class="grid-2" style="margin:18px 0">
    <div class="panel panel-white">
        <h3>Customer</h3>
        <p class="small"><?php echo e($o['full_name']); ?> · <?php echo e(CUSTOMER_TYPES[$o['customer_type']] ?? ''); ?><?php echo $o['company'] ? ' · ' . e($o['company']) : ''; ?><br>
            <?php echo e($o['email']); ?><br><?php echo e($o['contact_phone']); ?></p>
        <div class="btn-row">
            <a class="btn btn-sm btn-whatsapp" target="_blank" rel="noopener" href="https://wa.me/<?php echo e($phone); ?>?text=<?php echo rawurlencode('Hello ' . explode(' ', $o['full_name'])[0] . ', this is Studio Visio about your order ' . $label . '. '); ?>">WhatsApp customer</a>
            <a class="btn btn-sm" href="tel:<?php echo e($o['contact_phone']); ?>">Call</a>
        </div>
    </div>
    <div class="panel panel-white">
        <h3><?php echo $o['fulfilment'] === 'pickup' ? 'Collecting from the studio' : 'Deliver to'; ?></h3>
        <p class="small"><?php echo $o['fulfilment'] === 'pickup' ? 'Customer collects.' : e($o['delivery_address']) . '<br>' . e($o['city']); ?></p>
        <?php if ($o['notes']): ?><p class="small"><strong>Notes:</strong> <?php echo e($o['notes']); ?></p><?php endif; ?>
    </div>
</div>
<div class="panel panel-white">
    <h2>Mixing sheet</h2>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Colour</th><th>Product</th><th>Finish</th><th>Tin</th><th class="num">Qty</th><th class="num">Line total</th></tr></thead>
        <tbody>
        <?php foreach ($items as $it): ?>
            <tr>
                <td><?php if ($it['hex']): ?><span class="dot" style="background:<?php echo e($it['hex']); ?>"></span><?php echo e($it['colour_name']); ?> <span class="muted small"><?php echo e($it['colour_code'] === 'CUSTOM' ? strtoupper($it['hex']) : $it['colour_code']); ?></span><?php else: ?>–<?php endif; ?></td>
                <td><?php echo e($it['product_name']); ?></td>
                <td><?php echo e($it['finish'] ?? '–'); ?></td>
                <td><?php echo e($it['size_label'] ?? ($it['kind'] === 'tester' ? '250 ml' : '–')); ?></td>
                <td class="num"><?php echo (int) $it['qty']; ?></td>
                <td class="num"><?php echo money($it['line_total']); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr><td colspan="5">Items</td><td class="num"><?php echo money($o['subtotal']); ?></td></tr>
            <tr><td colspan="5">Delivery</td><td class="num"><?php echo money($o['delivery_fee']); ?></td></tr>
            <tr><td colspan="5">Total</td><td class="num"><?php echo money($o['total']); ?></td></tr>
        </tfoot>
    </table></div>
    <div class="btn-row no-print" style="margin-top:12px"><button class="btn btn-sm" type="button" data-print>Print mixing sheet</button></div>
</div>
<?php require __DIR__ . '/../layout/admin_bottom.php'; ?>
