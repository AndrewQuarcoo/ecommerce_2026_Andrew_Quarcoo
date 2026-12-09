<?php
/**
 * cart_add_plan.php — JSON endpoint for the visualiser and the paint
 * calculator: { items: [{product_id, colour_code|custom_hex, finish,
 * litres}], testers: [{colour_code|custom_hex}] }. The tins are worked out
 * again here; the browser's own tin counts and prices are ignored.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../core/core.php';
require_once __DIR__ . '/../controllers/CartController.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'POST only.'], 405);
}
if (!verify_csrf()) {
    json_out(['ok' => false, 'error' => 'Your session expired. Refresh the page and try again.'], 403);
}
if (!throttle('cart_plan', client_ip(), 60, 600)) {
    json_out(['ok' => false, 'error' => 'Too many requests. Please wait a few minutes.'], 429);
}
$body = json_decode(file_get_contents('php://input', false, null, 0, 65536), true);
if (!is_array($body)) {
    json_out(['ok' => false, 'error' => 'Bad request.'], 400);
}
$items   = is_array($body['items'] ?? null) ? array_values(array_filter($body['items'], 'is_array')) : [];
$testers = is_array($body['testers'] ?? null) ? array_values(array_filter($body['testers'], 'is_array')) : [];

$cc = new CartController();
$r = $cc->addPlan(cart_owner(), $items, $testers);
if (!$r['success']) {
    json_out(['ok' => false, 'error' => $r['error']], 422);
}
json_out(['ok' => true, 'added' => $r['added'], 'count' => $cc->count(cart_owner()), 'cart' => app_url('views/cart.php')]);
