#!/bin/sh
# Runs before Apache on every container start (so on every deploy):
# checks the essential settings, prepares the data folders, applies any
# pending database migrations and, in the background, looks up the Twitch
# category of games that do not have one yet and starts the e-mail
# worker (every minute; it sends nothing unless e-mail is set to live).
set -eu

cd /var/www/html

case "${APP_KEY:-}" in
    ''|CHANGE_ME*)
        echo "StreamOrg: APP_KEY is not set. Generate one with: openssl rand -base64 32" >&2
        echo "           (it encrypts credentials and key vaults: keep it safe, never change it)" >&2
        exit 1
        ;;
esac

if [ -z "${DATABASE_URL:-}" ] && [ -z "${DB_HOST:-}" ]; then
    echo "StreamOrg: set DATABASE_URL (or DB_HOST, DB_NAME, DB_USER, DB_PASSWORD)." >&2
    exit 1
fi

# Volumes may be mounted empty or owned by root.
mkdir -p public/media tmp/sessions
chown -R www-data:www-data public/media tmp

# The database may still be starting: retry for about half a minute.
tries=0
until php bin/migrate.php; do
    tries=$((tries + 1))
    if [ "$tries" -ge 10 ]; then
        echo "StreamOrg: migrations failed; not starting." >&2
        exit 1
    fi
    echo "StreamOrg: database not ready, retrying in 3s…" >&2
    sleep 3
done

php bin/twitch_categories.php || true &

# The e-mail worker runs as the web server's user, never as root.
if command -v runuser >/dev/null 2>&1; then
    as_web="runuser -u www-data --"
else
    as_web=""
fi

(
    echo "StreamOrg: e-mail worker, overrun and usage rollup started (every 60s)." >&2
    while true; do
        $as_web php bin/mail_worker.php || echo "StreamOrg: e-mail worker run failed." >&2
        $as_web php bin/overrun.php || echo "StreamOrg: overrun run failed." >&2
        $as_web php bin/usage_rollup.php || echo "StreamOrg: usage rollup failed." >&2
        $as_web php bin/geoip_update.php || echo "StreamOrg: IP location update failed." >&2
        sleep 60
    done
) &

(
    while true; do
        $as_web php bin/twitch_hours.php || echo "StreamOrg: Twitch hours not collected; trying again." >&2
        sleep 60
    done
) &

exec "$@"
