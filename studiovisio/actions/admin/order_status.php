<?php
/**
 * order_status.php — move a paid order along (being mixed, ready, delivered).
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../../core/core.php';
$id = input_int($_POST, 'order_id', 1) ?? 0;
$back = $_POST['back'] ?? '';
$back = is_safe_local_url($back) ? $back : app_url('views/admin/order.php?id=' . $id);
require __DIR__ . '/_guard.php';
require_once __DIR__ . '/../../controllers/OrderController.php';

done((new OrderController())->setStatus($id, input_str($_POST, 'status')), 'Order status updated.', $back);
