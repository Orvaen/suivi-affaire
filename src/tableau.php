<?php
/**
 * LE TABLEAU — met l'affaire à plat, une rangée après l'autre, comme dans un tableur.
 *
 *     rangée 0 : le total de l'affaire
 *     niveau 1 : une famille        (CLA, BAE, BTE…)
 *     niveau 2 :   un groupe        (CLA ISO 2001)
 *     niveau 3 :     une ligne      ← c'est ici qu'on saisit l'avancement
 *     niveau 4 :       un article   (simple détail, sans chiffre)
 *
 * La page « Suivi », l'export CSV et la réponse à une saisie utilisent tous ces rangées :
 * les chiffres affichés viennent donc toujours du même calcul (src/calcul.php).
 */

require_once __DIR__ . '/calcul.php';
require_once __DIR__ . '/format.php';

/** Les colonnes de la feuille, dans l'ordre : A, B, C… */
const COLONNES = [
    'nom' => 'Désignation',
    'pourcent' => 'Avancement',
    'realise' => 'Réalisé',
    'reste' => 'Reste à faire',
    'base' => 'Base (prix + montage)',
    'part' => 'Part de l’affaire',
    'total' => 'Total',
    'fourniture' => 'Fourniture',
    'prefa' => 'Préfa',
    'montage' => 'Montage',
    'supportage' => 'Supportage',
    'heuresMontage' => 'Heures montage',
    'poids' => 'Poids (kg)',
    'pouces' => 'Pouces',
    'nbComposants' => 'Composants',
    'remarque' => 'Type / remarques',
];

/** Identifiant d'une rangée dans la page : « l-3f2a… » pour une ligne, « g-… » pour un groupe. */
function cle(string $type, string $id): string
{
    return $type . '-' . substr(md5($id), 0, 12);
}

/** Ce que la page a besoin de savoir d'un bilan : les nombres, et leur texte prêt à afficher. */
function resumeDuBilan(array $bilan): array
{
    return [
        'base' => round($bilan['prix'], 2),
        'realise' => round($bilan['realise'], 2),
        'pourcent' => round($bilan['pourcent'], 4),
        'pourcentTexte' => pourcentage($bilan['pourcent']),
        'realiseTexte' => euros($bilan['realise']),
        'resteTexte' => euros($bilan['reste']),
        'termine' => estTermine($bilan['pourcent']),
    ];
}

/** Toutes les rangées de la feuille, de haut en bas. */
function construireRangees(array $affaire, array $avancements): array
{
    $bilanAffaire = calculer($affaire['lignes'], $avancements);
    // La part d'une rangée : ce qu'elle pèse dans la base de toute l'affaire.
    $part = fn(array $bilan) => $bilanAffaire['prix'] > 0 ? $bilan['prix'] / $bilanAffaire['prix'] * 100 : null;

    // Chaque famille a sa couleur (8 couleurs ; au-delà, gris) : voir --serie-1… dans style.css.
    $couleur = 0;

    $rangees = [[
        'type' => 'affaire', 'niveau' => 0, 'cle' => 'affaire',
        'nom' => 'TOTAL — ' . $affaire['titre'], 'repere' => '', 'remarque' => $affaire['sousTitre'],
        'bilan' => $bilanAffaire, 'part' => $part($bilanAffaire), 'valeurs' => $affaire['valeurs'],
    ]];

    foreach ($affaire['familles'] as $famille) {
        $bilanFamille = calculer($famille['lignes'], $avancements);
        $rangFamille = count($rangees);
        $couleur++;
        $rangees[] = [
            'type' => 'famille', 'niveau' => 1, 'cle' => cle('f', $famille['nom']), 'famille' => $famille['nom'],
            'couleur' => $couleur,
            'nom' => $famille['nom'], 'repere' => '', 'remarque' => count($famille['groupes']) . ' groupe(s)',
            'bilan' => $bilanFamille, 'part' => $part($bilanFamille), 'valeurs' => $famille['valeurs'],
            'texte' => '', 'enfants' => true,
        ];

        foreach ($famille['groupes'] as $groupe) {
            $bilanGroupe = calculer($groupe['lignes'], $avancements);

            // Le texte dans lequel on cherche : le nom du groupe, et le repère et le nom de ses lignes.
            $texte = $groupe['nom'];
            foreach ($groupe['lignes'] as $ligne) $texte .= ' ' . $ligne['repere'] . ' ' . $ligne['nom'];
            $texte = mb_strtolower($texte);
            $rangees[$rangFamille]['texte'] .= ' ' . $texte;

            $rangees[] = [
                'type' => 'groupe', 'niveau' => 2, 'cle' => cle('g', $groupe['id']), 'famille' => $famille['nom'],
                'couleur' => $couleur,
                'nom' => $groupe['nom'], 'repere' => '', 'remarque' => $groupe['remarques'],
                'bilan' => $bilanGroupe, 'part' => $part($bilanGroupe), 'valeurs' => $groupe['valeurs'],
                'texte' => $texte, 'enfants' => true,
            ];

            foreach ($groupe['lignes'] as $ligne) {
                $bilanLigne = calculer([$ligne], $avancements);
                $rangees[] = [
                    'type' => 'ligne', 'niveau' => 3, 'cle' => cle('l', $ligne['id']), 'famille' => $famille['nom'],
                    'id' => $ligne['id'], 'groupe' => $groupe['nom'], 'couleur' => $couleur,
                    'nom' => $ligne['nom'], 'repere' => $ligne['repere'], 'remarque' => $ligne['resume'],
                    'bilan' => $bilanLigne, 'part' => $part($bilanLigne), 'valeurs' => $ligne['valeurs'],
                    'avancement' => (float) ($avancements[$ligne['id']] ?? 0),
                    'enfants' => count($ligne['articles']) > 0,
                ];

                foreach ($ligne['articles'] as $article) {
                    $rangees[] = [
                        'type' => 'article', 'niveau' => 4, 'cle' => '',
                        'nom' => $article['texte'], 'repere' => $article['repere'],
                    ];
                }
            }
        }
    }
    return $rangees;
}

/** Le texte d'un chiffre du chiffrage dans sa colonne. Une valeur nulle laisse la case vide. */
function texteDeLaValeur(string $colonne, float $valeur): string
{
    if ($valeur == 0) return '';
    return match ($colonne) {
        'total', 'fourniture', 'prefa', 'montage', 'supportage' => euros($valeur),
        'nbComposants' => nombre($valeur),
        default => nombre($valeur, 3),
    };
}
