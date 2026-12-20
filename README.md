# Bikini RSVP · version Laravel

Site d'invitation en français, ambiance Bikini Bottom (« Nos 30 ans sous l'océan »).
Les invités répondent pour leur foyer avec **une fiche par personne** (allergies et
régimes pour la commande des platines de pizza) et peuvent **modifier leur réponse**
plus tard. L'administration calcule le nombre de platines à commander.

C'est le **portage Laravel** du site d'origine en Python (FastAPI), à partir de sa
version 4.22 : mêmes pages, mêmes adresses, même apparence, mêmes sons et easter eggs.

**Stack :** Laravel 13 · PHP 8.3 · SQLite · Apache (Docker). Pas de Node ni de Vite :
le CSS et le JS sont servis tels quels depuis `public/static/`. Le site fonctionne même
sans JavaScript.

## Installation sur le serveur

Prérequis : Docker avec Docker Compose, et git. Le dépôt est privé : sur le serveur,
se connecter une fois avec `gh auth login` (GitHub CLI) ou utiliser une clé de déploiement
en lecture seule.

1. Cloner le dépôt et préparer la configuration :

   ```sh
   git clone https://github.com/MacDonagal/bikini-rsvp-laravel.git
   cd bikini-rsvp-laravel
   cp .env.example .env
   ```

2. Compléter `.env` :
   - `ADMIN_PASSWORD` : mot de passe unique, 12 caractères minimum ;
   - `EVENT_LOCATION`, et si besoin `EVENT_DATE`, `EVENT_TITLE`, `EVENT_DRESS_CODE` ;
   - `SITE_URL` : l'adresse publique (ex. `https://fete.mondomaine.be`) ;
   - `APP_KEY` peut rester vide : la clé est générée au premier démarrage et gardée
     dans `data/app.key` (à sauvegarder avec la base).

3. Copier les images et sons personnels (ils ne sont pas dans git) :
   `public/static/branding/*.png`, `public/static/characters/*.png`,
   `public/static/audio/*.mp3` et `public/static/audio/sfx/*.mp3`.

4. Lancer :

   ```sh
   docker compose up -d --build
   ```

Le site répond sur `http://<ip-du-serveur>:8088`, l'administration sur `/admin`.
Au démarrage, le conteneur crée les tables manquantes puis met la configuration en cache.

Pour le HTTPS (Cloudflare Tunnel ou reverse proxy), même principe que la version Python :
une fois en place, `COOKIE_SECURE=true` et `SITE_URL=https://…` dans `.env`, puis
`docker compose up -d`.

## Passer de la version Python à la version Laravel

La base SQLite est **compatible** : les réponses, invités, liens de modification,
textes du guide et réglages sont repris tels quels.

1. Sauvegarder la base Python : `./tools/backup.sh` dans le dossier `bikini-rsvp`.
2. Arrêter l'ancien site : `docker compose down` dans le dossier `bikini-rsvp`.
3. Copier la base et les fichiers personnels vers le nouveau dossier :

   ```sh
   mkdir -p ../bikini-rsvp-laravel/data
   cp data/rsvp.db ../bikini-rsvp-laravel/data/rsvp.db
   cp app/static/branding/*.png ../bikini-rsvp-laravel/public/static/branding/
   cp app/static/characters/*.png ../bikini-rsvp-laravel/public/static/characters/
   cp app/static/audio/*.mp3 ../bikini-rsvp-laravel/public/static/audio/
   cp app/static/audio/sfx/*.mp3 ../bikini-rsvp-laravel/public/static/audio/sfx/
   ```

4. Reprendre les valeurs du `.env` Python (sauf `SESSION_SECRET`, inutile ici), puis
   `docker compose up -d --build` dans `bikini-rsvp-laravel`.

⚠️ **Co-organisateurs** : leurs mots de passe étaient chiffrés en *scrypt* par Python,
un format que PHP ne sait pas vérifier. Ils ne peuvent donc plus se connecter tant que
l'administrateur principal ne leur a pas redéfini un mot de passe (`/admin` →
« Équipe d'organisation », même identifiant + nouveau mot de passe).
Les invités, eux, ne voient aucune différence : leurs liens `/reponse/…` restent valables.
Le cookie « reprendre ma réponse » sur l'accueil est par contre à refaire (il suffit de
rouvrir son lien une fois).

## Instance de démo

Dans un deuxième dossier avec son propre `.env` (`EVENT_TITLE` contenant « DÉMO »,
un autre `PORT`, Telegram vide) :

```sh
docker compose -p bikini-rsvp-demo exec bikini-rsvp php artisan bikini:demo
```

```sh
docker compose -p bikini-rsvp-demo exec bikini-rsvp php artisan bikini:demo --reset
```

La commande refuse de tourner si `EVENT_TITLE` ne contient pas « DÉMO ». Penser à
renommer le conteneur de la démo avec un `docker-compose.override.yml`
(`container_name: bikini-rsvp-demo`).

## Mises à jour et sauvegardes

```sh
./tools/update.sh
```

Sauvegarde la base, récupère la dernière version (`git pull`) puis reconstruit le conteneur.

```sh
./tools/backup.sh
```

Copie à chaud de la base dans `backups/rsvp-AAAAMMJJ-HHMMSS.db`. Sauvegarder aussi
`data/app.key`.

## Notifications Telegram

Identiques à la version Python : `TELEGRAM_BOT_TOKEN` (donné par @BotFather) et
`TELEGRAM_CHAT_ID` dans `.env`, puis le bouton « Envoyer un message de test » dans `/admin`.
La notification part après la réponse à l'invité : une panne de Telegram ne bloque jamais
une inscription.

## Développement

```sh
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve
```

Dans le `.env` de développement : `APP_ENV=local`, `APP_DEBUG=true` et
`DB_DATABASE=` vers un fichier local (ex. `/chemin/absolu/data/dev.db`).

Tests :

```sh
php artisan test
```

```sh
node --test tests/*.cjs
```

## Organisation du code

| Dossier | Contenu |
| --- | --- |
| `routes/web.php` | Toutes les adresses du site |
| `app/Http/Controllers/` | Accueil, formulaire (invité et admin), administration |
| `app/Support/` | Logique métier : formulaire et police de Bikini Bottom (`RsvpForm`), platines (`Replies`), Telegram, textes du guide, jetons d'envoi |
| `app/Models/` | Tables SQLite (mêmes noms que la version Python) |
| `resources/views/` | Pages Blade (portage des gabarits Jinja) |
| `public/static/` | CSS, JS, icônes, sons et images |
| `config/bikini.php` | Réglages lus dans `.env` |

## Différences avec la version Python

- Le jeton CSRF des formulaires s'appelle `_token` (au lieu de `csrf_token`).
- Le limiteur de connexions admin utilise le cache de Laravel : plus de table `login_attempts`
  (elle peut rester dans une base reprise, elle est simplement ignorée).
- Les en-têtes de cache des fichiers statiques sont posés par Apache (`docker/apache.conf`).
