<?php
/**
 * install.php — create (or reset) the shop's tables and starter catalogue.
 *   php tools/install.php            first install; refuses if orders exist
 *   php tools/install.php --force    reset anyway (deletes every sv_ table's data)
 *   php tools/install.php --if-missing   install only if the shop's tables do not exist
 *                                        yet (what deploy.sh runs: redeploys keep data)
 * Uses core/db_cred.php, so it works the same locally and on the server.
 * Only sv_ tables are touched; other apps' tables in the database are safe.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../core/db_cred.php';

$pdo = new PDO('mysql:host=' . DB_HOST . ';port=' . (defined('DB_PORT') ? DB_PORT : 3306) . ';dbname=' . DB_NAME . ';charset=utf8mb4',
               DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => true]);
if (in_array('--if-missing', $argv, true)) {
    try {
        $pdo->query('SELECT 1 FROM sv_settings LIMIT 1');
        echo "Tables already installed; data kept.\n";
        exit(0);
    } catch (PDOException $e) {
        // Not installed yet: carry on.
    }
}
$hasOrders = false;
try {
    $hasOrders = (int) $pdo->query('SELECT COUNT(*) FROM sv_orders')->fetchColumn() > 0;
} catch (PDOException $e) {
    // No tables yet: a first install.
}
if ($hasOrders && !in_array('--force', $argv, true)) {
    fwrite(STDERR, "sv_orders already holds orders. Re-run with --force to wipe and reinstall.\n");
    exit(1);
}
$pdo->exec(file_get_contents(__DIR__ . '/../database/studiovisio.sql'));
// Drain every statement's result so errors in later statements surface.
$counts = [];
foreach (['sv_colours', 'sv_products', 'sv_categories', 'sv_finishes', 'sv_tin_sizes'] as $t) {
    $counts[] = $t . ' ' . $pdo->query("SELECT COUNT(*) FROM $t")->fetchColumn();
}
echo 'Installed into ' . DB_NAME . ': ' . implode(', ', $counts) . PHP_EOL;
