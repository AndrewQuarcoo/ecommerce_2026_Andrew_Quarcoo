<?php
/**
 * collection_save.php — add, rename or delete a colour collection.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../../core/core.php';
$back = app_url('views/admin/colours.php#collections');
require __DIR__ . '/_guard.php';
require_once __DIR__ . '/../../controllers/CatalogueController.php';

$cc = new CatalogueController();
$id = input_int($_POST, 'collection_id', 0) ?? 0;
if (!empty($_POST['delete'])) {
    done($cc->deleteCollection($id), 'Collection deleted.', $back);
}
done($cc->saveCollection($id, input_str($_POST, 'name'), input_str($_POST, 'description'),
                         input_str($_POST, 'sort_order')), 'Collection saved.', $back);
