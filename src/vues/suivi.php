<?php
/**
 * FEUILLE « SUIVI » — le tableau de l'affaire, présenté comme une feuille de tableur.
 *
 * Variables reçues de index.php :
 *   $id, $affaire, $bilan   l'affaire ouverte et son avancement
 *   $rangees                les rangées du tableau (voir src/tableau.php)
 *   $message                message à afficher, ou null
 *
 * Ici il n'y a que du HTML. Tout ce qui bouge (saisie, plier / déplier, recherche)
 * est dans public/app.js.
 */
require __DIR__ . '/gabarit.php';

$colonnes = array_keys(COLONNES);

$boutons = '<a class="bouton" href="?affaire=' . $id . '&amp;action=exporter">Exporter (CSV)</a>'
    . boutonImporter('Mettre à jour')
    . '<button class="bouton" type="button" data-ouvre="fenetre-suppression">Supprimer</button>';

ob_start();
?>
<div class="outils">
    <input type="search" id="recherche" placeholder="Rechercher un groupe ou un repère…" aria-label="Rechercher">
    <select id="famille" aria-label="Filtrer par famille">
        <option value="">Toutes les familles</option>
        <?php foreach ($affaire['familles'] as $famille): ?>
        <option><?= e($famille['nom']) ?></option>
        <?php endforeach ?>
    </select>
    <span class="niveaux" role="group" aria-label="Niveau de détail">
        <button type="button" data-niveau="1" title="Familles seulement">1</button>
        <button type="button" data-niveau="2" title="Familles et groupes">2</button>
        <button type="button" data-niveau="3" title="Jusqu’aux lignes" class="actif">3</button>
        <button type="button" data-niveau="4" title="Jusqu’aux articles">4</button>
    </span>
</div>
<?php
$outils = ob_get_clean();

debutDePage($affaire['titre'], $affaire['sousTitre'], $message, $boutons, $outils);
?>
<main class="feuille">
<table class="grille" id="grille" data-affaire="<?= $id ?>">
    <thead>
        <tr class="lettres">
            <th class="num"></th>
            <?php foreach ($colonnes as $rang => $colonne): ?><th><?= chr(65 + $rang) ?></th><?php endforeach ?>
        </tr>
        <tr class="titres">
            <th class="num">1</th>
            <?php foreach (COLONNES as $colonne => $titre): ?><th class="c-<?= $colonne ?>"><?= e($titre) ?></th><?php endforeach ?>
        </tr>
    </thead>
    <tbody>
<?php foreach ($rangees as $rang => $rangee):
    $numero = $rang + 2;
    $type = $rangee['type'];

    // Un article n'a pas de chiffre : son texte occupe toute la largeur.
    if ($type === 'article'): ?>
        <tr class="r-article" data-niveau="4" hidden>
            <th class="num"><?= $numero ?></th>
            <td class="c-nom" data-col="nom" colspan="<?= count($colonnes) ?>"><span class="repere"><?= e($rangee['repere']) ?></span> <?= e($rangee['nom']) ?></td>
        </tr>
<?php continue; endif;

    $resume = resumeDuBilan($rangee['bilan']);
    $ligne = $type === 'ligne';
?>
        <tr id="<?= $rangee['cle'] ?>" class="r-<?= $type ?><?= $resume['termine'] ? ' termine' : '' ?>" data-niveau="<?= $rangee['niveau'] ?>"
            data-base="<?= $resume['base'] ?>" data-realise="<?= $resume['realise'] ?>" data-pourcent="<?= $resume['pourcent'] ?>"
            <?php if (isset($rangee['famille'])): ?>data-famille="<?= e($rangee['famille']) ?>"<?php endif ?>
            <?php if (isset($rangee['texte'])): ?>data-texte="<?= e($rangee['texte']) ?>"<?php endif ?>
            <?php if ($ligne): ?>data-id="<?= e($rangee['id']) ?>"<?php endif ?>
            <?php if (($rangee['couleur'] ?? 0) >= 1 && $rangee['couleur'] <= 8): ?>style="--c: var(--serie-<?= $rangee['couleur'] ?>)"<?php endif ?>>
            <th class="num"><?= $numero ?></th>
            <td class="c-nom" data-col="nom">
                <?php if ($rangee['enfants'] ?? false): ?>
                <button class="plie" type="button" aria-expanded="<?= $ligne ? 'false' : 'true' ?>" aria-label="Plier ou déplier"></button>
                <?php elseif ($type !== 'affaire'): ?><span class="plie"></span><?php endif ?>
                <?php if ($rangee['repere'] !== ''): ?><span class="repere"><?= e($rangee['repere']) ?></span><?php endif ?>
                <span class="nom"><?= e($rangee['nom']) ?></span>
            </td>
            <td class="c-pourcent n barre" data-col="pourcent" style="--p: <?= round($resume['pourcent'], 2) ?>%">
                <?php if ($ligne): ?>
                <input type="text" inputmode="decimal" autocomplete="off" value="<?= nombre($rangee['avancement'], 2) ?>" aria-label="Avancement en %"> %
                <?php else: ?><span data-c="pourcent"><?= $resume['pourcentTexte'] ?></span><?php endif ?>
            </td>
            <td class="n" data-col="realise" data-c="realise"><?= $resume['realiseTexte'] ?></td>
            <td class="n" data-col="reste" data-c="reste"><?= $resume['resteTexte'] ?></td>
            <td class="n" data-col="base"><?= euros($rangee['bilan']['prix']) ?></td>
            <td class="n" data-col="part"><?= $rangee['part'] === null ? '' : pourcentage($rangee['part']) ?></td>
            <?php foreach (array_slice($colonnes, 6, 9) as $colonne): ?>
            <td class="n" data-col="<?= $colonne ?>"><?= texteDeLaValeur($colonne, $rangee['valeurs'][$colonne]) ?></td>
            <?php endforeach ?>
            <td class="c-remarque" data-col="remarque"><?= e($rangee['remarque']) ?></td>
        </tr>
<?php endforeach ?>
    </tbody>
</table>
<p class="vide" id="aucun-resultat" hidden>Aucun groupe ne correspond à cette recherche.</p>
</main>

<dialog id="fenetre-suppression" class="fenetre">
    <form method="post">
        <h2>Supprimer « <?= e($affaire['titre']) ?> » ?</h2>
        <p>Le fichier importé, tous les avancements saisis et l’historique seront effacés du serveur, pour tout le monde. Cette action est définitive.</p>
        <input type="hidden" name="action" value="supprimer">
        <input type="hidden" name="affaire" value="<?= $id ?>">
        <div class="fenetre-boutons">
            <button class="bouton" type="button" data-ferme>Annuler</button>
            <button class="bouton danger" type="submit">Supprimer</button>
        </div>
    </form>
</dialog>

<?php
finDePage([
    ['Affaires', './', false],
    ['Suivi', "?affaire=$id", true],
    ['Synthèse', "?affaire=$id&vue=synthese", false],
], resumeDeLAffaire($bilan));
