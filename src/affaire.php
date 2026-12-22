<?php
/**
 * LECTURE DU FICHIER — transforme le JSON exporté du chiffrage en tableaux simples.
 *
 *     Affaire  →  Familles  →  Groupes  →  Lignes  →  Articles
 *
 * Le reste de l'application ne touche jamais au JSON : il utilise ces tableaux,
 * dont tous les champs sont déjà vérifiés et prêts à afficher.
 *
 * Forme du résultat de lireAffaire() :
 *
 *   affaire = [titre, reference, sousTitre, valeurs, familles[], groupes[], lignes[]]
 *   famille = [nom, valeurs, groupes[], lignes[]]
 *   groupe  = [id, nom, famille, remarques, valeurs, lignes[]]
 *   ligne   = [id, repere, nom, resume, prix, valeurs, articles[]]
 *   article = [repere, designation, texte]
 *
 * « valeurs » contient les chiffres du chiffrage : voir CHAMPS ci-dessous.
 */

require_once __DIR__ . '/format.php';

/** Les chiffres repris du fichier, les mêmes pour une ligne, un groupe et l'affaire. */
const CHAMPS = ['total', 'fourniture', 'prefa', 'montage', 'supportage', 'heuresMontage', 'poids', 'pouces', 'nbComposants'];

/** Petit mot affiché après les montants : « 13 563,98 € (prix + montage) ». */
const NOM_DU_PRIX = '(prix + montage)';

/** Phrase affichée dans l'application pour expliquer ce prix. */
const EXPLICATION_DU_PRIX = 'La base d’une ligne est son prix dans le chiffrage (le total) + son montage. '
    . 'Une ligne à 10 000 € de prix et 2 000 € de montage compte pour 12 000 €.';

/**
 * PRIX D'UNE LIGNE — la base de tous les pourcentages d'avancement.
 *
 * C'est le PRIX de la ligne + son MONTAGE : les champs « total » et « montage » de l'export.
 * Exemple : 10 969,21 € de prix + 2 594,77 € de montage = 13 563,98 €.
 *
 * Si la base change un jour, modifier ensemble cette fonction et les deux textes au-dessus.
 */
function prixDeLaLigne(array $brut): float
{
    return lireNombre($brut['total'] ?? null) + lireNombre($brut['montage'] ?? null);
}

/** Lit le texte du fichier. Renvoie null si ce n'est pas du JSON. */
function lireAffaire(?string $texteDuFichier): ?array
{
    if ($texteDuFichier === null) return null;

    $racine = json_decode($texteDuFichier, true);
    if (!is_array($racine)) return null;

    $fichier = lireObjet($racine);
    $infos = lireObjet($fichier['affaire'] ?? null);
    $revision = lireTexte($infos['revision'] ?? null);

    // Les groupes sont dans « groupes », ou directement à la racine si le fichier est un tableau.
    $groupesBruts = lireListe(estObjet($racine) ? ($fichier['groupes'] ?? null) : $racine);
    $groupes = [];
    foreach ($groupesBruts as $rang => $brut) {
        $groupes[] = lireGroupe($brut, $rang);
    }

    // On range chaque groupe dans sa famille, et on note au passage toutes les lignes.
    $familles = [];
    $lignes = [];
    foreach ($groupes as $groupe) {
        $nom = $groupe['famille'];
        if (!isset($familles[$nom])) {
            $familles[$nom] = ['nom' => $nom, 'valeurs' => array_fill_keys(CHAMPS, 0.0), 'groupes' => [], 'lignes' => []];
        }

        $familles[$nom]['groupes'][] = $groupe;
        foreach ($groupe['lignes'] as $ligne) {
            $familles[$nom]['lignes'][] = $ligne;
            $lignes[] = $ligne;
        }
        // Les chiffres d'une famille sont la somme de ceux de ses groupes.
        foreach (CHAMPS as $champ) {
            $familles[$nom]['valeurs'][$champ] += $groupe['valeurs'][$champ];
        }
    }

    // Dans chaque famille, les groupes sont triés par nom (« ISO 2 » avant « ISO 10 »).
    foreach ($familles as &$famille) {
        usort($famille['groupes'], fn($a, $b) => strnatcasecmp($a['nom'], $b['nom']));
    }
    unset($famille);
    $familles = array_values($familles);

    // Les chiffres de l'affaire : ceux du fichier, sinon la somme des familles.
    if (estObjet($fichier['totaux'] ?? null)) {
        $valeurs = lireValeurs($fichier['totaux']);
    } else {
        $valeurs = array_fill_keys(CHAMPS, 0.0);
        foreach ($familles as $famille) {
            foreach (CHAMPS as $champ) $valeurs[$champ] += $famille['valeurs'][$champ];
        }
    }

    $reference = lireTexte($infos['reference'] ?? null);
    $morceaux = [$reference, lireTexte($infos['client'] ?? null), $revision !== '' ? "rév. $revision" : ''];

    return [
        'titre' => lireTexte($infos['nom'] ?? null) ?: 'Suivi affaire',
        'reference' => $reference,
        'sousTitre' => implode(' · ', array_filter($morceaux, fn($morceau) => $morceau !== '')),
        'valeurs' => $valeurs,
        'familles' => $familles,
        'groupes' => $groupes,
        'lignes' => $lignes,
    ];
}

function lireGroupe(array $brut, int $rang): array
{
    $id = lireIdentifiant($brut['id'] ?? null, (string) $rang);
    $nom = preg_replace('/\s+/u', ' ', lireTexte($brut['nom'] ?? null)) ?: 'Groupe sans nom';

    $lignes = [];
    foreach (lireListe($brut['lignes'] ?? null) as $rangLigne => $ligne) {
        $lignes[] = lireLigne($ligne, "$id/$rangLigne");
    }

    // Remarques du groupe : les postes qui ne sont pas « inclus » (ex. « supportage : exclu »)
    // et le coefficient d'ajustement s'il y en a un.
    $remarques = [];
    foreach (lireObjet($brut['statuts'] ?? null) as $poste => $statut) {
        if (is_string($statut) && $statut !== 'inclus') $remarques[] = "$poste : $statut";
    }
    $coef = lireNombre($brut['coefAjustement'] ?? null);
    if ($coef != 0) $remarques[] = 'coef. ajustement : ' . nombre($coef, 3);

    return [
        'id' => $id,
        'nom' => $nom,
        // La famille est le poste du groupe, sinon le premier mot de son nom (« BTE ISO 2004 » → « BTE »).
        'famille' => mb_strtoupper(lireTexte($brut['poste'] ?? null) ?: explode(' ', $nom)[0]),
        'remarques' => implode(' · ', $remarques),
        'valeurs' => lireValeurs($brut),
        // Un groupe sans ligne est traité comme une seule ligne : lui-même.
        'lignes' => count($lignes) > 0 ? $lignes : [lireLigne($brut, $id)],
    ];
}

function lireLigne(array $brut, string $idDeSecours): array
{
    $type = lireTexte($brut['type'] ?? null);
    $typeLisible = match ($type) {
        'LIGNE_TUYAUTERIE' => 'Tuyauterie',
        'EQUIPEMENT' => 'Équipement',
        default => $type,
    };
    $resume = array_filter([$typeLisible, lireTexte($brut['spec'] ?? null)], fn($morceau) => $morceau !== '');
    $articles = array_map('lireArticle', lireListe($brut['articles'] ?? null));

    $repere = lireTexte($brut['tagPid'] ?? null);
    $nom = nomUtile(lireTexte($brut['nom'] ?? null));

    // Un équipement n'a souvent ni repère ni vrai nom : ils sont sur son article
    // (« pompe immergée », REC-PCS-1111). S'il n'y a qu'un article, on les reprend.
    if (count($articles) === 1) {
        if ($repere === '') $repere = $articles[0]['repere'];
        if ($nom === '') $nom = $articles[0]['designation'];
    }
    // Toujours rien pour reconnaître la ligne : on écrit au moins son type.
    if ($repere === '' && $nom === '') $nom = $typeLisible ?: 'Ligne sans nom';

    return [
        'id' => lireIdentifiant($brut['id'] ?? null, $idDeSecours),
        // Repère (tag P&ID), vide s'il n'y en a pas.
        'repere' => $repere,
        // Vide quand le repère suffit à reconnaître la ligne.
        'nom' => $nom,
        // « Tuyauterie · IDEM Inox 316L »
        'resume' => implode(' · ', $resume),
        // Prix + montage de la ligne : la base de tous les pourcentages (voir prixDeLaLigne).
        'prix' => prixDeLaLigne($brut),
        'valeurs' => lireValeurs($brut),
        'articles' => $articles,
    ];
}

/**
 * Le nom d'une ligne, débarrassé de ce qui n'apprend rien :
 *   - les « (copie) » ajoutés par le chiffrage quand on duplique une ligne ;
 *   - les noms par défaut jamais renommés (« Nouvelle ligne », « Nouvel équipement »), qui deviennent vides.
 */
function nomUtile(string $nom): string
{
    $nom = trim(preg_replace('/\s*\(copie\)/iu', '', $nom));
    return in_array(mb_strtolower($nom), ['nouvelle ligne', 'nouvel équipement'], true) ? '' : $nom;
}

/** Un article d'une ligne, déjà mis en phrase : « 1 u · pompe immergée · note ». */
function lireArticle(array $brut): array
{
    $morceaux = [
        trim(nombre(lireNombre($brut['quantite'] ?? null), 3) . ' ' . lireTexte($brut['unite'] ?? null)),
        lireTexte($brut['designation'] ?? null) ?: 'Article',
        lireTexte($brut['note'] ?? null),
    ];
    return [
        'repere' => lireTexte($brut['tagPid'] ?? null),
        'designation' => lireTexte($brut['designation'] ?? null),
        'texte' => implode(' · ', array_filter($morceaux, fn($morceau) => $morceau !== '')),
    ];
}

/** Les chiffres d'une ligne, d'un groupe ou de l'affaire : ces trois niveaux ont les mêmes champs. */
function lireValeurs(array $brut): array
{
    $valeurs = [];
    foreach (CHAMPS as $champ) {
        $valeurs[$champ] = lireNombre($brut[$champ] ?? null);
    }
    return $valeurs;
}

// --- Petites fonctions de lecture : elles renvoient toujours une valeur utilisable, ---
// --- même si le champ manque ou n'a pas le bon type dans le fichier.               ---

/** Vrai pour un objet JSON ({...}), faux pour une liste ([...]). */
function estObjet(mixed $valeur): bool
{
    return is_array($valeur) && ($valeur === [] || !array_is_list($valeur));
}

/** L'objet, ou un objet vide. */
function lireObjet(mixed $valeur): array
{
    return estObjet($valeur) ? $valeur : [];
}

/** La liste des objets d'un tableau, ou une liste vide. */
function lireListe(mixed $valeur): array
{
    if (!is_array($valeur) || !array_is_list($valeur)) return [];
    return array_values(array_filter($valeur, 'estObjet'));
}

/** Le texte, ou un texte vide. */
function lireTexte(mixed $valeur): string
{
    return is_string($valeur) ? trim($valeur) : '';
}

/** Le nombre, ou 0. */
function lireNombre(mixed $valeur): float
{
    return is_int($valeur) || is_float($valeur) ? (float) $valeur : 0.0;
}

/** L'identifiant du fichier, ou celui de secours s'il n'y en a pas. */
function lireIdentifiant(mixed $valeur, string $secours): string
{
    return is_string($valeur) || is_int($valeur) || is_float($valeur) ? (string) $valeur : $secours;
}
