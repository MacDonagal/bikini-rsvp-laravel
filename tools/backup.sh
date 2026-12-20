#!/bin/sh
# Sauvegarde à chaud de la base (service en marche) : ./tools/backup.sh
# Résultat : backups/rsvp-AAAAMMJJ-HHMMSS.db
set -e
cd "$(dirname "$0")/.."
mkdir -p backups
name="backups/rsvp-$(date +%Y%m%d-%H%M%S).db"
docker compose exec -T bikini-rsvp php -r '
$src = new SQLite3("/data/rsvp.db"); $dst = new SQLite3("/data/.backup.tmp");
$src->backup($dst); $dst->close(); $src->close();'
docker compose exec -T bikini-rsvp sh -c 'cat /data/.backup.tmp && rm /data/.backup.tmp' > "$name"
echo "Sauvegarde : $name"
