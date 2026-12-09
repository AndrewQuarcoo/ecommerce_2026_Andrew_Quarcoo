<?php
/**
 * product_save.php — add or edit a product, its tin prices and its picture.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../../core/core.php';
$id = input_int($_POST, 'product_id', 0) ?? 0;
$back = app_url('views/admin/product_edit.php' . ($id ? '?id=' . $id : ''));
require __DIR__ . '/_guard.php';
require_once __DIR__ . '/../../controllers/CatalogueController.php';

$d = [];
foreach (['cat_id', 'name', 'kind', 'surface', 'coverage', 'price', 'description'] as $f) {
    $d[$f] = input_str($_POST, $f);       // raw; cleaned and checked in the controller
}
$d['tintable']  = !empty($_POST['tintable']);
$d['is_active'] = !empty($_POST['is_active']);
$sizes = is_array($_POST['sizes'] ?? null) ? $_POST['sizes'] : [];

$r = (new CatalogueController())->saveProduct($id, $d, $sizes, $_FILES['image'] ?? null);
if (!$r['success']) {
    $old = array_map(fn($v) => is_string($v) ? $v : '', array_diff_key($d, ['tintable' => 1, 'is_active' => 1]));
    $_SESSION['form'] = ['old' => $old + ['tintable' => $d['tintable'], 'is_active' => $d['is_active'],
                                           'sizes' => array_map(fn($v) => is_string($v) ? $v : '', $sizes)]];
    flash('error', $r['error']);
    redirect($back);
}
flash('success', $id ? 'Product updated.' : 'Product added.');
redirect(app_url('views/admin/product_edit.php?id=' . (int) $r['id']));
