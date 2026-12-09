<?php
/**
 * request_update.php — update a colour-match request's status and note.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../../core/core.php';
$back = app_url('views/admin/requests.php');
require __DIR__ . '/_guard.php';
require_once __DIR__ . '/../../controllers/RequestController.php';

done((new RequestController())->update(input_int($_POST, 'request_id', 1) ?? 0, input_str($_POST, 'status'),
                                       input_str($_POST, 'staff_note')), 'Request updated.', $back);
