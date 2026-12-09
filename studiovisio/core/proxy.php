<?php
/**
 * proxy.php — trust the Cloudflare Worker in front of paint.visiostudioworks.com.
 *
 * The shop is served two ways:
 *   http://169.239.251.102:442/~andrew.quarcoo/studiovisio/   (course server, direct)
 *   https://paint.visiostudioworks.com/                        (Cloudflare Worker → same server)
 *
 * Through the Worker every request reaches Apache from a Cloudflare address,
 * over plain HTTP, under the /~andrew.quarcoo/studiovisio/ path. Left alone,
 * the app would then (a) rate-limit every visitor as one IP, (b) think the
 * page is not HTTPS, so no Secure cookie and no HSTS, and (c) print links with
 * the course-server path, which the domain does not have.
 *
 * The Worker therefore sends a shared secret in X-SV-Proxy-Key plus the real
 * client IP and scheme. Only when the secret matches (hash_equals) are those
 * headers believed. Anyone calling the server directly can set the same
 * headers, but without the secret they are ignored, so the per-IP limits in
 * security.php cannot be dodged by inventing addresses.
 *
 * The secret lives in core/proxy_cred.php (git-ignored, closed to the web by
 * core/.htaccess), defined as SV_PROXY_SECRET. Without that file, the
 * proxy is never trusted and the app behaves exactly as before.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */

if (is_file(__DIR__ . '/proxy_cred.php')) {
    require_once __DIR__ . '/proxy_cred.php';
}

/**
 * Pure rule, kept separate so tests/unit.php can check it: given the request
 * headers ($server) and the configured secret, what may be believed?
 * @return array ['trusted' => bool, 'https' => bool, 'ip' => ?string]
 */
function proxy_facts(array $server, $secret)
{
    $sent = $server['HTTP_X_SV_PROXY_KEY'] ?? '';
    $trusted = is_string($secret) && strlen($secret) >= 32
        && is_string($sent) && $sent !== '' && hash_equals($secret, $sent);
    if (!$trusted) {
        return ['trusted' => false, 'https' => false, 'ip' => null];
    }
    $ip = trim((string) ($server['HTTP_X_SV_CLIENT_IP'] ?? ''));
    return [
        'trusted' => true,
        'https'   => ($server['HTTP_X_SV_PROTO'] ?? '') === 'https',
        'ip'      => filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null,
    ];
}

/** True when this request came through our Worker (secret header matches). */
function via_trusted_proxy()
{
    static $trusted = null;
    if ($trusted === null) {
        $trusted = proxy_facts($_SERVER, defined('SV_PROXY_SECRET') ? SV_PROXY_SECRET : null)['trusted'];
    }
    return $trusted;
}

/**
 * Apply the Worker's forwarded facts to $_SERVER, once, before the session
 * starts (the Secure cookie flag depends on HTTPS):
 *   HTTPS        on, when the visitor used HTTPS
 *   REMOTE_ADDR  the visitor's IP (validated), keeping the proxy's as SV_PROXY_ADDR
 */
function apply_trusted_proxy()
{
    $facts = proxy_facts($_SERVER, defined('SV_PROXY_SECRET') ? SV_PROXY_SECRET : null);
    if (!$facts['trusted']) {
        return;
    }
    if ($facts['https']) {
        $_SERVER['HTTPS'] = 'on';
    }
    if ($facts['ip'] !== null) {
        $_SERVER['SV_PROXY_ADDR'] = $_SERVER['REMOTE_ADDR'] ?? '';
        $_SERVER['REMOTE_ADDR'] = $facts['ip'];
    }
}

/**
 * The URL prefix the visitor sees for the app root, or null to work it out
 * from the script path (see app_url in core.php). Through the Worker the app
 * sits at the domain root, so the prefix is empty.
 */
function proxy_base_path()
{
    return via_trusted_proxy() ? '' : null;
}

if (PHP_SAPI !== 'cli') {
    apply_trusted_proxy();
}
