<?php
/**
 * request_photo.php — show a colour-match photo to staff, or to the
 * customer who sent it. The photos folder itself is closed to the web
 * (images/requests/.htaccess), since customers' photos are private.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../../core/core.php';
require_login();
require_once __DIR__ . '/../../controllers/RequestController.php';

$rc = new RequestController();
$id = query_int('id');
$req = is_admin() ? $rc->getById($id) : $rc->getForCustomer($id, $_SESSION['customer_id']);
if (!$req || !$req['photo']) {
    http_response_code(404);
    exit;
}
$file = __DIR__ . '/../../images/requests/' . basename($req['photo']);
$type = array_search(pathinfo($file, PATHINFO_EXTENSION), UPLOAD_IMAGE_TYPES, true);
if (!is_file($file) || !$type) {
    http_response_code(404);
    exit;
}
header('Content-Type: ' . $type);
header('Content-Length: ' . filesize($file));
header('Cache-Control: private, max-age=3600');
readfile($file);
