Application web PHP de suivi d'avancement des affaires (Idem-eau, Orgon). Voir README.md.

## Règles

- **PHP simple** : pas de framework, pas de Composer, pas de Node, pas d'étape de build. Le code doit rester lisible par quelqu'un qui apprend.
- **Noms et commentaires en français**, comme le reste du code. Chaque fichier commence par un commentaire qui dit à quoi il sert.
- `public/` est le seul dossier visible depuis le navigateur ; la logique est dans `src/`.
- Un seul endroit pour chaque chose : le calcul dans `src/calcul.php`, le SQL dans `src/base.php`, la lecture du JSON dans `src/affaire.php`. Le JavaScript ne calcule rien, il affiche ce que le serveur renvoie.
- Tout texte venant d'un fichier importé passe par `e()` avant d'être écrit dans le HTML ; tout SQL utilise des requêtes préparées.
- Les exports de chiffrage contiennent des prix et des noms de clients : ne jamais en ajouter au dépôt.
- Tout tourne dans Docker (`docker compose`). Sur ce poste, le moteur Docker est celui d'Orvaen, pas Docker Desktop.
- `apk/` : application Android minimale (une classe Java, une WebView), construite sans Gradle. Ne pas y ajouter de dépendance.

## Commandes

```bash
php tests/calcul.php                    # tests (à lancer avant de dire qu'une tâche est finie)
php -l <fichier>                        # vérifier la syntaxe d'un fichier
php -S localhost:8000 -t public         # lancer le site sans Docker
docker compose up -d --build            # lancer le site dans Docker (port 8090)
docker compose run --rm --build apk     # construire l'APK
```
