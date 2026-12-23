<?php
// Prépare la base au démarrage du conteneur : les tables (rôles, users, affaires), et le compte admin du fichier .env.
// Peut être relancé sans risque : rien n'est créé deux fois.
//
//   docker compose exec web php src/installer.php

if (PHP_SAPI !== "cli") {
    exit;
}

require __DIR__ . "/base.php";

$base = base();

$base->exec(
    "CREATE TABLE IF NOT EXISTS roles (
        id  SERIAL PRIMARY KEY,
        nom VARCHAR(50) NOT NULL UNIQUE
    )"
);

$base->exec(
    "CREATE TABLE IF NOT EXISTS users (
        id           SERIAL PRIMARY KEY,
        pseudo       VARCHAR(100) NOT NULL UNIQUE,
        mot_de_passe VARCHAR(255) NOT NULL,
        role_id      INTEGER NOT NULL REFERENCES roles (id),
        cree_le      TIMESTAMPTZ NOT NULL DEFAULT now()
    )"
);

// Le profil : prénom, nom et fond d'écran. « ADD COLUMN IF NOT EXISTS » complète une table déjà créée.
$base->exec(
    "ALTER TABLE users
        ADD COLUMN IF NOT EXISTS prenom       VARCHAR(100) NOT NULL DEFAULT '',
        ADD COLUMN IF NOT EXISTS nom          VARCHAR(100) NOT NULL DEFAULT '',
        ADD COLUMN IF NOT EXISTS fond_type    VARCHAR(10)  NOT NULL DEFAULT 'defaut',
        ADD COLUMN IF NOT EXISTS fond_couleur VARCHAR(7)   NOT NULL DEFAULT '#1c2530',
        ADD COLUMN IF NOT EXISTS fond_image   VARCHAR(50)  NOT NULL DEFAULT ''"
);

// Les affaires importées : chacune appartient à un compte et garde le JSON complet du fichier.
$base->exec(
    "CREATE TABLE IF NOT EXISTS affaires (
        id         SERIAL PRIMARY KEY,
        user_id    INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
        reference  TEXT NOT NULL DEFAULT '',
        nom        TEXT NOT NULL,
        client     TEXT NOT NULL DEFAULT '',
        fichier    TEXT NOT NULL,
        contenu    JSON NOT NULL,       -- JSON et non JSONB : l'ordre des clés du fichier est gardé
        importe_le TIMESTAMPTZ NOT NULL DEFAULT now()
    )"
);

// Une seule affaire par référence et par compte : réimporter une révision remplace l'ancienne.
$base->exec(
    "CREATE UNIQUE INDEX IF NOT EXISTS affaires_reference
     ON affaires (user_id, reference) WHERE reference <> ''"
);

// L'avancement saisi pour chaque groupe d'une affaire, de 0 à 100.
$base->exec(
    "CREATE TABLE IF NOT EXISTS avancements (
        affaire_id INTEGER NOT NULL REFERENCES affaires (id) ON DELETE CASCADE,
        groupe_id  TEXT NOT NULL,
        pourcent   NUMERIC(5, 2) NOT NULL CHECK (pourcent BETWEEN 0 AND 100),
        modifie_le TIMESTAMPTZ NOT NULL DEFAULT now(),
        PRIMARY KEY (affaire_id, groupe_id)
    )"
);

$base->exec(
    "INSERT INTO roles (nom) VALUES ('admin'), ('utilisateur'), ('gestionnaire')
     ON CONFLICT (nom) DO NOTHING"
);

// Le compte admin, pris dans le .env. Le mot de passe n'est jamais enregistré en clair.
$pseudo = getenv("ADMIN_PSEUDO") ?: "";
$password = getenv("ADMIN_PASSWORD") ?: "";

if ($pseudo === "" || $password === "") {
    echo "Installation : ADMIN_PSEUDO ou ADMIN_PASSWORD manque dans le .env, aucun compte admin créé.\n";
    exit;
}

$requete = $base->prepare(
    "INSERT INTO users (pseudo, mot_de_passe, role_id)
     SELECT :pseudo, :mot_de_passe, id FROM roles WHERE nom = 'admin'
     ON CONFLICT (pseudo) DO NOTHING"
);
$requete->execute([
    "pseudo" => $pseudo,
    "mot_de_passe" => password_hash($password, PASSWORD_DEFAULT),
]);

echo $requete->rowCount() === 1
    ? "Installation : compte admin « $pseudo » créé.\n"
    : "Installation : le compte « $pseudo » existe déjà, il n'est pas modifié.\n";
