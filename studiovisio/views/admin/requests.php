<?php
/**
 * requests.php — colour-match requests to work through.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../../core/core.php';
require_admin();
require_once __DIR__ . '/../../controllers/RequestController.php';

$status = query_str('status', '', 30);
$reqs = (new RequestController())->listAll($status);
$admin_nav = 'requests';
$page_title = 'Colour matches';
require __DIR__ . '/../layout/admin_top.php';
?>
<h1>Colour-match requests</h1>
<form class="filter-bar" method="get">
    <select name="status" aria-label="Status"><option value="">All</option>
        <?php foreach (RequestController::STATUSES as $k => $label): ?><option value="<?php echo $k; ?>" <?php echo $status === $k ? 'selected' : ''; ?>><?php echo e($label); ?></option><?php endforeach; ?>
    </select>
    <button class="btn btn-sm" type="submit">Filter</button>
</form>
<?php if (!$reqs): ?><div class="panel empty-state"><p>No requests.</p></div><?php endif; ?>
<?php foreach ($reqs as $r): $phone = preg_replace('/^0/', '233', preg_replace('/\D/', '', $r['phone'])); ?>
    <div class="panel panel-white">
        <div class="receipt-head">
            <div>
                <strong>#<?php echo (int) $r['request_id']; ?> · <?php echo e($r['full_name']); ?></strong>
                <span class="muted small"> · <?php echo e(CUSTOMER_TYPES[$r['customer_type']] ?? ''); ?> · <?php echo e(date('j M Y, H:i', strtotime($r['created_at']))); ?></span>
                <p style="margin:8px 0"><?php if ($r['target_hex']): ?><span class="dot" style="background:<?php echo e($r['target_hex']); ?>"></span><span class="small muted"><?php echo e(strtoupper($r['target_hex'])); ?></span> · <?php endif; ?><?php echo e($r['description']); ?></p>
                <div class="btn-row">
                    <?php if ($r['photo']): ?><a class="btn btn-sm" href="<?php echo e(app_url('actions/admin/request_photo.php?id=' . (int) $r['request_id'])); ?>" target="_blank">View photo</a><?php endif; ?>
                    <a class="btn btn-sm btn-whatsapp" target="_blank" rel="noopener" href="https://wa.me/<?php echo e($phone); ?>?text=<?php echo rawurlencode('Hello ' . explode(' ', $r['full_name'])[0] . ', this is the Studio Visio Design Studio about your colour match #' . $r['request_id'] . '. '); ?>">WhatsApp</a>
                    <a class="btn btn-sm" href="mailto:<?php echo e($r['email']); ?>">Email</a>
                </div>
            </div>
            <span class="status status-<?php echo e($r['status']); ?>"><?php echo e(RequestController::STATUSES[$r['status']]); ?></span>
        </div>
        <form class="form-grid" style="grid-template-columns:180px 1fr auto;margin-top:12px;align-items:end" action="<?php echo e(app_url('actions/admin/request_update.php')); ?>" method="post" novalidate data-validate>
            <?php echo csrf_field(); ?><input type="hidden" name="request_id" value="<?php echo (int) $r['request_id']; ?>">
            <div class="field"><label>Status</label><select name="status"><?php foreach (RequestController::STATUSES as $k => $label): ?><option value="<?php echo $k; ?>" <?php echo $r['status'] === $k ? 'selected' : ''; ?>><?php echo e($label); ?></option><?php endforeach; ?></select></div>
            <div class="field"><label>Note to the customer</label><input name="staff_note" data-rule="?note" maxlength="500" value="<?php echo e($r['staff_note']); ?>" placeholder="e.g. Matched as custom #4E7A5B. Order it as a custom colour in Silk."></div>
            <div class="field"><button class="btn btn-sm btn-primary" type="submit">Save</button></div>
        </form>
    </div>
<?php endforeach; ?>
<?php require __DIR__ . '/../layout/admin_bottom.php'; ?>
