PERSONNAGES PNG — VERSION 3.1

Dépose les images dans ce dossier avec ces noms exacts :
- bob.png
- patrick.png
- gary.png (facultatif, emplacement existant)

Privilégie des PNG à fond transparent, d'environ 600 à 1000 pixels de haut.
Évite de grandes marges transparentes autour du personnage.
Les images sont affichées en entier, sans étirement ni recadrage.
Bob et Patrick n'ont plus de fond ni de bordure ; leurs surprises au clic restent actives.
Les proportions et la hauteur s'adaptent au mobile.

Avec Docker, après avoir ajouté ou remplacé les fichiers :
docker compose up -d --build --force-recreate
Puis recharge la page avec Ctrl+F5 si une ancienne image reste affichée.

Sans image, le nom et l'emoji du personnage restent visibles.
Un fichier absent ou illisible ne bloque pas le site.
