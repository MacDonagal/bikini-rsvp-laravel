#!/bin/sh
# Mise à jour depuis GitHub, sans perdre les réponses : ./tools/update.sh
set -e
cd "$(dirname "$0")/.."
./tools/backup.sh || echo "Sauvegarde ignorée (le service ne tourne pas ?)"
git pull --ff-only
docker compose up -d --build
docker compose ps
