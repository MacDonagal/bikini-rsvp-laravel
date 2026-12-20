# Historique des versions

## Version 5.1 — Boutons revus

- Une seule famille de boutons, trois niveaux : principal (plein, gros relief), secondaire
  (même relief, plus discret) et destructif discret.
- « Supprimer » dans les réponses passe en contour corail (se remplit au survol) : il ne
  crie plus plus fort que « Copier le lien » juste à côté.
- Liens d'agenda et d'itinéraire : même matière que les boutons (contour, relief, survol jaune).
- Survol plus net (le bouton se soulève), petits boutons de l'admin à 44 px pour le doigt,
  « Copier le lien » sur une seule ligne sur téléphone.
- « Filtrer » aligné sur les champs de recherche ; icône « + » dessinée au lieu de l'emoji ➕.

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
