<?php
/**
 * customers.php — who buys, and how much.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../../core/core.php';
require_admin();
require_once __DIR__ . '/../../controllers/CustomerController.php';

$type = query_str('type', '', 30);
$list = (new CustomerController())->listWithSpend($type);
$admin_nav = 'customers';
$page_title = 'Customers';
require __DIR__ . '/../layout/admin_top.php';
?>
<h1>Customers</h1>
<form class="filter-bar" method="get">
    <select name="type" aria-label="Customer type"><option value="">Everyone</option>
        <?php foreach (CUSTOMER_TYPES as $k => $label): ?><option value="<?php echo $k; ?>" <?php echo $type === $k ? 'selected' : ''; ?>><?php echo e($label); ?></option><?php endforeach; ?>
    </select>
    <button class="btn btn-sm" type="submit">Filter</button>
    <span class="muted small"><?php echo count($list); ?> customer<?php echo count($list) === 1 ? '' : 's'; ?></span>
</form>
<div class="table-wrap"><table class="table">
    <thead><tr><th>Name</th><th>Type</th><th>Contact</th><th>City</th><th>Joined</th><th class="num">Orders</th><th class="num">Spent</th></tr></thead>
    <tbody>
    <?php foreach ($list as $c): ?>
        <tr><td><strong><?php echo e($c['full_name']); ?></strong><?php echo (int) $c['user_role'] === 1 ? ' <span class="status status-ready">Staff</span>' : ''; ?><?php echo $c['company'] ? '<br><span class="muted small">' . e($c['company']) . '</span>' : ''; ?></td>
            <td><?php echo e(CUSTOMER_TYPES[$c['customer_type']] ?? ''); ?></td>
            <td class="small"><?php echo e($c['email']); ?><br><?php echo e($c['phone']); ?></td>
            <td><?php echo e($c['city']); ?></td>
            <td class="small"><?php echo e(date('j M Y', strtotime($c['created_at']))); ?></td>
            <td class="num"><?php echo (int) $c['orders']; ?></td>
            <td class="num"><?php echo money($c['spent']); ?></td></tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<?php require __DIR__ . '/../layout/admin_bottom.php'; ?>
