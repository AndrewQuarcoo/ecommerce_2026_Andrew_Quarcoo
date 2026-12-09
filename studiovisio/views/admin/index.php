<?php
/**
 * index.php — the Design Studio dashboard: sales, what to mix, what sells.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../../core/core.php';
require_admin();
require_once __DIR__ . '/../../controllers/OrderController.php';

$d = (new OrderController())->dashboard();
$t = $d['totals'];
$maxDay = max(1, max(array_column($d['daily'], 'revenue')));
$typeTotal = max(1, array_sum(array_column($d['types'], 'revenue')));
$chanTotal = max(1, array_sum(array_column($d['channels'], 'amount')));
$admin_nav = 'dashboard';
$page_title = 'Studio dashboard';
require __DIR__ . '/../layout/admin_top.php';
?>
<h1>Studio dashboard</h1>
<div class="stats">
    <div class="stat"><span>Revenue</span><strong><?php echo money($t['revenue']); ?></strong></div>
    <div class="stat"><span>Paid orders</span><strong><?php echo (int) $t['orders']; ?></strong></div>
    <div class="stat"><span>Average order</span><strong><?php echo money($t['average']); ?></strong></div>
    <div class="stat"><span>Paint sold</span><strong><?php echo number_format((float) $t['litres'], 0); ?> L</strong></div>
</div>
<?php if ($t['to_fulfil'] > 0): ?>
    <p class="notice"><strong><?php echo (int) $t['to_fulfil']; ?> order<?php echo $t['to_fulfil'] > 1 ? 's' : ''; ?> to mix or send.</strong> <a href="<?php echo e(app_url('views/admin/orders.php?status=paid')); ?>">Open the queue</a></p>
<?php endif; ?>
<div class="grid-2" style="margin-top:16px">
    <div class="panel panel-white">
        <h2>Sales, last 14 days</h2>
        <div class="bars" role="img" aria-label="Revenue per day for the last 14 days">
            <?php foreach ($d['daily'] as $day): ?>
                <div title="<?php echo e(date('j M', strtotime($day['d'])) . ': ' . money($day['revenue']) . ', ' . $day['orders'] . ' orders'); ?>">
                    <i style="height:<?php echo round(100 * $day['revenue'] / $maxDay, 1); ?>%"></i><span><?php echo e(date('j', strtotime($day['d']))); ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="panel panel-white">
        <h2>Top colours by litres</h2>
        <?php if (!$d['colours']): ?><p class="muted">No sales yet.</p><?php endif; ?>
        <?php foreach ($d['colours'] as $c): ?>
            <div class="summary-row"><span><span class="dot" style="background:<?php echo e($c['hex']); ?>"></span><?php echo e($c['colour_name']); ?> <span class="muted small"><?php echo e($c['colour_code']); ?></span></span><span><?php echo number_format((float) $c['litres'], 1); ?> L</span></div>
        <?php endforeach; ?>
    </div>
    <div class="panel panel-white">
        <h2>Who is buying</h2>
        <?php if (!$d['types']): ?><p class="muted">No sales yet.</p><?php endif; ?>
        <?php foreach ($d['types'] as $r): ?>
            <div class="meter"><span class="meter-label"><?php echo e(CUSTOMER_TYPES[$r['customer_type']] ?? $r['customer_type']); ?></span><span class="meter-bar"><i style="width:<?php echo round(100 * $r['revenue'] / $typeTotal); ?>%"></i></span><span class="meter-val"><?php echo money($r['revenue']); ?></span></div>
        <?php endforeach; ?>
    </div>
    <div class="panel panel-white">
        <h2>How they pay</h2>
        <?php if (!$d['channels']): ?><p class="muted">No payments yet.</p><?php endif; ?>
        <?php foreach ($d['channels'] as $r): ?>
            <div class="meter"><span class="meter-label"><?php echo e($r['channel'] === 'mobile_money' ? 'Mobile Money' : ucfirst(str_replace('_', ' ', $r['channel']))); ?> (<?php echo (int) $r['payments']; ?>)</span><span class="meter-bar"><i style="width:<?php echo round(100 * $r['amount'] / $chanTotal); ?>%"></i></span><span class="meter-val"><?php echo money($r['amount']); ?></span></div>
        <?php endforeach; ?>
    </div>
</div>
<div class="panel panel-white" style="margin-top:16px">
    <div class="section-head" style="margin-bottom:8px"><h2 style="margin:0">Latest orders</h2><a class="btn btn-sm" href="<?php echo e(app_url('views/admin/orders.php')); ?>">All orders</a></div>
    <?php if (!$d['recent']): ?><p class="muted">No orders yet.</p><?php else: ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Invoice</th><th>Customer</th><th>How</th><th>Status</th><th class="num">Total</th></tr></thead>
        <tbody>
        <?php foreach ($d['recent'] as $o): ?>
            <tr><td><a href="<?php echo e(app_url('views/admin/order.php?id=' . (int) $o['order_id'])); ?>"><?php echo e($o['invoice_no']); ?></a></td>
                <td><?php echo e($o['full_name']); ?> <span class="muted small"><?php echo e(CUSTOMER_TYPES[$o['customer_type']] ?? ''); ?></span></td>
                <td><?php echo $o['fulfilment'] === 'pickup' ? 'Collect' : 'Delivery'; ?></td>
                <td><?php echo status_badge($o['status']); ?></td>
                <td class="num"><?php echo money($o['total']); ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/../layout/admin_bottom.php'; ?>
