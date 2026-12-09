<?php
/**
 * product_edit.php — add or edit a product, including its tin prices.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../../core/core.php';
require_admin();
require_once __DIR__ . '/../../controllers/CatalogueController.php';

$cat = new CatalogueController();
$id = query_int('id');
$p = $id ? $cat->getProduct($id) : null;
if ($id && !$p) {
    flash('error', 'Product not found.');
    redirect(app_url('views/admin/products.php'));
}
$form = form_state();
$old = $form['old'];
$v = fn($k, $default = '') => $old[$k] ?? ($p[$k] ?? $default);
$prices = array_column($p ? $cat->productSizes($id) : [], 'price', 'size_id');
if (isset($old['sizes'])) {
    $prices = $old['sizes'];
}
$kind = $v('kind', 'paint');
$admin_nav = 'products';
$page_title = $p ? 'Edit ' . $p['name'] : 'Add product';
require __DIR__ . '/../layout/admin_top.php';
?>
<div class="breadcrumb"><a href="<?php echo e(app_url('views/admin/products.php')); ?>">Products</a> / <?php echo e($p['name'] ?? 'New'); ?></div>
<h1><?php echo e($page_title); ?></h1>
<form class="panel panel-white admin-form" action="<?php echo e(app_url('actions/admin/product_save.php')); ?>" method="post" enctype="multipart/form-data" novalidate data-validate>
    <?php echo csrf_field(); ?>
    <input type="hidden" name="product_id" value="<?php echo $id; ?>">
    <div class="form-grid">
        <div class="field span-2"><label for="name">Name</label><input id="name" name="name" data-rule="product_name" required maxlength="100" value="<?php echo e($v('name')); ?>"></div>
        <div class="field"><label for="cat_id">Category</label><select id="cat_id" name="cat_id">
            <?php foreach ($cat->categories() as $k): ?><option value="<?php echo (int) $k['cat_id']; ?>" <?php echo (int) $v('cat_id') === (int) $k['cat_id'] ? 'selected' : ''; ?>><?php echo e($k['name']); ?></option><?php endforeach; ?>
        </select></div>
        <div class="field"><label for="kind">Type</label><select id="kind" name="kind">
            <?php foreach (['paint' => 'Paint (sold by tin size)', 'tester' => 'Tester (one colour, fixed price)', 'item' => 'Item (fixed price)'] as $k => $label): ?>
                <option value="<?php echo $k; ?>" <?php echo $kind === $k ? 'selected' : ''; ?>><?php echo e($label); ?></option>
            <?php endforeach; ?>
        </select></div>
        <div class="field span-2"><label for="description">Description</label><textarea id="description" name="description" data-rule="?long_description" maxlength="1000"><?php echo e($v('description')); ?></textarea></div>
    </div>
    <fieldset class="panel" data-kind="paint" style="margin-bottom:14px">
        <legend class="eyebrow">Paint</legend>
        <div class="form-grid">
            <div class="field"><label for="surface">Use</label><select id="surface" name="surface">
                <?php foreach (['interior' => 'Interior', 'exterior' => 'Exterior', 'both' => 'Inside and outside'] as $k => $label): ?><option value="<?php echo $k; ?>" <?php echo $v('surface') === $k ? 'selected' : ''; ?>><?php echo $label; ?></option><?php endforeach; ?>
            </select></div>
            <div class="field"><label for="coverage">Coverage (m² per litre per coat)</label><input id="coverage" name="coverage" type="number" step="0.1" min="1" max="30" value="<?php echo e($v('coverage', '12')); ?>"></div>
            <div class="field span-2"><label class="check"><input type="checkbox" name="tintable" value="1" <?php echo $v('tintable', 1) ? 'checked' : ''; ?>> Mixed to any colour (otherwise sold in white only)</label></div>
        </div>
        <div class="label" style="font-weight:700;font-size:.88rem;margin-bottom:6px">Tin prices (Matt; other finishes are scaled on the Pricing page). Leave blank if not sold in that size.</div>
        <div class="form-grid">
            <?php foreach ($cat->tinSizes() as $s): ?>
                <div class="field"><label for="size-<?php echo (int) $s['size_id']; ?>"><?php echo e($s['label']); ?> tin (GH₵)</label>
                    <input id="size-<?php echo (int) $s['size_id']; ?>" type="number" step="0.01" min="0" name="sizes[<?php echo (int) $s['size_id']; ?>]" value="<?php echo e($prices[$s['size_id']] ?? ''); ?>"></div>
            <?php endforeach; ?>
        </div>
    </fieldset>
    <div class="field" data-kind="tester item"><label for="price">Price (GH₵)</label><input id="price" name="price" type="number" step="0.01" min="0" value="<?php echo e($v('price')); ?>"></div>
    <div class="field"><label for="image">Picture</label>
        <?php if ($p && $p['image']): ?><img class="thumb-sm" src="<?php echo e(product_image_url($p['image'])); ?>" alt="" style="margin-bottom:8px;width:80px;height:80px"><?php endif; ?>
        <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp"><div class="hint">JPG, PNG or WEBP up to 4 MB. Leave empty to keep the current picture.</div></div>
    <div class="field"><label class="check"><input type="checkbox" name="is_active" value="1" <?php echo $v('is_active', 1) ? 'checked' : ''; ?>> On sale (untick to hide it from the shop)</label></div>
    <button class="btn btn-primary" type="submit"><?php echo $p ? 'Save changes' : 'Add product'; ?></button>
    <?php if ($p): ?><a class="btn" href="<?php echo e(app_url('views/product.php?id=' . $id)); ?>" target="_blank">View in shop</a><?php endif; ?>
</form>
<script src="<?php echo e(app_url('js/admin.js')); ?>?v=1"></script>
<?php require __DIR__ . '/../layout/admin_bottom.php'; ?>
