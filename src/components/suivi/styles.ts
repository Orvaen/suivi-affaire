/** Styles partagés par les composants du suivi. */

/** Marge gauche et droite de l'écran. */
export const marge = { paddingHorizontal: 20 } as const;

/** Petit texte secondaire. */
export const petit = { fontSize: 12, lineHeight: 16, fontWeight: 400 } as const;

/** Chiffres de même largeur, pour que les nombres restent alignés. */
export const chiffre = { fontVariant: ['tabular-nums'] } as const;

/** Titre de colonne d'un tableau : petit, en majuscules espacées. */
export const titreColonne = { fontSize: 10, lineHeight: 14, fontWeight: 700, letterSpacing: 1.2 } as const;

/** Bouton arrondi avec un contour. */
export const bouton = { paddingVertical: 7, paddingHorizontal: 14, borderRadius: 999, borderWidth: 1 } as const;
export const texteBouton = { fontSize: 13, lineHeight: 18, fontWeight: 600 } as const;
