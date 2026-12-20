#!/bin/sh
# Prépare /data (base + clé) puis lance Apache.
set -e
cd /var/www/html

# Clé de chiffrement Laravel : générée une seule fois et gardée dans data/ (sessions, liens signés).
if [ -z "$APP_KEY" ]; then
  if [ ! -s /data/app.key ]; then
    php -r 'echo "base64:".base64_encode(random_bytes(32));' > /data/app.key
    chmod 600 /data/app.key
    echo "Nouvelle clé APP_KEY créée dans data/app.key"
  fi
  APP_KEY="$(cat /data/app.key)"
  export APP_KEY
fi

touch /data/rsvp.db
mkdir -p /data/sessions
chown -R www-data:www-data /data storage bootstrap/cache

su -s /bin/sh www-data -c "php artisan migrate --force --no-interaction" 
su -s /bin/sh www-data -c "php artisan config:cache && php artisan route:cache && php artisan view:cache" >/dev/null

exec "$@"
