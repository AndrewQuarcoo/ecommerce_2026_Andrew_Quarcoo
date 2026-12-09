<?php
/**
 * security.php — the controls every request passes through, loaded by
 * core.php. See SECURITY.md for how they map to the OWASP Top 10.
 *
 *   client_ip()        the caller's address, as the server saw it
 *   throttle()         rate limiting, stored in sv_rate_limits
 *   audit()            security log, stored in sv_audit_log
 *   guard_session()    idle time-out, and re-checks the account against the
 *                      database on every request, so a deleted or demoted
 *                      account loses access at once, not at next sign-in
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */

/**
 * The client's IP address. Only REMOTE_ADDR is used: X-Forwarded-For and
 * Client-IP are request headers anyone can set, and trusting them would
 * let a caller dodge every per-IP limit by inventing a new address per try.
 * The one exception is our own Cloudflare Worker: proxy.php replaces
 * REMOTE_ADDR with the visitor's IP only when the Worker's secret matches.
 */
function client_ip()
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

/**
 * Count one hit against a limit; true while still within it.
 *
 * Fixed window per (bucket, key). The insert-or-update is a single
 * statement, so two requests at once cannot both slip under the limit.
 * Keys are hashed: the table never stores emails or addresses in clear.
 *
 * @param string $bucket what is being limited, e.g. 'login_ip'
 * @param string $key    who, e.g. the IP or "email|IP"
 * @param int    $max    hits allowed per window
 * @param int    $window window length in seconds
 */
function throttle($bucket, $key, $max, $window)
{
    $hits = throttle_hit($bucket, $key, $window);
    if ($hits > $max) {
        if ($hits === $max + 1) {           // log once per window, not per hit
            audit('rate_limited', $bucket);
        }
        return false;
    }
    return true;
}

/** Record a hit and return the count in the current window. */
function throttle_hit($bucket, $key, $window)
{
    $db = new Database();
    $now = time();
    $hash = hash('sha256', $bucket . '|' . $key);
    // MySQL applies SET clauses left to right: hits is reset using the old
    // window_start before window_start itself moves on.
    $db->execute(
        'INSERT INTO sv_rate_limits (bucket, key_hash, hits, window_start) VALUES (?, ?, 1, ?)
         ON DUPLICATE KEY UPDATE hits = IF(window_start <= ?, 1, hits + 1),
                                 window_start = IF(window_start <= ?, VALUES(window_start), window_start)',
        [$bucket, $hash, $now, $now - $window, $now - $window]
    );
    $row = $db->fetchOne('SELECT hits FROM sv_rate_limits WHERE bucket = ? AND key_hash = ?', [$bucket, $hash]);
    // Housekeeping: now and then, forget windows that ended a day ago.
    if (random_int(1, 200) === 1) {
        $db->execute('DELETE FROM sv_rate_limits WHERE window_start < ?', [$now - 86400]);
    }
    return (int) ($row['hits'] ?? 0);
}

/** Hits so far in the current window, without adding one. */
function throttle_count($bucket, $key, $window)
{
    $row = (new Database())->fetchOne(
        'SELECT hits, window_start FROM sv_rate_limits WHERE bucket = ? AND key_hash = ?',
        [$bucket, hash('sha256', $bucket . '|' . $key)]
    );
    return $row && $row['window_start'] > time() - $window ? (int) $row['hits'] : 0;
}

function throttle_clear($bucket, $key)
{
    (new Database())->execute('DELETE FROM sv_rate_limits WHERE bucket = ? AND key_hash = ?',
        [$bucket, hash('sha256', $bucket . '|' . $key)]);
}

/**
 * Write a security event to sv_audit_log: sign-ins (good and bad),
 * registrations, rate-limit blocks, payments, rejected webhooks and every
 * staff change. Staff read it at views/admin/security.php. Logging must
 * never break the request it describes, so failures go to error.log.
 */
function audit($action, $detail = '')
{
    try {
        (new Database())->execute(
            'INSERT INTO sv_audit_log (customer_id, action, detail, ip) VALUES (?, ?, ?, ?)',
            [isset($_SESSION['customer_id']) ? (int) $_SESSION['customer_id'] : null,
             substr($action, 0, 40), mb_substr((string) $detail, 0, 255), client_ip()]
        );
    } catch (Throwable $e) {
        error_log('audit failed: ' . $e->getMessage());
    }
}

const SESSION_IDLE_CUSTOMER = 7200;   // 2 hours
const SESSION_IDLE_STAFF    = 1800;   // 30 minutes: staff sessions can change prices and orders

/**
 * Run on every request with a signed-in session:
 *  - sign out after the idle time-out;
 *  - re-read the account: gone means signed out, and the role always comes
 *    from the database rather than from what was true at sign-in. The
 *    session alone is never trusted for authorisation.
 */
function guard_session()
{
    if (!isset($_SESSION['customer_id'])) {
        return;
    }
    $idle = (int) ($_SESSION['user_role'] ?? 2) === 1 ? SESSION_IDLE_STAFF : SESSION_IDLE_CUSTOMER;
    $expired = isset($_SESSION['last_seen']) && time() - $_SESSION['last_seen'] > $idle;
    $row = $expired ? false : (new Database())->fetchOne(
        'SELECT user_role, full_name, email FROM sv_customers WHERE customer_id = ?', [(int) $_SESSION['customer_id']]
    );
    if (!$row) {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['flash'][] = ['type' => 'info', 'text' => $expired
            ? 'You were signed out after a period of inactivity. Please sign in again.'
            : 'Please sign in again.'];
        return;
    }
    $_SESSION['user_role'] = (int) $row['user_role'];
    $_SESSION['customer_name'] = $row['full_name'];
    $_SESSION['customer_email'] = $row['email'];
    $_SESSION['last_seen'] = time();
}

/**
 * Store an uploaded image by re-drawing it with GD rather than copying the
 * bytes. That discards anything that is not pixels: EXIF data (phone photos
 * carry the GPS position of the customer's home), comments, and any script
 * hidden in a "polyglot" file that is both a valid image and something else.
 * Very large images are scaled down to 2000 px on the long side.
 *
 * @return string|null the stored filename, or null if it is not a readable image
 */
function reencode_image($tmpPath, $mime, $destDir, $prefix)
{
    $info = @getimagesize($tmpPath);
    if (!$info || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 40000000) {
        return null;                       // not an image, or a decompression bomb
    }
    $src = match ($mime) {
        'image/jpeg' => @imagecreatefromjpeg($tmpPath),
        'image/png'  => @imagecreatefrompng($tmpPath),
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmpPath) : false,
        default      => false,
    };
    if (!$src) {
        return null;
    }
    [$w, $h] = [imagesx($src), imagesy($src)];
    $scale = min(1, 2000 / max($w, $h));
    $dst = imagecreatetruecolor(max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)));
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, imagesx($dst), imagesy($dst), $w, $h);
    $name = $prefix . bin2hex(random_bytes(8)) . ($mime === 'image/png' ? '.png' : '.jpg');
    $path = rtrim($destDir, '/') . '/' . $name;
    $ok = $mime === 'image/png' ? imagepng($dst, $path, 6) : imagejpeg($dst, $path, 85);
    imagedestroy($src);
    imagedestroy($dst);
    return $ok ? $name : null;
}
