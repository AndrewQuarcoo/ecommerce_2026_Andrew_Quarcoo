<?php
/**
 * colours.php — the colour card and its collections.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../../core/core.php';
require_admin();
require_once __DIR__ . '/../../controllers/CatalogueController.php';

$cat = new CatalogueController();
$collections = $cat->collections();
$colours = $cat->colours(0, '', false);
$edit = query_int('edit') ? $cat->getColour(query_int('edit')) : null;
$admin_nav = 'colours';
$page_title = 'Colours';
require __DIR__ . '/../layout/admin_top.php';
?>
<h1>Colour card</h1>
<form class="panel panel-white" action="<?php echo e(app_url('actions/admin/colour_save.php')); ?>" method="post" id="colour-form" novalidate data-validate>
    <h2><?php echo $edit ? 'Edit ' . e($edit['name']) : 'Add a colour'; ?></h2>
    <?php echo csrf_field(); ?>
    <input type="hidden" name="colour_id" value="<?php echo (int) ($edit['colour_id'] ?? 0); ?>">
    <div class="form-grid" style="grid-template-columns:110px 1fr 1fr 90px">
        <div class="field"><label for="code">Code</label><input id="code" name="code" required placeholder="SV-406" value="<?php echo e($edit['code'] ?? ''); ?>"></div>
        <div class="field"><label for="cname">Name</label><input id="cname" name="name" data-rule="label" data-rule="label" required maxlength="60" value="<?php echo e($edit['name'] ?? ''); ?>"></div>
        <div class="field"><label for="collection_id">Collection</label><select id="collection_id" name="collection_id">
            <?php foreach ($collections as $k): ?><option value="<?php echo (int) $k['collection_id']; ?>" <?php echo (int) ($edit['collection_id'] ?? 0) === (int) $k['collection_id'] ? 'selected' : ''; ?>><?php echo e($k['name']); ?></option><?php endforeach; ?>
        </select></div>
        <div class="field"><label for="hex">Colour</label><input id="hex" type="color" name="hex" value="<?php echo e($edit['hex'] ?? '#c27a55'); ?>"></div>
        <div class="field" style="grid-column:1 / -1"><label for="cdesc">Description (optional)</label><input id="cdesc" name="description" data-rule="?description" maxlength="255" value="<?php echo e($edit['description'] ?? ''); ?>"></div>
    </div>
    <label class="check" style="margin-bottom:12px"><input type="checkbox" name="is_active" value="1" <?php echo ($edit['is_active'] ?? 1) ? 'checked' : ''; ?>> On the card (untick to retire it; past orders keep it)</label>
    <div class="btn-row"><button class="btn btn-primary" type="submit"><?php echo $edit ? 'Save colour' : 'Add colour'; ?></button>
        <?php if ($edit): ?><a class="btn" href="<?php echo e(app_url('views/admin/colours.php')); ?>">Cancel</a><?php endif; ?></div>
</form>

<div class="table-wrap" style="margin-top:16px"><table class="table">
    <thead><tr><th>Colour</th><th>Code</th><th>Collection</th><th>Hex</th><th>On card</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($colours as $c): ?>
        <tr><td><span class="dot" style="background:<?php echo e($c['hex']); ?>"></span><?php echo e($c['name']); ?></td><td><?php echo e($c['code']); ?></td>
            <td><?php echo e($c['collection']); ?></td><td class="small"><?php echo e(strtoupper($c['hex'])); ?></td>
            <td><?php echo $c['is_active'] ? 'Yes' : '<span class="muted">Retired</span>'; ?></td>
            <td><a class="btn btn-sm" href="?edit=<?php echo (int) $c['colour_id']; ?>#colour-form">Edit</a></td></tr>
    <?php endforeach; ?>
    </tbody>
</table></div>

<h2 id="collections" style="margin-top:28px">Collections</h2>
<div class="table-wrap"><table class="table">
    <thead><tr><th>Name</th><th>Description</th><th>Order</th><th>Colours</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($collections as $k): $f = 'coll-' . (int) $k['collection_id']; ?>
        <tr>
            <td><input form="<?php echo $f; ?>" name="name" data-rule="label" value="<?php echo e($k['name']); ?>" maxlength="60" aria-label="Name"></td>
            <td><input form="<?php echo $f; ?>" name="description" data-rule="?description" value="<?php echo e($k['description']); ?>" maxlength="255" aria-label="Description"></td>
            <td style="width:90px"><input form="<?php echo $f; ?>" type="number" name="sort_order" value="<?php echo (int) $k['sort_order']; ?>" aria-label="Order"></td>
            <td><?php echo (int) $k['colours']; ?></td>
            <td style="white-space:nowrap"><form id="<?php echo $f; ?>" action="<?php echo e(app_url('actions/admin/collection_save.php')); ?>" method="post" novalidate data-validate>
                <?php echo csrf_field(); ?><input type="hidden" name="collection_id" value="<?php echo (int) $k['collection_id']; ?>">
                <button class="btn btn-sm" type="submit">Save</button>
                <?php if (!$k['colours']): ?><button class="btn btn-sm btn-ghost" type="submit" name="delete" value="1" data-confirm="Click again to delete">Delete</button><?php endif; ?>
            </form></td>
        </tr>
    <?php endforeach; ?>
        <tr>
            <td><input form="coll-new" name="name" data-rule="label" placeholder="New collection" maxlength="60" aria-label="New collection name"></td>
            <td><input form="coll-new" name="description" data-rule="?description" maxlength="255" aria-label="Description"></td>
            <td><input form="coll-new" type="number" name="sort_order" value="<?php echo count($collections) + 1; ?>" aria-label="Order"></td>
            <td></td>
            <td><form id="coll-new" action="<?php echo e(app_url('actions/admin/collection_save.php')); ?>" method="post" novalidate data-validate><?php echo csrf_field(); ?><button class="btn btn-sm btn-primary" type="submit">Add</button></form></td>
        </tr>
    </tbody>
</table></div>
<?php require __DIR__ . '/../layout/admin_bottom.php'; ?>
