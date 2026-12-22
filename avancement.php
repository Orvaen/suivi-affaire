<?php
// Enregistre l'avancement d'un groupe, appelé par le tableau de bord sans recharger la page.
// Reçoit : affaire (son identifiant), groupe (son identifiant), pourcent (0 à 100).
// Répond en JSON avec le nouvel avancement du groupe et celui de toute l'affaire.
require __DIR__ . "/src/base.php";

session_start();
header("Content-Type: application/json; charset=utf-8");

function repondre(int $code, array $reponse): void
{
    http_response_code($code);
    echo json_encode($reponse, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION["user_id"])) {
    repondre(401, ["erreur" => "Votre session a expiré : reconnectez-vous."]);
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    repondre(405, ["erreur" => "Méthode non acceptée."]);
}

$userId = (int) $_SESSION["user_id"];
session_write_close();

$groupeId = (string) ($_POST["groupe"] ?? "");
$pourcent = $_POST["pourcent"] ?? "";

if (!is_numeric($pourcent)) {
    repondre(400, ["erreur" => "L'avancement doit être un nombre entre 0 et 100."]);
}

$pourcent = round(min(max((float) $pourcent, 0), 100), 2);

try {
    // L'affaire doit appartenir au compte connecté, et le groupe doit exister dans cette affaire.
    $affaire = chargerAffaire($userId, (int) ($_POST["affaire"] ?? 0));

    if ($affaire === null) {
        repondre(404, ["erreur" => "Cette affaire n'existe pas."]);
    }

    [, $groupes] = decouper(json_decode($affaire["contenu"], true));
    $connus = array_map("idDuGroupe", $groupes, array_keys($groupes));

    if (!in_array($groupeId, $connus, true)) {
        repondre(404, ["erreur" => "Ce groupe n'existe pas dans l'affaire."]);
    }

    enregistrerAvancement((int) $affaire["id"], $groupeId, $pourcent);

    [$global, $realise, $total] = avancementGlobal($groupes, chargerAvancements((int) $affaire["id"]));

    repondre(200, [
        "pourcent" => $pourcent,
        "global" => round($global, 1),
        "realise" => round($realise, 2),
        "total" => round($total, 2),
    ]);
} catch (PDOException $e) {
    error_log($e->getMessage());
    repondre(500, ["erreur" => "La base de données est indisponible."]);
}
