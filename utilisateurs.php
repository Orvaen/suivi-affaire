<?php
// La gestion des comptes : la liste des utilisateurs, et une fenêtre pour en créer un.
// Réservée aux admins : pour tout autre compte, la page « n'existe pas ».
require __DIR__ . "/src/base.php";

session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: index.php");
    exit;
}

$userId = (int) $_SESSION["user_id"];

try {
    $utilisateur = chargerUtilisateur($userId);
} catch (PDOException $e) {
    error_log($e->getMessage());
    $_SESSION["erreur"] = "La base de données est indisponible.";
    header("Location: dashboard.php");
    exit;
}

if ($utilisateur === null) {
    header("Location: logout.php");
    exit;
}

// Le rôle est relu en base à chaque fois, pas dans la session : un admin rétrogradé perd l'accès tout de suite.
if ($utilisateur["role"] !== "admin") {
    require __DIR__ . "/404.php";
    exit;
}

// Le rôle coché d'avance dans la fenêtre de création.
const ROLE_PAR_DEFAUT = "utilisateur";
const LONGUEUR_MIN_MOT_DE_PASSE = 8;

// ----- Création d'un compte : les champs sont vérifiés, puis la page est rechargée -----
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $saisie = [
        "prenom" => mb_substr(trim($_POST["prenom"] ?? ""), 0, 100),
        "nom" => mb_substr(trim($_POST["nom"] ?? ""), 0, 100),
        "role" => $_POST["role"] ?? ROLE_PAR_DEFAUT,
    ];
    $password = $_POST["password"] ?? "";
    $probleme = "";

    // L'identifiant n'est pas saisi : première lettre du prénom + point + nom (« Rayan Dupont » → « r.dupont »).
    $base = identifiantDepuis($saisie["prenom"], $saisie["nom"]);
    $pseudo = $base;

    try {
        if ($base === "") {
            $probleme = "Le prénom et le nom sont obligatoires : ils servent à fabriquer l'identifiant.";
        } elseif (mb_strlen($password) < LONGUEUR_MIN_MOT_DE_PASSE) {
            $probleme = "Le mot de passe doit faire au moins " . LONGUEUR_MIN_MOT_DE_PASSE . " caractères.";
        } elseif ($password !== ($_POST["confirmation"] ?? "")) {
            $probleme = "Les deux mots de passe ne sont pas identiques.";
        } elseif (!in_array($saisie["role"], listerRoles(), true)) {
            $probleme = "Ce rôle n'existe pas.";
        } else {
            // Identifiant déjà pris (deux « R… Dupont ») : on ajoute un chiffre — r.dupont, r.dupont2, r.dupont3…
            for ($n = 2; !creerUtilisateur($pseudo, $password, $saisie["prenom"], $saisie["nom"], $saisie["role"]); $n++) {
                if ($n > 50) {
                    $probleme = "Aucun identifiant libre n'a été trouvé pour « " . $base . " ».";
                    break;
                }

                $pseudo = $base . $n;
            }
        }
    } catch (PDOException $e) {
        error_log($e->getMessage());
        $probleme = "La base de données est indisponible.";
    }

    if ($probleme === "") {
        $_SESSION["message"] = "Le compte a été créé. Son identifiant de connexion est « " . $pseudo . " ».";
    } else {
        // La fenêtre se rouvrira avec ce qui a été saisi (sauf le mot de passe) et le problème à corriger.
        $_SESSION["erreur"] = $probleme;
        $_SESSION["saisie"] = $saisie;
    }

    header("Location: utilisateurs.php");
    exit;
}

// ----- Affichage -----

$message = $_SESSION["message"] ?? "";
$erreur = $_SESSION["erreur"] ?? "";
$saisie = $_SESSION["saisie"] ?? null;   // rempli seulement si la création vient d'échouer
unset($_SESSION["message"], $_SESSION["erreur"], $_SESSION["saisie"]);

$utilisateurs = [];
$roles = [ROLE_PAR_DEFAUT];

try {
    $utilisateurs = listerUtilisateurs();
    $roles = listerRoles();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $erreur = "La base de données est indisponible.";
    $saisie = null;
}

$nomAffiche = nomAffiche($utilisateur, $utilisateur["pseudo"]);
$initiales = initiales($utilisateur, $utilisateur["pseudo"]);
$roleChoisi = $saisie["role"] ?? ROLE_PAR_DEFAUT;
?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Suivi affaire - utilisateurs</title>
    <link href="./favicon.ico" rel="icon" />
    <link href="./css/dashboard.css?v=<?= filemtime(__DIR__ . "/css/dashboard.css") ?>" rel="stylesheet" />
    <link href="./css/profil.css?v=<?= filemtime(__DIR__ . "/css/profil.css") ?>" rel="stylesheet" />
    <link href="./css/utilisateurs.css?v=<?= filemtime(__DIR__ . "/css/utilisateurs.css") ?>" rel="stylesheet" />
</head>

<body<?= styleDuFond($utilisateur) ?>>
    <header class="entete">
        <a class="marque" href="dashboard.php">Suivi <b>affaire</b></a>

        <span></span>

        <div class="compte">
            <a class="lien-entete choisi" href="utilisateurs.php">Utilisateurs</a>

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

    <main class="page-profil page-utilisateurs">
        <a class="retour" href="dashboard.php">← Retour au tableau de bord</a>

        <?php if ($message !== ""): ?>
            <p class="message-ok" role="status"><?= htmlspecialchars($message) ?></p>
        <?php endif; ?>

        <!-- Une erreur de création s'affiche dans la fenêtre ; ici, seulement les autres erreurs. -->
        <?php if ($erreur !== "" && $saisie === null): ?>
            <p class="message-erreur" role="alert"><?= htmlspecialchars($erreur) ?></p>
        <?php endif; ?>

        <section class="carte">
            <header class="carte-titre">
                <div>
                    <h1>Utilisateurs <small><?= count($utilisateurs) ?></small></h1>
                    <p class="discret">Les comptes qui peuvent se connecter à Suivi affaire.</p>
                </div>

                <button type="button" class="bouton-principal" id="ouvrir-creation">
                    <svg viewBox="0 0 20 20" aria-hidden="true">
                        <path d="M10 4v12M4 10h12" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                    </svg>
                    Nouvel utilisateur
                </button>
            </header>

            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Utilisateur</th>
                            <th>Identifiant</th>
                            <th>Rôle</th>
                            <th>Créé le</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($utilisateurs as $ligne): ?>
                            <tr>
                                <td>
                                    <span class="personne">
                                        <span class="pastille" aria-hidden="true"><?= htmlspecialchars(initiales($ligne, $ligne["pseudo"])) ?></span>
                                        <strong><?= htmlspecialchars(nomAffiche($ligne, $ligne["pseudo"])) ?></strong>
                                        <?php if ((int) $ligne["id"] === $userId): ?>
                                            <small>(vous)</small>
                                        <?php endif; ?>
                                    </span>
                                </td>
                                <td><?= htmlspecialchars($ligne["pseudo"]) ?></td>
                                <td><span class="role role-<?= $ligne["role"] === "admin" ? "admin" : "autre" ?>"><?= htmlspecialchars($ligne["role"]) ?></span></td>
                                <td><?= date("d/m/Y", strtotime($ligne["cree_le"])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>

    <!-- La fenêtre de création. « data-ouverte » : elle se rouvre toute seule quand la création vient d'échouer. -->
    <dialog id="creation" aria-labelledby="creation-titre" <?= $saisie !== null ? "data-ouverte" : "" ?>>
        <form method="POST" class="champs" autocomplete="off">
            <header class="fenetre-titre">
                <h2 id="creation-titre">Nouvel utilisateur</h2>
                <button type="button" class="fermer" aria-label="Fermer">
                    <svg viewBox="0 0 20 20" aria-hidden="true">
                        <path d="m5 5 10 10M15 5 5 15" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" />
                    </svg>
                </button>
            </header>

            <?php if ($erreur !== "" && $saisie !== null): ?>
                <p class="message-erreur" role="alert"><?= htmlspecialchars($erreur) ?></p>
            <?php endif; ?>

            <label class="champ">
                <span>Prénom</span>
                <input type="text" name="prenom" required maxlength="100" value="<?= htmlspecialchars($saisie["prenom"] ?? "") ?>">
            </label>

            <label class="champ">
                <span>Nom</span>
                <input type="text" name="nom" required maxlength="100" value="<?= htmlspecialchars($saisie["nom"] ?? "") ?>">
            </label>

            <!-- L'identifiant n'est pas saisi : il est fabriqué par le serveur. Ce champ n'est qu'un aperçu. -->
            <label class="champ large">
                <span>Identifiant</span>
                <input type="text" id="apercu-identifiant" disabled placeholder="Automatique">
            </label>

            <label class="champ">
                <span>Mot de passe</span>
                <input type="password" name="password" required minlength="<?= LONGUEUR_MIN_MOT_DE_PASSE ?>" autocomplete="new-password" placeholder="<?= LONGUEUR_MIN_MOT_DE_PASSE ?> caractères minimum">
            </label>

            <label class="champ">
                <span>Confirmer le mot de passe</span>
                <input type="password" name="confirmation" required minlength="<?= LONGUEUR_MIN_MOT_DE_PASSE ?>" autocomplete="new-password">
            </label>

            <label class="champ large">
                <span>Rôle</span>
                <select name="role">
                    <?php foreach ($roles as $role): ?>
                        <option value="<?= htmlspecialchars($role) ?>" <?= $role === $roleChoisi ? "selected" : "" ?>>
                            <?= htmlspecialchars(ucfirst($role)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>

            <div class="actions">
                <button type="button" class="bouton-secondaire fermer">Annuler</button>
                <button type="submit" class="bouton-principal">Créer le compte</button>
            </div>
        </form>
    </dialog>

    <script>
        const fenetre = document.getElementById("creation");
        const formulaire = fenetre.querySelector("form");
        const confirmation = formulaire.elements["confirmation"];

        document.getElementById("ouvrir-creation").addEventListener("click", () => fenetre.showModal());
        fenetre.querySelectorAll(".fermer").forEach((bouton) => bouton.addEventListener("click", () => fenetre.close()));

        // Un clic sur le fond sombre, en dehors de la fenêtre, la ferme aussi.
        // Il doit commencer ET finir sur le fond : sélectionner un texte en relâchant la souris dehors ne ferme rien.
        // « e.target === fenetre » ne suffit pas : la marge intérieure de la fenêtre répond pareil, d'où le test de position.
        const horsFenetre = (e) => {
            const cadre = fenetre.getBoundingClientRect();
            return e.clientX < cadre.left || e.clientX > cadre.right || e.clientY < cadre.top || e.clientY > cadre.bottom;
        };

        let appuiSurLeFond = false;
        fenetre.addEventListener("mousedown", (e) => {
            appuiSurLeFond = horsFenetre(e);
        });
        fenetre.addEventListener("click", (e) => {
            if (appuiSurLeFond && horsFenetre(e)) fenetre.close();
            appuiSurLeFond = false;
        });

        // Les deux mots de passe doivent être identiques : le navigateur le signale avant l'envoi.
        function comparer() {
            const identiques = confirmation.value === formulaire.elements["password"].value;
            confirmation.setCustomValidity(identiques ? "" : "Les deux mots de passe ne sont pas identiques.");
        }

        formulaire.elements["password"].addEventListener("input", comparer);
        confirmation.addEventListener("input", comparer);

        // L'aperçu de l'identifiant, même règle que « identifiantDepuis » côté serveur (qui reste le seul à décider).
        const simplifier = (texte) => texte.toLowerCase()
            .replaceAll("œ", "oe").replaceAll("æ", "ae")
            .normalize("NFD").replace(/[^a-z0-9]/g, "");

        function apercevoirIdentifiant() {
            const prenom = simplifier(formulaire.elements["prenom"].value);
            const nom = simplifier(formulaire.elements["nom"].value);

            document.getElementById("apercu-identifiant").value = prenom !== "" && nom !== "" ? prenom[0] + "." + nom : "";
        }

        formulaire.elements["prenom"].addEventListener("input", apercevoirIdentifiant);
        formulaire.elements["nom"].addEventListener("input", apercevoirIdentifiant);
        apercevoirIdentifiant();

        if (fenetre.hasAttribute("data-ouverte")) fenetre.showModal();
    </script>
</body>

</html>
