<?php
/**
 * proxy_cred.php — the secret shared with the paint.visiostudioworks.com
 * Cloudflare Worker (copy to proxy_cred.php; never commit the real one).
 *
 * The same value is stored in the Worker as the secret PROXY_SECRET:
 *   cd deploy/worker && npx wrangler secret put PROXY_SECRET
 * tools/deploy.sh --proxy-secret creates both sides for you.
 * At least 32 characters; e.g. `openssl rand -hex 32`.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
define('SV_PROXY_SECRET', 'change-me-to-64-hex-characters-from-openssl-rand-hex-32');
