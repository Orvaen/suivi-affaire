<?php
// La connexion à PostgreSQL. Les réglages viennent des variables d'environnement (docker-compose.yml).

function base(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $pdo = new PDO(
            sprintf(
                "pgsql:host=%s;dbname=%s",
                getenv("POSTGRES_HOST") ?: "localhost",
                getenv("POSTGRES_DB") ?: "suivi_affaire"
            ),
            getenv("POSTGRES_USER") ?: "suivi",
            getenv("POSTGRES_PASSWORD") ?: "suivi",
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );
    }

    return $pdo;
}

// Cherche un utilisateur et son rôle. Renvoie null si le pseudo n'existe pas.
function trouverUtilisateur(string $pseudo): ?array
{
    $requete = base()->prepare(
        "SELECT users.id, users.pseudo, users.mot_de_passe, roles.nom AS role
         FROM users
         JOIN roles ON roles.id = users.role_id
         WHERE users.pseudo = :pseudo"
    );
    $requete->execute(["pseudo" => $pseudo]);

    return $requete->fetch() ?: null;
}

// ----- La gestion des comptes (page « Utilisateurs », réservée aux admins) -----

// Tous les comptes avec leur rôle, du plus ancien au plus récent.
function listerUtilisateurs(): array
{
    return base()
        ->query(
            "SELECT users.id, users.pseudo, users.prenom, users.nom, users.cree_le, roles.nom AS role
             FROM users
             JOIN roles ON roles.id = users.role_id
             ORDER BY users.cree_le, users.id"
        )
        ->fetchAll();
}

// Les noms des rôles qui existent : « admin », « utilisateur », « gestionnaire ».
function listerRoles(): array
{
    return base()->query("SELECT nom FROM roles ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
}

// L'identifiant fabriqué à partir du nom et du prénom : la première lettre du PRÉNOM, un point, puis le NOM.
// En minuscules, sans accent ni espace : « Élodie Martin » devient « e.martin ». Vide si rien n'est utilisable.
function identifiantDepuis(string $prenom, string $nom): string
{
    $sansAccent = fn(string $texte) => preg_replace('/[^a-z0-9]/', "", strtr(mb_strtolower($texte), [
        "à" => "a", "â" => "a", "ä" => "a", "á" => "a", "ã" => "a", "å" => "a", "æ" => "ae",
        "ç" => "c", "é" => "e", "è" => "e", "ê" => "e", "ë" => "e",
        "î" => "i", "ï" => "i", "í" => "i", "ì" => "i", "ñ" => "n",
        "ô" => "o", "ö" => "o", "ó" => "o", "ò" => "o", "õ" => "o", "œ" => "oe",
        "ù" => "u", "û" => "u", "ü" => "u", "ú" => "u", "ÿ" => "y",
    ]));

    $prenom = $sansAccent($prenom);
    $nom = $sansAccent($nom);

    return $prenom !== "" && $nom !== "" ? substr($prenom[0] . "." . $nom, 0, 90) : "";
}

// Crée un compte. Renvoie false si l'identifiant est déjà pris (ou si le rôle n'existe pas).
// Le mot de passe n'est jamais enregistré en clair : seule son empreinte l'est.
function creerUtilisateur(string $pseudo, string $password, string $prenom, string $nom, string $role): bool
{
    $requete = base()->prepare(
        "INSERT INTO users (pseudo, mot_de_passe, prenom, nom, role_id)
         SELECT :pseudo, :mot_de_passe, :prenom, :nom, id FROM roles WHERE nom = :role
         ON CONFLICT (pseudo) DO NOTHING"
    );
    $requete->execute([
        "pseudo" => $pseudo,
        "mot_de_passe" => password_hash($password, PASSWORD_DEFAULT),
        "prenom" => $prenom,
        "nom" => $nom,
        "role" => $role,
    ]);

    return $requete->rowCount() === 1;
}

// ----- Les affaires importées, rangées par compte -----

// Enregistre le contenu d'un fichier JSON pour un utilisateur.
// Renvoie [identifiant de l'affaire, ce qui s'est passé] :
//   « creee »      une nouvelle affaire
//   « remplacee »  ce compte avait déjà cette référence, avec un autre contenu (nouvelle révision)
//   « identique »  ce compte avait déjà exactement ce fichier : rien n'est modifié
function enregistrerAffaire(int $userId, string $fichier, array $data): array
{
    $infos = is_array($data["affaire"] ?? null) ? $data["affaire"] : [];
    $texte = fn($valeur) => is_scalar($valeur) ? trim((string) $valeur) : "";

    $valeurs = [
        "user_id" => $userId,
        "reference" => $texte($infos["reference"] ?? ""),
        "nom" => $texte($infos["nom"] ?? "") ?: pathinfo($fichier, PATHINFO_FILENAME),
        "client" => $texte($infos["client"] ?? ""),
        "fichier" => $fichier,
        "contenu" => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ];

    if ($valeurs["reference"] !== "") {
        $requete = base()->prepare("SELECT id, contenu FROM affaires WHERE user_id = :user_id AND reference = :reference");
        $requete->execute(["user_id" => $userId, "reference" => $valeurs["reference"]]);
        $existante = $requete->fetch();

        if ($existante !== false) {
            // Même contenu, quel que soit l'ordre d'écriture : on ne touche à rien.
            if (json_decode($existante["contenu"], true) == $data) {
                return [(int) $existante["id"], "identique"];
            }

            base()
                ->prepare(
                    "UPDATE affaires
                     SET nom = :nom, client = :client, fichier = :fichier, contenu = :contenu, importe_le = now()
                     WHERE user_id = :user_id AND reference = :reference"
                )
                ->execute($valeurs);

            return [(int) $existante["id"], "remplacee"];
        }
    }

    $requete = base()->prepare(
        "INSERT INTO affaires (user_id, reference, nom, client, fichier, contenu)
         VALUES (:user_id, :reference, :nom, :client, :fichier, :contenu)
         RETURNING id"
    );
    $requete->execute($valeurs);

    return [(int) $requete->fetchColumn(), "creee"];
}

// Le rôle « gestionnaire » voit les affaires de tous les comptes (en lecture : il ne modifie que les siennes).
function voitToutesLesAffaires(?array $utilisateur): bool
{
    return ($utilisateur["role"] ?? "") === "gestionnaire";
}

// Les affaires d'un utilisateur, la plus récente d'abord (sans leur contenu, pour rester léger).
// $toutes : celles de tous les comptes (pour un gestionnaire). « deposant » est le nom de celui qui a importé l'affaire.
function listerAffaires(int $userId, bool $toutes = false): array
{
    $requete = base()->prepare(
        "SELECT affaires.id, affaires.user_id, affaires.reference, affaires.nom, affaires.client, affaires.importe_le,
                COALESCE(NULLIF(TRIM(users.prenom || ' ' || users.nom), ''), users.pseudo) AS deposant
         FROM affaires
         JOIN users ON users.id = affaires.user_id
         WHERE affaires.user_id = :user_id OR :toutes
         ORDER BY affaires.importe_le DESC, affaires.id DESC"
    );
    $requete->bindValue("user_id", $userId, PDO::PARAM_INT);
    $requete->bindValue("toutes", $toutes, PDO::PARAM_BOOL);
    $requete->execute();

    return $requete->fetchAll();
}

// Une affaire avec son contenu, ou null si elle n'existe pas ou appartient à un autre compte.
// $toutes : celle de n'importe quel compte (pour un gestionnaire).
function chargerAffaire(int $userId, int $id, bool $toutes = false): ?array
{
    $requete = base()->prepare("SELECT * FROM affaires WHERE id = :id AND (user_id = :user_id OR :toutes)");
    $requete->bindValue("id", $id, PDO::PARAM_INT);
    $requete->bindValue("user_id", $userId, PDO::PARAM_INT);
    $requete->bindValue("toutes", $toutes, PDO::PARAM_BOOL);
    $requete->execute();

    return $requete->fetch() ?: null;
}

// Supprime une affaire du compte, avec ses avancements. Renvoie false si elle n'existe pas ou appartient à un autre compte.
function supprimerAffaire(int $userId, int $id): bool
{
    $requete = base()->prepare("DELETE FROM affaires WHERE id = :id AND user_id = :user_id");
    $requete->execute(["id" => $id, "user_id" => $userId]);

    return $requete->rowCount() === 1;
}

// ----- Le profil : prénom, nom et fond d'écran de chaque compte -----

// Le dossier (un volume Docker) où sont rangées les images de fond déposées par les utilisateurs.
function dossierDesFonds(): string
{
    return getenv("DOSSIER_FONDS") ?: "/var/www/fonds";
}

// Un compte complet avec son rôle, ou null s'il n'existe plus.
function chargerUtilisateur(int $id): ?array
{
    $requete = base()->prepare(
        "SELECT users.id, users.pseudo, users.prenom, users.nom,
                users.fond_type, users.fond_couleur, users.fond_image, roles.nom AS role
         FROM users
         JOIN roles ON roles.id = users.role_id
         WHERE users.id = :id"
    );
    $requete->execute(["id" => $id]);

    return $requete->fetch() ?: null;
}

// Change le prénom et le nom. L'identifiant (pseudo) n'est jamais touché.
function modifierIdentite(int $id, string $prenom, string $nom): void
{
    base()
        ->prepare("UPDATE users SET prenom = :prenom, nom = :nom WHERE id = :id")
        ->execute(["prenom" => $prenom, "nom" => $nom, "id" => $id]);
}

// Change le fond : $type vaut « defaut », « couleur » ou « image ».
function modifierFond(int $id, string $type, string $couleur, string $image): void
{
    base()
        ->prepare("UPDATE users SET fond_type = :type, fond_couleur = :couleur, fond_image = :image WHERE id = :id")
        ->execute(["type" => $type, "couleur" => $couleur, "image" => $image, "id" => $id]);
}

// Le nom affiché : « Prénom Nom » s'ils sont remplis, sinon l'identifiant.
function nomAffiche(?array $utilisateur, string $pseudo): string
{
    $nom = trim(($utilisateur["prenom"] ?? "") . " " . ($utilisateur["nom"] ?? ""));

    return $nom !== "" ? $nom : $pseudo;
}

// Les initiales de la pastille : « RE » pour Rayan El…, sinon la première lettre de l'identifiant.
function initiales(?array $utilisateur, string $pseudo): string
{
    $lettres = mb_substr($utilisateur["prenom"] ?? "", 0, 1) . mb_substr($utilisateur["nom"] ?? "", 0, 1);

    return mb_strtoupper($lettres !== "" ? $lettres : mb_substr($pseudo, 0, 1));
}

// L'adresse de l'image de fond déposée par l'utilisateur, ou "" s'il n'en a pas.
// Le « ?v=… » change à chaque nouvelle image : le navigateur ne garde pas l'ancienne.
function adresseDuFond(?array $utilisateur): string
{
    $image = $utilisateur["fond_image"] ?? "";
    $chemin = dossierDesFonds() . "/" . basename($image);

    return $image !== "" && is_file($chemin) ? "fond.php?v=" . filemtime($chemin) : "";
}

// L'attribut « style » à mettre sur <body> pour appliquer le fond choisi. Vide : l'image par défaut du CSS.
function styleDuFond(?array $utilisateur): string
{
    $type = $utilisateur["fond_type"] ?? "defaut";

    if ($type === "couleur") {
        return ' style="background: ' . htmlspecialchars($utilisateur["fond_couleur"]) . '"';
    }

    if ($type === "image" && adresseDuFond($utilisateur) !== "") {
        return ' style="background-image: url(\'' . htmlspecialchars(adresseDuFond($utilisateur)) . '\')"';
    }

    return "";
}

// ----- Le contenu d'une affaire et l'avancement de ses groupes -----

// Sépare le contenu d'une affaire en deux : sa liste principale (les groupes), et tout le reste (la vue d'ensemble).
// Renvoie [nom de la liste, groupes, reste].
function decouper(array $data): array
{
    if (array_is_list($data)) {
        return ["éléments", $data, []];
    }

    // « groupes » en priorité, sinon la première clé qui contient une liste.
    $cles = array_merge(["groupes"], array_keys($data));

    foreach ($cles as $cle) {
        $valeur = $data[$cle] ?? null;

        if (is_array($valeur) && !empty($valeur) && array_is_list($valeur) && is_array($valeur[0])) {
            unset($data[$cle]);
            return [(string) $cle, $valeur, $data];
        }
    }

    return ["", [], $data];
}

// L'identifiant d'un groupe : son « id » dans le fichier, sinon son rang.
// Il ne change pas d'une révision à l'autre : l'avancement saisi est gardé quand on réimporte.
function idDuGroupe($groupe, int $rang): string
{
    $id = is_array($groupe) ? ($groupe["id"] ?? "") : "";

    return is_string($id) && $id !== "" ? $id : "rang-" . $rang;
}

// PRIX D'UN GROUPE — la base de tous les pourcentages d'avancement.
//
// C'est le PRIX du groupe + son MONTAGE : les champs « total » et « montage » de l'export,
// la même règle que dans l'ancienne version de l'application.
// Exemple : 38 323,06 € de prix + 11 263,22 € de montage = 49 586,28 €.
//
// Si la base change un jour, c'est la seule fonction à modifier (et les textes affichés qui la citent).
function prixDuGroupe($groupe): float
{
    $nombre = fn($valeur) => is_int($valeur) || is_float($valeur) ? (float) $valeur : 0.0;

    return is_array($groupe) ? $nombre($groupe["total"] ?? null) + $nombre($groupe["montage"] ?? null) : 0.0;
}

// Les avancements saisis pour une affaire : [identifiant du groupe => pourcentage].
function chargerAvancements(int $affaireId): array
{
    $requete = base()->prepare("SELECT groupe_id, pourcent FROM avancements WHERE affaire_id = :id");
    $requete->execute(["id" => $affaireId]);

    return array_map("floatval", $requete->fetchAll(PDO::FETCH_KEY_PAIR));
}

// Enregistre l'avancement (de 0 à 100) d'un groupe.
function enregistrerAvancement(int $affaireId, string $groupeId, float $pourcent): void
{
    base()
        ->prepare(
            "INSERT INTO avancements (affaire_id, groupe_id, pourcent)
             VALUES (:affaire_id, :groupe_id, :pourcent)
             ON CONFLICT (affaire_id, groupe_id)
             DO UPDATE SET pourcent = EXCLUDED.pourcent, modifie_le = now()"
        )
        ->execute(["affaire_id" => $affaireId, "groupe_id" => $groupeId, "pourcent" => $pourcent]);
}

// LE CALCUL DE L'AVANCEMENT de l'affaire — une seule règle, en euros :
//
//   réalisé d'un groupe = prix du groupe × son avancement
//   pourcentage         = total réalisé ÷ total des prix
//
// Exemple avec deux groupes :
//   groupe A : 9 000 € à 100 %  → 9 000 € réalisés
//   groupe B : 1 000 € à   0 %  →     0 € réalisé
//   total    : 9 000 € réalisés ÷ 10 000 € = 90 %
//
// Renvoie [pourcent, réalisé en euros, total des prix en euros].
function avancementGlobal(array $groupes, array $avancements): array
{
    $prix = 0.0;
    $realise = 0.0;
    $sommeDesPourcentages = 0.0;

    foreach ($groupes as $rang => $groupe) {
        $avancement = (float) ($avancements[idDuGroupe($groupe, $rang)] ?? 0);

        $prix += prixDuGroupe($groupe);
        $realise += prixDuGroupe($groupe) * $avancement / 100;
        $sommeDesPourcentages += $avancement;
    }

    // Cas rare : aucun groupe n'a de prix. On ne peut pas diviser par zéro,
    // donc tous les groupes comptent pareil (moyenne simple).
    if ($prix == 0) {
        $pourcent = count($groupes) > 0 ? $sommeDesPourcentages / count($groupes) : 0.0;
    } else {
        $pourcent = $realise / $prix * 100;
    }

    return [$pourcent, $realise, $prix];
}
