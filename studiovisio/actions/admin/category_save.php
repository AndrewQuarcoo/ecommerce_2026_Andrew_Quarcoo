<?php
/**
 * category_save.php — add, rename or delete a product category.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../../core/core.php';
$back = app_url('views/admin/categories.php');
require __DIR__ . '/_guard.php';
require_once __DIR__ . '/../../controllers/CatalogueController.php';

$cc = new CatalogueController();
$id = input_int($_POST, 'cat_id', 0) ?? 0;
if (!empty($_POST['delete'])) {
    done($cc->deleteCategory($id), 'Category deleted.', $back);
}
done($cc->saveCategory($id, input_str($_POST, 'name'), input_str($_POST, 'description'),
                       input_str($_POST, 'sort_order')), 'Category saved.', $back);
