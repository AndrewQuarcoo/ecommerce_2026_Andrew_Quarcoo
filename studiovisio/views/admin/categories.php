<?php
/**
 * categories.php — product categories.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../../core/core.php';
require_admin();
require_once __DIR__ . '/../../controllers/CatalogueController.php';

$cats = (new CatalogueController())->categories();
$admin_nav = 'categories';
$page_title = 'Categories';
require __DIR__ . '/../layout/admin_top.php';
?>
<h1>Categories</h1>
<p class="muted">The shop's sections. A category with products in it cannot be deleted; move its products first.</p>
<div class="table-wrap"><table class="table">
    <thead><tr><th>Name</th><th>Description</th><th>Order</th><th>Products</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($cats as $k): $f = 'cat-' . (int) $k['cat_id']; ?>
        <tr>
            <td><input form="<?php echo $f; ?>" name="name" data-rule="label" value="<?php echo e($k['name']); ?>" maxlength="60" aria-label="Name"></td>
            <td><input form="<?php echo $f; ?>" name="description" data-rule="?description" value="<?php echo e($k['description']); ?>" maxlength="255" aria-label="Description"></td>
            <td style="width:90px"><input form="<?php echo $f; ?>" type="number" name="sort_order" value="<?php echo (int) $k['sort_order']; ?>" aria-label="Order"></td>
            <td><?php echo (int) $k['products']; ?></td>
            <td style="white-space:nowrap"><form id="<?php echo $f; ?>" action="<?php echo e(app_url('actions/admin/category_save.php')); ?>" method="post" novalidate data-validate>
                <?php echo csrf_field(); ?><input type="hidden" name="cat_id" value="<?php echo (int) $k['cat_id']; ?>">
                <button class="btn btn-sm" type="submit">Save</button>
                <button class="btn btn-sm btn-ghost" type="submit" name="delete" value="1" data-confirm="Click again to delete">Delete</button>
            </form></td>
        </tr>
    <?php endforeach; ?>
        <tr>
            <td><input form="cat-new" name="name" data-rule="label" placeholder="New category" maxlength="60" aria-label="New category name"></td>
            <td><input form="cat-new" name="description" data-rule="?description" maxlength="255" aria-label="Description"></td>
            <td><input form="cat-new" type="number" name="sort_order" value="<?php echo count($cats) + 1; ?>" aria-label="Order"></td>
            <td></td>
            <td><form id="cat-new" action="<?php echo e(app_url('actions/admin/category_save.php')); ?>" method="post" novalidate data-validate><?php echo csrf_field(); ?><button class="btn btn-sm btn-primary" type="submit">Add</button></form></td>
        </tr>
    </tbody>
</table></div>
<?php require __DIR__ . '/../layout/admin_bottom.php'; ?>
