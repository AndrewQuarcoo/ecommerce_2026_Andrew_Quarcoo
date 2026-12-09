/**
 * paint.visiostudioworks.com — Cloudflare Worker in front of the Studio Visio shop.
 *
 * The shop runs on the course server (Apache + PHP 8.3) at
 *   http://169.239.251.102:442/~andrew.quarcoo/studiovisio/
 * which has no domain, no HTTPS, a non-standard port and a user-dir path.
 * This Worker gives it https://paint.visiostudioworks.com/ by forwarding each
 * request to that origin and passing the answer back:
 *
 *   visitor ──HTTPS──▶ Cloudflare edge ──▶ this Worker ──HTTP:442──▶ Apache/PHP
 *
 * What it does on the way:
 *   - plain HTTP is redirected to HTTPS;
 *   - the path is mapped under /~andrew.quarcoo/studiovisio, and anything that
 *     could climb out of it (encoded dots or slashes, backslashes) is refused;
 *   - headers a visitor could forge (X-SV-*) are dropped, then the real
 *     client IP and scheme are sent with the shared secret PROXY_SECRET, which
 *     the app checks (core/proxy.php) before believing them;
 *   - redirects that name the origin are rewritten to the domain;
 *   - CSS, JS and images are cached at the edge for a few minutes; PHP pages
 *     never are (they carry carts, sessions and CSRF tokens);
 *   - if the origin is down, a short branded error page is shown.
 *
 * Cloudflare does not let Workers fetch a bare IP address (error 1003), so
 * the origin is reached by a hostname that resolves to it. ORIGINS lists
 * several (wildcard DNS services that map a name to the IP it contains);
 * GET/HEAD fall through to the next one if a lookup or connection fails.
 * POSTs are never retried, so a payment or form is never sent twice.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */

export const APP_PATH = '/~andrew.quarcoo/studiovisio';
const DEFAULT_ORIGINS = 'http://169-239-251-102.sslip.io:442,http://169.239.251.102.nip.io:442';
const ORIGIN_IP = '169.239.251.102';

const STATIC_EXT = /\.(css|js|mjs|svg|png|jpe?g|webp|gif|ico|woff2?|wasm)$/i;
const EDGE_TTL = 600; // seconds; style.css is also versioned (?v=) in header.php

/** Paths that could escape the app folder once Apache decodes them. */
export function unsafePath(pathname) {
  return /%2e|%2f|%5c|\\|\0/i.test(pathname) || pathname.split('/').includes('..');
}

/** Static assets that are safe to cache at the edge (never PHP, never uploads). */
export function isCacheable(method, pathname) {
  return (method === 'GET' || method === 'HEAD')
    && STATIC_EXT.test(pathname)
    && !pathname.startsWith('/images/requests/');
}

/** Turn an origin redirect (absolute or app-path) into one on the public host. */
export function rewriteLocation(location, publicOrigin, origins) {
  if (!location) return location;
  let loc = location;
  for (const o of [...origins, `http://${ORIGIN_IP}:442`, `http://${ORIGIN_IP}`]) {
    if (loc.startsWith(o + '/')) { loc = loc.slice(o.length); break; }
  }
  if (loc.startsWith(APP_PATH + '/') || loc === APP_PATH) {
    loc = loc.slice(APP_PATH.length) || '/';
  }
  return loc.startsWith('/') && !loc.startsWith('//') ? publicOrigin + loc : loc;
}

function errorPage(status, title, text) {
  const html = `<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1"><title>${title} · Studio Visio</title>
<style>body{font-family:system-ui,-apple-system,Segoe UI,sans-serif;background:#f6f1e9;color:#2b1d16;display:grid;place-items:center;min-height:100vh;margin:0}
main{max-width:30rem;padding:2rem;text-align:center}h1{font-size:1.5rem}a{color:#b5532f}</style></head>
<body><main><h1>${title}</h1><p>${text}</p><p><a href="/">Try again</a></p></main></body></html>`;
  return new Response(html, {
    status,
    headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store', 'Retry-After': '30' },
  });
}

export default {
  async fetch(request, env) {
    const url = new URL(request.url);

    if (url.protocol === 'http:') {
      url.protocol = 'https:';
      return Response.redirect(url.toString(), 301);
    }
    if (unsafePath(url.pathname)) {
      return errorPage(400, 'Bad request', 'That address is not valid.');
    }
    if (!env.PROXY_SECRET) {
      return errorPage(503, 'Shop not configured', 'The shop is being set up. Please check back shortly.');
    }

    const origins = (env.ORIGINS || DEFAULT_ORIGINS).split(',').map(s => s.trim()).filter(Boolean);
    const publicOrigin = url.origin;

    const headers = new Headers(request.headers);
    for (const name of [...headers.keys()]) {
      if (name.startsWith('x-sv-') || name === 'x-forwarded-for' || name === 'x-forwarded-host'
          || name === 'x-forwarded-proto' || name === 'x-real-ip') {
        headers.delete(name);
      }
    }
    headers.set('X-SV-Proxy-Key', env.PROXY_SECRET);
    headers.set('X-SV-Client-IP', request.headers.get('CF-Connecting-IP') || '');
    headers.set('X-SV-Proto', 'https');
    headers.set('X-Forwarded-Host', url.host);

    const idempotent = request.method === 'GET' || request.method === 'HEAD';
    const cacheable = isCacheable(request.method, url.pathname);
    const init = {
      method: request.method,
      headers,
      body: idempotent ? undefined : request.body,
      redirect: 'manual',
    };
    // Only static files get cache options. Any cf cache setting on a PHP page
    // (even cacheTtl: 0) makes Cloudflare treat it as cacheable and strip its
    // Set-Cookie, which would break sign-in; so dynamic requests get none.
    if (cacheable) init.cf = { cacheEverything: true, cacheTtl: EDGE_TTL };

    let upstream = null;
    let lastError = null;
    for (const origin of idempotent ? origins : origins.slice(0, 1)) {
      try {
        upstream = await fetch(origin + APP_PATH + url.pathname + url.search, init);
        break;
      } catch (err) {
        lastError = err;
      }
    }
    if (!upstream) {
      console.error('origin unreachable', lastError && lastError.message);
      return errorPage(502, 'The shop is taking a break',
        'We could not reach the Studio Visio shop just now. Please try again in a minute.');
    }

    const out = new Headers(upstream.headers);
    const location = out.get('Location');
    if (location) out.set('Location', rewriteLocation(location, publicOrigin, origins));
    if (!cacheable) out.set('Cache-Control', out.get('Cache-Control') || 'no-store');
    out.delete('X-SV-Proxy-Key');

    return new Response(upstream.body, { status: upstream.status, statusText: upstream.statusText, headers: out });
  },
};
