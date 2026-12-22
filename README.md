# Suivi affaire — Idem-eau Orgon

Application mobile de suivi d'avancement des affaires de tuyauterie, développée pour Idem-eau (site d'Orgon).

Elle charge l'export JSON d'un chiffrage, puis permet de saisir sur le terrain l'avancement de chaque ligne. L'avancement des groupes, des familles et de l'affaire entière est calculé automatiquement, pondéré par le prix et le montage.

## Sommaire

- [Fonctionnalités](#fonctionnalités)
- [Technologies](#technologies)
- [Prérequis](#prérequis)
- [Installation](#installation)
- [Lancer l'application en développement](#lancer-lapplication-en-développement)
- [Connexion à EAS](#connexion-à-eas)
- [Android : générer et installer l'APK](#android--générer-et-installer-lapk)
- [Docker : héberger la version web](#docker--héberger-la-version-web)
- [Format du fichier importé](#format-du-fichier-importé)
- [Calcul de l'avancement](#calcul-de-lavancement)
- [Données et confidentialité](#données-et-confidentialité)
- [Structure du projet](#structure-du-projet)
- [Qualité du code](#qualité-du-code)
- [Dépôt Git](#dépôt-git)

## Fonctionnalités

- **Import d'une affaire** depuis un fichier `.json` exporté du chiffrage.
- **Saisie de l'avancement** ligne par ligne : case à cocher (0 % / 100 %) ou pourcentage libre.
- **Avancement pondéré par le prix + le montage** pour chaque groupe, chaque famille (CLA, BAE, BTE…) et l'affaire entière.
- **Camemberts d’avancement** à quatre niveaux (affaire, famille, groupe, ligne) : vert = terminé, gris = à faire.
- **Calcul expliqué au toucher** : voir ce que la ligne apporte au groupe et sa valeur (total + montage), sans changer la formule de suivi.
- **Recherche** par nom de groupe ou par repère, et **filtre par famille**.
- **Détail des chiffres** : total, fourniture, préfa, montage, supportage, heures de montage, poids, pouces.
- **Suppression de l'affaire** avec fenêtre de confirmation.
- **Fonctionnement hors ligne** : les données sont enregistrées sur l'appareil et retrouvées au lancement suivant.
- **Thèmes clair et sombre**, selon le réglage du téléphone.

## Technologies

| Élément | Version |
| --- | --- |
| Expo SDK | 58 |
| React Native | 0.88 |
| React | 19 |
| TypeScript | 6 |
| Navigation | Expo Router (routes dans `src/app/`) |
| Stockage local | `expo-sqlite` (mobile), `localStorage` (web) |
| Import de fichier | `expo-document-picker` |

## Prérequis

- [Node.js](https://nodejs.org/) (version LTS) et npm.
- Git.
- Un compte [Expo](https://expo.dev/) ayant accès au projet, pour les builds EAS.
- Pour tester sur Android : un téléphone avec le débogage USB activé, ou un émulateur Android Studio.

## Installation

```bash
git clone http://192.168.70.13:3030/Rayan/suivi-affaire.git
cd suivi-affaire
npm install
```

Pour ajouter une dépendance, toujours passer par Expo, qui choisit la version compatible avec le SDK :

```bash
npx expo install <paquet>
```

## Lancer l'application en développement

```bash
npx expo start
```

Le terminal affiche un QR code et les raccourcis pour ouvrir l'application sur Android ou dans le navigateur.

| Commande | Effet |
| --- | --- |
| `npx expo start` | Démarre le serveur de développement |
| `npm run web` | Ouvre l'application dans le navigateur |
| `npm run android` | Compile et lance l'application sur un appareil ou émulateur Android |

> L'application utilise des modules natifs (SQLite, sélecteur de fichiers). Pour un test fidèle sur téléphone, utiliser un build de développement ou l'APK plutôt qu'Expo Go.

Les dossiers `android/` et `ios/` sont générés automatiquement et ignorés par Git. Ne pas les modifier à la main : la configuration native se fait dans `app.json`.

## Connexion à EAS

Les builds sont réalisés dans le cloud par [EAS Build](https://docs.expo.dev/build/introduction/). Aucune installation globale n'est nécessaire, les commandes passent par `npx eas-cli@latest`.

**Se connecter :**

```bash
npx eas-cli@latest login
```

**Vérifier le compte connecté :**

```bash
npx eas-cli@latest whoami
```

Le projet est déjà relié à EAS : son identifiant (`extra.eas.projectId`) est dans `app.json` et les profils de build sont dans `eas.json`. Il n'y a rien à reconfigurer après un clone.

**Connexion sans saisie (intégration continue, script) :** créer un jeton d'accès sur <https://expo.dev/settings/access-tokens>, puis le fournir dans la variable d'environnement `EXPO_TOKEN`. Aucun `login` n'est alors nécessaire.

```bash
EXPO_TOKEN=mon_jeton npx eas-cli@latest build -p android --profile preview
```

Ne jamais enregistrer ce jeton dans le dépôt.

## Android : générer et installer l'APK

### Générer l'APK

```bash
npx eas-cli@latest build -p android --profile preview
```

Le profil `preview` produit un fichier `.apk` installable directement (par défaut, EAS produit un `.aab` destiné au Play Store). À la fin du build, le terminal et la page du build sur expo.dev donnent le lien de téléchargement.

### Profils disponibles (`eas.json`)

| Profil | Résultat |
| --- | --- |
| `preview` | APK installable — profil à utiliser pour diffuser l'application |
| `preview2` | APK produit par la commande Gradle `:app:assembleRelease` |
| `preview3` | Build de développement (client de développement) |
| `preview4` | Distribution interne |
| `production` | Build de production (`.aab`) |

### Installer sur un téléphone

- Ouvrir le lien du build sur le téléphone, télécharger l'APK et accepter l'installation depuis une source inconnue ;
- ou, téléphone branché en USB avec le débogage activé :

  ```bash
  adb install chemin/vers/le/fichier.apk
  ```

### Installer sur un émulateur

```bash
npx eas-cli@latest build:run -p android --latest
```

Cette commande télécharge le dernier build et l'installe sur l'émulateur ouvert.

### Identité de l'application

| Réglage | Valeur | Fichier |
| --- | --- | --- |
| Nom affiché | `suivi-affaire` | `app.json` → `expo.name` |
| Identifiant Android | `com.anonymous.suiviaffaire` | `app.json` → `expo.android.package` |
| Version | `1.0.0` | `app.json` → `expo.version` |

L'identifiant Android est encore celui généré par défaut. Il est à remplacer par un identifiant Idem avant toute diffusion large : le changer plus tard oblige à désinstaller l'ancienne application.

## Docker : héberger la version web

L'application existe aussi en version web. Le dépôt fournit de quoi la faire tourner dans un conteneur : `Dockerfile`, `docker-compose.yml` et `.dockerignore`.

### Démarrer

```bash
docker compose up -d --build
```

L'application est ensuite disponible sur `http://<adresse-du-serveur>:8090`.

| Commande | Effet |
| --- | --- |
| `docker compose up -d --build` | Construit l'image et démarre le conteneur |
| `docker compose logs -f` | Affiche les journaux |
| `docker compose down` | Arrête et supprime le conteneur |
| `git pull && docker compose up -d --build` | Met à jour vers la dernière version |

### À savoir

- **Port** : l'application est exposée sur le port `8090` du serveur (le `8080` est déjà utilisé par idem-web). Pour en choisir un autre, lancer par exemple `SUIVI_PORT=9000 docker compose up -d`.
- **Données** : la version web enregistre l'affaire et les avancements dans le navigateur de chaque utilisateur (`localStorage`). Le conteneur ne stocke rien : aucun volume ni base de données à prévoir, mais les données ne sont pas partagées entre deux postes.
- **Redémarrage** : le conteneur redémarre seul après un redémarrage du serveur (`restart: unless-stopped`).
- **État** : un contrôle de santé interroge l'application toutes les 30 secondes ; `docker ps` affiche `healthy` quand elle répond.
- **Taille** : l'image fait environ 1,2 Go, car elle embarque le serveur de production d'Expo et ses dépendances.
- **Android** : l'application mobile n'est pas concernée par Docker, elle se construit avec EAS (section précédente).

## Format du fichier importé

L'application attend l'export JSON du chiffrage, au format `eitc-chiffrage/affaire` :

```json
{
  "format": "eitc-chiffrage/affaire",
  "version": 1,
  "affaire": { "reference": "…", "nom": "…", "client": "…", "revision": "A" },
  "totaux": { "total": 0, "fourniture": 0, "prefa": 0, "montage": 0 },
  "groupes": [
    {
      "id": "…",
      "nom": "…",
      "poste": "…",
      "total": 0,
      "lignes": [
        { "id": "…", "nom": "…", "tagPid": "…", "type": "LIGNE_TUYAUTERIE", "total": 0 }
      ]
    }
  ]
}
```

- `affaire` alimente le titre et le sous-titre de l'écran.
- `groupes[]` contient les groupes ; chaque groupe contient ses `lignes[]`.
- La famille d'un groupe est son `poste` ou, à défaut, le premier mot de son nom.

Le détail de la lecture du fichier est documenté dans [docs/traiter-json.md](docs/traiter-json.md).

## Calcul de l'avancement

Chaque ligne compte pour son **prix + son montage** (champs `total` et `montage` de l'export) : une ligne qui vaut 10 000 € pèse deux fois plus qu'une ligne à 5 000 €.

```
avancement = somme((prix + montage) de la ligne × son avancement) ÷ somme des (prix + montage)
```

Exemple : une ligne à 9 000 € terminée (100 %) et une ligne à 1 000 € non commencée (0 %) donnent un groupe à 90 %, et non 50 %.

La même règle s'applique à chaque niveau : on prend les lignes du groupe, de la famille ou de toute l'affaire. Si aucune ligne n'a de prix, l'application utilise une moyenne simple. Le calcul est dans `src/suivi/calcul.ts` et le choix du prix dans `src/suivi/affaire.ts` (`prixDeLaLigne`).

## Données et confidentialité

- Le fichier importé et les avancements sont enregistrés **uniquement sur l'appareil**, dans une base SQLite (`suivi-affaire.db`). Rien n'est envoyé à un serveur.
- Sur le web, les mêmes données sont rangées dans le `localStorage` du navigateur.
- Le bouton « Supprimer » efface l'affaire et tous les avancements de l'appareil. Cette action est définitive.
- Les exports de chiffrage contiennent des prix et des noms de clients : ne pas les ajouter au dépôt.

## Structure du projet

```
suivi-affaire/
├── app.json            Configuration Expo (nom, icônes, permissions, plugins)
├── eas.json            Profils de build EAS
├── Dockerfile          Image Docker de la version web
├── docker-compose.yml  Démarrage du conteneur
├── assets/images/      Icônes, écran de démarrage, logo
├── docs/               Documentation technique
└── src/
    ├── app/            Écrans (Expo Router)
    │   ├── _layout.tsx     Navigation et thème
    │   └── index.tsx       Écran de suivi
    ├── suivi/          Logique du suivi, sans affichage
    │   ├── affaire.ts      Lecture du fichier JSON → Affaire, Groupes, Lignes
    │   ├── calcul.ts       Calcul des pourcentages d'avancement
    │   └── format.ts       Mise en forme des nombres
    ├── components/     Composants réutilisables
    │   └── suivi/          Morceaux de l'écran : groupe, barre, case, fenêtres
    ├── constants/      Thème : couleurs, espacements, polices
    ├── db/             Accès aux données
    │   ├── suivi.ts        SQLite (Android / iOS)
    │   └── suivi.web.ts    localStorage (web)
    └── hooks/          Hooks (thème, mode clair / sombre)
```

## Qualité du code

À lancer avant chaque commit :

```bash
npx expo lint        # règles de style et erreurs courantes
npx tsc --noEmit     # vérification des types
node --test tests/calcul.test.mjs  # tests de calcul, données fictives (Node 24)
```

En cas de problème de dépendances ou de configuration :

```bash
npx expo-doctor
npx expo install --fix
```

## Dépôt Git

Le dépôt de référence est hébergé sur le Gitea interne :

```
http://192.168.70.13:3030/Rayan/suivi-affaire.git
```

Il n'est accessible que depuis le réseau de l'entreprise.

---

Application interne Idem-eau — Orgon.
