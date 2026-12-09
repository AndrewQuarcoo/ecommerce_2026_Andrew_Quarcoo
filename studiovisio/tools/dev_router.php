<?php
/**
 * dev_router.php — for PHP's built-in server only, which ignores .htaccess:
 *   php -S 127.0.0.1:8090 -t . tools/dev_router.php
 * Sends the visualiser worker's isolation headers (js/visualiser/.htaccess
 * does this on Apache) and refuses the folders Apache would refuse.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#^/(core|classes|controllers|database|tests|tools|error|images/requests)(/|$)#', $path)) {
    http_response_code(403);
    exit('Forbidden');
}
if (strpos($path, '/js/visualiser/') === 0) {
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Embedder-Policy: credentialless');
    header('Cross-Origin-Resource-Policy: same-origin');
    $file = realpath(__DIR__ . '/..' . $path);
    if ($file && strpos($file, realpath(__DIR__ . '/../js/visualiser')) === 0 && is_file($file)) {
        header('Content-Type: application/javascript');
        readfile($file);
        exit;
    }
}
return false;   // let the built-in server handle the request as usual
