<?php
// La page « introuvable ». Apache l'affiche pour toute adresse qui n'existe pas (voir le Dockerfile),
// et les autres pages l'incluent quand elles refusent de s'afficher (utilisateurs.php pour un non-admin).
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

http_response_code(404);

$connecte = isset($_SESSION["user_id"]);
?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Suivi affaire - page introuvable</title>
    <!-- Des adresses qui commencent par « / » : la page peut s'afficher pour n'importe quelle adresse. -->
    <link href="/favicon.ico" rel="icon" />
    <link href="/css/dashboard.css?v=<?= filemtime(__DIR__ . "/css/dashboard.css") ?>" rel="stylesheet" />
    <link href="/css/404.css?v=<?= filemtime(__DIR__ . "/css/404.css") ?>" rel="stylesheet" />
</head>

<body>
    <header class="entete">
        <a class="marque" href="/<?= $connecte ? "dashboard.php" : "index.php" ?>">Suivi <b>affaire</b></a>
    </header>

    <main class="introuvable">
        <section class="carte">
            <p class="code">404</p>
            <h1>Page introuvable</h1>
            <p class="discret">Cette page n'existe pas, ou elle a été déplacée.</p>

            <?php if ($connecte): ?>
                <a class="bouton-principal" href="/dashboard.php">Retour au tableau de bord</a>
            <?php else: ?>
                <a class="bouton-principal" href="/index.php">Aller à la connexion</a>
            <?php endif; ?>
        </section>
    </main>
</body>

</html>
