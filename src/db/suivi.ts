/**
 * Couche de données de l'application (Android / iOS).
 *
 * C'est le seul fichier qui parle à SQLite : l'écran appelle ces fonctions
 * et ne connaît ni les tables ni le SQL. La base est un fichier stocké dans
 * le dossier privé de l'application, elle survit aux fermetures.
 */
import * as SQLite from 'expo-sqlite';

let db: SQLite.SQLiteDatabase | null = null;

/** Ouvre la base au premier appel et crée les tables si elles n'existent pas. */
function base(): SQLite.SQLiteDatabase {
  if (db === null) {
    db = SQLite.openDatabaseSync('suivi-affaire.db');
    db.execSync(`
      CREATE TABLE IF NOT EXISTS avancements (
        id TEXT PRIMARY KEY NOT NULL,
        pourcent REAL NOT NULL
      );
      CREATE TABLE IF NOT EXISTS parametres (
        cle TEXT PRIMARY KEY NOT NULL,
        valeur TEXT NOT NULL
      );
    `);
  }
  return db;
}

/** Tous les avancements enregistrés : { idAffaire: pourcentage }. */
export function chargerAvancements(): Record<string, number> {
  const lignes = base().getAllSync<{ id: string; pourcent: number }>(
    'SELECT id, pourcent FROM avancements'
  );
  const resultat: Record<string, number> = {};
  for (const ligne of lignes) {
    resultat[ligne.id] = ligne.pourcent;
  }
  return resultat;
}

/** Enregistre (ou remplace) l'avancement d'une affaire. */
export function enregistrerAvancement(id: string, pourcent: number): void {
  base().runSync('INSERT OR REPLACE INTO avancements (id, pourcent) VALUES (?, ?)', id, pourcent);
}

/** Texte du dernier fichier JSON importé, ou null s'il n'y en a pas encore. */
export function chargerImport(): string | null {
  const ligne = base().getFirstSync<{ valeur: string }>(
    'SELECT valeur FROM parametres WHERE cle = ?',
    'import'
  );
  return ligne?.valeur ?? null;
}

/** Mémorise le texte du fichier JSON importé pour le retrouver au prochain lancement. */
export function enregistrerImport(texte: string): void {
  base().runSync('INSERT OR REPLACE INTO parametres (cle, valeur) VALUES (?, ?)', 'import', texte);
}

/** Efface l'affaire de l'appareil : le fichier importé et tous les avancements saisis. */
export function supprimerAffaire(): void {
  base().execSync(`
    DELETE FROM avancements;
    DELETE FROM parametres WHERE cle = 'import';
  `);
}
