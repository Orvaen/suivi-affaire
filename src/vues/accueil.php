<?php
/**
 * PAGE D'ACCUEIL — la liste des affaires, une par rangée.
 *
 * Variables reçues de index.php :
 *   $affaires       [[id, affaire, bilan, importeLe], …]
 *   $message        message à afficher, ou null
 *   $apkDisponible  vrai si l'application Android peut être téléchargée
 *   $idDesOnglets   l'affaire ouverte par les onglets « Suivi » et « Synthèse », ou null s'il n'y en a aucune
 */
require __DIR__ . '/gabarit.php';

$boutons = ($apkDisponible ? '<a class="bouton" href="apk/suivi-affaire.apk" download>Application Android</a>' : '')
    . boutonImporter('Importer une affaire');

debutDePage('Suivi affaire', 'Avancement des affaires de tuyauterie', $message, $boutons);
?>
<main class="feuille">
<?php if (count($affaires) === 0): ?>
    <div class="vide">
        <h2>Aucune affaire chargée</h2>
        <p>Importez un export JSON du chiffrage pour commencer le suivi.</p>
        <?= boutonImporter('Importer une affaire') ?>
    </div>
<?php else: ?>
    <table class="grille grille-affaires">
        <thead>
            <tr class="lettres"><th class="num"></th><?php foreach (range('A', 'G') as $lettre): ?><th><?= $lettre ?></th><?php endforeach ?></tr>
            <tr class="titres">
                <th class="num">1</th>
                <th>Affaire</th><th>Référence · client</th><th>Avancement</th><th>Réalisé</th><th>Reste à faire</th>
                <th>Base (prix + montage)</th><th>Importée le</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($affaires as $rang => $une): ?>
            <tr class="r-lien">
                <th class="num"><?= $rang + 2 ?></th>
                <td class="c-nom"><a href="?affaire=<?= $une['id'] ?>"><?= e($une['affaire']['titre']) ?></a></td>
                <td><?= e($une['affaire']['sousTitre']) ?></td>
                <td class="n barre" style="--p: <?= round($une['bilan']['pourcent'], 2) ?>%"><?= pourcentage($une['bilan']['pourcent']) ?></td>
                <td class="n"><?= euros($une['bilan']['realise']) ?></td>
                <td class="n"><?= euros($une['bilan']['reste']) ?></td>
                <td class="n"><?= euros($une['bilan']['prix']) ?></td>
                <td class="n"><?= e(dateFr($une['importeLe'])) ?></td>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table>
<?php endif ?>
</main>
<?php
finDePage([
    ['Affaires', './', true],
    ['Suivi', $idDesOnglets === null ? null : "?affaire=$idDesOnglets", false],
    ['Synthèse', $idDesOnglets === null ? null : "?affaire=$idDesOnglets&vue=synthese", false],
], count($affaires) . ' affaire(s)');
