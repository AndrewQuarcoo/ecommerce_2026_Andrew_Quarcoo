<?php
/**
 * _guard.php — every admin action starts here: staff only, POST only,
 * valid CSRF token. $back is where to return (set by the caller).
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../../core/core.php';
require_admin();
require_post_csrf($back);

// Every staff change goes to the security log: which action, and what was
// submitted (ids first, then the new values), without the CSRF token. Long
// text is shortened so the most useful part fits the 255-character detail.
$changed = $_POST;
unset($changed['csrf_token'], $changed['back']);
$first = array_intersect_key($changed, array_flip(['order_id', 'product_id', 'colour_id', 'collection_id', 'cat_id',
                                                   'request_id', 'status', 'code', 'delete', 'new_litres']));
$changed = $first + $changed;
array_walk_recursive($changed, function (&$v) {
    $v = is_string($v) && mb_strlen($v) > 40 ? mb_substr($v, 0, 37) . '...' : $v;
});
audit('staff:' . basename($_SERVER['SCRIPT_NAME'], '.php'), json_encode($changed, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

/** Flash a controller result and go back. */
function done(array $r, $okMessage, $back)
{
    $r['success'] ? flash('success', $okMessage) : flash('error', $r['error']);
    redirect($back);
}
