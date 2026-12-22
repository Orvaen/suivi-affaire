<?php
/**
 * COUCHE DE DONNÉES — le seul fichier qui parle à SQLite.
 *
 * Le reste de l'application appelle ces fonctions et ne connaît ni les tables ni le SQL.
 * La base est un simple fichier, « suivi-affaire.db », rangé dans le dossier des données
 * (un volume Docker : il survit aux redémarrages et aux mises à jour du conteneur).
 *
 *   affaires     une ligne par affaire importée, avec le texte de son fichier JSON
 *   avancements  le pourcentage saisi pour chaque ligne d'une affaire
 *   historique   l'avancement de l'affaire à la fin de chaque jour, pour la courbe
 */

function base(): PDO
{
    static $pdo = null;
    if ($pdo !== null) return $pdo;

    $dossier = getenv('DOSSIER_DONNEES') ?: __DIR__ . '/../donnees';
    if (!is_dir($dossier)) mkdir($dossier, 0775, true);

    $pdo = new PDO('sqlite:' . $dossier . '/suivi-affaire.db');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    // Si deux personnes enregistrent en même temps, la seconde attend au lieu d'échouer.
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS affaires (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            reference TEXT NOT NULL,
            titre TEXT NOT NULL,
            contenu TEXT NOT NULL,
            importe_le TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS avancements (
            affaire_id INTEGER NOT NULL,
            ligne_id TEXT NOT NULL,
            pourcent REAL NOT NULL,
            PRIMARY KEY (affaire_id, ligne_id)
        );
        CREATE TABLE IF NOT EXISTS historique (
            affaire_id INTEGER NOT NULL,
            jour TEXT NOT NULL,
            pourcent REAL NOT NULL,
            PRIMARY KEY (affaire_id, jour)
        );
    ');
    return $pdo;
}

/** Toutes les affaires, la plus récente d'abord : [id, reference, titre, contenu, importe_le]. */
function listerAffaires(): array
{
    return base()->query('SELECT * FROM affaires ORDER BY importe_le DESC, id DESC')->fetchAll();
}

/** Une affaire, ou null si elle n'existe pas (ou plus). */
function chargerAffaire(int $id): ?array
{
    $requete = base()->prepare('SELECT * FROM affaires WHERE id = ?');
    $requete->execute([$id]);
    return $requete->fetch() ?: null;
}

/**
 * Enregistre un fichier importé et renvoie l'identifiant de l'affaire.
 *
 * Si une affaire porte déjà la même référence, son fichier est remplacé (nouvelle révision
 * du chiffrage) et les avancements déjà saisis sont gardés : les lignes ont le même « id ».
 */
function enregistrerImport(string $texte, array $affaire): int
{
    $maintenant = date('Y-m-d H:i:s');

    if ($affaire['reference'] !== '') {
        $requete = base()->prepare('SELECT id FROM affaires WHERE reference = ?');
        $requete->execute([$affaire['reference']]);
        $id = $requete->fetchColumn();

        if ($id !== false) {
            base()->prepare('UPDATE affaires SET titre = ?, contenu = ?, importe_le = ? WHERE id = ?')
                ->execute([$affaire['titre'], $texte, $maintenant, $id]);
            return (int) $id;
        }
    }

    base()->prepare('INSERT INTO affaires (reference, titre, contenu, importe_le) VALUES (?, ?, ?, ?)')
        ->execute([$affaire['reference'], $affaire['titre'], $texte, $maintenant]);
    return (int) base()->lastInsertId();
}

/** Les avancements saisis d'une affaire : [idLigne => pourcentage]. */
function chargerAvancements(int $idAffaire): array
{
    $requete = base()->prepare('SELECT ligne_id, pourcent FROM avancements WHERE affaire_id = ?');
    $requete->execute([$idAffaire]);

    $avancements = [];
    foreach ($requete as $rangee) {
        $avancements[$rangee['ligne_id']] = (float) $rangee['pourcent'];
    }
    return $avancements;
}

/** Enregistre (ou remplace) l'avancement d'une ligne. */
function enregistrerAvancement(int $idAffaire, string $idLigne, float $pourcent): void
{
    base()->prepare('INSERT OR REPLACE INTO avancements (affaire_id, ligne_id, pourcent) VALUES (?, ?, ?)')
        ->execute([$idAffaire, $idLigne, $pourcent]);
}

/** Note l'avancement de l'affaire pour aujourd'hui (une seule valeur par jour : la dernière). */
function noterHistorique(int $idAffaire, float $pourcent): void
{
    base()->prepare('INSERT OR REPLACE INTO historique (affaire_id, jour, pourcent) VALUES (?, ?, ?)')
        ->execute([$idAffaire, date('Y-m-d'), $pourcent]);
}

/** L'avancement de l'affaire jour après jour : [[jour, pourcent], …], du plus ancien au plus récent. */
function chargerHistorique(int $idAffaire): array
{
    $requete = base()->prepare('SELECT jour, pourcent FROM historique WHERE affaire_id = ? ORDER BY jour');
    $requete->execute([$idAffaire]);
    return $requete->fetchAll();
}

/** Efface une affaire : son fichier, ses avancements et son historique. */
function supprimerAffaire(int $idAffaire): void
{
    foreach (['avancements', 'historique'] as $table) {
        base()->prepare("DELETE FROM $table WHERE affaire_id = ?")->execute([$idAffaire]);
    }
    base()->prepare('DELETE FROM affaires WHERE id = ?')->execute([$idAffaire]);
}
