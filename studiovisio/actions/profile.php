<?php
/**
 * profile.php — update the signed-in customer's details.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../core/core.php';
require_login();
require_once __DIR__ . '/../controllers/CustomerController.php';

$back = app_url('views/account/profile.php');
require_post_csrf($back);
$d = [];
foreach (['full_name', 'phone', 'city', 'address', 'customer_type', 'company'] as $f) {
    $d[$f] = input_str($_POST, $f);       // validated and cleaned by the controller
}
$r = (new CustomerController())->updateProfile($_SESSION['customer_id'], $d);
if (!$r['success']) {
    $_SESSION['form'] = ['old' => array_map(fn($v) => is_string($v) ? $v : '', $d), 'errors' => $r['errors']];
} else {
    flash('success', 'Your details are saved.');
}
redirect($back);
