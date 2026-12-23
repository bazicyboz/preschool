#!/usr/bin/env bash
# Run on the Hostinger server after each deployment, from the site folder:
#   bash post-deploy.sh
# First time: copy api/.env.hostinger.example to api/.env and fill it in.
# If `php -v` is not 8.3, run it as: PHP=/opt/alt/php83/usr/bin/php bash post-deploy.sh
set -euo pipefail
cd "$(dirname "$0")/api"
PHP="${PHP:-php}"

if [ ! -f .env ]; then
  echo "api/.env is missing. Copy api/.env.hostinger.example to api/.env and fill in the database details first." >&2
  exit 1
fi

# Secrets are made here, on the server, and never leave it.
if ! grep -q '^APP_KEY=base64:' .env; then
  "$PHP" artisan key:generate --force
fi
for key in JWT_SECRET PAYMENT_WEBHOOK_SECRET; do
  if ! grep -qE "^${key}=.+" .env; then
    value="$("$PHP" -r 'echo bin2hex(random_bytes(32));')"
    if grep -q "^${key}=" .env; then
      sed -i "s|^${key}=.*|${key}=${value}|" .env
    else
      printf '%s=%s\n' "$key" "$value" >> .env
    fi
  fi
done

mkdir -p storage/app/private storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

# Drop cached config and routes from the last release before migrating.
rm -f bootstrap/cache/config.php bootstrap/cache/routes-v7.php bootstrap/cache/events.php
"$PHP" artisan migrate --force
"$PHP" artisan optimize:clear
"$PHP" artisan db:seed --class='Database\Seeders\PermissionSeeder' --force
"$PHP" artisan optimize

echo "Done. Check https://$(grep '^APP_URL=' .env | cut -d/ -f3)/api/v1/health"
