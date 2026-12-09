<?php
/**
 * core.php — included at the top of every page and action.
 *
 * Starts the session, sends the security headers, loads the database base
 * class and the Paystack keys, and defines the shared helpers (escaping,
 * redirects, CSRF, login guards, money, URLs). No SQL and no HTML here.
 *
 * Adapted from the shoppn lab app (ecomlab/core/core.php), whose session,
 * CSRF, redirect and upload handling were security-reviewed and tested live.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */

if (!ob_get_level()) {
    ob_start();
}

// Never show PHP errors to visitors (they reveal paths and SQL); log them.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
set_exception_handler(function (Throwable $e) {
    if (function_exists('log_error')) {
        log_error('Uncaught ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    }
    if (!headers_sent()) {
        http_response_code(500);
    }
    echo 'Sorry, something went wrong. Please try again.';
});

// Through paint.visiostudioworks.com: believe the Worker's client IP and
// HTTPS (only with its shared secret) before the session cookie is set.
require_once __DIR__ . '/proxy.php';

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');      // refuse session ids we did not issue
    ini_set('session.use_only_cookies', '1');     // never accept an id from the URL
    ini_set('session.cookie_httponly', '1');
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_name('svsess');
    session_start();
}

date_default_timezone_set('Africa/Accra');

/*
 * Content-Security-Policy. script-src 'self' blocks injected inline script.
 * Two pages need more, and define a constant before requiring this file so
 * the exception is granted to that page only:
 *   CSP_PAYSTACK    checkout: Paystack's script and checkout iframe.
 *   CSP_VISUALISER  the paint visualiser: the AI library from jsDelivr, model
 *                   files from Hugging Face, WebAssembly and blob: workers.
 *                   It is also cross-origin isolated (COOP/COEP), which
 *                   lets the AI use every CPU core.
 */
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), usb=(), payment=()');
    header_remove('X-Powered-By');
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        header('Strict-Transport-Security: max-age=31536000');
    }

    $script  = "'self'";
    $frame   = "'none'";
    $connect = "'self'";
    $worker  = "'self'";
    if (defined('CSP_PAYSTACK') && CSP_PAYSTACK) {
        $script  .= ' https://js.paystack.co';
        $frame    = 'https://checkout.paystack.com';
        $connect .= ' https://api.paystack.co https://checkout.paystack.com';
    }
    if (defined('CSP_VISUALISER') && CSP_VISUALISER) {
        $script  .= " https://cdn.jsdelivr.net 'wasm-unsafe-eval'";
        $connect .= ' https://cdn.jsdelivr.net https://huggingface.co https://*.huggingface.co https://*.hf.co';
        $worker  .= ' blob:';
        header('Cross-Origin-Opener-Policy: same-origin');
        header('Cross-Origin-Embedder-Policy: credentialless');
    } else {
        // Keeps other sites' windows from scripting ours; popups (Paystack,
        // WhatsApp) still work.
        header('Cross-Origin-Opener-Policy: same-origin-allow-popups');
    }
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; "
         . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; "
         . "font-src 'self' https://fonts.gstatic.com; script-src $script; "
         . "worker-src $worker; connect-src $connect; frame-src $frame; "
         . "form-action 'self'; base-uri 'self'; frame-ancestors 'none'");
}

require_once __DIR__ . '/db_class.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/validate.php';
guard_session();

if (is_file(__DIR__ . '/paystack_cred.php')) {
    require_once __DIR__ . '/paystack_cred.php';
}

/** Append a timestamped line to error/error.log. */
function log_error($message)
{
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL;
    if (@file_put_contents(__DIR__ . '/../error/error.log', $line, FILE_APPEND | LOCK_EX) === false) {
        error_log($message);
    }
}

/** HTML-escape for output. Every value printed into a page goes through this. */
function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/** Redirect and stop. CR/LF are stripped against header injection. */
function redirect($url)
{
    header('Location: ' . str_replace(["\r", "\n", "\0"], '', (string) $url));
    exit;
}

/** Same-site rooted path only (no "//evil", no "http://"): vets login bounce-backs. */
function is_safe_local_url($url)
{
    return is_string($url) && $url !== '' && $url[0] === '/'
        && strncmp($url, '//', 2) !== 0
        && strpbrk($url, "\\\r\n") === false;
}

/** Flash messages, shown once by views/layout/flash.php. */
function flash($type, $message)
{
    $_SESSION['flash'][] = ['type' => $type, 'text' => $message];
}

/** Price in cedis: GH₵ 1,350.00 */
function money($amount)
{
    return 'GH₵ ' . number_format((float) $amount, 2);
}

/** A value that is a #rrggbb colour, lower-cased, or null. */
function clean_hex($hex)
{
    $hex = strtolower(trim((string) $hex));
    return preg_match('/^#[0-9a-f]{6}$/', $hex) ? $hex : null;
}

/** Black or white text, whichever reads better on a $hex background. */
function ink_on($hex)
{
    $hex = clean_hex($hex) ?? '#ffffff';
    [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');
    return (0.299 * $r + 0.587 * $g + 0.114 * $b) > 150 ? '#2b1d16' : '#ffffff';
}

/** URL of a product image (bundled illustration or admin upload). */
function product_image_url($filename)
{
    $filename = basename(trim((string) $filename));
    return app_url($filename === '' ? 'images/ui/placeholder.svg' : 'images/products/' . rawurlencode($filename));
}

// ── Uploads (same rules as the lab app: type from the bytes, never the name) ──
const UPLOAD_IMAGE_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
const UPLOAD_IMAGE_MAX   = 4194304; // 4 MB: phone photos of fabric swatches

/** @return array ['ok' => bool, 'present' => bool, 'mime' => ?string, 'error' => ?string] */
function validate_uploaded_image($file)
{
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'present' => false, 'mime' => null, 'error' => null];
    }
    $fail = fn($msg) => ['ok' => false, 'present' => true, 'mime' => null, 'error' => $msg];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return $fail('The image did not upload. Please try another file.');
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        return $fail('Invalid upload.');
    }
    if ($file['size'] > UPLOAD_IMAGE_MAX) {
        return $fail('Images must be 4 MB or smaller.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset(UPLOAD_IMAGE_TYPES[$mime])) {
        return $fail('Images must be JPG, PNG or WEBP.');
    }
    return ['ok' => true, 'present' => true, 'mime' => $mime, 'error' => null];
}

/**
 * Store a validated upload, re-encoded (see reencode_image in security.php:
 * strips EXIF location data and anything hidden in the file).
 * @return string|null stored filename
 */
function store_uploaded_image($file, $destDir, $prefix, $mime)
{
    $name = reencode_image($file['tmp_name'], $mime, $destDir, $prefix);
    if ($name === null) {
        log_error('Upload could not be re-encoded as ' . $mime);
    }
    return $name;
}

// ── CSRF ─────────────────────────────────────────────────────
function csrf_token()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field()
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Check the token on a POST: from the form field, or from the X-CSRF-Token
 * header for the JSON endpoints the visualiser and checkout call.
 */
function verify_csrf()
{
    $sent = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($sent) && $sent !== '' && !empty($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $sent);
}

/** Guard for form actions: POST + valid token, or flash and go back. */
function require_post_csrf($back)
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf()) {
        flash('error', 'Security check failed. Please refresh the page and try again.');
        redirect($back);
    }
}

/** Send a JSON response and stop. */
function json_out($data, $status = 200)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

// ── Accounts ─────────────────────────────────────────────────
function is_logged_in()
{
    return isset($_SESSION['customer_id']);
}

function is_admin()
{
    return isset($_SESSION['user_role']) && (int) $_SESSION['user_role'] === 1;
}

function require_login()
{
    if (!is_logged_in()) {
        flash('error', 'Please sign in to continue.');
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? '';
        redirect(app_url('views/login.php'));
    }
}

function require_admin()
{
    // is_admin() reads the role guard_session() just re-loaded from the
    // database, so a demoted account is refused from its very next request.
    if (!is_admin()) {
        audit('admin_denied', $_SERVER['REQUEST_URI'] ?? '');
        flash('error', 'That page is for Studio Visio staff.');
        redirect(app_url('index.php'));
    }
}

/**
 * Who owns the cart on this request: the signed-in customer, or a guest
 * token kept in the session. The guest's lines move over at login.
 */
function cart_owner()
{
    if (is_logged_in()) {
        return 'c:' . (int) $_SESSION['customer_id'];
    }
    if (empty($_SESSION['guest_token'])) {
        $_SESSION['guest_token'] = bin2hex(random_bytes(12));
    }
    return 'g:' . $_SESSION['guest_token'];
}

/**
 * Absolute-from-app-root URL. Works under XAMPP htdocs (/studiovisio), the
 * PHP built-in server (/) and Apache mod_userdir (/~user/studiovisio), by
 * comparing the running script's file path with its URL path. Behind the
 * paint.visiostudioworks.com Worker the app is the domain root (proxy.php).
 */
function app_url($path = '')
{
    static $base = null;
    if ($base === null) {
        $base = proxy_base_path();      // '' through the domain's Worker
    }
    if ($base === null) {
        $base      = '';
        $appRootFs = str_replace('\\', '/', dirname(__DIR__));
        $scriptFs  = str_replace('\\', '/', realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '');
        $scriptUrl = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        $appReal   = str_replace('\\', '/', realpath($appRootFs) ?: $appRootFs);
        if ($scriptFs !== '' && strpos($scriptFs, $appReal) === 0) {
            $rel = substr($scriptFs, strlen($appReal));
            if ($rel !== '' && substr($scriptUrl, -strlen($rel)) === $rel) {
                $base = rtrim(substr($scriptUrl, 0, strlen($scriptUrl) - strlen($rel)), '/');
            }
        }
    }
    return $base . '/' . ltrim($path, '/');
}

/** A shop setting (delivery fee, WhatsApp number...), cached per request. */
function setting($name, $default = '')
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach ((new Database())->fetchAll('SELECT name, value FROM sv_settings') as $row) {
            $cache[$row['name']] = $row['value'];
        }
    }
    return $cache[$name] ?? $default;
}

/** wa.me link to the Design Studio, optionally with a pre-filled message. */
function whatsapp_url($text = '')
{
    $number = preg_replace('/\D/', '', setting('whatsapp_number'));
    return 'https://wa.me/' . $number . ($text !== '' ? '?text=' . rawurlencode($text) : '');
}

const CUSTOMER_TYPES = [
    'homeowner'  => 'Homeowner',
    'designer'   => 'Interior designer',
    'contractor' => 'Contractor / painter',
    'business'   => 'Business',
];

const ORDER_STATUSES = [
    'pending'    => 'Awaiting payment',
    'paid'       => 'Paid',
    'processing' => 'Being mixed',
    'ready'      => 'Ready',
    'delivered'  => 'Delivered / collected',
    'cancelled'  => 'Cancelled',
];

/**
 * Which status a staff member may move an order to from each status. Orders
 * only move forward; "ready" may go back to "being mixed" for a remix (the
 * returns policy promises one if the colour does not match). Delivered and
 * cancelled are final. Pending is set only by checkout and left only by a
 * confirmed payment, never by hand.
 */
const ORDER_TRANSITIONS = [
    'pending'    => [],
    'paid'       => ['processing', 'ready', 'delivered', 'cancelled'],
    'processing' => ['ready', 'delivered', 'cancelled'],
    'ready'      => ['processing', 'delivered', 'cancelled'],
    'delivered'  => [],
    'cancelled'  => [],
];

/**
 * The previous submission's values and errors, set by an action that
 * bounced a form back. Read once.
 * @return array ['old' => [field => value], 'errors' => [field => message]]
 */
function form_state()
{
    $f = $_SESSION['form'] ?? [];
    unset($_SESSION['form']);
    return ['old' => $f['old'] ?? [], 'errors' => $f['errors'] ?? []];
}
