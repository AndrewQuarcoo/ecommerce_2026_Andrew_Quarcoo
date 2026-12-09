<?php
/**
 * orders.php — every order, filterable by status, with quick status changes.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../../core/core.php';
require_admin();
require_once __DIR__ . '/../../controllers/OrderController.php';

$status = query_str('status', '', 30);
$q = query_str('q');
$orders = (new OrderController())->listAll($status, $q);
$self = app_url('views/admin/orders.php') . '?' . http_build_query(array_filter(['status' => $status, 'q' => $q]));
$admin_nav = 'orders';
$page_title = 'Orders';
require __DIR__ . '/../layout/admin_top.php';
?>
<h1>Orders</h1>
<form class="filter-bar" method="get">
    <select name="status" aria-label="Status">
        <option value="">All paid orders</option>
        <?php foreach (ORDER_STATUSES as $k => $label): ?><option value="<?php echo $k; ?>" <?php echo $status === $k ? 'selected' : ''; ?>><?php echo e($label); ?></option><?php endforeach; ?>
    </select>
    <input type="search" name="q" value="<?php echo e($q); ?>" placeholder="Invoice, name, email or phone">
    <button class="btn btn-sm" type="submit">Filter</button>
</form>
<?php if (!$orders): ?><div class="panel empty-state"><p>No orders match.</p></div><?php else: ?>
<div class="table-wrap"><table class="table">
    <thead><tr><th>Invoice</th><th>Date</th><th>Customer</th><th>Items</th><th>How</th><th>Paid by</th><th class="num">Total</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($orders as $o): ?>
        <tr>
            <td><a href="<?php echo e(app_url('views/admin/order.php?id=' . (int) $o['order_id'])); ?>"><strong><?php echo e($o['invoice_no'] ?: $o['reference']); ?></strong></a></td>
            <td class="small"><?php echo e(date('j M, H:i', strtotime($o['paid_at'] ?? $o['created_at']))); ?></td>
            <td><?php echo e($o['full_name']); ?><br><span class="muted small"><?php echo e($o['contact_phone']); ?></span></td>
            <td><?php echo (int) $o['items']; ?></td>
            <td><?php echo $o['fulfilment'] === 'pickup' ? 'Collect' : 'Delivery'; ?></td>
            <td class="small"><?php echo $o['channel'] ? e($o['channel'] === 'mobile_money' ? 'MoMo' : ucfirst($o['channel'])) : '–'; ?></td>
            <td class="num"><?php echo money($o['total']); ?></td>
            <td>
                <?php if ($o['status'] === 'pending'): echo status_badge('pending'); else: ?>
                <form class="inline-form" action="<?php echo e(app_url('actions/admin/order_status.php')); ?>" method="post">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="order_id" value="<?php echo (int) $o['order_id']; ?>">
                    <input type="hidden" name="back" value="<?php echo e($self); ?>">
                    <select name="status" aria-label="Status">
                        <?php foreach (ORDER_STATUSES as $k => $label): if ($k === 'pending') continue; ?><option value="<?php echo $k; ?>" <?php echo $o['status'] === $k ? 'selected' : ''; ?>><?php echo e($label); ?></option><?php endforeach; ?>
                    </select>
                    <button class="btn btn-sm" type="submit">Save</button>
                </form>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<?php endif; ?>
<?php require __DIR__ . '/../layout/admin_bottom.php'; ?>
