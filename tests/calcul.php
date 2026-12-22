<?php
/**
 * Tests du calcul d'avancement. Données entièrement fictives, aucune affaire client.
 *
 *     php tests/calcul.php
 */
require __DIR__ . '/../src/calcul.php';
require __DIR__ . '/../src/affaire.php';

$echecs = 0;
function verifier(string $nom, mixed $obtenu, mixed $attendu): void
{
    global $echecs;
    if ($obtenu == $attendu) {
        echo "ok     $nom\n";
    } else {
        $echecs++;
        echo "ÉCHEC  $nom : obtenu " . json_encode($obtenu) . ', attendu ' . json_encode($attendu) . "\n";
    }
}
$ligne = fn(string $id, float $prix) => ['id' => $id, 'prix' => $prix];

// 10 % d'une ligne qui représente un quart du groupe = 2,5 % du groupe.
$bilan = calculer([$ligne('a', 200), $ligne('b', 600)], ['a' => 10]);
verifier('prix du groupe', $bilan['prix'], 800);
verifier('réalisé du groupe', $bilan['realise'], 20);
verifier('reste du groupe', $bilan['reste'], 780);
verifier('pourcentage du groupe', $bilan['pourcent'], 2.5);

// La même règle s'applique aux quatre niveaux du suivi.
$a = $ligne('a', 200);
$groupe = [$a, $ligne('b', 600)];
$famille = [...$groupe, $ligne('c', 200)];
$affaire = [...$famille, $ligne('d', 1000)];
$niveaux = array_map(fn($lignes) => calculer($lignes, ['a' => 50])['pourcent'], [[$a], $groupe, $famille, $affaire]);
verifier('ligne, groupe, famille, affaire', $niveaux, [50, 12.5, 10, 5]);

// 0 %, 100 % et moyenne simple quand aucune ligne n'a de prix.
$sansPrix = [$ligne('a', 0), $ligne('b', 0)];
verifier('sans prix, rien de fait', calculer($sansPrix, [])['pourcent'], 0);
verifier('sans prix, une sur deux', calculer($sansPrix, ['a' => 100])['pourcent'], 50);
verifier('sans prix, tout fait', calculer($sansPrix, ['a' => 100, 'b' => 100])['pourcent'], 100);
verifier('aucune ligne', calculer([], [])['pourcent'], 0);
verifier('terminé à 100 %', [estTermine(100), estTermine(99.99)], [true, false]);

// Lecture d'un fichier : familles, base (total + montage) et tri des groupes.
$json = json_encode(['affaire' => ['nom' => 'ESSAI', 'reference' => 'T-1'], 'groupes' => [
    ['id' => 'g10', 'nom' => 'ABC ISO 10', 'poste' => 'abc', 'total' => 50, 'lignes' => [['id' => 'l1', 'total' => 40, 'montage' => 10]]],
    ['id' => 'g2', 'nom' => 'ABC  ISO 2', 'total' => 7, 'montage' => 3],
    ['id' => 'x', 'nom' => 'XYZ seul', 'total' => 1],
]]);
$lue = lireAffaire($json);
verifier('titre', $lue['titre'], 'ESSAI');
verifier('familles', array_column($lue['familles'], 'nom'), ['ABC', 'XYZ']);
verifier('groupes triés', array_column($lue['familles'][0]['groupes'], 'nom'), ['ABC ISO 2', 'ABC ISO 10']);
verifier('base = total + montage', $lue['lignes'][0]['prix'], 50);
verifier('groupe sans ligne = une ligne', [$lue['groupes'][1]['lignes'][0]['id'], $lue['groupes'][1]['lignes'][0]['prix']], ['g2', 10]);
verifier('total de la famille', $lue['familles'][0]['valeurs']['total'], 57);
verifier('pas du JSON', lireAffaire('bonjour'), null);

// Les noms : sans « (copie) », sans nom par défaut, et l'équipement reprend son article.
$noms = lireAffaire(json_encode(['groupes' => [['id' => 'g', 'nom' => 'G', 'lignes' => [
    ['id' => '1', 'nom' => 'Nouvelle ligne (copie) (copie)', 'tagPid' => 'REP-1'],
    ['id' => '2', 'nom' => 'PIQUAGE (copie)', 'tagPid' => 'REP-2'],
    ['id' => '3', 'nom' => 'Nouvel équipement (copie)', 'type' => 'EQUIPEMENT', 'articles' => [['designation' => 'pompe', 'tagPid' => 'REP-3']]],
    ['id' => '4', 'nom' => 'Nouvelle ligne', 'type' => 'LIGNE_TUYAUTERIE'],
]]]]));
verifier('noms simplifiés', array_map(fn($l) => $l['repere'] . '|' . $l['nom'], $noms['lignes']), ['REP-1|', 'REP-2|PIQUAGE', 'REP-3|pompe', '|Tuyauterie']);

echo $echecs === 0 ? "\nTous les tests passent.\n" : "\n$echecs test(s) en échec.\n";
exit($echecs === 0 ? 0 : 1);
