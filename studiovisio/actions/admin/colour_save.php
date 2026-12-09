<?php
/**
 * colour_save.php — add or edit a colour on the card.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../../core/core.php';
$back = app_url('views/admin/colours.php');
require __DIR__ . '/_guard.php';
require_once __DIR__ . '/../../controllers/CatalogueController.php';

$id = input_int($_POST, 'colour_id', 0) ?? 0;
$r = (new CatalogueController())->saveColour($id, [          // raw values; checked in the controller
    'code' => input_str($_POST, 'code'), 'name' => input_str($_POST, 'name'),
    'hex' => input_str($_POST, 'hex'), 'collection_id' => input_int($_POST, 'collection_id', 1),
    'description' => input_str($_POST, 'description'), 'is_active' => !empty($_POST['is_active']),
]);
if (!$r['success'] && $id) {
    $back .= '?edit=' . $id;
}
done($r, $id ? 'Colour updated.' : 'Colour added to the card.', $back);
