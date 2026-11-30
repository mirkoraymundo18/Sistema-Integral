#!/bin/sh
set -eu
cd /var/www/html

if [ -z "${APP_KEY:-}" ] || [ -z "${DB_URL:-}" ]; then
    echo 'Faltan APP_KEY o DB_URL en las variables privadas del servicio.' >&2
    exit 1
fi
# Render generates a base64-encoded 256-bit value without Laravel's prefix.
export APP_KEY="base64:${APP_KEY#base64:}"
export PGSSLROOTCERT=/etc/ssl/certs/ca-certificates.crt
export DB_URL="$(php -r '$url = getenv("DB_URL"); if (preg_match("/([?&])sslmode=[^&]*/", $url)) { $url = preg_replace_callback("/([?&])sslmode=[^&]*/", fn ($match) => $match[1]."sslmode=verify-full", $url); } else { $url .= (str_contains($url, "?") ? "&" : "?")."sslmode=verify-full"; } echo $url;')"
export APP_URL="${RENDER_EXTERNAL_URL:-${APP_URL:-}}"
case "$APP_URL" in
    https://*) ;;
    *) echo 'APP_URL debe usar HTTPS.' >&2; exit 1 ;;
esac

php artisan config:cache
php artisan migrate --force --no-interaction
php artisan demo:preparar-hosting --no-interaction
php artisan route:cache
php artisan view:cache

# Free instances stop on idle. Expiration also runs when opening the dashboard,
# lots and reservations, and when attempting a new reservation.
php artisan schedule:work --no-interaction &
scheduler_pid=$!
apache2-foreground &
apache_pid=$!
stop_services() {
    kill -TERM "$scheduler_pid" "$apache_pid" 2>/dev/null || true
}
trap stop_services TERM INT
set +e
wait "$apache_pid"
exit_code=$?
stop_services
wait "$scheduler_pid" 2>/dev/null
exit "$exit_code"
