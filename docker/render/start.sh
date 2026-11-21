#!/bin/sh
set -eu

: "${APP_SECRET:?Set APP_SECRET}"
: "${DATABASE_URL:?Set the direct Neon connection URL}"
# Override mail settings retained by an existing Render service.
export MAILER_DSN=null://null MAILER_FROM=no-reply@example.com
export APP_BASE_URL="${APP_BASE_URL:-${RENDER_EXTERNAL_URL:?Set the public HTTPS URL}}"

if [ "${RENDER:-}" = true ]; then
    ln -sf /etc/nginx/render-edge.conf /etc/nginx/conf.d/render-edge.conf
fi

runuser -u www-data -- php bin/console doctrine:migrations:migrate --no-interaction
runuser -u www-data -- php bin/console app:demo:seed --no-interaction
php-fpm --daemonize
exec nginx -g 'daemon off;'
