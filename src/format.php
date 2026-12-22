<?php
/**
 * MISE EN FORME des nombres pour l'affichage (format français).
 * On affiche les chiffres exacts, sans les arrondir à l'unité.
 */

/** Espace fine insécable : le séparateur de milliers français (« 1 234 »). */
const ESPACE_FINE = "\u{202F}";
/** Espace insécable, placée avant « € » et « % ». */
const ESPACE = "\u{00A0}";

/** 1234.5 → « 1 234,5 ». $decimales est le nombre maximum de chiffres après la virgule. */
function nombre(float $valeur, int $decimales = 0): string
{
    $texte = number_format($valeur, $decimales, ',', ESPACE_FINE);

    // On retire les zéros inutiles : « 12,500 » → « 12,5 », « 12,000 » → « 12 ».
    if ($decimales > 0) {
        $texte = rtrim(rtrim($texte, '0'), ',');
    }
    return $texte === '-0' ? '0' : $texte;
}

/** Un montant, toujours au centime : 1234.5 → « 1 234,50 € ». */
function euros(float $valeur): string
{
    return number_format($valeur, 2, ',', ESPACE_FINE) . ESPACE . '€';
}

/** Un pourcentage, avec deux chiffres après la virgule au maximum : 11.5187 → « 11,52 % ». */
function pourcentage(float $valeur): string
{
    return nombre($valeur, 2) . ESPACE . '%';
}

/** Protège un texte avant de l'écrire dans la page HTML. */
function e(string|int|float $texte): string
{
    return htmlspecialchars((string) $texte, ENT_QUOTES, 'UTF-8');
}

/** Un montant abrégé pour les graphiques : 508 672,93 → « 508,7 k€ », 1 250 000 → « 1,25 M€ ». */
function eurosCourts(float $valeur): string
{
    if (abs($valeur) >= 1_000_000) return nombre($valeur / 1_000_000, 2) . ESPACE . 'M€';
    if (abs($valeur) >= 10_000) return nombre($valeur / 1_000, 1) . ESPACE . 'k€';
    return nombre($valeur, 0) . ESPACE . '€';
}

/** « 2026-12-22 » → « 22/12/2026 ». */
function dateFr(string $date): string
{
    $instant = strtotime($date);
    return $instant === false ? $date : date('d/m/Y', $instant);
}
