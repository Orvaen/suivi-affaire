# Suivi affaire — Idem-eau Orgon

Application de suivi d'avancement des affaires de tuyauterie, développée pour Idem-eau (site d'Orgon).

Elle charge l'export JSON d'un chiffrage et l'affiche comme une feuille de tableur : on saisit l'avancement de chaque ligne, et celui des groupes, des familles et de l'affaire entière est calculé automatiquement, pondéré par le prix et le montage. Une seconde feuille, « Synthèse », montre les mêmes chiffres en graphiques.

C'est un site en **PHP simple** (sans framework), qui tourne dans **Docker**. L'application Android est une petite coque qui affiche ce site.

## Démarrer

```bash
git clone http://192.168.70.13:3030/Rayan/suivi-affaire.git
cd suivi-affaire
docker compose up -d --build
```

Le site est ensuite sur `http://<adresse-du-serveur>:8090`.

| Commande | Effet |
| --- | --- |
| `docker compose up -d --build` | Construit l'image et démarre le site |
| `docker compose logs -f web` | Affiche les journaux |
| `docker compose down` | Arrête le site (les données sont gardées) |
| `git pull && docker compose up -d --build` | Met à jour vers la dernière version |
| `docker compose run --rm --build apk` | Construit l'application Android |

Les réglages se mettent dans un fichier `.env` (copier `.env.exemple`) :

| Variable | Rôle | Par défaut |
| --- | --- | --- |
| `SUIVI_PORT` | Port du site sur le serveur | `8090` |
| `ADRESSE_SERVEUR` | Adresse que l'application Android ouvre | vide : demandée au premier lancement |
| `VERSION` | Version affichée de l'application Android | `1.0.0` |
| `ID_APPLICATION` | Identifiant Android | `com.eitc.suiviaffaire` |

## Utilisation

- **Importer une affaire** : bouton « Importer une affaire » de la page d'accueil, puis choisir l'export `.json` du chiffrage.
- **Saisir l'avancement** : dans la colonne « Avancement », taper un pourcentage puis Entrée. C'est enregistré aussitôt (message en bas à droite), et les totaux du groupe, de la famille et de l'affaire se mettent à jour. 
- **Se déplacer comme dans Excel** : flèches, Tab, Début / Fin ; Maj + flèches, Maj + clic ou glisser pour sélectionner une plage (la somme s’affiche en bas à droite) ; Ctrl + C pour la copier vers Excel ; taper un chiffre, Entrée ou F2 pour saisir, Échap pour annuler ; Espace pour plier.
- **Voir un calcul** : cliquer sur une case chiffrée (Avancement, Réalisé, Reste à faire, Base, Part) affiche une bulle avec la règle et les vrais chiffres.
- **Plier / déplier** : boutons `+` / `−` de la colonne A, ou boutons `1 2 3 4` (familles, groupes, lignes, articles).
- **Rechercher** par nom de groupe ou par repère, et **filtrer par famille**.
- **Couleurs** : chaque famille a sa couleur (rangée de la famille, de ses groupes, liseré de ses lignes, graphiques). Une ligne terminée passe au vert.
- **Synthèse** (onglet en bas) : avancement par famille, poids des familles, évolution jour après jour, état des lignes, groupes où il reste le plus à faire.
- **Exporter (CSV)** : toutes les lignes avec leur avancement, à ouvrir dans Excel.
- **Mettre à jour** : réimporter un export portant la **même référence** remplace le chiffrage et garde les avancements déjà saisis.
- **Supprimer** : efface l'affaire, ses avancements et son historique, pour tout le monde. Définitif.

## Application Android

L'application est une seule classe Java qui affiche le site dans une WebView. Elle se construit avec les outils de base d'Android (aapt2, d8, apksigner) : **pas de Gradle, pas de Node, pas de React Native**. La construction prend quelques secondes et ne charge pas la machine.

```bash
docker compose run --rm --build apk
```

La première fois, Docker télécharge les outils Android (environ 1 Go, une seule fois). Ensuite :

1. l'APK est rangé dans un volume partagé avec le site ;
2. la page d'accueil du site affiche un bouton **« Application Android »** ;
3. sur le téléphone, ouvrir le site dans le navigateur, toucher ce bouton, puis accepter l'installation depuis une source inconnue.

À savoir :

- **Le téléphone doit joindre le serveur** (Wi-Fi de l'entreprise ou VPN). L'application ne garde rien sur le téléphone et ne fonctionne pas hors ligne.
- **Adresse du serveur** : celle de `ADRESSE_SERVEUR` au moment de la construction. Si elle est vide, ou si le serveur ne répond pas, l'application propose de la saisir.
- **Clé de signature** : créée à la première construction et gardée dans le volume Docker `cle-apk`. Ne pas supprimer ce volume : sans cette clé, une nouvelle version ne s'installe plus par-dessus l'ancienne (il faut désinstaller d'abord).
- L'ancienne application (Expo, `com.anonymous.suiviaffaire`) est une application différente : la désinstaller à la main.

## Données

- Tout est enregistré **sur le serveur**, dans une base SQLite (`suivi-affaire.db`) rangée dans le volume Docker `donnees`. Les avancements sont donc partagés entre tous les postes et tous les téléphones.
- Le volume survit aux mises à jour (`up --build`) et à `docker compose down`. Seul `docker compose down -v` l'efface.
- Sauvegarde : `docker compose cp web:/var/www/donnees/suivi-affaire.db sauvegarde.db`
- **Il n'y a pas de connexion ni de mot de passe** : toute personne qui peut ouvrir l'adresse peut lire, modifier et supprimer. À réserver au réseau interne.
- Les exports de chiffrage contiennent des prix et des noms de clients : ne pas les ajouter au dépôt.

## Format du fichier importé

L'export JSON du chiffrage, au format `eitc-chiffrage/affaire` :

```json
{
  "affaire": { "reference": "…", "nom": "…", "client": "…", "revision": "A" },
  "totaux": { "total": 0, "fourniture": 0, "prefa": 0, "montage": 0 },
  "groupes": [
    {
      "id": "…", "nom": "…", "poste": "…", "total": 0, "montage": 0,
      "lignes": [
        { "id": "…", "nom": "…", "tagPid": "…", "type": "LIGNE_TUYAUTERIE", "total": 0, "montage": 0 }
      ]
    }
  ]
}
```

- `affaire` alimente le titre et le sous-titre ; `affaire.reference` sert à reconnaître une mise à jour.
- La famille d'un groupe est son `poste` ou, à défaut, le premier mot de son nom.
- Un groupe sans ligne compte comme une seule ligne.

## Calcul de l'avancement

Chaque ligne compte pour sa **base = prix + montage** (champs `total` et `montage` de l'export) : une ligne qui vaut 10 000 € pèse deux fois plus qu'une ligne à 5 000 €.

```
réalisé d'une ligne = base × avancement
avancement          = somme des réalisés ÷ somme des bases
```

Exemple : une ligne à 9 000 € terminée et une ligne à 1 000 € non commencée donnent un groupe à 90 %, et non 50 %. La même règle sert pour un groupe, une famille et l'affaire. Si aucune ligne n'a de prix, c'est une moyenne simple.

## Structure du projet

```
suivi-affaire/
├── Dockerfile            Image du site (PHP + Apache)
├── docker-compose.yml    Le site, la fabrique de l'APK et leurs volumes
├── public/               Ce que le navigateur peut voir
│   ├── index.php             Point d'entrée : pages et actions
│   ├── style.css             Toute la mise en forme
│   └── app.js                Saisie, plier / déplier, recherche
├── src/                  La logique, hors d'atteinte du navigateur
│   ├── affaire.php           Lecture du fichier JSON → Affaire, Familles, Groupes, Lignes
│   ├── calcul.php            Calcul des pourcentages d'avancement
│   ├── tableau.php           Les rangées de la feuille « Suivi »
│   ├── graphes.php           Les graphiques de la feuille « Synthèse »
│   ├── base.php              Enregistrement (SQLite)
│   ├── format.php            Mise en forme des nombres
│   └── vues/                 Le HTML des pages
├── tests/calcul.php      Tests du calcul, données fictives
└── apk/                  L'application Android
    ├── Dockerfile            Java + outils Android
    ├── construire.sh         Les six étapes de la construction
    ├── AndroidManifest.xml
    └── java/app/suivi/MainActivity.java
```

## Développer

Avec PHP 8.4 ou plus installé sur le poste, le site se lance sans Docker :

```bash
php -S localhost:8000 -t public     # la base est alors créée dans donnees/
php tests/calcul.php                # tests, à lancer avant chaque commit
```

Dans Docker : `docker compose exec web php /var/www/tests/calcul.php`

## Dépôt Git

```
http://192.168.70.13:3030/Rayan/suivi-affaire.git
```

Accessible uniquement depuis le réseau de l'entreprise.

---

Application interne Idem-eau — Orgon.
