# Studio Visio: security review

How the shop meets the OWASP Top 10 (2021), what was changed after
auditing it, and what is still open. Every control listed as tested is
exercised by `tests/http_test.php`, which runs against the live site as
well as locally.

## A01 Broken access control

- **Signed in, and the right person, on every action.**
  - Customer pages and actions start with `require_login()`; staff pages and
    every `actions/admin/*` start with `require_admin()`, through `_guard.php`.
    The one exception is `request_photo.php`, a GET that serves a colour-match
    photo: it needs sign-in and lets the photo's owner or staff through.
  - The role is **re-read from the database on every request**
    (`guard_session()` in `core/security.php`). A demoted staff member loses
    access on their very next click, and a deleted account's session ends.
    *Tested.*
- **Row-level security.** MySQL has no RLS, so it is enforced in the model
  layer: every customer-facing query has the owner in its `WHERE` clause.
  - Carts: `owner_key`.
  - Orders: `Order::getForCustomer` / `getByReferenceForCustomer`.
  - Colour-match photos: `ColourRequest::getForCustomer`.

  A customer cannot read, change, pay for or settle another customer's
  order, cart line or photo, even with a guessed id or reference. *Tested.*
- **CSRF.** Every POST needs the session token: form field, or the
  `X-CSRF-Token` header for the JSON endpoints (`hash_equals`). Sign-out is
  POST only. Cookies are `SameSite=Lax`. *Tested.*
- **Folders closed to the web.**
  - `core/`, `classes/`, `controllers/`, `database/`, `tests/`, `tools/` and
    `error/` are denied by `.htaccess`.
  - Colour-match photos are served only through `request_photo.php`, after
    the owner check.
  - Directory listing is off. *Tested.*
- Open-redirect checks on every "go back to" URL (`is_safe_local_url`).

## A02 Cryptographic failures

- Passwords: `password_hash` (bcrypt), rehashed when PHP's default changes.
  Never logged or shown.
- Unknown emails are checked against a dummy bcrypt hash, so response time
  does not reveal which emails have accounts.
- Rate-limit keys are SHA-256 hashes; no email or address is stored in
  clear. *Tested.*
- Secrets (`db_cred.php`, `paystack_cred.php`, `proxy_cred.php`) are git-ignored, never sent
  to the browser, and unreachable over HTTP. Only the Paystack *public* key
  reaches the page.
- **HTTPS at https://paint.visiostudioworks.com.** A Cloudflare Worker
  (`deploy/worker/`) serves the domain over HTTPS and forwards to the course
  server. There the session cookie is `Secure` and HSTS is sent. *Tested.*
- **Open:** the hop from Cloudflare to the course server, and the course
  server's own address (http://169.239.251.102:442/…), are plain HTTP: the
  host offers no TLS on port 442. Card and Mobile Money details never touch
  this server; Paystack's iframe is HTTPS.

## A03 Injection

### Input validation: the server decides, the browser only helps

Every value a form, a JSON endpoint or a query string sends is read and
checked by `core/validate.php`, whatever the browser did. `js/validate.js`
applies the same rules as people type, for instant feedback, and blocks the
submit before any other handler runs; but it can be bypassed, so nothing
depends on it. `tests/validation_cases.json` holds 107 cases that both
implementations must agree on (`tests/unit.php`, `tests/validate.test.mjs`).

- **Reading values.** `input_str()` returns null for anything that is not a
  string, so `name[]=x` is never stored as "Array". `input_int()` accepts
  only digits ("5abc", "1e3", " 5" and arrays are refused) and
  `input_decimal()` only plain amounts. Query strings go through
  `query_str()` / `query_int()`. JSON from the visualiser is type-checked
  value by value.
- **Cleaning text** (`clean_text()`): broken UTF-8 and control characters
  (NUL, escape codes, bidi overrides) are refused; zero-width characters are
  removed; every kind of space (non-breaking, ideographic, em, tab) becomes
  an ordinary space; runs are collapsed and the ends trimmed; text is
  normalised to NFC. A name typed as spaces, non-breaking spaces or
  zero-width spaces is therefore empty, and refused, on both sides.
- **Field rules** (`FIELD_RULES`): names must be letters (any script) with
  spaces, hyphens, apostrophes and full stops between them, and at least two
  letters; towns and addresses need letters; company names, product and
  colour names need letters or digits; colour-match requests need a real
  description (5+ letters); Ghana phone numbers and emails are checked
  strictly; every field has a maximum length that matches its column, so
  long input is refused cleanly instead of failing in MySQL.
- **Passwords** are taken exactly as typed, but must be 8+ characters with a
  letter and a digit, and at most 72 bytes: bcrypt ignores anything after
  byte 72, so longer passwords are refused rather than silently cut.
- **Whole forms or nothing.** The pricing form is fully validated before a
  transaction writes it, so one bad value never leaves half the settings
  changed. *Tested.*
- `tests/http_test.php` sends hostile input straight to the server (blank
  and invisible names, arrays, broken UTF-8, control characters, "5abc"
  quantities, wrong-typed JSON, over-long text) on every form, and checks
  that nothing is stored and no request returns a 500. *Tested.*


- SQL: PDO with real prepared statements (`ATTR_EMULATE_PREPARES` off)
  everywhere. The only values joined into SQL are integers cast in code.
  `LIKE` wildcards in search text are escaped (`%` does not match
  everything). *Tested.*
- XSS:
  - every value printed goes through `e()` (`htmlspecialchars`, UTF-8);
  - the JavaScript `innerHTML` templates escape names;
  - colours are validated to `#rrggbb` before they reach a `style`;
  - page data is embedded as JSON with `JSON_HEX_TAG`. *Tested with markup
    in names and notes.*
- Content-Security-Policy: `script-src 'self'` everywhere, so no inline
  script. Paystack and the AI library are allowed only on the two pages that
  need them (`CSP_PAYSTACK`, `CSP_VISUALISER`).
- Header injection: CR/LF are stripped from redirects. Paystack references
  must match `[A-Za-z0-9._-]` before they reach an API URL.

## A04 Insecure design

- **Money is decided on the server.**
  - Prices come from the database on every cart read.
  - Visualiser and calculator plans are repriced on the server; the
    browser's tin counts and prices are ignored (*tested*).
  - The amount charged comes from the pending order.
  - An order is paid only when Paystack's API, called from the server, says
    that reference succeeded in GHS for at least the total.
- **Paid exactly once.** The order row is locked (`FOR UPDATE`) and
  `sv_payments.reference` is UNIQUE. A late payment does not empty a cart
  that changed after checkout. *Tested.*
- **Order status only moves forward** (`ORDER_TRANSITIONS` in core.php):
  paid → being mixed → ready → delivered, with cancel, and ready back to
  being mixed for a remix. Delivered and cancelled are final; pending is left
  only by a confirmed payment. *Tested.*
- **Bounds.** Quantity 1–999, litres up to 5000, up to 20 items and 20
  testers per visualiser/calculator plan,
  JSON bodies up to 64 KB, text fields with maximum lengths.
- **Abuse limits (rate limiting, `throttle()`):**

| What | Limit |
|------|-------|
| Sign-in, per IP | 30 tries / 15 min |
| Sign-in, per email + IP | 5 failures / 15 min, then locked even with the right password (*tested*) |
| Sign-in, per email from anywhere | 20 failures / hour |
| Registration, per IP | 5 / hour (*tested*) |
| Add to cart, per IP | 120 / 10 min |
| Visualiser/calculator plans, per IP | 60 / 10 min |
| Checkout (Paystack orders), per customer | 20 / hour |
| Payment checks (Paystack API calls: callback, "Check payment", and the re-check when checkout opens), per customer | 30 / 10 min |
| Colour-match requests, per customer | 10 / day |

The limits use a fixed window in `sv_rate_limits`, updated in one atomic
SQL statement. Only `REMOTE_ADDR` counts as the client's IP: trusting
`X-Forwarded-For` would let an attacker skip the per-IP limits. Through
paint.visiostudioworks.com every request arrives from Cloudflare, so the
Worker sends the visitor's IP in `X-SV-Client-IP` with a 64-hex-character
shared secret; `core/proxy.php` believes it only when the secret matches
(`hash_equals`). Without the secret the header is ignored. *Unit-tested.*

## A05 Security misconfiguration

- **Headers on every response:**
  - `Content-Security-Policy`;
  - `X-Frame-Options: DENY` and `frame-ancestors 'none'`;
  - `X-Content-Type-Options: nosniff`;
  - `Referrer-Policy: same-origin`;
  - `Permissions-Policy` (camera, microphone, location, USB and payment off);
  - `Cross-Origin-Opener-Policy`;
  - HSTS over HTTPS.

  `X-Powered-By` is removed. *Tested.*
- PHP errors are never shown to visitors (`display_errors` off). Uncaught
  errors are logged and get a generic message.
- Sessions use strict mode (ids the server did not issue are refused;
  *tested*), cookies only (never in URLs), and `HttpOnly`.
- `images/` can never run a script. The rules come from the lab app's audit
  of this server, which found a `.php` file there did run.

## A06 Vulnerable and outdated components

- No PHP dependencies. Front end: Transformers.js **pinned** to 4.3.2 from
  jsDelivr. It runs in a worker and only on the visualiser page.
- Paystack's inline script is loaded from Paystack, as they require. It
  cannot carry a Subresource Integrity hash because Paystack updates it in
  place; the CSP limits it to the checkout page.
- The server runs PHP 8.3 on Ubuntu 24.04 (supported).

## A07 Identification and authentication failures

- Passwords need at least 8 characters with a letter and a digit, at most
  128. Well-known passwords and passwords containing the email name are
  refused. *Tested.*
- Sign-in replies are the same for a wrong email and a wrong password.
  Brute force is limited as above.
- The session id is regenerated at sign-in (fixation) and on sign-out.
- **Idle time-out:** 2 hours for customers, 30 minutes for staff.

## A08 Software and data integrity failures

- The Paystack webhook is accepted only with a valid HMAC-SHA512 signature
  over the raw body. Even then, the payment is re-verified through the API
  before anything is recorded. Forged and unsigned webhooks get `401` and
  are logged. *Tested.*
- **Uploads are re-encoded with GD.**
  - The type is detected from the bytes, never the name; a PHP file renamed
    `.png` is refused.
  - The image is redrawn, which strips EXIF (phone photos carry the GPS
    position of the customer's home) and any payload hidden in the file.
  - Decompression bombs (over 40 MP) are refused. *Tested with a JPEG
    carrying GPS EXIF and an appended PHP script.*

## A09 Security logging and monitoring

`sv_audit_log` records:
- sign-ins, failed and blocked sign-ins, registrations;
- rate-limit blocks and refused admin access;
- confirmed payments and payment mismatches (amount or currency);
- rejected webhooks;
- **every staff change**, with the values submitted (the CSRF token is
  never logged). *Tested.*

Staff read it at **Dashboard → Security log**, which also counts failed
sign-ins in the last 24 hours. Application errors go to `error/error.log`,
which is closed to the web. *Tested.*

## A10 Server-side request forgery

The server makes outgoing requests only to the fixed Paystack API host,
with TLS verification on. No user-supplied URL is ever fetched.

## Privacy

- Wall photos are processed in the customer's browser and never uploaded.
- Colour-match photos are private to the customer and staff, with location
  data stripped.
- Rate-limit records hold hashes, not emails.

## Known limits

- **Plain HTTP between Cloudflare and the course server**, and on the
  server's own address (A02 above).
- The Worker reaches the server through `sslip.io`, falling back to
  `nip.io` (public DNS names that resolve to the IP inside them), because
  Cloudflare Workers may not fetch a bare IP. A DNS record in our own zone
  (`paint-origin.visiostudioworks.com`, DNS only) would remove that
  dependency: add it, then set `ORIGINS` in `deploy/worker/wrangler.jsonc`.
- `views/admin/security.php` reads `sv_audit_log` directly rather than
  through a model.
- `style-src 'unsafe-inline'` remains, for the inline colour swatches. Script
  injection is still blocked; CSS-only injection is limited because every
  colour value is validated.
- The database user is shared with the lab app. The host gives one MySQL
  account, so a separate least-privilege user is not possible there.
- Staff have no second factor; a deployment with real money should add one.
