# Historique des versions

## Version 5.0 — Bikini Bottom passe à Laravel

- Le site est réécrit en **Laravel 13 (PHP 8.3)**, à partir de la version Python 4.22 :
  mêmes pages, mêmes adresses, même apparence, mêmes sons et mêmes easter eggs
  (police de Bikini Bottom avec Fabrice et Océane, gyrophares, Fred « MA JAMBE »).
- **Base compatible** : le fichier `rsvp.db` de la version Python est repris tel quel
  (mêmes tables et colonnes). Seule exception : les mots de passe des co-organisateurs,
  enregistrés en *scrypt* par Python, ne sont pas lisibles par PHP. L'administrateur
  principal doit leur redéfinir un mot de passe dans « Équipe ».
- Connexion admin limitée à 5 essais par quart d'heure et par adresse (limiteur de Laravel).
- Notification Telegram envoyée après la réponse à l'invité (la page « Merci » ne l'attend pas).
- `php artisan bikini:demo [--reset]` remplace `tools/seed_demo.py` (même garde-fou « DÉMO »).
- Image Docker `php:8.3-apache`, clé `APP_KEY` générée au premier démarrage et gardée dans `data/`.
