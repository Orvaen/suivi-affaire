/**
 * LE CALCUL DE L'AVANCEMENT — tout est ici.
 *
 * Il n'y a qu'une règle, en euros :
 *
 *     réalisé d'une ligne = prix de la ligne × son avancement
 *     pourcentage         = total réalisé ÷ total des prix
 *
 * Exemple avec deux lignes :
 *     ligne A : 9 000 € à 100 %  → 9 000 € réalisés
 *     ligne B : 1 000 € à   0 %  →     0 € réalisé
 *     total   : 9 000 € réalisés ÷ 10 000 € = 90 %
 *
 * La même fonction sert pour un groupe (ses lignes), une famille (les lignes de
 * ses groupes) et l'affaire entière (toutes les lignes) : on lui donne simplement
 * plus ou moins de lignes.
 */
import type { Ligne } from './affaire';

/** Avancement saisi pour chaque ligne : { idLigne: pourcentage de 0 à 100 }. */
export type Avancements = Record<string, number>;

export type Bilan = {
  /** Somme des prix des lignes. */
  prix: number;
  /** Somme des euros réalisés. */
  realise: number;
  /** réalisé ÷ prix, en pourcentage. */
  pourcent: number;
};

export function calculer(lignes: Ligne[], avancements: Avancements): Bilan {
  let prix = 0;
  let realise = 0;
  let sommeDesPourcentages = 0;

  for (const ligne of lignes) {
    const avancement = avancements[ligne.id] ?? 0;

    prix += ligne.prix;
    realise += (ligne.prix * avancement) / 100;
    sommeDesPourcentages += avancement;
  }

  // Cas rare : aucune ligne n'a de prix. On ne peut pas diviser par zéro,
  // donc toutes les lignes comptent pareil (moyenne simple).
  if (prix === 0) {
    return { prix, realise, pourcent: lignes.length > 0 ? sommeDesPourcentages / lignes.length : 0 };
  }

  return { prix, realise, pourcent: (realise / prix) * 100 };
}

/** Terminé = 100 %, avec une petite tolérance pour les arrondis. */
export function estTermine(pourcent: number): boolean {
  return pourcent >= 99.995;
}
