<?php
/**
 * products.php — every product, active or not.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../../core/core.php';
require_admin();
require_once __DIR__ . '/../../controllers/CatalogueController.php';

$cat = new CatalogueController();
$products = $cat->products(0, '', false);
$admin_nav = 'products';
$page_title = 'Products';
require __DIR__ . '/../layout/admin_top.php';
?>
<div class="section-head"><h1 style="margin:0">Products</h1><a class="btn btn-primary btn-sm" href="<?php echo e(app_url('views/admin/product_edit.php')); ?>">+ Add product</a></div>
<div class="table-wrap"><table class="table">
    <thead><tr><th></th><th>Name</th><th>Category</th><th>Type</th><th class="num">Price</th><th>On sale</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($products as $p): ?>
        <tr>
            <td><img class="thumb-sm" src="<?php echo e(product_image_url($p['image'])); ?>" alt=""></td>
            <td><strong><?php echo e($p['name']); ?></strong></td>
            <td><?php echo e($p['category']); ?></td>
            <td><?php echo e(['paint' => $p['tintable'] ? 'Paint (tinted)' : 'Paint (white)', 'tester' => 'Tester', 'item' => 'Item'][$p['kind']]); ?></td>
            <td class="num"><?php echo $p['from_price'] !== null ? ($p['kind'] === 'paint' ? 'from ' : '') . money($p['from_price']) : '<span class="muted">no prices</span>'; ?></td>
            <td><?php echo $p['is_active'] ? 'Yes' : '<span class="muted">Hidden</span>'; ?></td>
            <td><a class="btn btn-sm" href="<?php echo e(app_url('views/admin/product_edit.php?id=' . (int) $p['product_id'])); ?>">Edit</a></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<?php require __DIR__ . '/../layout/admin_bottom.php'; ?>
