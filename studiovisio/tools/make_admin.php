<?php
/**
 * make_admin.php — give an existing account Design Studio staff access.
 *   php tools/make_admin.php someone@example.com
 * Command line only: there is deliberately no web page that can do this.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../core/db_class.php';

$email = strtolower(trim($argv[1] ?? ''));
if ($email === '') {
    fwrite(STDERR, "Usage: php tools/make_admin.php email@example.com\n");
    exit(1);
}
$db = new Database();
$n = $db->execute('UPDATE sv_customers SET user_role = 1 WHERE email = ?', [$email]);
$row = $db->fetchOne('SELECT full_name, user_role FROM sv_customers WHERE email = ?', [$email]);
if (!$row) {
    fwrite(STDERR, "No account with email $email. Register on the site first.\n");
    exit(1);
}
echo "{$row['full_name']} ($email) is now staff. Sign out and in again to see the dashboard.\n";
