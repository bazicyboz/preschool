#!/usr/bin/env bash
# Builds the folder that Hostinger deploys from the `hostinger` branch:
#   .htaccess, api/ (with vendor/), site/ (the static web app), post-deploy.sh
# Usage: deploy/hostinger/build-bundle.sh [output-dir]   (default: dist)
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
OUT="$(mkdir -p "${1:-dist}" && cd "${1:-dist}" && pwd)"
find "$OUT" -mindepth 1 -maxdepth 1 ! -name .git -exec rm -rf {} +

rsync -a --exclude vendor --exclude node_modules --exclude tests --exclude .env --exclude .env.testing \
  --exclude phpunit.xml --exclude 'storage/logs/*.log' --exclude 'storage/framework/*/*' --exclude 'storage/app/private/*' \
  --exclude 'bootstrap/cache/*.php' "$ROOT/api/" "$OUT/api/"
(cd "$OUT/api" && composer install --no-dev --optimize-autoloader --no-interaction --no-progress --prefer-dist)
rm -f "$OUT/api/.gitignore"
cp "$ROOT/deploy/hostinger/env.example" "$OUT/api/.env.hostinger.example"

(cd "$ROOT/web" && npm ci --no-audit --no-fund && NEXT_PUBLIC_API_URL=/api/v1 npm run build:static)
cp -r "$ROOT/web/out" "$OUT/site"

cp "$ROOT/deploy/hostinger/htaccess" "$OUT/.htaccess"
cp "$ROOT/deploy/hostinger/gitignore" "$OUT/.gitignore"
cp "$ROOT/deploy/hostinger/post-deploy.sh" "$OUT/post-deploy.sh"
cp "$ROOT/DEPLOY-HOSTINGER.md" "$OUT/DEPLOY-HOSTINGER.md"
echo "Bundle ready in $OUT"
