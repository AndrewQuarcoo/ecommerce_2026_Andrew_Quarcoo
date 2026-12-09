#!/usr/bin/env bash
# AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
# deploy.sh — copy the shop to the live server and install it.
#   tools/deploy.sh                  copy the app to the course server and install
#   tools/deploy.sh --worker         also deploy the paint.visiostudioworks.com Worker
#   tools/deploy.sh --proxy-secret   (re)create the secret the Worker and the app share,
#                                    writing it straight to the server and to Cloudflare;
#                                    it is never stored on this machine
# Needs key-based SSH to the server (see README, "Deploying"). Credentials
# are never uploaded from here: on the first deploy the server's own
# shoppn config (database login and Paystack test keys) is copied into
# place, so no password passes through this script.
set -euo pipefail
HOST=andrew.quarcoo@169.239.251.102
PORT=422
APP=public_html/studiovisio
KEY=(); [ -f ~/.ssh/ecom_deploy ] && KEY=(-i ~/.ssh/ecom_deploy)
cd "$(dirname "$0")/.."
WORKER=0; ROTATE=0
for arg in "$@"; do
  case "$arg" in
    --worker) WORKER=1 ;;
    --proxy-secret) ROTATE=1; WORKER=1 ;;
    *) echo "unknown option: $arg" >&2; exit 2 ;;
  esac
done

echo "› packing"
COPYFILE_DISABLE=1 tar --no-xattrs --exclude='./core/db_cred.php' --exclude='./core/paystack_cred.php' --exclude='./core/proxy_cred.php' \
    --exclude='./deploy' --exclude='./docs' --exclude='./node_modules' \
    --exclude='./error/*.log' --exclude='./images/requests/*.jpg' --exclude='./images/requests/*.png' \
    --exclude='./images/requests/*.webp' --exclude='./images/products/p[0-9]*' --exclude='.DS_Store' --exclude='./DEMO.md' \
    -czf /tmp/studiovisio.tgz .

echo "› uploading"
scp "${KEY[@]}" -P $PORT -q /tmp/studiovisio.tgz $HOST:studiovisio.tgz

echo "› installing"
ssh "${KEY[@]}" -p $PORT $HOST bash -s <<REMOTE
set -euo pipefail
mkdir -p $APP && tar -xzf ~/studiovisio.tgz -C $APP && rm ~/studiovisio.tgz
cd $APP
chmod -R a+rX . 2>/dev/null || true   # files the web server created (logs, uploads) are not ours to chmod
SHOPPN=~/public_html/shoppn
# Same owner, mode and contents as the shoppn files that already work here
# (whether PHP runs as this user or as the web server's).
[ -f core/db_cred.php ] || cp -p \$SHOPPN/core/db_cred.php core/db_cred.php
[ -f core/paystack_cred.php ] || cp -p \$SHOPPN/core/paystack_cred.php core/paystack_cred.php
# PHP runs as www-data, which must write uploads and the error log, and the
# host has no ACLs or shared group. 1777 (as /tmp) lets www-data write while
# the sticky bit stops other accounts on this shared server from deleting or
# replacing our .htaccess files, which forbid scripts (images/) and all web
# access (images/requests/, error/).
for d in images/products images/requests error; do chmod 1777 \$d 2>/dev/null || true; done
find . -name '._*' -delete 2>/dev/null || true   # macOS resource forks from old uploads
php tools/install.php --if-missing
REMOTE

if [ $WORKER = 1 ]; then
  echo "› worker"
  (cd deploy/worker && npm test --silent >/dev/null && npx --yes wrangler deploy | tail -4)
fi
if [ $ROTATE = 1 ]; then
  echo "› proxy secret"
  SECRET=$(openssl rand -hex 32)
  # Written with the same owner and mode as db_cred.php, which PHP can already read.
  printf '%s' "$SECRET" | ssh "${KEY[@]}" -p $PORT $HOST "cd $APP/core && umask 077 && \
    { printf '<?php\n// Shared with the paint.visiostudioworks.com Worker (tools/deploy.sh --proxy-secret).\n'; \
      printf \"define('SV_PROXY_SECRET', '%s');\n\" \"\$(cat)\"; } > proxy_cred.php.new && \
    chmod --reference=db_cred.php proxy_cred.php.new && mv proxy_cred.php.new proxy_cred.php"
  (cd deploy/worker && printf '%s' "$SECRET" | npx --yes wrangler secret put PROXY_SECRET >/dev/null)
  unset SECRET
fi
echo "› done: http://169.239.251.102:442/~andrew.quarcoo/studiovisio/"
if [ $WORKER = 1 ]; then echo "        https://paint.visiostudioworks.com/"; fi
