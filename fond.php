<?php
// Envoie l'image de fond déposée par l'utilisateur connecté.
// Les images sont rangées hors du site : on ne peut les lire qu'en passant par ici, connecté.
require __DIR__ . "/src/base.php";

session_start();

if (!isset($_SESSION["user_id"])) {
    http_response_code(403);
    exit;
}

$utilisateur = chargerUtilisateur((int) $_SESSION["user_id"]);
session_write_close();

$image = $utilisateur["fond_image"] ?? "";
$chemin = dossierDesFonds() . "/" . basename($image);

$types = ["jpg" => "image/jpeg", "png" => "image/png", "webp" => "image/webp"];
$extension = pathinfo($image, PATHINFO_EXTENSION);

if ($image === "" || !isset($types[$extension]) || !is_file($chemin)) {
    http_response_code(404);
    exit;
}

header("Content-Type: " . $types[$extension]);
header("Content-Length: " . filesize($chemin));
header("Cache-Control: private, max-age=31536000");
readfile($chemin);
