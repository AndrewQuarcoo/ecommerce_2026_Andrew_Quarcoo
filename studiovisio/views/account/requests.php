<?php
/**
 * requests.php — the customer's colour-match requests and their progress.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../../core/core.php';
require_login();
require_once __DIR__ . '/../../controllers/RequestController.php';

$reqs = (new RequestController())->byCustomer($_SESSION['customer_id']);
$page_title = 'Colour matches';
require __DIR__ . '/../layout/header.php';
?>
<div class="wrap page" style="max-width:900px">
    <div class="page-head"><h1>Colour matches</h1><p>Colours you have asked the Design Studio to match. When one is ready, we send you its code to order.</p></div>
    <?php require __DIR__ . '/../layout/flash.php'; ?>
    <?php if (!$reqs): ?>
        <div class="panel empty-state"><h2>No requests yet</h2><p>Have a fabric, tile or photo you love? We will mix paint to match it.</p>
            <a class="btn btn-primary" href="<?php echo e(app_url('views/studio.php#match')); ?>">Request a colour match</a></div>
    <?php endif; ?>
    <?php foreach ($reqs as $r): ?>
        <div class="panel panel-white">
            <div class="receipt-head">
                <div>
                    <strong>Request #<?php echo (int) $r['request_id']; ?></strong> · <span class="muted small"><?php echo e(date('j M Y', strtotime($r['created_at']))); ?></span>
                    <p style="margin:8px 0 0"><?php if ($r['target_hex']): ?><span class="dot" style="background:<?php echo e($r['target_hex']); ?>"></span><?php endif; ?><?php echo e($r['description']); ?></p>
                    <?php if ($r['staff_note']): ?><p class="small" style="margin-top:8px"><strong>From the studio:</strong> <?php echo e($r['staff_note']); ?></p><?php endif; ?>
                </div>
                <div style="text-align:right">
                    <span class="status status-<?php echo e($r['status']); ?>"><?php echo e(RequestController::STATUSES[$r['status']]); ?></span>
                    <?php if ($r['photo']): ?><br><a class="small" href="<?php echo e(app_url('actions/admin/request_photo.php?id=' . (int) $r['request_id'])); ?>" target="_blank">Your photo</a><?php endif; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?php require __DIR__ . '/../layout/footer.php'; ?>
