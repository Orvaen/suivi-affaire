<?php
require __DIR__ . "/src/base.php";

session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: index.php");
    exit;
}

$userId = (int) $_SESSION["user_id"];
$pseudo = $_SESSION["pseudo"];
$role = $_SESSION["role"] ?? "";

// ----- Import : le fichier est enregistré en base sur le compte, puis la page est rechargée -----
if (isset($_FILES["fichier"])) {
    $cible = "dashboard.php";

    if ($_FILES["fichier"]["error"] !== UPLOAD_ERR_OK) {
        $_SESSION["erreur"] = "Le fichier n'a pas pu être envoyé.";
    } else {
        $contenu = file_get_contents($_FILES["fichier"]["tmp_name"]);
        // Certains exports commencent par une marque invisible (BOM) qui gêne la lecture.
        $data = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', $contenu), true);

        if (!is_array($data) || empty($data)) {
            $_SESSION["erreur"] = "Fichier JSON invalide.";
        } else {
            try {
                [$id, $etat] = enregistrerAffaire($userId, $_FILES["fichier"]["name"], $data);
                $cible .= "?affaire=" . $id;

                // Ce qui s'est passé, affiché en haut de la page après le rechargement.
                unset($_SESSION["message"], $_SESSION["info"]);
                $nom = chargerAffaire($userId, $id)["nom"] ?? $_FILES["fichier"]["name"];

                if ($etat === "creee") {
                    $_SESSION["message"] = "L'affaire « " . $nom . " » a bien été importée.";
                } elseif ($etat === "remplacee") {
                    $_SESSION["message"] = "L'affaire « " . $nom . " » existait déjà : elle a été mise à jour avec ce fichier. Les avancements saisis sont gardés.";
                } else {
                    $_SESSION["info"] = "L'affaire « " . $nom . " » est déjà enregistrée et ce fichier est identique : rien n'a été modifié.";
                }
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $_SESSION["erreur"] = "L'affaire n'a pas pu être enregistrée.";
            }
        }
    }

    header("Location: " . $cible);
    exit;
}

// ----- Suppression d'une affaire : seulement les siennes, après confirmation dans la page -----
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["supprimer"])) {
    try {
        $aSupprimer = chargerAffaire($userId, (int) $_POST["supprimer"]);

        if ($aSupprimer !== null && supprimerAffaire($userId, (int) $aSupprimer["id"])) {
            $_SESSION["message"] = "L'affaire « " . $aSupprimer["nom"] . " » a été supprimée.";
        } else {
            $_SESSION["erreur"] = "Cette affaire n'existe pas, ou elle n'est pas à vous.";
        }
    } catch (PDOException $e) {
        error_log($e->getMessage());
        $_SESSION["erreur"] = "L'affaire n'a pas pu être supprimée.";
    }

    header("Location: dashboard.php");
    exit;
}

// ----- Affichage : les affaires du compte, et celle qui est ouverte -----

$erreur = $_SESSION["erreur"] ?? "";
$message = $_SESSION["message"] ?? "";
$info = $_SESSION["info"] ?? "";
unset($_SESSION["erreur"], $_SESSION["message"], $_SESSION["info"]);

$affaires = [];
$affaire = null;
$utilisateur = null;   // le compte : son prénom, son nom et son fond d'écran
$voitTout = false;     // un gestionnaire : les affaires de tous les comptes

try {
    $utilisateur = chargerUtilisateur($userId);
    // Le rôle est relu en base, pas dans la session : un changement de rôle s'applique tout de suite.
    $voitTout = voitToutesLesAffaires($utilisateur);
    $affaires = listerAffaires($userId, $voitTout);

    // L'affaire demandée dans l'adresse, sinon la plus récente.
    $id = (int) ($_GET["affaire"] ?? ($affaires[0]["id"] ?? 0));
    $affaire = $id > 0 ? chargerAffaire($userId, $id, $voitTout) : null;
} catch (PDOException $e) {
    error_log($e->getMessage());
    $erreur = "La base de données est indisponible.";
}

$nomListe = "";
$elements = [];
$ensemble = [];

if ($affaire !== null) {
    $data = json_decode($affaire["contenu"], true);
    [$nomListe, $elements, $ensemble] = decouper($data);
}

// L'avancement saisi pour chaque groupe, et celui de toute l'affaire (pondéré par le prix + montage des groupes).
$avancements = [];

if ($affaire !== null) {
    try {
        $avancements = chargerAvancements((int) $affaire["id"]);
    } catch (PDOException $e) {
        error_log($e->getMessage());
        $erreur = "Les avancements n'ont pas pu être lus.";
    }
}

[$avancementGlobal, $prixRealise, $prixTotal] = avancementGlobal($elements, $avancements);

// « 23,4 % » : une décimale, sauf si elle vaut zéro.
function pourcent(float $valeur): string
{
    $valeur = round($valeur, 1);

    return number_format($valeur, $valeur == round($valeur) ? 0 : 1, ",", " ") . " %";
}

function estNombre($valeur): bool
{
    return is_int($valeur) || is_float($valeur);
}

// 10728.96 devient « 10 728,96 ». Deux décimales, ou trois si le fichier en donne trois (10.225 reste « 10,225 »).
function nombre($valeur): string
{
    if (is_int($valeur)) {
        return number_format($valeur, 0, ",", " ");
    }

    $decimales = round($valeur, 3) != round($valeur, 2) ? 3 : 2;

    return number_format($valeur, $decimales, ",", " ");
}

// « 2026-12-17T17:09:22.620Z » devient « 17 décembre 2026 à 18:09 » (heure de Paris).
// Tout autre texte est rendu tel quel.
function texte(string $valeur): string
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $valeur)) {
        return $valeur;
    }

    try {
        $date = (new DateTimeImmutable($valeur))->setTimezone(new DateTimeZone("Europe/Paris"));
    } catch (Exception $e) {
        return $valeur;
    }

    $mois = [
        "janvier", "février", "mars", "avril", "mai", "juin",
        "juillet", "août", "septembre", "octobre", "novembre", "décembre",
    ];
    $jour = $date->format("j") === "1" ? "1er" : $date->format("j");

    return $jour . " " . $mois[$date->format("n") - 1] . " " . $date->format("Y \\à H:i");
}

// Le nom affiché d'une clé du fichier : « genereLe » devient « Généré le ». Les autres clés restent telles quelles.
function libelle($cle): string
{
    $libelles = [
        "genereLe" => "Généré le",
        "dateAffaire" => "Date de l'affaire",
        "heuresMontage" => "Heures montage",
        "heuresMontageSupp" => "Heures montage supp.",
    ];

    return $libelles[$cle] ?? (string) $cle;
}

// La clé qui sert de titre à un élément : « nom », « designation »… sinon son premier texte. Null s'il n'y en a pas.
function cleDuTitre(array $element)
{
    foreach (["nom", "designation", "titre", "libelle"] as $cle) {
        if (is_string($element[$cle] ?? null) && $element[$cle] !== "") {
            return $cle;
        }
    }

    foreach ($element as $cle => $valeur) {
        if ($cle !== "id" && is_string($valeur) && $valeur !== "") {
            return $cle;
        }
    }

    return null;
}

function titreDe($element, int $rang): string
{
    if (!is_array($element)) {
        return (string) $element;
    }

    $cle = cleDuTitre($element);

    return $cle !== null ? $element[$cle] : "Élément " . ($rang + 1);
}

// Les textes d'un élément, sans son identifiant technique ni son titre : [clé => texte].
function textesDe(array $element): array
{
    $titre = cleDuTitre($element);

    return array_filter(
        $element,
        fn($valeur, $cle) => $cle !== "id" && $cle !== $titre && is_string($valeur) && $valeur !== "",
        ARRAY_FILTER_USE_BOTH
    );
}

// Affiche un tableau PHP sous la forme qui lui va le mieux :
// une liste d'éléments en cartes, des chiffres seuls en tuiles, le reste en fiche « clé : valeur ».
function afficherContenu(array $data)
{
    if (array_is_list($data) && is_array($data[0] ?? null)) {
        afficherCartes($data);
    } elseif (!array_is_list($data) && count(array_filter($data, "estNombre")) === count($data)) {
        afficherTuiles($data);
    } else {
        afficherTableau($data);
    }
}

// La famille d'un groupe : son « poste » (CLA, BAE…), sinon le premier mot de son nom (« BTE ISO 2004 » → « BTE »).
function familleDe($element, int $rang): string
{
    if (!is_array($element)) {
        return "";
    }

    $poste = is_string($element["poste"] ?? null) ? trim($element["poste"]) : "";

    return mb_strtoupper($poste !== "" ? $poste : explode(" ", trim(titreDe($element, $rang)))[0]);
}

// Le nom lisible d'un type de ligne : « LIGNE_TUYAUTERIE » devient « Tuyauterie ».
// Un type inconnu est simplement mis en forme : « AUTRE_CHOSE » devient « Autre chose ».
function nomDuType(string $type): string
{
    $noms = ["LIGNE_TUYAUTERIE" => "Tuyauterie", "EQUIPEMENT" => "Équipement"];

    return $noms[$type] ?? ucfirst(strtolower(str_replace("_", " ", $type)));
}

// Le type d'un élément (sa clé « type »), ou "" s'il n'en a pas.
function typeDe($element): string
{
    return is_array($element) && is_string($element["type"] ?? null) ? $element["type"] : "";
}

// « LIGNE_TUYAUTERIE » devient « ligne-tuyauterie », pour servir de nom de classe CSS.
function classeDuType(string $type): string
{
    return trim(preg_replace('/[^a-z0-9]+/', "-", strtolower($type)), "-");
}

// Une liste d'éléments (les lignes d'un groupe, les articles d'une ligne) : une carte par élément.
// En tête le titre, les étiquettes et le total ; dessous les chiffres alignés ; puis les sous-listes à déplier.
function afficherCartes(array $liste)
{
    echo '<div class="cartes">';

    // S'il y a plusieurs types (tuyauterie, équipement…) : des boutons pour n'en voir qu'un.
    $types = array_count_values(array_filter(array_map("typeDe", $liste)));

    if (count($types) > 1) {
        echo '<div class="filtre-type">';
        echo '<button type="button" class="choisi" data-type="">Tout <small>' . count($liste) . "</small></button>";

        foreach ($types as $type => $combien) {
            echo '<button type="button" data-type="' . classeDuType($type) . '">';
            echo '<i class="type-' . classeDuType($type) . '"></i>';
            echo htmlspecialchars(nomDuType($type)) . " <small>" . $combien . "</small></button>";
        }

        echo "</div>";
    }

    foreach ($liste as $rang => $element) {
        $type = typeDe($element);

        echo '<div class="ligne type-' . classeDuType($type) . '" data-type="' . classeDuType($type) . '">';
        echo '<div class="ligne-tete">';
        echo "<strong>" . htmlspecialchars(titreDe($element, $rang));

        if ($type !== "") {
            echo ' <span class="type">' . htmlspecialchars(nomDuType($type)) . "</span>";
        }

        echo "</strong>";

        if (!is_array($element)) {
            echo "</div></div>";
            continue;
        }

        if (estNombre($element["total"] ?? null)) {
            echo '<span class="montant">' . nombre($element["total"]) . " €</span>";
        }

        echo '<p class="etiquettes">';

        foreach (textesDe($element) as $cle => $valeur) {
            // Le type est déjà affiché en pastille à côté du titre.
            if ($cle === "type") {
                continue;
            }

            echo "<span><em>" . htmlspecialchars(libelle($cle)) . "</em> " . htmlspecialchars(texte($valeur)) . "</span>";
        }

        foreach (array_filter($element, "is_bool") as $cle => $valeur) {
            echo "<span><em>" . htmlspecialchars(libelle($cle)) . "</em> " . ($valeur ? "oui" : "non") . "</span>";
        }

        echo "</p>";
        echo "</div>";

        // Les chiffres, sauf le total déjà affiché en tête. Les zéros sont grisés.
        $chiffres = array_filter($element, "estNombre");
        unset($chiffres["total"]);

        if (!empty($chiffres)) {
            echo '<dl class="chiffres">';

            foreach ($chiffres as $cle => $valeur) {
                echo '<div' . ($valeur == 0 ? ' class="zero"' : "") . ">";
                echo "<dt>" . htmlspecialchars(libelle($cle)) . "</dt>";
                echo "<dd>" . nombre($valeur) . "</dd>";
                echo "</div>";
            }

            echo "</dl>";
        }

        foreach ($element as $cle => $valeur) {
            if (is_array($valeur) && !empty($valeur)) {
                echo "<details>";
                echo "<summary>" . htmlspecialchars(libelle($cle)) . " <small>" . count($valeur) . "</small></summary>";
                afficherContenu($valeur);
                echo "</details>";
            }
        }

        echo "</div>";
    }

    echo "</div>";
}

function afficherValeur($valeur)
{
    if (is_array($valeur)) {
        if (empty($valeur)) {
            return;
        }

        echo "<details>";
        echo "<summary>Voir les détails</summary>";

        afficherContenu($valeur);

        echo "</details>";
    } elseif (is_bool($valeur)) {
        echo $valeur ? "oui" : "non";
    } elseif (estNombre($valeur)) {
        echo nombre($valeur);
    } else {
        echo htmlspecialchars(texte((string) $valeur));
    }
}

function afficherCellule(string $balise, $valeur)
{
    echo estNombre($valeur) ? "<$balise class=\"nombre\">" : "<$balise>";
    afficherValeur($valeur);
    echo "</$balise>";
}

function afficherTableau(array $data)
{
    if (empty($data)) {
        return;
    }

    echo '<div class="table-container">';
    echo "<table>";

    if (array_is_list($data) && is_array($data[0])) {

        // Une liste de lignes : une colonne par clé, sauf l'identifiant technique.
        $colonnes = [];

        foreach ($data as $ligne) {
            if (is_array($ligne)) {
                $colonnes = array_merge($colonnes, array_keys($ligne));
            }
        }

        $colonnes = array_diff(array_unique($colonnes), ["id"]);

        echo "<thead><tr>";

        foreach ($colonnes as $colonne) {
            echo "<th>" . htmlspecialchars((string) $colonne) . "</th>";
        }

        echo "</tr></thead>";
        echo "<tbody>";

        foreach ($data as $ligne) {
            echo "<tr>";

            foreach ($colonnes as $colonne) {
                afficherCellule("td", is_array($ligne) ? ($ligne[$colonne] ?? "") : "");
            }

            echo "</tr>";
        }

        echo "</tbody>";
    } else {

        // Une fiche : une ligne « clé : valeur ».
        foreach ($data as $cle => $valeur) {
            echo "<tr>";
            echo "<th>" . htmlspecialchars(libelle($cle)) . "</th>";
            afficherCellule("td", $valeur);
            echo "</tr>";
        }
    }

    echo "</table>";
    echo "</div>";
}

// Des chiffres présentés en grandes tuiles : [clé => nombre].
function afficherTuiles(array $chiffres)
{
    if (empty($chiffres)) {
        return;
    }

    echo '<div class="tuiles">';

    foreach ($chiffres as $cle => $valeur) {
        echo '<div class="tuile' . ($cle === "total" ? " forte" : "") . '">';
        echo "<span>" . htmlspecialchars(libelle($cle)) . "</span>";
        echo "<strong>" . nombre($valeur) . "</strong>";
        echo "</div>";
    }

    echo "</div>";
}

// La fiche complète d'un élément dans le volet de lecture :
// ses textes en étiquettes, ses chiffres en tuiles, puis une section par sous-partie.
// Le bloc de saisie de l'avancement d'un groupe : un curseur, une case, des raccourcis, et le poids du groupe.
// $avancement = [affaire, groupe, pourcent, poids, part] ; « poids » est le prix + montage du groupe, « part » sa part dans l'affaire.
function afficherSaisieAvancement(array $avancement)
{
    $pourcent = (float) $avancement["pourcent"];
    $valeur = rtrim(rtrim(number_format($pourcent, 2, ".", ""), "0"), ".");
    // L'affaire d'un autre compte (vue par un gestionnaire) : l'avancement se lit, il ne se modifie pas.
    $bloque = empty($avancement["lecture"]) ? "" : " disabled";

    echo '<section class="avancement' . ($pourcent >= 100 ? " finie" : "") . '"';
    echo ' data-affaire="' . (int) $avancement["affaire"] . '"';
    echo ' data-groupe="' . htmlspecialchars($avancement["groupe"]) . '"';
    echo ' data-prix="' . round($avancement["poids"], 2) . '"';
    echo ' style="--fait: ' . $valeur . '%">';

    // En tête : le titre, et à droite l'état de l'enregistrement.
    echo '<div class="avancement-tete">';
    echo "<h3>Avancement du groupe" . ($bloque !== "" ? " <small>lecture seule</small>" : "") . "</h3>";
    echo '<span class="etat" role="status"></span>';
    echo "</div>";

    // Le pourcentage en grand, à côté du curseur.
    echo '<div class="saisie">';
    echo '<label class="grand-pourcent">';
    echo '<input type="number" min="0" max="100" step="1" value="' . $valeur . '" aria-label="Avancement en pourcentage"' . $bloque . '>';
    echo "<span>%</span>";
    echo "</label>";
    echo '<input type="range" min="0" max="100" step="1" value="' . $valeur . '" aria-label="Avancement du groupe"' . $bloque . '>';
    echo "</div>";

    // Les raccourcis, puis ce que ça représente en euros.
    echo '<div class="avancement-pied">';
    echo '<div class="raccourcis" role="group" aria-label="Raccourcis">';

    foreach ([0, 25, 50, 75, 100] as $raccourci) {
        echo '<button type="button" data-valeur="' . $raccourci . '"' . ($pourcent == $raccourci ? ' class="choisi"' : "") . $bloque . ">";
        echo $raccourci . " %</button>";
    }

    echo "</div>";

    if ($avancement["poids"] > 0) {
        echo '<p class="discret"><b class="realise">' . nombre(round($avancement["poids"] * $pourcent / 100, 2)) . " €</b> réalisés sur <b>";
        echo nombre(round($avancement["poids"], 2)) . " €</b> (prix + montage) · <b>";
        echo pourcent($avancement["part"]) . "</b> de l'affaire</p>";
    } else {
        echo '<p class="discret">Ce groupe n\'a ni prix ni montage : son avancement ne pèse pas dans celui de l\'affaire.</p>';
    }

    echo "</div>";
    echo "</section>";
}

// Le résumé de l'avancement de toute l'affaire, dans la vue d'ensemble : [pourcent, réalisé, total].
function afficherAvancementGlobal(array $global)
{
    [$pourcent, $realise, $total] = $global;

    echo '<section class="avancement-affaire">';
    echo "<h3>Avancement de l'affaire</h3>";
    echo '<div class="resume">';
    echo '<strong class="global-pourcent">' . pourcent($pourcent) . "</strong>";
    echo '<div class="barre-avancement grande"><i class="global-barre" style="width: ' . round($pourcent, 2) . '%"></i></div>';
    echo "</div>";
    echo '<p class="discret"><b class="global-realise">' . nombre(round($realise, 2)) . " €</b> réalisés sur <b>";
    echo nombre(round($total, 2)) . " €</b> (prix + montage). La base d'un groupe est son prix dans le chiffrage (le total) + son montage : ";
    echo "un groupe à 10 000 € de prix et 2 000 € de montage compte pour 12 000 €.</p>";
    echo "</section>";
}

// $avancement : pour un groupe, de quoi saisir son avancement ; pour la vue d'ensemble, le résumé de l'affaire.
function afficherFiche(string $identifiant, string $surTitre, string $titre, $element, bool $cachee, array $avancement = [])
{
    echo '<article id="' . $identifiant . '"' . ($cachee ? " hidden" : "") . ">";
    echo "<header>";
    echo '<p class="sur-titre">' . htmlspecialchars($surTitre) . "</p>";
    echo "<h2>" . htmlspecialchars($titre) . "</h2>";

    if (!is_array($element)) {
        echo "</header></article>";
        return;
    }

    echo '<p class="etiquettes">';

    // Tous les textes de l'élément, sauf son identifiant technique et celui qui sert déjà de titre.
    foreach ($element as $cle => $valeur) {
        if ($cle === "id" || !is_string($valeur) || $valeur === "" || $valeur === $titre) {
            continue;
        }

        echo "<span><em>" . htmlspecialchars(libelle($cle)) . "</em> " . htmlspecialchars(texte($valeur)) . "</span>";
    }

    foreach (array_filter($element, "is_bool") as $cle => $valeur) {
        echo "<span><em>" . htmlspecialchars(libelle($cle)) . "</em> " . ($valeur ? "oui" : "non") . "</span>";
    }

    echo "</p>";
    echo "</header>";

    if (isset($avancement["groupe"])) {
        afficherSaisieAvancement($avancement);
    } elseif (isset($avancement["global"])) {
        afficherAvancementGlobal($avancement["global"]);
    }

    afficherTuiles(array_filter($element, "estNombre"));

    foreach ($element as $cle => $valeur) {
        if (!is_array($valeur) || empty($valeur)) {
            continue;
        }

        echo "<section>";
        echo "<h3>" . htmlspecialchars(libelle($cle));

        if (array_is_list($valeur)) {
            echo " <small>" . count($valeur) . "</small>";
        }

        echo "</h3>";

        afficherContenu($valeur);

        echo "</section>";
    }

    echo "</article>";
}

$nomAffiche = nomAffiche($utilisateur, $pseudo);
$initiale = initiales($utilisateur, $pseudo);

// Les familles des groupes et le nombre de groupes de chacune, pour les badges au-dessus de la liste.
$familles = array_map("familleDe", $elements, array_keys($elements));
$compteFamilles = array_count_values(array_filter($familles));
ksort($compteFamilles);

// Des badges n'ont de sens que s'ils regroupent : pas un seul badge, ni un badge par groupe.
if (count($compteFamilles) < 2 || count($compteFamilles) === count($elements)) {
    $compteFamilles = [];
}
$total = $ensemble["totaux"]["total"] ?? null;
?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Suivi affaire - dashboard</title>
    <link href="./favicon.ico" rel="icon" />
    <link href="./css/dashboard.css?v=<?= filemtime(__DIR__ . "/css/dashboard.css") ?>" rel="stylesheet" />
</head>

<body<?= styleDuFond($utilisateur) ?>>
    <!-- L'en-tête, posé directement sur l'image : le nom, la recherche, le compte. -->
    <header class="entete">
        <span class="marque">Suivi <b>affaire</b></span>

        <label class="recherche">
            <svg viewBox="0 0 20 20" aria-hidden="true">
                <circle cx="8.5" cy="8.5" r="5.5" fill="none" stroke="currentColor" stroke-width="1.5" />
                <path d="M12.5 12.5 17 17" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
            </svg>
            <input type="search" id="recherche" placeholder="Rechercher dans l'affaire" autocomplete="off">
        </label>

        <div class="compte">
            <?php if (($utilisateur["role"] ?? "") === "admin"): ?>
                <a class="lien-entete" href="utilisateurs.php">Utilisateurs</a>
            <?php endif; ?>

            <a class="profil" href="profil.php" title="Mon profil">
                <div class="identite">
                    <strong><?= htmlspecialchars($nomAffiche) ?></strong>
                    <?php if ($role !== ""): ?>
                        <span><?= htmlspecialchars($role) ?></span>
                    <?php endif; ?>
                </div>
                <span class="pastille" aria-hidden="true"><?= htmlspecialchars($initiale) ?></span>
            </a>

            <form action="logout.php" method="POST">
                <button type="submit" class="deconnexion">Se déconnecter</button>
            </form>
        </div>
    </header>

    <!-- Les messages du haut de page : chacun se ferme avec sa croix. -->
    <?php foreach ([["erreur", "alert", $erreur], ["ok", "status", $message], ["info", "status", $info]] as [$sorte, $roleAria, $texte]): ?>
        <?php if ($texte !== ""): ?>
            <p class="message message-<?= $sorte ?>" role="<?= $roleAria ?>">
                <span><?= htmlspecialchars($texte) ?></span>
                <button type="button" class="fermer-message" aria-label="Fermer le message">
                    <svg viewBox="0 0 20 20" aria-hidden="true">
                        <path d="m5 5 10 10M15 5 5 15" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" />
                    </svg>
                </button>
            </p>
        <?php endif; ?>
    <?php endforeach; ?>

    <main class="volets">
        <!-- Volet 1 : les affaires enregistrées sur le compte. -->
        <nav class="volet affaires" aria-label="Mes affaires">
            <form method="POST" enctype="multipart/form-data" id="import">
                <label class="bouton-principal">
                    <svg viewBox="0 0 20 20" aria-hidden="true">
                        <path d="M10 13V3.5M6 7l4-4 4 4M4 13v3.5h12V13" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    Importer une affaire
                    <input type="file" name="fichier" accept=".json" required hidden>
                </label>
            </form>

            <h2><?= $voitTout ? "Toutes les affaires" : "Mes affaires" ?> <small><?= count($affaires) ?></small></h2>

            <?php if (empty($affaires)): ?>
                <p class="discret">Aucune affaire pour l'instant. Importez un fichier JSON : il sera enregistré sur votre compte.</p>
            <?php endif; ?>

            <?php foreach ($affaires as $ligne): ?>
                <div class="affaire-ligne">
                <a href="?affaire=<?= (int) $ligne["id"] ?>"
                    class="affaire<?= $affaire !== null && $ligne["id"] === $affaire["id"] ? " choisi" : "" ?>">
                    <strong><?= htmlspecialchars($ligne["nom"]) ?></strong>
                    <span><?= htmlspecialchars(implode(" · ", array_filter([$ligne["reference"], $ligne["client"]]))) ?></span>
                    <span class="discret">importée le <?= date("d/m/Y", strtotime($ligne["importe_le"])) ?><?= $voitTout && (int) $ligne["user_id"] !== $userId ? " par " . htmlspecialchars($ligne["deposant"]) : "" ?></span>
                </a>
                <?php if ((int) $ligne["user_id"] === $userId): ?>
                    <button type="button" class="supprimer-affaire" data-id="<?= (int) $ligne["id"] ?>"
                        data-nom="<?= htmlspecialchars($ligne["nom"]) ?>" title="Supprimer cette affaire" aria-label="Supprimer l'affaire <?= htmlspecialchars($ligne["nom"]) ?>">
                        <svg viewBox="0 0 20 20" aria-hidden="true">
                            <path d="M4 6h12M8 6V4h4v2M6 6l.7 10h6.6L14 6M8.5 9v4.5M11.5 9v4.5" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </button>
                <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </nav>

        <div class="poignee" data-largeur="--largeur-affaires" role="separator" aria-orientation="vertical"
            aria-label="Largeur du volet des affaires" tabindex="0"></div>

        <!-- Volet 2 : la liste de l'affaire ouverte (ses groupes). -->
        <section class="volet liste" aria-label="Contenu de l'affaire">
            <?php if ($affaire === null): ?>
                <p class="discret vide">Le contenu de l'affaire s'affichera ici.</p>
            <?php else: ?>
                <div class="liste-tete">
                <header>
                    <div>
                        <h2><?= htmlspecialchars($affaire["nom"]) ?></h2>
                        <p class="discret"><span id="compte-liste"><?= count($elements) ?></span> <?= htmlspecialchars($nomListe) ?></p>
                    </div>
                    <?php if (estNombre($total)): ?>
                        <p class="total"><?= nombre($total) ?> <small>€</small></p>
                    <?php endif; ?>

                    <!-- L'avancement de toute l'affaire. -->
                    <div class="avancement-liste" title="Avancement de l'affaire : réalisé ÷ total des prix (prix + montage)">
                        <span>Avancement</span>
                        <div class="barre-avancement"><i class="global-barre" style="width: <?= round($avancementGlobal, 2) ?>%"></i></div>
                        <strong class="global-pourcent"><?= pourcent($avancementGlobal) ?></strong>
                    </div>
                </header>

                <?php if (!empty($compteFamilles)): ?>
                    <!-- Les badges des familles : un clic ne garde que les groupes de cette famille. -->
                    <div class="familles" role="group" aria-label="Filtrer par famille">
                        <button type="button" class="choisi" data-famille="">Tout <small><?= count($elements) ?></small></button>
                        <?php foreach ($compteFamilles as $famille => $combien): ?>
                            <button type="button" data-famille="<?= htmlspecialchars((string) $famille) ?>">
                                <?= htmlspecialchars((string) $famille) ?> <small><?= $combien ?></small>
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                </div>

                <ul>
                    <li class="fixe">
                        <button type="button" class="element choisi" data-element="ensemble">
                            <strong>Vue d'ensemble</strong>
                            <span class="sous-titre">Informations et totaux de l'affaire</span>
                        </button>
                    </li>

                    <?php foreach ($elements as $e => $element): ?>
                        <?php $textes = is_array($element) ? array_values(textesDe($element)) : []; ?>
                        <?php $fait = $avancements[idDuGroupe($element, $e)] ?? 0; ?>
                        <li data-famille="<?= htmlspecialchars($familles[$e]) ?>" data-groupe="<?= htmlspecialchars(idDuGroupe($element, $e)) ?>">
                            <button type="button" class="element" data-element="element-<?= $e ?>">
                                <strong><?= htmlspecialchars(titreDe($element, $e)) ?></strong>
                                <?php if (is_array($element) && estNombre($element["total"] ?? null)): ?>
                                    <span class="montant"><?= nombre($element["total"]) ?> €</span>
                                <?php endif; ?>
                                <span class="sous-titre">
                                    <?php if (!empty($compteFamilles)): ?>
                                        <span class="famille"><?= htmlspecialchars($familles[$e]) ?></span>
                                    <?php else: ?>
                                        <span><?= htmlspecialchars($textes[0] ?? "") ?></span>
                                    <?php endif; ?>
                                    <span class="barre-avancement<?= $fait >= 100 ? " finie" : "" ?>"><i style="width: <?= round($fait, 2) ?>%"></i></span>
                                    <span class="fait"><?= pourcent($fait) ?></span>
                                </span>
                            </button>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <p class="discret vide" id="aucun-resultat" hidden>Aucun résultat.</p>
            <?php endif; ?>
        </section>

        <div class="poignee" data-largeur="--largeur-liste" role="separator" aria-orientation="vertical"
            aria-label="Largeur de la liste" tabindex="0"></div>

        <!-- Volet 3 : la lecture — la vue d'ensemble, ou le détail de l'élément choisi. -->
        <section class="volet lecture" aria-label="Détail">
            <?php if ($affaire === null): ?>
                <div class="accueil">
                    <h2>Bienvenue <?= htmlspecialchars($nomAffiche) ?></h2>
                    <p>Importez un fichier de chiffrage pour commencer. Vos affaires restent enregistrées sur votre compte.</p>
                </div>
            <?php else: ?>
                <?php
                afficherFiche("ensemble", "Vue d'ensemble", $affaire["nom"], $ensemble, false, [
                    "global" => [$avancementGlobal, $prixRealise, $prixTotal],
                ]);

                foreach ($elements as $e => $element) {
                    afficherFiche("element-" . $e, $affaire["nom"], titreDe($element, $e), $element, true, [
                        "affaire" => $affaire["id"],
                        "groupe" => idDuGroupe($element, $e),
                        "pourcent" => $avancements[idDuGroupe($element, $e)] ?? 0,
                        "poids" => prixDuGroupe($element),
                        "lecture" => (int) $affaire["user_id"] !== $userId,
                        "part" => $prixTotal > 0 ? prixDuGroupe($element) / $prixTotal * 100 : 0,
                    ]);
                }
                ?>
            <?php endif; ?>
        </section>
    </main>

    <!-- La confirmation avant de supprimer une affaire. -->
    <dialog id="suppression" aria-labelledby="suppression-titre">
        <form method="POST" action="dashboard.php">
            <h2 id="suppression-titre">Supprimer cette affaire ?</h2>
            <p>L'affaire « <strong></strong> » et ses avancements seront supprimés définitivement.</p>
            <input type="hidden" name="supprimer">
            <div class="suppression-actions">
                <button type="button" class="bouton-annuler">Annuler</button>
                <button type="submit" class="bouton-danger">Supprimer</button>
            </div>
        </form>
    </dialog>

    <script>
        // La corbeille d'une affaire ouvre la confirmation ; c'est elle qui envoie la suppression.
        const suppression = document.getElementById("suppression");

        document.querySelectorAll(".supprimer-affaire").forEach((corbeille) => {
            corbeille.addEventListener("click", () => {
                suppression.querySelector("strong").textContent = corbeille.dataset.nom;
                suppression.querySelector("input").value = corbeille.dataset.id;
                suppression.showModal();
            });
        });

        suppression.querySelector(".bouton-annuler").addEventListener("click", () => suppression.close());

        // La croix d'un message du haut de page le retire.
        document.querySelectorAll(".fermer-message").forEach((croix) => {
            croix.addEventListener("click", () => croix.closest(".message").remove());
        });

        // L'import part dès qu'un fichier est choisi.
        document.querySelector("#import input").addEventListener("change", (e) => e.target.form.submit());

        const elements = document.querySelectorAll(".element");
        const recherche = document.getElementById("recherche");

        // Affiche un élément dans le volet de lecture.
        function ouvrirElement(bouton) {
            elements.forEach((b) => b.classList.toggle("choisi", b === bouton));

            document.querySelectorAll(".lecture article").forEach((a) => {
                a.hidden = a.id !== bouton.dataset.element;
            });

            document.querySelector(".lecture").scrollTop = 0;
        }

        // Ne garde dans la liste que les éléments qui contiennent le texte cherché.
        // et qui sont de la famille choisie avec les badges ("" : toutes les familles).
        let familleChoisie = "";

        function filtrer() {
            const texte = recherche.value.trim().toLowerCase();
            let visibles = 0;

            document.querySelectorAll(".liste li:not(.fixe)").forEach((li) => {
                const detail = document.getElementById(li.firstElementChild.dataset.element);
                const bonneFamille = familleChoisie === "" || li.dataset.famille === familleChoisie;

                li.hidden = !bonneFamille || !detail.textContent.toLowerCase().includes(texte);
                if (!li.hidden) visibles++;
            });

            document.getElementById("compte-liste").textContent = visibles;
            document.getElementById("aucun-resultat").hidden = visibles > 0;
        }

        // Les badges des familles au-dessus de la liste.
        document.querySelectorAll(".familles button").forEach((badge) => {
            badge.addEventListener("click", () => {
                familleChoisie = badge.dataset.famille;
                document.querySelectorAll(".familles button").forEach((b) => b.classList.toggle("choisi", b === badge));
                filtrer();
            });
        });

        elements.forEach((b) => b.addEventListener("click", () => ouvrirElement(b)));

        // ----- L'avancement des groupes -----

        const enNombre = (valeur, decimales) => valeur.toLocaleString("fr-FR", {
            minimumFractionDigits: decimales,
            maximumFractionDigits: decimales,
        });

        // « 23,4 % » : une décimale, sauf si elle vaut zéro.
        const enPourcent = (valeur) => enNombre(valeur, Number.isInteger(valeur) ? 0 : 1) + " %";

        document.querySelectorAll(".avancement").forEach((bloc) => {
            const curseur = bloc.querySelector("input[type=range]");
            const saisie = bloc.querySelector("input[type=number]");
            const etat = bloc.querySelector(".etat");
            let enregistre = Number(curseur.value);

            // Envoie la valeur au serveur, puis met à jour la liste et l'avancement de l'affaire.
            async function enregistrer(valeur) {
                valeur = Math.min(Math.max(Math.round(Number(valeur) || 0), 0), 100);
                curseur.value = saisie.value = valeur;
                montrer(valeur);

                if (valeur === enregistre) return;

                etat.textContent = "Enregistrement…";
                etat.className = "etat";

                try {
                    const reponse = await fetch("avancement.php", {
                        method: "POST",
                        body: new URLSearchParams({
                            affaire: bloc.dataset.affaire,
                            groupe: bloc.dataset.groupe,
                            pourcent: valeur,
                        }),
                    });
                    const resultat = await reponse.json();

                    if (!reponse.ok) throw new Error(resultat.erreur);

                    enregistre = resultat.pourcent;
                    etat.textContent = "✓ Enregistré";
                    etat.className = "etat ok";

                    // Le groupe dans la liste du milieu.
                    const ligne = document.querySelector('.liste li[data-groupe="' + CSS.escape(bloc.dataset.groupe) + '"]');
                    ligne.querySelector(".barre-avancement").classList.toggle("finie", resultat.pourcent >= 100);
                    ligne.querySelector(".barre-avancement i").style.width = resultat.pourcent + "%";
                    ligne.querySelector(".fait").textContent = enPourcent(resultat.pourcent);

                    // L'avancement de toute l'affaire, partout où il est affiché.
                    document.querySelectorAll(".global-barre").forEach((b) => b.style.width = resultat.global + "%");
                    document.querySelectorAll(".global-pourcent").forEach((p) => p.textContent = enPourcent(resultat.global));
                    document.querySelectorAll(".global-realise").forEach((r) => r.textContent = enNombre(resultat.realise, 2) + " €");
                } catch (erreur) {
                    // En cas d'échec, on revient à la dernière valeur réellement enregistrée.
                    curseur.value = saisie.value = enregistre;
                    montrer(enregistre);
                    etat.textContent = erreur.message || "L'avancement n'a pas pu être enregistré.";
                    etat.className = "etat erreur";
                }
            }

            // Met le bloc à l'image d'une valeur : le remplissage du curseur, le vert à 100 %,
            // le raccourci surligné et le montant réalisé en euros.
            function montrer(valeur) {
                valeur = Number(valeur) || 0;

                bloc.style.setProperty("--fait", valeur + "%");
                bloc.classList.toggle("finie", valeur >= 100);
                bloc.querySelectorAll(".raccourcis button").forEach((b) => b.classList.toggle("choisi", Number(b.dataset.valeur) === valeur));

                const realise = bloc.querySelector(".realise");
                if (realise !== null) realise.textContent = enNombre(bloc.dataset.prix * valeur / 100, 2) + " €";
            }

            // Pendant qu'on tire le curseur, la case et l'affichage suivent ; l'envoi se fait quand on relâche.
            curseur.addEventListener("input", () => {
                saisie.value = curseur.value;
                montrer(curseur.value);
            });
            curseur.addEventListener("change", () => enregistrer(curseur.value));
            saisie.addEventListener("change", () => enregistrer(saisie.value));

            bloc.querySelectorAll(".raccourcis button").forEach((bouton) => {
                bouton.addEventListener("click", () => enregistrer(bouton.dataset.valeur));
            });
        });

        // Les boutons « Tout / Tuyauterie / Équipement » au-dessus d'une liste de lignes.
        document.querySelectorAll(".filtre-type button").forEach((bouton) => {
            bouton.addEventListener("click", () => {
                const filtre = bouton.parentElement;

                filtre.querySelectorAll("button").forEach((b) => b.classList.toggle("choisi", b === bouton));

                filtre.parentElement.querySelectorAll(":scope > .ligne").forEach((ligne) => {
                    ligne.hidden = bouton.dataset.type !== "" && ligne.dataset.type !== bouton.dataset.type;
                });
            });
        });

        // Les poignées entre les volets : on les tire pour changer la largeur du volet à leur gauche.
        // La largeur choisie est gardée dans le navigateur pour la prochaine visite.
        const volets = document.querySelector(".volets");

        document.querySelectorAll(".poignee").forEach((poignee) => {
            const nom = poignee.dataset.largeur;
            const volet = poignee.previousElementSibling;

            const regler = (largeur) => {
                largeur = Math.round(Math.min(Math.max(largeur, 200), 900));
                volets.style.setProperty(nom, largeur + "px");
                localStorage.setItem(nom, largeur);
            };

            if (localStorage.getItem(nom) !== null) {
                regler(Number(localStorage.getItem(nom)));
            }

            poignee.addEventListener("pointerdown", (e) => {
                e.preventDefault();
                poignee.setPointerCapture(e.pointerId);
                poignee.classList.add("active");

                const depart = e.clientX;
                const largeur = volet.getBoundingClientRect().width;
                const tirer = (e) => regler(largeur + e.clientX - depart);

                poignee.addEventListener("pointermove", tirer);
                poignee.addEventListener("pointerup", () => {
                    poignee.removeEventListener("pointermove", tirer);
                    poignee.classList.remove("active");
                }, { once: true });
            });

            // Au clavier : flèches gauche et droite.
            poignee.addEventListener("keydown", (e) => {
                if (e.key !== "ArrowLeft" && e.key !== "ArrowRight") return;
                e.preventDefault();
                regler(volet.getBoundingClientRect().width + (e.key === "ArrowLeft" ? -20 : 20));
            });

            // Double-clic : retour à la largeur d'origine.
            poignee.addEventListener("dblclick", () => {
                volets.style.removeProperty(nom);
                localStorage.removeItem(nom);
            });
        });

        if (elements.length > 0) {
            recherche.addEventListener("input", filtrer);
        }
    </script>
</body>

</html>
