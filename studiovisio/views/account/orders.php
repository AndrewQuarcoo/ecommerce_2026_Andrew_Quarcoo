<?php
/**
 * orders.php — the signed-in customer's orders.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../../core/core.php';
require_login();
require_once __DIR__ . '/../../controllers/OrderController.php';
require_once __DIR__ . '/../layout/helpers.php';

$oc = new OrderController();
$orders = $oc->byCustomer($_SESSION['customer_id']);
$unpaid = array_filter($oc->byCustomer($_SESSION['customer_id'], false),
                       fn($o) => strtotime($o['created_at']) > time() - 2 * 86400);
$page_title = 'My orders';
require __DIR__ . '/../layout/header.php';
?>
<div class="wrap page">
    <div class="page-head"><h1>My orders</h1></div>
    <?php require __DIR__ . '/../layout/flash.php'; ?>
    <?php if (!$orders && !$unpaid): ?>
        <div class="panel empty-state"><h2>No orders yet</h2><p>When you buy paint, your receipts and delivery progress appear here.</p>
            <a class="btn btn-primary" href="<?php echo e(app_url('views/colours.php')); ?>">Find a colour</a></div>
    <?php endif; ?>
    <?php if ($orders): ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Invoice</th><th>Date</th><th>Items</th><th>How</th><th>Status</th><th class="num">Total</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($orders as $o): ?>
            <tr>
                <td><strong><?php echo e($o['invoice_no']); ?></strong></td>
                <td><?php echo e(date('j M Y', strtotime($o['paid_at'] ?? $o['created_at']))); ?></td>
                <td><?php echo (int) $o['items']; ?></td>
                <td><?php echo $o['fulfilment'] === 'pickup' ? 'Collect' : 'Delivery'; ?></td>
                <td><?php echo status_badge($o['status']); ?></td>
                <td class="num"><?php echo money($o['total']); ?></td>
                <td><a class="btn btn-sm" href="<?php echo e(app_url('views/account/order.php?id=' . (int) $o['order_id'])); ?>">View</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
    <?php if ($unpaid): ?>
        <h2 style="margin-top:30px">Unfinished payments</h2>
        <p class="muted">Payments you started in the last two days but we have not seen complete. If you approved a Mobile Money prompt, open it and press “Check payment”.</p>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Reference</th><th>Started</th><th class="num">Total</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($unpaid as $o): ?>
                <tr><td><?php echo e($o['reference']); ?></td><td><?php echo e(date('j M, H:i', strtotime($o['created_at']))); ?></td>
                    <td class="num"><?php echo money($o['total']); ?></td>
                    <td><a class="btn btn-sm" href="<?php echo e(app_url('views/account/order.php?id=' . (int) $o['order_id'])); ?>">Open</a></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/../layout/footer.php'; ?>
