<?php
/**
 * Protection CSRF (Cross-Site Request Forgery) — exigée par le cahier des charges §7.
 *
 * Le problème : un site pirate peut contenir un formulaire caché qui s'envoie vers
 * GSB Frais. Comme le navigateur envoie automatiquement le cookie de session,
 * l'action serait faite au nom de l'utilisateur connecté (ex : valider une fiche).
 *
 * La parade : chaque formulaire contient un jeton secret aléatoire, stocké aussi
 * en session. Le site pirate ne connaît pas ce jeton => sa requête est refusée.
 */

/** Renvoie le jeton de la session (le crée s'il n'existe pas encore). */
function getJetonCsrf(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32)); // 64 caractères imprévisibles
    }
    return $_SESSION['csrf'];
}

/** Champ caché à placer dans CHAQUE formulaire POST : <?= champCsrf() ?> */
function champCsrf(): string
{
    return '<input type="hidden" name="csrf" value="' . e(getJetonCsrf()) . '">';
}

/** À appeler au début du traitement de chaque formulaire POST. */
function verifierJetonCsrf(): void
{
    $jetonRecu = $_POST['csrf'] ?? '';
    // hash_equals compare en temps constant (ne révèle rien par la durée de comparaison)
    if (!is_string($jetonRecu) || !hash_equals(getJetonCsrf(), $jetonRecu)) {
        afficherErreur(403, 'Formulaire expiré ou invalide. Rechargez la page et recommencez.');
    }
}
