<?php
/**
 * security.php — the audit log: sign-ins, blocks, payments and staff changes.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../../core/core.php';
require_admin();

$filter = query_str('action', '', 30);
$groups = [
    ''         => 'Everything',
    'login'    => 'Sign-ins and sign-ups',
    'blocked'  => 'Blocked and refused',
    'payment'  => 'Payments',
    'staff'    => 'Staff changes',
];
$where = [
    'login'   => "a.action IN ('login','login_failed','register')",
    'blocked' => "a.action IN ('login_blocked','rate_limited','admin_denied','webhook_rejected','payment_mismatch')",
    'payment' => "a.action LIKE 'payment%'",
    'staff'   => "a.action LIKE 'staff:%'",
][$filter] ?? '1 = 1';
$rows = (new Database())->fetchAll(
    "SELECT a.*, c.full_name FROM sv_audit_log a LEFT JOIN sv_customers c ON c.customer_id = a.customer_id
      WHERE $where ORDER BY a.log_id DESC LIMIT 300"
);
$fails24 = (new Database())->fetchOne(
    "SELECT COUNT(*) AS n FROM sv_audit_log WHERE action IN ('login_failed','login_blocked') AND created_at > NOW() - INTERVAL 1 DAY"
)['n'];
$admin_nav = 'security';
$page_title = 'Security log';
require __DIR__ . '/../layout/admin_top.php';
?>
<h1>Security log</h1>
<p class="muted">Every sign-in, failed or blocked attempt, rate-limit block, refused admin access, confirmed payment and staff change. Last 300 events. <strong><?php echo (int) $fails24; ?></strong> failed or blocked sign-ins in the last 24 hours.</p>
<nav class="collection-nav">
    <?php foreach ($groups as $k => $label): ?><a href="?action=<?php echo e($k); ?>" class="<?php echo $filter === $k ? 'on' : ''; ?>"><?php echo e($label); ?></a><?php endforeach; ?>
</nav>
<div class="table-wrap"><table class="table">
    <thead><tr><th>When</th><th>Event</th><th>Detail</th><th>Who</th><th>IP</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
        <tr><td class="small"><?php echo e(date('j M, H:i:s', strtotime($r['created_at']))); ?></td>
            <td><strong><?php echo e($r['action']); ?></strong></td>
            <td class="small"><?php echo e($r['detail']); ?></td>
            <td class="small"><?php echo e($r['full_name'] ?? '–'); ?></td>
            <td class="small"><?php echo e($r['ip']); ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="5" class="muted">Nothing logged yet.</td></tr><?php endif; ?>
    </tbody>
</table></div>
<?php require __DIR__ . '/../layout/admin_bottom.php'; ?>
