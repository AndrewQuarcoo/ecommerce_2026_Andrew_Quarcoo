<?php
/**
 * paystack_webhook.php — Paystack's server tells us a charge succeeded.
 *
 * This covers the customer who pays (or approves a Mobile Money prompt) and
 * never returns to the site. No session or CSRF token here: the caller is
 * Paystack, and the proof is the HMAC-SHA512 signature over the raw body,
 * made with the secret key only Paystack and this server hold. Even then the
 * order is settled through the same server-to-server verify as the browser
 * callback, matched by the order's own reference.
 *
 * Paystack dashboard → Settings → API Keys & Webhooks → Webhook URL:
 *   https://<host>/<app>/actions/paystack_webhook.php
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../core/core.php';
require_once __DIR__ . '/../controllers/OrderController.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}
$raw = file_get_contents('php://input');
if (!paystack_signature_valid($raw, $_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? '')) {
    log_error('Webhook rejected: bad or missing signature');
    audit('webhook_rejected', 'bad signature');
    http_response_code(401);
    exit;
}
$event = json_decode($raw, true);
if (($event['event'] ?? '') !== 'charge.success') {
    http_response_code(200);
    exit('ignored');
}
$oc = new OrderController();
$order = $oc->getByReference((string) ($event['data']['reference'] ?? ''));
if (!$order) {
    // Not one of ours (the Paystack account may serve other apps).
    http_response_code(200);
    exit('unknown reference');
}
$r = $oc->settle($order);
if ($r['status'] === 'error') {
    http_response_code(500);   // ask Paystack to retry
    exit('retry');
}
http_response_code(200);
echo $r['status'];
