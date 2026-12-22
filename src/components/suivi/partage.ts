import type { Avancements } from '@/suivi/calcul';

/**
 * Ce que l'écran prête aux composants de la liste (famille, groupe, ligne).
 * Tout est créé dans src/app/index.tsx et passé tel quel, dans une seule boîte.
 */
export type Partage = {
    /** Avancement saisi pour chaque ligne : { idLigne: pourcentage }. */
    avancements: Avancements;
    /** Enregistre le nouvel avancement d'une ligne. */
    changerAvancement: (idLigne: string, pourcent: number) => void;
    /** Ce qui est déplié à l'écran : { cle: true }. */
    ouverts: Record<string, boolean>;
    /** Déplie ou replie un élément. */
    basculer: (cle: string) => void;
    /** Ligne qu'on vient d'enregistrer : elle affiche « Enregistré » un instant. */
    idEnregistre: string | null;
};
