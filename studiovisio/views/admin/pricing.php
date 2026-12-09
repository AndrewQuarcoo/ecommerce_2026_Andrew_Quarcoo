<?php
/**
 * pricing.php — finish multipliers, tin sizes, delivery, contact details.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../../core/core.php';
require_admin();
require_once __DIR__ . '/../../controllers/CatalogueController.php';

$cat = new CatalogueController();
$s = $cat->settings();
$admin_nav = 'pricing';
$page_title = 'Pricing & settings';
require __DIR__ . '/../layout/admin_top.php';
?>
<h1>Pricing &amp; settings</h1>
<form class="admin-form" action="<?php echo e(app_url('actions/admin/pricing_save.php')); ?>" method="post" novalidate data-validate>
    <?php echo csrf_field(); ?>
    <div class="panel panel-white">
        <h2>Finishes</h2>
        <p class="muted small">Each paint's tin prices are for Matt. A finish multiplies them: 1.15 makes Silk 15% dearer. The visualiser also renders each finish's sheen.</p>
        <?php foreach ($cat->finishes() as $f): ?>
            <div class="form-grid" style="grid-template-columns:110px 120px 1fr">
                <div class="field"><label><?php echo e($f['name']); ?></label></div>
                <div class="field"><input type="number" step="0.01" min="0.5" max="3" name="finish[<?php echo (int) $f['finish_id']; ?>][multiplier]" value="<?php echo e($f['multiplier']); ?>" aria-label="<?php echo e($f['name']); ?> multiplier"></div>
                <div class="field"><input name="finish[<?php echo (int) $f['finish_id']; ?>][description]" data-rule="?description" value="<?php echo e($f['description']); ?>" maxlength="255" aria-label="<?php echo e($f['name']); ?> description"></div>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="panel panel-white">
        <h2>Tin sizes</h2>
        <p class="muted small">Sizes the shop stocks: <?php echo e(implode(', ', array_column($cat->tinSizes(), 'label'))); ?>. Set each paint's price per size on its product page. The calculator always picks the cheapest mix.</p>
        <div class="field" style="max-width:240px"><label for="new_litres">Add a size (whole litres)</label><input id="new_litres" type="number" name="new_litres" min="1" max="200" step="1" placeholder="e.g. 10"></div>
    </div>
    <div class="panel panel-white">
        <h2>Delivery</h2>
        <div class="form-grid">
            <div class="field"><label for="delivery_fee">Delivery fee (GH₵)</label><input id="delivery_fee" type="number" step="0.01" min="0" name="setting[delivery_fee]" value="<?php echo e($s['delivery_fee'] ?? '0'); ?>"></div>
            <div class="field"><label for="free_over">Free delivery over (GH₵, 0 = never)</label><input id="free_over" type="number" step="0.01" min="0" name="setting[free_delivery_over]" value="<?php echo e($s['free_delivery_over'] ?? '0'); ?>"></div>
        </div>
    </div>
    <div class="panel panel-white">
        <h2>Studio contact</h2>
        <div class="form-grid">
            <div class="field"><label for="studio_phone">Phone (shown to customers)</label><input id="studio_phone" name="setting[studio_phone]" data-rule="phone" value="<?php echo e($s['studio_phone'] ?? ''); ?>"></div>
            <div class="field"><label for="whatsapp">WhatsApp number (international, digits only)</label><input id="whatsapp" name="setting[whatsapp_number]" value="<?php echo e($s['whatsapp_number'] ?? ''); ?>" placeholder="233241234567"></div>
            <div class="field span-2"><label for="studio_address">Studio address</label><input id="studio_address" name="setting[studio_address]" data-rule="address" value="<?php echo e($s['studio_address'] ?? ''); ?>"></div>
            <div class="field span-2"><label for="studio_hours">Opening hours</label><input id="studio_hours" name="setting[studio_hours]" data-rule="?hours" value="<?php echo e($s['studio_hours'] ?? ''); ?>"></div>
        </div>
    </div>
    <button class="btn btn-primary" type="submit" style="margin-top:14px">Save</button>
</form>
<?php require __DIR__ . '/../layout/admin_bottom.php'; ?>
