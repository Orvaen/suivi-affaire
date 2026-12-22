/**
 * Mise en forme des nombres pour l'affichage (format français).
 * On affiche les chiffres exacts, sans les arrondir à l'unité.
 */

/** 1234.5 → « 1 234,5 ». `decimales` est le nombre maximum de chiffres après la virgule. */
export function nombre(valeur: number, decimales = 0): string {
  return valeur.toLocaleString('fr-FR', { maximumFractionDigits: decimales });
}

/** Un montant, toujours au centime : 1234.5 → « 1 234,50 € ». */
export function euros(valeur: number): string {
  return `${valeur.toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} €`;
}

/** Un pourcentage, avec deux chiffres après la virgule : 11.5187 → « 11,52 % ». */
export function pourcentage(valeur: number): string {
  return `${nombre(valeur, 2)} %`;
}
