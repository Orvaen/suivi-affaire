<?php
/**
 * FEUILLE « SYNTHÈSE » — les graphiques de l'affaire.
 *
 * Variables reçues de index.php :
 *   $id, $affaire, $bilan, $avancements   l'affaire ouverte et son avancement
 *   $historique                           l'avancement jour après jour
 *   $message                              message à afficher, ou null
 *
 * Ce fichier prépare les chiffres, puis les donne aux fonctions de src/graphes.php.
 */
require __DIR__ . '/gabarit.php';

// --- Les chiffres ---

// Un bilan par famille.
$familles = [];
foreach ($affaire['familles'] as $famille) {
    $familles[] = [$famille['nom'], calculer($famille['lignes'], $avancements), $famille];
}

// Où en sont les lignes : terminées, en cours, pas commencées.
$terminees = 0;
$enCours = 0;
foreach ($affaire['lignes'] as $ligne) {
    $avancement = (float) ($avancements[$ligne['id']] ?? 0);
    if (estTermine($avancement)) $terminees++;
    elseif ($avancement > 0) $enCours++;
}
$nombreDeLignes = count($affaire['lignes']);

// Les dix groupes où il reste le plus à faire, en euros. Chacun garde le rang de sa famille, pour sa couleur.
$rangDesFamilles = array_flip(array_column($affaire['familles'], 'nom'));
$groupes = [];
foreach ($affaire['groupes'] as $groupe) {
    $groupes[] = [$groupe['nom'], calculer($groupe['lignes'], $avancements), $rangDesFamilles[$groupe['famille']]];
}
usort($groupes, fn($a, $b) => $b[1]['reste'] <=> $a[1]['reste']);
$groupes = array_filter(array_slice($groupes, 0, 10), fn($groupe) => $groupe[1]['reste'] > 0.005);

// --- La page ---

$boutons = '<a class="bouton" href="?affaire=' . $id . '&amp;action=exporter">Exporter (CSV)</a>';
debutDePage($affaire['titre'], $affaire['sousTitre'], $message, $boutons);
?>
<main class="feuille synthese">
    <section class="tuiles">
        <div class="tuile tuile-principale">
            <?= camembert($bilan['pourcent']) ?>
            <div>
                <p class="tuile-nom">Avancement de l’affaire</p>
                <p class="tuile-valeur grand"><?= pourcentage($bilan['pourcent']) ?></p>
            </div>
        </div>
        <div class="tuile tuile-realise"><p class="tuile-nom">Réalisé</p><p class="tuile-valeur"><?= euros($bilan['realise']) ?></p></div>
        <div class="tuile tuile-reste"><p class="tuile-nom">Reste à faire</p><p class="tuile-valeur"><?= euros($bilan['reste']) ?></p></div>
        <div class="tuile"><p class="tuile-nom">Base <?= NOM_DU_PRIX ?></p><p class="tuile-valeur"><?= euros($bilan['prix']) ?></p></div>
        <div class="tuile tuile-terminees"><p class="tuile-nom">Lignes terminées</p><p class="tuile-valeur"><?= $terminees ?> / <?= $nombreDeLignes ?></p></div>
    </section>

    <section class="cartes">
        <article class="carte">
            <h2>Avancement par famille</h2>
            <p class="sous-titre">Part réalisée de chaque famille, en % de sa base</p>
            <?= barresAvancement($familles) ?>
        </article>

        <article class="carte">
            <h2>Poids des familles</h2>
            <p class="sous-titre">Base de chaque famille en euros : plus la barre est longue, plus la famille pèse dans l’affaire</p>
            <?= barresEuros($familles) ?>
        </article>

        <article class="carte">
            <h2>Évolution de l’avancement</h2>
            <p class="sous-titre">Avancement de l’affaire à la fin de chaque jour de saisie</p>
            <?= courbe($historique) ?>
        </article>

        <article class="carte">
            <h2>État des lignes</h2>
            <p class="sous-titre"><?= $nombreDeLignes ?> lignes dans l’affaire</p>
            <?= barrePartagee([
                ['etat-termine', 'Terminées', $terminees],
                ['etat-en-cours', 'En cours', $enCours],
                ['restant', 'Pas commencées', $nombreDeLignes - $terminees - $enCours],
            ]) ?>
        </article>

        <article class="carte carte-large">
            <h2>Où il reste le plus à faire</h2>
            <p class="sous-titre">Les dix groupes au plus gros reste à faire, en euros ; la pastille est la couleur de la famille</p>
            <?= barresReste($groupes) ?>
        </article>

        <article class="carte carte-large">
            <h2>Tableau par famille</h2>
            <p class="sous-titre">Les mêmes chiffres, à lire ou à copier</p>
            <div class="defile">
            <table class="grille grille-simple">
                <thead>
                    <tr class="titres"><th>Famille</th><th>Groupes</th><th>Lignes</th><th>Avancement</th><th>Réalisé</th><th>Reste à faire</th><th>Base</th><th>Part de l’affaire</th></tr>
                </thead>
                <tbody>
                <?php foreach ($familles as $rangFamille => [$nom, $bilanFamille, $famille]): ?>
                    <tr<?= couleurDeFamille($rangFamille) ?>>
                        <td><i class="pastille"></i><?= e($nom) ?></td>
                        <td class="n"><?= count($famille['groupes']) ?></td>
                        <td class="n"><?= count($famille['lignes']) ?></td>
                        <td class="n barre" style="--p: <?= round($bilanFamille['pourcent'], 2) ?>%"><?= pourcentage($bilanFamille['pourcent']) ?></td>
                        <td class="n"><?= euros($bilanFamille['realise']) ?></td>
                        <td class="n"><?= euros($bilanFamille['reste']) ?></td>
                        <td class="n"><?= euros($bilanFamille['prix']) ?></td>
                        <td class="n"><?= $bilan['prix'] > 0 ? pourcentage($bilanFamille['prix'] / $bilan['prix'] * 100) : '' ?></td>
                    </tr>
                <?php endforeach ?>
                    <tr class="r-affaire">
                        <td>TOTAL</td>
                        <td class="n"><?= count($affaire['groupes']) ?></td>
                        <td class="n"><?= $nombreDeLignes ?></td>
                        <td class="n barre" style="--p: <?= round($bilan['pourcent'], 2) ?>%"><?= pourcentage($bilan['pourcent']) ?></td>
                        <td class="n"><?= euros($bilan['realise']) ?></td>
                        <td class="n"><?= euros($bilan['reste']) ?></td>
                        <td class="n"><?= euros($bilan['prix']) ?></td>
                        <td class="n"><?= $bilan['prix'] > 0 ? '100 %' : '' ?></td>
                    </tr>
                </tbody>
            </table>
            </div>
        </article>
    </section>
</main>
<?php
finDePage([
    ['Affaires', './', false],
    ['Suivi', "?affaire=$id", false],
    ['Synthèse', "?affaire=$id&vue=synthese", true],
], resumeDeLAffaire($bilan));
