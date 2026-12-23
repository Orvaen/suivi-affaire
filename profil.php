<?php
require __DIR__ . "/src/base.php";

session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: index.php");
    exit;
}

$userId = (int) $_SESSION["user_id"];
$utilisateur = chargerUtilisateur($userId);

if ($utilisateur === null) {
    header("Location: logout.php");
    exit;
}

// La taille maximale d'une image de fond, et les formats acceptés.
const TAILLE_MAX_FOND = 8 * 1024 * 1024;
const FORMATS_FOND = [IMAGETYPE_JPEG => "jpg", IMAGETYPE_PNG => "png", IMAGETYPE_WEBP => "webp"];

// Range l'image déposée dans le dossier des fonds. Renvoie son nom de fichier, ou lève une erreur à afficher.
function deposerFond(array $fichier, int $userId): string
{
    if ($fichier["error"] !== UPLOAD_ERR_OK) {
        throw new RuntimeException("L'image n'a pas pu être envoyée.");
    }

    if ($fichier["size"] > TAILLE_MAX_FOND) {
        throw new RuntimeException("L'image est trop lourde (8 Mo maximum).");
    }

    // On regarde le vrai contenu du fichier, pas son nom : seules les vraies images passent.
    $infos = @getimagesize($fichier["tmp_name"]);
    $extension = FORMATS_FOND[$infos[2] ?? 0] ?? null;

    if ($extension === null) {
        throw new RuntimeException("Format non accepté : choisissez une image JPEG, PNG ou WebP.");
    }

    // Une seule image par compte : l'ancienne est supprimée. Le nom est le nôtre, jamais celui du fichier envoyé.
    array_map("unlink", glob(dossierDesFonds() . "/user-" . $userId . ".*"));

    $nom = "user-" . $userId . "." . $extension;

    if (!move_uploaded_file($fichier["tmp_name"], dossierDesFonds() . "/" . $nom)) {
        throw new RuntimeException("L'image n'a pas pu être enregistrée.");
    }

    return $nom;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    try {
        if (($_POST["action"] ?? "") === "identite") {

            // Le prénom et le nom. L'identifiant n'est pas dans le formulaire : il ne peut pas changer.
            $prenom = mb_substr(trim($_POST["prenom"] ?? ""), 0, 100);
            $nom = mb_substr(trim($_POST["nom"] ?? ""), 0, 100);

            modifierIdentite($userId, $prenom, $nom);
            $_SESSION["message"] = "Votre nom a été enregistré.";
        } elseif (($_POST["action"] ?? "") === "fond") {

            $type = $_POST["fond_type"] ?? "defaut";
            $couleur = $_POST["fond_couleur"] ?? "";
            $image = $utilisateur["fond_image"];

            if (!in_array($type, ["defaut", "couleur", "image"], true)) {
                $type = "defaut";
            }

            if (!preg_match('/^#[0-9a-fA-F]{6}$/', $couleur)) {
                $couleur = $utilisateur["fond_couleur"];
            }

            if ($type === "image") {
                $fichier = $_FILES["fond_image"] ?? ["error" => UPLOAD_ERR_NO_FILE];

                if ($fichier["error"] !== UPLOAD_ERR_NO_FILE) {
                    $image = deposerFond($fichier, $userId);
                } elseif (adresseDuFond($utilisateur) === "") {
                    throw new RuntimeException("Choisissez d'abord une image à déposer.");
                }
            }

            modifierFond($userId, $type, $couleur, $image);
            $_SESSION["message"] = "Votre fond a été enregistré.";
        }
    } catch (RuntimeException $e) {
        $_SESSION["erreur"] = $e->getMessage();
    } catch (PDOException $e) {
        error_log($e->getMessage());
        $_SESSION["erreur"] = "La base de données est indisponible.";
    }

    header("Location: profil.php");
    exit;
}

$message = $_SESSION["message"] ?? "";
$erreur = $_SESSION["erreur"] ?? "";
unset($_SESSION["message"], $_SESSION["erreur"]);

$nomAffiche = nomAffiche($utilisateur, $utilisateur["pseudo"]);
$initiales = initiales($utilisateur, $utilisateur["pseudo"]);
$monImage = adresseDuFond($utilisateur);
$type = $utilisateur["fond_type"];
?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Suivi affaire - profil</title>
    <link href="./favicon.ico" rel="icon" />
    <link href="./css/dashboard.css?v=<?= filemtime(__DIR__ . "/css/dashboard.css") ?>" rel="stylesheet" />
    <link href="./css/profil.css?v=<?= filemtime(__DIR__ . "/css/profil.css") ?>" rel="stylesheet" />
</head>

<body<?= styleDuFond($utilisateur) ?>>
    <header class="entete">
        <a class="marque" href="dashboard.php">Suivi <b>affaire</b></a>

        <span></span>

        <div class="compte">
            <?php if ($utilisateur["role"] === "admin"): ?>
                <a class="lien-entete" href="utilisateurs.php">Utilisateurs</a>
            <?php endif; ?>

            <a class="profil" href="profil.php" title="Mon profil">
                <div class="identite">
                    <strong><?= htmlspecialchars($nomAffiche) ?></strong>
                    <span><?= htmlspecialchars($utilisateur["role"]) ?></span>
                </div>
                <span class="pastille" aria-hidden="true"><?= htmlspecialchars($initiales) ?></span>
            </a>

            <form action="logout.php" method="POST">
                <button type="submit" class="deconnexion">Se déconnecter</button>
            </form>
        </div>
    </header>

    <main class="page-profil">
        <a class="retour" href="dashboard.php">← Retour au tableau de bord</a>

        <?php if ($message !== ""): ?>
            <p class="message-ok" role="status"><?= htmlspecialchars($message) ?></p>
        <?php endif; ?>

        <?php if ($erreur !== ""): ?>
            <p class="message-erreur" role="alert"><?= htmlspecialchars($erreur) ?></p>
        <?php endif; ?>

        <!-- Carte 1 : l'identité. -->
        <section class="carte">
            <header class="carte-entete">
                <span class="pastille grande" aria-hidden="true"><?= htmlspecialchars($initiales) ?></span>
                <div>
                    <h1><?= htmlspecialchars($nomAffiche) ?></h1>
                    <p class="discret"><?= htmlspecialchars($utilisateur["pseudo"]) ?> · <?= htmlspecialchars($utilisateur["role"]) ?></p>
                </div>
            </header>

            <form method="POST" class="champs">
                <input type="hidden" name="action" value="identite">

                <label class="champ large">
                    <span>Identifiant</span>
                    <input type="text" value="<?= htmlspecialchars($utilisateur["pseudo"]) ?>" disabled>
                    <small>L'identifiant sert à se connecter : il ne peut pas être modifié.</small>
                </label>

                <label class="champ">
                    <span>Prénom</span>
                    <input type="text" name="prenom" maxlength="100" autocomplete="given-name"
                        value="<?= htmlspecialchars($utilisateur["prenom"]) ?>">
                </label>

                <label class="champ">
                    <span>Nom</span>
                    <input type="text" name="nom" maxlength="100" autocomplete="family-name"
                        value="<?= htmlspecialchars($utilisateur["nom"]) ?>">
                </label>

                <div class="actions">
                    <button type="submit" class="bouton-principal">Enregistrer</button>
                </div>
            </form>
        </section>

        <!-- Carte 2 : le fond d'écran. -->
        <section class="carte">
            <h2>Fond d'écran</h2>
            <p class="discret">Le fond s'affiche derrière le tableau de bord. L'aperçu est immédiat ; il n'est gardé qu'après « Enregistrer le fond ».</p>

            <form method="POST" enctype="multipart/form-data" id="fond">
                <input type="hidden" name="action" value="fond">

                <div class="choix-fond">
                    <label class="choix">
                        <input type="radio" name="fond_type" value="defaut" <?= $type === "defaut" ? "checked" : "" ?>>
                        <span class="apercu" id="apercu-defaut"></span>
                        <strong>Image par défaut</strong>
                    </label>

                    <label class="choix">
                        <input type="radio" name="fond_type" value="couleur" <?= $type === "couleur" ? "checked" : "" ?>>
                        <span class="apercu" id="apercu-couleur" style="background: <?= htmlspecialchars($utilisateur["fond_couleur"]) ?>"></span>
                        <strong>Couleur unie</strong>
                        <input type="color" name="fond_couleur" value="<?= htmlspecialchars($utilisateur["fond_couleur"]) ?>" aria-label="Couleur du fond">
                    </label>

                    <label class="choix">
                        <input type="radio" name="fond_type" value="image" <?= $type === "image" ? "checked" : "" ?>>
                        <span class="apercu" id="apercu-image" <?= $monImage !== "" ? "style=\"background-image: url('" . htmlspecialchars($monImage) . "')\"" : "" ?>>
                            <?= $monImage === "" ? "Aucune image" : "" ?>
                        </span>
                        <strong>Mon image</strong>
                        <input type="file" name="fond_image" accept="image/jpeg,image/png,image/webp">
                    </label>
                </div>

                <div class="actions">
                    <small>Image JPEG, PNG ou WebP, 8 Mo maximum.</small>
                    <button type="submit" class="bouton-principal">Enregistrer le fond</button>
                </div>
            </form>
        </section>
    </main>

    <script>
        // L'aperçu immédiat du fond : la page prend le fond choisi avant même d'enregistrer.
        const formulaire = document.getElementById("fond");
        const couleur = formulaire.elements["fond_couleur"];
        const fichier = formulaire.elements["fond_image"];
        const apercuImage = document.getElementById("apercu-image");

        function apercevoir() {
            const type = formulaire.elements["fond_type"].value;
            const image = apercuImage.style.backgroundImage;

            document.body.style.background = "";
            document.body.style.backgroundImage = "";

            if (type === "couleur") {
                document.body.style.background = couleur.value;
            } else if (type === "image" && image !== "") {
                document.body.style.backgroundImage = image;
            }
        }

        // Choisir une couleur ou un fichier coche la bonne case tout seul.
        couleur.addEventListener("input", () => {
            document.getElementById("apercu-couleur").style.background = couleur.value;
            formulaire.elements["fond_type"].value = "couleur";
            apercevoir();
        });

        fichier.addEventListener("change", () => {
            if (fichier.files.length === 0) return;

            apercuImage.textContent = "";
            apercuImage.style.backgroundImage = "url('" + URL.createObjectURL(fichier.files[0]) + "')";
            formulaire.elements["fond_type"].value = "image";
            apercevoir();
        });

        formulaire.querySelectorAll("[name=fond_type]").forEach((choix) => choix.addEventListener("change", apercevoir));
    </script>
</body>

</html>
