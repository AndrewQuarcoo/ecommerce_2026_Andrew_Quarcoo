<?php
/**
 * colour_request.php — ask the Design Studio to match a colour (optional photo).
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../core/core.php';
require_login();
require_once __DIR__ . '/../controllers/RequestController.php';

$back = app_url('views/studio.php#match');
require_post_csrf($back);
if (!throttle('colour_request', (string) $_SESSION['customer_id'], 10, 86400)) {
    flash('error', 'You have sent a lot of requests today. Please WhatsApp the studio instead.');
    redirect($back);
}
$r = (new RequestController())->create(
    $_SESSION['customer_id'],
    !empty($_POST['use_hex']) ? input_str($_POST, 'target_hex') : '',
    input_str($_POST, 'description'),
    $_FILES['photo'] ?? null
);
if (!$r['success']) {
    flash('error', $r['error']);
    $_SESSION['form'] = ['old' => ['description' => input_str($_POST, 'description') ?? '']];
    redirect($back);
}
flash('success', 'Request received. The Design Studio will match your colour and contact you, usually within one working day.');
redirect(app_url('views/account/requests.php'));
