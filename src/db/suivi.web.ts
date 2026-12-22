/**
 * Version web de la couche de données.
 *
 * SQLite sur le web demande une configuration à part (fichier wasm + en-têtes
 * HTTP). Pour que l'app continue de s'ouvrir dans le navigateur, on y range
 * simplement les mêmes données dans le localStorage. Les fonctions ont les
 * mêmes noms que dans suivi.ts : l'écran ne voit pas la différence.
 */
const CLE_AVANCEMENTS = 'suivi-affaire/avancements';
const CLE_IMPORT = 'suivi-affaire/import';

function lire(cle: string): string | null {
  if (typeof localStorage === 'undefined') return null;
  return localStorage.getItem(cle);
}

function ecrire(cle: string, valeur: string): void {
  if (typeof localStorage === 'undefined') return;
  localStorage.setItem(cle, valeur);
}

export function chargerAvancements(): Record<string, number> {
  try {
    const valeur: unknown = JSON.parse(lire(CLE_AVANCEMENTS) ?? '{}');
    if (typeof valeur !== 'object' || valeur === null) return {};
    const resultat: Record<string, number> = {};
    for (const [id, pourcent] of Object.entries(valeur)) {
      if (typeof pourcent === 'number') resultat[id] = pourcent;
    }
    return resultat;
  } catch {
    return {};
  }
}

export function enregistrerAvancement(id: string, pourcent: number): void {
  ecrire(CLE_AVANCEMENTS, JSON.stringify({ ...chargerAvancements(), [id]: pourcent }));
}

export function chargerImport(): string | null {
  return lire(CLE_IMPORT);
}

export function enregistrerImport(texte: string): void {
  ecrire(CLE_IMPORT, texte);
}

export function supprimerAffaire(): void {
  if (typeof localStorage === 'undefined') return;
  localStorage.removeItem(CLE_AVANCEMENTS);
  localStorage.removeItem(CLE_IMPORT);
}
