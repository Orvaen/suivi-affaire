<?php
/**
 * LES GRAPHIQUES de la feuille « Synthèse ».
 *
 * Chaque fonction reçoit des chiffres déjà calculés et renvoie du HTML : aucune
 * bibliothèque, les barres sont de simples blocs dont la largeur est un pourcentage.
 *
 * Les couleurs, partout les mêmes :
 *   la couleur de la famille (ou bleu) = réalisé        gris = reste à faire        vert = terminé
 *
 * L'attribut « data-info » d'un élément est le texte de la bulle affichée au survol
 * (voir public/app.js).
 */

require_once __DIR__ . '/format.php';

/** Le camembert : un anneau dont la partie bleue est le pourcentage réalisé. */
function camembert(float $pourcent, int $taille = 112): string
{
    $rayon = 42;
    $tour = 2 * M_PI * $rayon;
    $fait = $tour * max(0, min(100, $pourcent)) / 100;

    return '<svg class="camembert" width="' . $taille . '" height="' . $taille . '" viewBox="0 0 100 100" role="img"'
        . ' aria-label="' . e(pourcentage($pourcent)) . ' réalisés">'
        . '<circle cx="50" cy="50" r="' . $rayon . '" class="camembert-reste"/>'
        // On part du haut (rotation de -90°) et on dessine un trait de la longueur réalisée.
        . '<circle cx="50" cy="50" r="' . $rayon . '" class="camembert-fait" transform="rotate(-90 50 50)"'
        . ' stroke-dasharray="' . round($fait, 2) . ' ' . round($tour, 2) . '"/>'
        . '</svg>';
}

/**
 * Barres d'avancement : une barre par élément, sur une piste qui représente 100 %.
 * @param array $elements [[nom, bilan], …]
 */
function barresAvancement(array $elements): string
{
    $html = '<div class="barres">';
    foreach ($elements as $rang => [$nom, $bilan]) {
        $info = $nom . ' : ' . pourcentage($bilan['pourcent']) . ' — ' . euros($bilan['realise']) . ' réalisés sur ' . euros($bilan['prix']);
        $html .= '<div class="barre-rangee"' . couleurDeFamille($rang) . ' data-info="' . e($info) . '">'
            . '<span class="etiquette"><i class="pastille"></i>' . e($nom) . '</span>'
            . '<span class="piste piste-pleine"><span class="rempli" style="width: ' . round($bilan['pourcent'], 2) . '%"></span></span>'
            . '<span class="valeur">' . pourcentage($bilan['pourcent']) . '</span>'
            . '</div>';
    }
    return $html . '</div>';
}

/**
 * Barres en euros : la longueur de la barre est la base de l'élément, coupée en
 * deux morceaux, le réalisé (bleu) puis le reste (gris).
 * Le chiffre au bout de la barre est la base.
 * @param array $elements [[nom, bilan], …]
 */
function barresEuros(array $elements): string
{
    $maximum = 0.0;
    foreach ($elements as [, $bilan]) $maximum = max($maximum, $bilan['prix']);
    if ($maximum == 0) return '<p class="note">Aucun montant dans ce fichier.</p>';

    $html = '<div class="barres">';
    foreach ($elements as $rang => [$nom, $bilan]) {
        $info = $nom . ' : ' . euros($bilan['realise']) . ' réalisés, ' . euros($bilan['reste']) . ' restants, sur ' . euros($bilan['prix']);
        $html .= '<div class="barre-rangee"' . couleurDeFamille($rang) . ' data-info="' . e($info) . '">'
            . '<span class="etiquette"><i class="pastille"></i>' . e($nom) . '</span>'
            . '<span class="piste"><span class="pile" style="width: ' . round($bilan['prix'] / $maximum * 100, 2) . '%">'
            // « flex-grow » partage la longueur de la barre entre les deux morceaux.
            . ($bilan['realise'] > 0 ? '<span class="rempli" style="flex-grow: ' . round($bilan['realise'], 2) . '"></span>' : '')
            . ($bilan['reste'] > 0.005 ? '<span class="restant" style="flex-grow: ' . round($bilan['reste'], 2) . '"></span>' : '')
            . '</span></span>'
            . '<span class="valeur">' . eurosCourts($bilan['prix']) . '</span>'
            . '</div>';
    }
    return $html . '</div>' . legende([['restant', 'Reste à faire (en gris) ; la partie en couleur est le réalisé']]);
}

/**
 * Une seule barre partagée en morceaux, pour montrer une répartition.
 * @param array $morceaux [[classe de couleur, nom, quantité], …]
 */
function barrePartagee(array $morceaux): string
{
    $html = '<div class="partage">';
    $legende = [];
    foreach ($morceaux as [$classe, $nom, $quantite]) {
        if ($quantite > 0) {
            $html .= '<span class="' . $classe . '" style="flex-grow: ' . $quantite . '" data-info="' . e("$nom : $quantite") . '"></span>';
        }
        $legende[] = [$classe, "$nom : $quantite"];
    }
    return $html . '</div>' . legende($legende);
}

/** @param array $elements [[classe de couleur, texte], …] */
function legende(array $elements): string
{
    $html = '<p class="legende">';
    foreach ($elements as [$classe, $texte]) {
        $html .= '<span><i class="' . $classe . '"></i>' . e($texte) . '</span>';
    }
    return $html . '</p>';
}

/**
 * La courbe de l'avancement de l'affaire, jour après jour.
 * @param array $historique [[jour => « 2026-12-22 », pourcent => 12.5], …] du plus ancien au plus récent
 */
function courbe(array $historique): string
{
    if (count($historique) === 0) {
        return '<p class="note">La courbe apparaîtra dès la première saisie d’avancement.</p>';
    }

    // Position de chaque point, en pourcentage de la largeur et de la hauteur du dessin.
    $debut = strtotime($historique[0]['jour']);
    $duree = strtotime(end($historique)['jour']) - $debut;
    $points = [];
    foreach ($historique as $jour) {
        $points[] = [
            'x' => $duree > 0 ? (strtotime($jour['jour']) - $debut) / $duree * 100 : 50,
            'y' => 100 - max(0, min(100, $jour['pourcent'])),
            'info' => dateFr($jour['jour']) . ' : ' . pourcentage($jour['pourcent']),
        ];
    }
    $dernier = end($points);

    $html = '<div class="courbe"><div class="courbe-dessin">';
    // Le quadrillage : une ligne tous les 25 %.
    foreach ([0, 25, 50, 75, 100] as $palier) {
        $html .= '<span class="palier" style="top: ' . (100 - $palier) . '%"><b>' . $palier . ' %</b></span>';
    }

    if (count($points) > 1) {
        $trace = implode(' ', array_map(fn($point) => round($point['x'], 2) . ',' . round($point['y'], 2), $points));
        $html .= '<svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">'
            . '<polygon class="courbe-fond" points="' . $points[0]['x'] . ',100 ' . $trace . ' ' . $dernier['x'] . ',100"/>'
            . '<polyline class="courbe-trait" points="' . $trace . '"/>'
            . '</svg>';
    }

    // Un point par jour : invisible mais survolable, sauf le dernier qui est dessiné.
    foreach ($points as $rang => $point) {
        $classe = $rang === count($points) - 1 ? 'point point-final' : 'point';
        $html .= '<span class="' . $classe . '" style="left: ' . round($point['x'], 2) . '%; top: ' . round($point['y'], 2) . '%"'
            . ' data-info="' . e($point['info']) . '"></span>';
    }
    $html .= '<span class="courbe-valeur" style="left: ' . round($dernier['x'], 2) . '%; top: ' . round($dernier['y'], 2) . '%">'
        . pourcentage(end($historique)['pourcent']) . '</span>';

    $html .= '</div><div class="courbe-dates"><span>' . dateFr($historique[0]['jour']) . '</span>';
    if (count($historique) > 1) $html .= '<span>' . dateFr(end($historique)['jour']) . '</span>';
    $html .= '</div></div>';

    if (count($historique) === 1) {
        $html .= '<p class="note">Un seul jour de saisie pour l’instant : la courbe se dessinera au fil des jours.</p>';
    }
    return $html;
}

/**
 * Barres du reste à faire : une barre grise par élément, dont la longueur est son reste en euros.
 * @param array $elements [[nom, bilan, rang de la famille], …] déjà triés
 */
function barresReste(array $elements): string
{
    $maximum = 0.0;
    foreach ($elements as [, $bilan]) $maximum = max($maximum, $bilan['reste']);
    if ($maximum <= 0) return '<p class="note">Tout est terminé.</p>';

    $html = '<div class="barres">';
    foreach ($elements as [$nom, $bilan, $rangFamille]) {
        $info = $nom . ' : reste ' . euros($bilan['reste']) . ' sur ' . euros($bilan['prix']) . ' (' . pourcentage($bilan['pourcent']) . ' réalisés)';
        $html .= '<div class="barre-rangee"' . couleurDeFamille($rangFamille) . ' data-info="' . e($info) . '">'
            . '<span class="etiquette"><i class="pastille"></i>' . e($nom) . '</span>'
            . '<span class="piste"><span class="restant" style="width: ' . round($bilan['reste'] / $maximum * 100, 2) . '%"></span></span>'
            . '<span class="valeur">' . eurosCourts($bilan['reste']) . '</span>'
            . '</div>';
    }
    return $html . '</div>';
}

/** La couleur d'une famille, d'après son rang dans l'affaire : la même que dans la feuille « Suivi ». */
function couleurDeFamille(int $rang): string
{
    return $rang < 8 ? ' style="--c: var(--serie-' . ($rang + 1) . ')"' : '';
}
