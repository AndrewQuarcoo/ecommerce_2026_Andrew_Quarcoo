// Unit tests for the paint.visiostudioworks.com Worker. No dependencies:
//   cd deploy/worker && npm test
// The origin is replaced by a stub fetch that records what it was sent.
// AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.

import { test } from 'node:test';
import assert from 'node:assert/strict';
import worker, { APP_PATH, unsafePath, isCacheable, rewriteLocation } from '../src/index.js';

const ENV = { PROXY_SECRET: 'x'.repeat(64), ORIGINS: 'http://a.example:442,http://b.example:442' };

function stubFetch(handler) {
  const calls = [];
  globalThis.fetch = async (url, init) => {
    calls.push({ url, init });
    return handler(url, init, calls.length);
  };
  return calls;
}

const req = (path, init = {}) => new Request('https://paint.visiostudioworks.com' + path, {
  ...init, headers: { 'CF-Connecting-IP': '41.66.1.2', ...(init.headers || {}) },
});

test('http is redirected to https', async () => {
  const res = await worker.fetch(new Request('http://paint.visiostudioworks.com/views/shop.php?q=blue'), ENV);
  assert.equal(res.status, 301);
  assert.equal(res.headers.get('Location'), 'https://paint.visiostudioworks.com/views/shop.php?q=blue');
});

test('paths are mapped under the app folder with query kept', async () => {
  const calls = stubFetch(() => new Response('ok'));
  await worker.fetch(req('/views/colour.php?id=4'), ENV);
  assert.equal(calls[0].url, 'http://a.example:442' + APP_PATH + '/views/colour.php?id=4');
});

test('forged X-SV headers are replaced; secret, client IP and scheme are sent', async () => {
  const calls = stubFetch(() => new Response('ok'));
  await worker.fetch(req('/', { headers: { 'X-SV-Client-IP': '1.1.1.1', 'X-SV-Proxy-Key': 'guess', 'X-Forwarded-For': '9.9.9.9' } }), ENV);
  const h = calls[0].init.headers;
  assert.equal(h.get('X-SV-Proxy-Key'), ENV.PROXY_SECRET);
  assert.equal(h.get('X-SV-Client-IP'), '41.66.1.2');
  assert.equal(h.get('X-SV-Proto'), 'https');
  assert.equal(h.get('X-Forwarded-For'), null);
});

test('path escapes are refused before reaching the origin', async () => {
  const calls = stubFetch(() => new Response('ok'));
  for (const p of ['/views%2f..%2f..%2fshoppn', '/views/%2E%2E%2F', '/a%5c..%5cb']) {
    const res = await worker.fetch(req(p), ENV);
    assert.equal(res.status, 400, p);
  }
  assert.equal(calls.length, 0);
  assert.equal(unsafePath('/views/shop.php'), false);
  assert.equal(unsafePath('/a/../b'), true);
});

test('dot segments the URL parser resolves still land inside the app folder', async () => {
  const calls = stubFetch(() => new Response('ok'));
  await worker.fetch(req('/%2e%2e/%2e%2e/shoppn/'), ENV);
  await worker.fetch(req('/../../tasks-app/'), ENV);
  for (const c of calls) assert.ok(new URL(c.url).pathname.startsWith(APP_PATH + '/'), c.url);
});

test('GET falls through to the next origin when the first is unreachable', async () => {
  const calls = stubFetch((url, init, n) => { if (n === 1) throw new Error('dns'); return new Response('second'); });
  const res = await worker.fetch(req('/'), ENV);
  assert.equal(await res.text(), 'second');
  assert.equal(calls.length, 2);
  assert.ok(calls[1].url.startsWith('http://b.example:442'));
});

test('POST is never retried, so a form or payment cannot be sent twice', async () => {
  const calls = stubFetch(() => { throw new Error('down'); });
  const res = await worker.fetch(req('/actions/checkout_start.php', { method: 'POST', body: 'a=1' }), ENV);
  assert.equal(res.status, 502);
  assert.equal(calls.length, 1);
});

test('POST body (e.g. a signed Paystack webhook) is passed through untouched', async () => {
  const calls = stubFetch(() => new Response('ok'));
  const body = '{"event":"charge.success","data":{"reference":"SV-1"}}';
  await worker.fetch(req('/actions/paystack_webhook.php', { method: 'POST', body, headers: { 'x-paystack-signature': 'abc' } }), ENV);
  assert.equal(await new Response(calls[0].init.body).text(), body);
  assert.equal(calls[0].init.headers.get('x-paystack-signature'), 'abc');
});

test('origin redirects are rewritten to the public domain', () => {
  const origins = ENV.ORIGINS.split(',');
  const pub = 'https://paint.visiostudioworks.com';
  assert.equal(rewriteLocation('http://a.example:442' + APP_PATH + '/views/', pub, origins), pub + '/views/');
  assert.equal(rewriteLocation('http://169.239.251.102:442' + APP_PATH + '/views/login.php', pub, origins), pub + '/views/login.php');
  assert.equal(rewriteLocation(APP_PATH + '/index.php', pub, origins), pub + '/index.php');
  assert.equal(rewriteLocation('/views/cart.php', pub, origins), pub + '/views/cart.php');
  assert.equal(rewriteLocation('https://checkout.paystack.com/x', pub, origins), 'https://checkout.paystack.com/x');
});

test('Location header from the origin is rewritten on the response', async () => {
  stubFetch(() => new Response(null, { status: 302, headers: { Location: 'http://a.example:442' + APP_PATH + '/views/login.php' } }));
  const res = await worker.fetch(req('/views/account/orders.php'), ENV);
  assert.equal(res.status, 302);
  assert.equal(res.headers.get('Location'), 'https://paint.visiostudioworks.com/views/login.php');
});

test('only static assets are edge-cached; PHP and private uploads never', async () => {
  assert.equal(isCacheable('GET', '/css/style.css'), true);
  assert.equal(isCacheable('GET', '/js/visualiser/engine.js'), true);
  assert.equal(isCacheable('GET', '/views/shop.php'), false);
  assert.equal(isCacheable('POST', '/css/style.css'), false);
  assert.equal(isCacheable('GET', '/images/requests/r1.jpg'), false);
  const calls = stubFetch(() => new Response('ok'));
  const res = await worker.fetch(req('/views/cart.php'), ENV);
  assert.equal(calls[0].init.cf, undefined, 'PHP pages must carry no cf cache options');
  assert.equal(res.headers.get('Cache-Control'), 'no-store');
  await worker.fetch(req('/css/style.css'), ENV);
  assert.deepEqual(calls[1].init.cf, { cacheEverything: true, cacheTtl: 600 });
});

test('Set-Cookie from the origin reaches the visitor', async () => {
  stubFetch(() => new Response('ok', { headers: { 'Set-Cookie': 'svsess=abc; path=/; HttpOnly; SameSite=Lax', 'Cache-Control': 'no-store, no-cache, must-revalidate' } }));
  const res = await worker.fetch(req('/views/login.php'), ENV);
  assert.match(res.headers.get('Set-Cookie'), /^svsess=abc/);
  assert.equal(res.headers.get('Cache-Control'), 'no-store, no-cache, must-revalidate');
});

test('without the secret configured the Worker refuses to proxy', async () => {
  const calls = stubFetch(() => new Response('ok'));
  const res = await worker.fetch(req('/'), { ORIGINS: ENV.ORIGINS });
  assert.equal(res.status, 503);
  assert.equal(calls.length, 0);
});
