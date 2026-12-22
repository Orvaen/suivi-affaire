<?php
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

/**
 * @param array $lignes       des lignes : chacune a un « id » et un « prix »
 * @param array $avancements  [idLigne => pourcentage de 0 à 100]
 * @return array{prix: float, realise: float, reste: float, pourcent: float}
 */
function calculer(array $lignes, array $avancements): array
{
    $prix = 0.0;
    $realise = 0.0;
    $sommeDesPourcentages = 0.0;

    foreach ($lignes as $ligne) {
        $avancement = (float) ($avancements[$ligne['id']] ?? 0);

        $prix += $ligne['prix'];
        $realise += $ligne['prix'] * $avancement / 100;
        $sommeDesPourcentages += $avancement;
    }

    // Cas rare : aucune ligne n'a de prix. On ne peut pas diviser par zéro,
    // donc toutes les lignes comptent pareil (moyenne simple).
    if ($prix == 0) {
        $pourcent = count($lignes) > 0 ? $sommeDesPourcentages / count($lignes) : 0.0;
    } else {
        $pourcent = $realise / $prix * 100;
    }

    return ['prix' => $prix, 'realise' => $realise, 'reste' => $prix - $realise, 'pourcent' => $pourcent];
}

/** Terminé = 100 %, avec une petite tolérance pour les arrondis. */
function estTermine(float $pourcent): bool
{
    return $pourcent >= 99.995;
}
