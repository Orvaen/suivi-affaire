<?php
require __DIR__ . "/src/base.php";

session_start();

$erreur = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $pseudo = $_POST["pseudo"] ?? "";
    $password = $_POST["password"] ?? "";

    try {
        $utilisateur = trouverUtilisateur($pseudo);

        // Le mot de passe est comparé à son empreinte enregistrée dans la table « users ».
        if ($utilisateur !== null && password_verify($password, $utilisateur["mot_de_passe"])) {
            session_regenerate_id(true);
            $_SESSION["user_id"] = $utilisateur["id"];
            $_SESSION["pseudo"] = $utilisateur["pseudo"];
            $_SESSION["role"] = $utilisateur["role"];

            header("Location: dashboard.php");
            exit;
        }

        $erreur = "Identifiants incorrects.";
    } catch (PDOException $e) {
        error_log($e->getMessage());
        $erreur = "La base de données est indisponible.";
    }
}

?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Suivi affaire - Login</title>
    <link href="./favicon.ico" rel="icon" />
    <link href="./css/index.css?v=<?= filemtime(__DIR__ . "/css/index.css") ?>" rel="stylesheet" />
</head>

<body>
    <div class="container">
        <h1>Suivi affaire</h1>

        <?php if ($erreur !== ""): ?>
            <div class="alert" role="alert">
                <svg fill="currentColor" viewBox="0 0 512 512" aria-hidden="true">
                    <path d="M504 256c0 136.997-111.043 248-248 248S8 392.997 8 256C8 119.083 119.043 8 256 8s248 111.083 248 248zm-248 50c-25.405 0-46 20.595-46 46s20.595 46 46 46 46-20.595 46-46-20.595-46-46-46zm-43.673-165.346l7.418 136c.347 6.364 5.609 11.346 11.982 11.346h28.546c6.373 0 11.635-4.982 11.982-11.346l7.418-136c.375-6.874-5.098-12.654-11.982-12.654h-63.383c-6.884 0-12.356 5.78-11.981 12.654z" />
                </svg>
                <h2><?= htmlspecialchars($erreur) ?></h2>
            </div>
        <?php endif; ?>

        <form method="POST">
            <div class="form-group">
                <label for="pseudo" class="control-label">Nom d'utilisateur</label>
                <input type="text" class="form-control" id="pseudo" name="pseudo"
                    value="<?= htmlspecialchars($pseudo ?? "") ?>"
                    autocorrect="off" autocapitalize="none" autocomplete="username" autofocus required>
            </div>

            <div class="form-group">
                <label for="password" class="control-label">Mot de passe</label>
                <div class="password-with-toggle">
                    <input type="password" class="form-control" id="password" name="password"
                        autocomplete="current-password" required>
                    <button type="button" id="password-toggle" class="login-password-toggle" aria-label="Afficher le mot de passe">
                        <svg fill="currentColor" aria-hidden="true" viewBox="0 0 640 512">
                            <path class="password-show" d="M572.52 241.4C518.29 135.59 410.93 64 288 64S57.68 135.64 3.48 241.41a32.35 32.35 0 0 0 0 29.19C57.71 376.41 165.07 448 288 448s230.32-71.64 284.52-177.41a32.35 32.35 0 0 0 0-29.19zM288 400a144 144 0 1 1 144-144 143.93 143.93 0 0 1-144 144zm0-240a95.31 95.31 0 0 0-25.31 3.79 47.85 47.85 0 0 1-66.9 66.9A95.78 95.78 0 1 0 288 160z" />
                            <path class="password-hide" d="M320 400c-75.85 0-137.25-58.71-142.9-133.11L72.2 185.82c-13.79 17.3-26.48 35.59-36.72 55.59a32.35 32.35 0 0 0 0 29.19C89.71 376.41 197.07 448 320 448c26.91 0 52.87-4 77.89-10.46L346 397.39a144.13 144.13 0 0 1-26 2.61zm313.82 58.1-110.55-85.44a331.25 331.25 0 0 0 81.25-102.07 32.35 32.35 0 0 0 0-29.19C550.29 135.59 442.93 64 320 64a308.15 308.15 0 0 0-147.32 37.7L45.46 3.37A16 16 0 0 0 23 6.18L3.37 31.45A16 16 0 0 0 6.18 53.9l588.36 454.73a16 16 0 0 0 22.46-2.81l19.64-25.27a16 16 0 0 0-2.82-22.45zm-183.72-142-39.3-30.38A94.75 94.75 0 0 0 416 256a94.76 94.76 0 0 0-121.31-92.21A47.65 47.65 0 0 1 304 192a46.64 46.64 0 0 1-1.54 10l-73.61-56.89A142.31 142.31 0 0 1 320 112a143.92 143.92 0 0 1 144 144c0 21.63-5.29 41.79-13.9 60.11z" />
                        </svg>
                    </button>
                </div>
            </div>

            <div class="form-group login-actions">
                <button class="login-button" type="submit">Se connecter</button>
            </div>
        </form>
    </div>

    <div class="details">
        <p>Serveur : <b><?= htmlspecialchars($_SERVER["HTTP_HOST"] ?? "") ?></b></p>
    </div>

    <script>
        // Le bouton « œil » : affiche ou masque le mot de passe.
        const champ = document.getElementById("password");
        const bouton = document.getElementById("password-toggle");

        bouton.addEventListener("click", () => {
            const masque = champ.type === "password";
            champ.type = masque ? "text" : "password";
            bouton.setAttribute("aria-label", masque ? "Masquer le mot de passe" : "Afficher le mot de passe");
        });
    </script>
</body>

</html>
