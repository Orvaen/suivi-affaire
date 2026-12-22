<?php
/**
 * POINT D'ENTRÉE — toutes les adresses de l'application passent par ce fichier.
 *
 *   /                           la liste des affaires
 *   /?affaire=3                 la feuille « Suivi » de l'affaire 3 (le tableau)
 *   /?affaire=3&vue=synthese    la feuille « Synthèse » (les graphiques)
 *   /?affaire=3&action=exporter le tableau en CSV, à ouvrir dans Excel
 *
 * Les formulaires et la saisie envoient un champ « action » :
 *   importer, avancement, supprimer.
 *
 * Où trouver le reste :
 *   src/affaire.php   lecture du fichier JSON  →  Affaire, Familles, Groupes, Lignes
 *   src/calcul.php    le calcul des pourcentages (une seule fonction : calculer)
 *   src/tableau.php   les rangées de la feuille
 *   src/graphes.php   les graphiques de la synthèse
 *   src/base.php      l'enregistrement (SQLite)
 *   src/vues/         le HTML des pages
 */

require __DIR__ . '/../src/format.php';
require __DIR__ . '/../src/affaire.php';
require __DIR__ . '/../src/calcul.php';
require __DIR__ . '/../src/tableau.php';
require __DIR__ . '/../src/graphes.php';
require __DIR__ . '/../src/base.php';

date_default_timezone_set('Europe/Paris');

/** Les messages affichés en haut de page après une action (?message=…). */
const MESSAGES = [
    'importe' => ['ok', 'Le fichier a été importé.'],
    'supprime' => ['ok', 'L’affaire a été supprimée.'],
    'fichier' => ['erreur', 'Aucun fichier reçu. Choisissez un fichier .json (20 Mo maximum).'],
    'json' => ['erreur', 'Le fichier sélectionné ne contient pas un JSON valide.'],
    'groupes' => ['erreur', 'Aucun groupe trouvé : le tableau « groupes » est absent ou vide dans ce fichier.'],
    'introuvable' => ['erreur', 'Cette affaire n’existe pas ou a été supprimée.'],
];

try {
    $action = $_POST['action'] ?? $_GET['action'] ?? '';

    match ($action) {
        'sante' => exit('ok'),
        'importer' => importer(),
        'avancement' => changerAvancement(),
        'supprimer' => supprimer(),
        'exporter' => exporter(),
        default => afficherLaPage(),
    };
} catch (Throwable $erreur) {
    error_log('Suivi affaire : ' . $erreur);
    http_response_code(500);
    exit('Erreur du serveur. Le détail est dans les journaux (docker compose logs).');
}

// ---------- Les pages ----------

function afficherLaPage(): void
{
    $message = MESSAGES[$_GET['message'] ?? ''] ?? null;
    // Le lien de téléchargement n'apparaît que si l'APK a été construit (voir README).
    $apkDisponible = is_file(__DIR__ . '/apk/suivi-affaire.apk');

    if (!isset($_GET['affaire'])) {
        // Pour chaque affaire de la liste, on calcule son avancement.
        $affaires = [];
        foreach (listerAffaires() as $rangee) {
            $affaire = lireAffaire($rangee['contenu']);
            if ($affaire === null) continue;
            $affaires[] = [
                'id' => (int) $rangee['id'],
                'affaire' => $affaire,
                'bilan' => calculer($affaire['lignes'], chargerAvancements((int) $rangee['id'])),
                'importeLe' => $rangee['importe_le'],
            ];
        }
        // Les onglets « Suivi » et « Synthèse » restent affichés sur l'accueil : ils mènent à la
        // dernière affaire ouverte sur cet appareil, sinon à la plus récente. Sans affaire, ils sont grisés.
        $ids = array_column($affaires, 'id');
        $derniere = (int) ($_COOKIE['affaire'] ?? 0);
        $idDesOnglets = in_array($derniere, $ids, true) ? $derniere : ($ids[0] ?? null);

        require __DIR__ . '/../src/vues/accueil.php';
        return;
    }

    $ouverte = ouvrirAffaire((int) $_GET['affaire']);
    if ($ouverte === null) rediriger('?message=introuvable');

    ['id' => $id, 'affaire' => $affaire, 'avancements' => $avancements] = $ouverte;
    $bilan = calculer($affaire['lignes'], $avancements);
    // On retient pendant un an la dernière affaire ouverte, pour les onglets de l'accueil.
    setcookie('affaire', (string) $id, ['expires' => time() + 365 * 24 * 3600, 'samesite' => 'Lax']);

    if (($_GET['vue'] ?? '') === 'synthese') {
        $historique = chargerHistorique($id);
        require __DIR__ . '/../src/vues/synthese.php';
    } else {
        $rangees = construireRangees($affaire, $avancements);
        require __DIR__ . '/../src/vues/suivi.php';
    }
}

// ---------- Les actions ----------

/** Reçoit le fichier JSON choisi, l'enregistre, puis ouvre l'affaire. */
function importer(): never
{
    $fichier = $_FILES['fichier'] ?? null;
    if ($fichier === null || $fichier['error'] !== UPLOAD_ERR_OK) rediriger('?message=fichier');

    $texte = file_get_contents($fichier['tmp_name']);
    $affaire = lireAffaire($texte === false ? null : $texte);
    if ($affaire === null) rediriger('?message=json');
    if (count($affaire['groupes']) === 0) rediriger('?message=groupes');

    $id = enregistrerImport($texte, $affaire);
    rediriger("?affaire=$id&message=importe");
}

/**
 * Enregistre l'avancement d'une ligne, puis renvoie les nouveaux chiffres des quatre
 * rangées qui changent : la ligne, son groupe, sa famille et le total de l'affaire.
 */
function changerAvancement(): never
{
    $ouverte = ouvrirAffaire((int) ($_POST['affaire'] ?? 0));
    if ($ouverte === null) repondreJson(404, ['erreur' => 'Cette affaire n’existe plus. Rechargez la page.']);
    ['id' => $id, 'affaire' => $affaire, 'avancements' => $avancements] = $ouverte;

    // « 12,5 » et « 12.5 » sont acceptés.
    $saisie = str_replace([',', '%', ' '], ['.', '', ''], (string) ($_POST['pourcent'] ?? ''));
    if (!is_numeric($saisie)) repondreJson(400, ['erreur' => 'Saisissez un nombre entre 0 et 100.']);
    $pourcent = max(0.0, min(100.0, round((float) $saisie, 2)));

    // On retrouve la ligne, son groupe et sa famille.
    $idLigne = (string) ($_POST['ligne'] ?? '');
    foreach ($affaire['familles'] as $famille) {
        foreach ($famille['groupes'] as $groupe) {
            foreach ($groupe['lignes'] as $ligne) {
                if ($ligne['id'] !== $idLigne) continue;

                enregistrerAvancement($id, $idLigne, $pourcent);
                $avancements[$idLigne] = $pourcent;

                $bilanAffaire = calculer($affaire['lignes'], $avancements);
                noterHistorique($id, $bilanAffaire['pourcent']);

                repondreJson(200, [
                    'saisie' => nombre($pourcent, 2),
                    'rangees' => [
                        cle('l', $ligne['id']) => resumeDuBilan(calculer([$ligne], $avancements)),
                        cle('g', $groupe['id']) => resumeDuBilan(calculer($groupe['lignes'], $avancements)),
                        cle('f', $famille['nom']) => resumeDuBilan(calculer($famille['lignes'], $avancements)),
                        'affaire' => resumeDuBilan($bilanAffaire),
                    ],
                ]);
            }
        }
    }
    repondreJson(404, ['erreur' => 'Cette ligne n’existe plus dans l’affaire. Rechargez la page.']);
}

/** Efface l'affaire, ses avancements et son historique. Cette action est définitive. */
function supprimer(): never
{
    supprimerAffaire((int) ($_POST['affaire'] ?? 0));
    rediriger('?message=supprime');
}

/** Le tableau des lignes en CSV : séparateur « ; » et virgule décimale, comme Excel en français. */
function exporter(): never
{
    $ouverte = ouvrirAffaire((int) ($_GET['affaire'] ?? 0));
    if ($ouverte === null) rediriger('?message=introuvable');

    $nomDuFichier = preg_replace('/[^A-Za-z0-9_-]+/', '-', 'suivi-' . $ouverte['affaire']['titre']) . '-' . date('Y-m-d') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $nomDuFichier . '"');

    $sortie = fopen('php://output', 'w');
    // Cette marque en début de fichier dit à Excel que le texte est en UTF-8 (accents corrects).
    fwrite($sortie, "\u{FEFF}");

    $decimal = fn(float $valeur) => str_replace('.', ',', (string) round($valeur, 4));
    $chiffres = array_slice(array_keys(COLONNES), 6, 9);

    fputcsv($sortie, ['Famille', 'Groupe', 'Repère', 'Désignation', 'Type', 'Avancement (%)', 'Réalisé (€)', 'Reste à faire (€)',
        'Base prix + montage (€)', 'Part de l’affaire (%)', ...array_map(fn($colonne) => COLONNES[$colonne], $chiffres)], ';', '"', '');

    foreach (construireRangees($ouverte['affaire'], $ouverte['avancements']) as $rangee) {
        if ($rangee['type'] !== 'ligne') continue;
        fputcsv($sortie, [
            $rangee['famille'], $rangee['groupe'], $rangee['repere'], $rangee['nom'], $rangee['remarque'],
            $decimal($rangee['avancement']), $decimal($rangee['bilan']['realise']), $decimal($rangee['bilan']['reste']),
            $decimal($rangee['bilan']['prix']), $decimal($rangee['part'] ?? 0),
            ...array_map(fn($colonne) => $decimal($rangee['valeurs'][$colonne]), $chiffres),
        ], ';', '"', '');
    }
    exit;
}

// ---------- Petits outils ----------

/** L'affaire lue et ses avancements, ou null si elle n'existe pas. */
function ouvrirAffaire(int $id): ?array
{
    $rangee = chargerAffaire($id);
    $affaire = lireAffaire($rangee['contenu'] ?? null);
    if ($affaire === null) return null;

    return ['id' => $id, 'affaire' => $affaire, 'avancements' => chargerAvancements($id), 'importeLe' => $rangee['importe_le']];
}

function rediriger(string $adresse): never
{
    header('Location: ./' . $adresse, true, 303);
    exit;
}

function repondreJson(int $code, array $donnees): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=UTF-8');
    exit(json_encode($donnees, JSON_UNESCAPED_UNICODE));
}
