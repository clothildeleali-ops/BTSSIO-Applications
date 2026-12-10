<?php
/**
 * GSB Frais — point d'entrée unique (front controller).
 *
 * TOUTES les pages passent par ce fichier : index.php?uc=...&action=...
 *   - uc     (use case / cas d'utilisation) : choisit le contrôleur
 *   - action : choisit ce que fait le contrôleur (afficher, valider…)
 * C'est le même principe que l'application GSB d'origine (gsbMVC/index.php).
 *
 * Avantage : la sécurité (session, contrôle des rôles) est écrite UNE fois ici,
 * au lieu d'être recopiée en haut de chaque page comme dans les TP.
 */

// Version de l'application (affichée dans le pied de page).
// À incrémenter à chaque livraison, en même temps que le tag Git (web-v1.0…).
define('APP_VERSION', '0.9.0');

// ---------------------------------------------------------------------
// 1. Configuration
// ---------------------------------------------------------------------
$fichierConfig = __DIR__ . '/../config/config.php';
if (!file_exists($fichierConfig)) {
    exit('Configuration manquante : copiez config/config.example.php en config/config.php.');
}
require_once $fichierConfig;

// Affichage des erreurs PHP seulement en développement
ini_set('display_errors', APP_DEBUG ? '1' : '0');
error_reporting(E_ALL);
date_default_timezone_set('Europe/Paris');

// ---------------------------------------------------------------------
// 2. Chargement des fichiers communs (require_once : vu au TP11)
// ---------------------------------------------------------------------
require_once __DIR__ . '/../app/includes/fonctions.php';
require_once __DIR__ . '/../app/includes/auth.php';
require_once __DIR__ . '/../app/includes/csrf.php';
require_once __DIR__ . '/../app/includes/photo.php';
require_once __DIR__ . '/../app/includes/justificatif.php';
require_once __DIR__ . '/../app/models/database.php';
require_once __DIR__ . '/../app/models/m_utilisateur.php';
require_once __DIR__ . '/../app/models/m_fichefrais.php';

// ---------------------------------------------------------------------
// 3. Session sécurisée
// ---------------------------------------------------------------------
session_set_cookie_params([
    'httponly' => true,                     // cookie illisible en JavaScript (limite le vol par XSS)
    'samesite' => 'Lax',                    // cookie non envoyé par les formulaires d'autres sites
    'secure'   => !empty($_SERVER['HTTPS']),// cookie envoyé seulement en HTTPS quand le site l'est
]);
ini_set('session.use_strict_mode', '1');    // refuse un identifiant de session inventé

// Nom de cookie propre à l'application (au lieu de PHPSESSID, partagé par toutes
// les applis PHP de localhost : TP, phpMyAdmin…). Sans ça, le navigateur peut envoyer
// la session d'une autre appli, que PHP n'a pas le droit de relire.
session_name('GSBFRAIS');

// Si le dossier des sessions configuré par le serveur n'est pas accessible en écriture
// (cas de XAMPP sur Mac lancé avec "php -S" : dossier réservé à l'utilisateur d'Apache),
// on range les sessions dans le dossier temporaire du système.
if (!is_writable(session_save_path())) {
    session_save_path(sys_get_temp_dir());
}
session_start();

// ---------------------------------------------------------------------
// 4. Table des routes : uc => contrôleur + rôles autorisés
//    roles vide = page publique. Pour ajouter une page : une ligne ici.
// ---------------------------------------------------------------------
$routes = [
    'connexion' => ['controleur' => 'c_connexion.php', 'roles' => []],
    'accueil'   => ['controleur' => 'c_accueil.php',   'roles' => ['visiteur', 'comptable', 'admin']],
    'profil'    => ['controleur' => 'c_profil.php',    'roles' => ['visiteur', 'comptable', 'admin']],   // Mon profil
    'photo'     => ['controleur' => 'c_photo.php',     'roles' => ['visiteur', 'comptable', 'admin']],   // image de la photo de profil
    'justificatif' => ['controleur' => 'c_justificatif.php', 'roles' => ['visiteur', 'comptable', 'admin']], // ticket / facture déposé
    'saisirFrais' => ['controleur' => 'c_saisirFrais.php', 'roles' => ['visiteur']],   // UC2
    'consulterFrais' => ['controleur' => 'c_consulterFrais.php', 'roles' => ['visiteur']], // UC3
    'validerFrais'   => ['controleur' => 'c_validerFrais.php', 'roles' => ['comptable', 'admin']], // UC4
    'suivrePaiement' => ['controleur' => 'c_suivrePaiement.php', 'roles' => ['comptable', 'admin']], // UC5
    'gererUtilisateurs' => ['controleur' => 'c_gererUtilisateurs.php', 'roles' => ['admin']], // liste des comptes
    'creerUtilisateur'  => ['controleur' => 'c_creerUtilisateur.php',  'roles' => ['admin']], // création d'un compte
];

// Page demandée ; par défaut : accueil si connecté, sinon connexion
$uc = $_GET['uc'] ?? (estConnecte() ? 'accueil' : 'connexion');
$action = $_GET['action'] ?? '';

// ---------------------------------------------------------------------
// 5. Contrôles puis appel du contrôleur
// ---------------------------------------------------------------------
try {
    // uc inconnu (faute de frappe, page pas encore développée…) => 404
    // (is_string d'abord : ?uc[]=x enverrait un tableau au lieu d'un texte)
    if (!is_string($uc) || !isset($routes[$uc])) {
        afficherErreur(404, "Cette page n'existe pas (ou pas encore).");
    }

    // Page protégée => connexion obligatoire + bon rôle (sinon redirection ou 403)
    if (!empty($routes[$uc]['roles'])) {
        verifierRole($routes[$uc]['roles']);
    }

    require __DIR__ . '/../app/controllers/' . $routes[$uc]['controleur'];

} catch (PDOException $e) {
    // Erreur de base de données : le détail va dans le journal du serveur,
    // l'utilisateur voit un message neutre (ne jamais afficher la requête ou le mot de passe).
    error_log($e->getMessage());
    $message = 'Une erreur technique est survenue. Réessayez plus tard.';
    // En développement seulement (APP_DEBUG = true dans config.php), on affiche le détail
    // pour pouvoir corriger. En production, jamais : il peut révéler des infos internes.
    if (APP_DEBUG) {
        $message .= ' [Détail : ' . $e->getMessage() . ']';
    }
    afficherErreur(500, $message);
}
