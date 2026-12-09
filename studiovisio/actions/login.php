<?php
/**
 * login.php — sign in, carrying the guest cart over.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../core/core.php';
require_once __DIR__ . '/../controllers/CustomerController.php';

$back = app_url('views/login.php');
require_post_csrf($back);

$email = clean_text(input_str($_POST, 'email')) ?? '';
$ip = client_ip();
$account = strtolower($email);

// Brute-force limits: 30 tries per IP per 15 minutes; 5 failures per email
// from one IP per 15 minutes; 20 failures per email from anywhere per hour
// (a spread-out attack on one account).
$blocked = !throttle('login_ip', $ip, 30, 900)
        || throttle_count('login_fail', "$account|$ip", 900) >= 5
        || throttle_count('login_acct', $account, 3600) >= 20;
if ($blocked) {
    audit('login_blocked', $account);
    $_SESSION['form'] = ['old' => ['email' => $email],
                         'errors' => ['email' => 'Too many sign-in attempts. Please wait 15 minutes and try again.']];
    redirect($back);
}

$cc = new CustomerController();
$r = $cc->login($email, input_str($_POST, 'password') ?? '');
if (!$r['success']) {
    throttle_hit('login_fail', "$account|$ip", 900);
    throttle_hit('login_acct', $account, 3600);
    audit('login_failed', $account);
    $_SESSION['form'] = ['old' => ['email' => $email], 'errors' => $r['errors']];
    redirect($back);
}
throttle_clear('login_fail', "$account|$ip");
$cc->startSession($r['customer']);
audit('login', $account);
flash('success', 'Welcome back, ' . explode(' ', $r['customer']['full_name'])[0] . '.');
$to = $_SESSION['redirect_after_login'] ?? '';
unset($_SESSION['redirect_after_login']);
if (!is_safe_local_url($to)) {
    $to = (int) $r['customer']['user_role'] === 1 ? app_url('views/admin/index.php') : app_url('index.php');
}
redirect($to);
