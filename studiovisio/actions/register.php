<?php
/**
 * register.php — create a customer account, then sign them in.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../core/core.php';
require_once __DIR__ . '/../controllers/CustomerController.php';

$back = app_url('views/register.php');
require_post_csrf($back);

if (!throttle('register_ip', client_ip(), 5, 3600)) {
    flash('error', 'Too many sign-ups from your connection. Please try again in an hour.');
    redirect($back);
}

// Raw values; CustomerController cleans and validates every one of them
// (core/validate.php). Passwords are never trimmed.
$fields = ['full_name', 'email', 'phone', 'city', 'address', 'customer_type', 'company', 'password', 'password2'];
$d = [];
foreach ($fields as $f) {
    $d[$f] = input_str($_POST, $f);
}

$cc = new CustomerController();
$r = $cc->register($d);
if (!$r['success']) {
    unset($d['password'], $d['password2']);
    $_SESSION['form'] = ['old' => array_map(fn($v) => is_string($v) ? $v : '', $d), 'errors' => $r['errors']];
    redirect($back);
}
$cc->startSession($r['customer']);
audit('register', $r['customer']['email']);
flash('success', 'Welcome to Studio Visio, ' . explode(' ', $r['customer']['full_name'])[0] . '!');
$to = $_SESSION['redirect_after_login'] ?? '';
unset($_SESSION['redirect_after_login']);
redirect(is_safe_local_url($to) ? $to : app_url('index.php'));
