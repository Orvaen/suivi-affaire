<?php
/**
 * LE CADRE commun à toutes les pages, présenté comme un classeur :
 *
 *     bandeau vert   le nom de l'affaire et les boutons
 *     outils         (facultatif) recherche, filtres, barre de formule
 *     feuille        le contenu de la page
 *     pied           les onglets des feuilles et la barre d'état
 *
 * Une page appelle debutDePage(), écrit son contenu, puis appelle finDePage().
 */

/** @param string $boutons  HTML des boutons du bandeau   @param string $outils  HTML placé sous le bandeau */
function debutDePage(string $titre, string $sousTitre, ?array $message, string $boutons = '', string $outils = ''): void
{
    ?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#217346">
    <title><?= e($titre) ?> — Suivi affaire</title>
    <link rel="icon" href="favicon.png">
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/../../public/style.css') ?>">
</head>
<body>
<header class="bandeau">
    <a class="maison" href="./" title="Toutes les affaires"><img src="icone.png" alt="Accueil" width="32" height="32"></a>
    <div class="bandeau-titre">
        <h1><?= e($titre) ?></h1>
        <?php if ($sousTitre !== ''): ?><p><?= e($sousTitre) ?></p><?php endif ?>
    </div>
    <nav class="boutons"><?= $boutons ?></nav>
</header>
<?php if ($message !== null): ?>
<p class="message message-<?= $message[0] ?>" role="status"><?= e($message[1]) ?></p>
<?php endif ?>
<?= $outils ?>
<?php
}

/**
 * @param array $onglets  les feuilles du classeur : [[nom, adresse, actif], …] ; une adresse null donne un onglet grisé
 * @param string $resume  texte de la barre d'état (à droite des onglets)
 */
function finDePage(array $onglets, string $resume = ''): void
{
    ?>
<footer class="pied">
    <nav class="onglets" aria-label="Feuilles">
        <?php foreach ($onglets as [$nom, $adresse, $actif]): ?>
        <?php if ($adresse === null): ?>
        <span class="grise" title="Importez d’abord une affaire"><?= e($nom) ?></span>
        <?php else: ?>
        <a href="<?= e($adresse) ?>"<?= $actif ? ' class="actif" aria-current="page"' : '' ?>><?= e($nom) ?></a>
        <?php endif ?>
        <?php endforeach ?>
    </nav>
    <span id="resume"><?= e($resume) ?></span>
    <span id="etat" role="status"></span>
</footer>
<div id="bulle" hidden></div>
<div id="calcul" role="status" hidden></div>
<script src="app.js?v=<?= filemtime(__DIR__ . '/../../public/app.js') ?>"></script>
</body>
</html>
<?php
}

/** Le bouton « Importer » : choisir un fichier envoie aussitôt le formulaire. */
function boutonImporter(string $texte): string
{
    return '<form method="post" enctype="multipart/form-data" class="import">'
        . '<input type="hidden" name="action" value="importer">'
        . '<label class="bouton plein">' . e($texte)
        . '<input type="file" name="fichier" accept=".json,application/json" hidden onchange="this.form.submit()">'
        . '</label></form>';
}

/** Le texte de la barre d'état : l'avancement de l'affaire en une ligne. */
function resumeDeLAffaire(array $bilan): string
{
    return 'Avancement : ' . pourcentage($bilan['pourcent'])
        . '   ·   Réalisé : ' . euros($bilan['realise'])
        . '   ·   Reste : ' . euros($bilan['reste']);
}
