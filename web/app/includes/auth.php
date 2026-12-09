<?php
/**
 * Authentification et autorisations.
 *
 * Version GSB des fonctions verifierConnexion() / verifierAdmin() du TP12 (étape 4.2).
 * Différences :
 *   - 3 rôles : 'visiteur', 'comptable' et 'admin' (comme admin / user / accountant au TP12)
 *     admin = gère les comptes utilisateurs ET a accès à toutes les fonctions du comptable
 *   - verifierRole() remplace verifierAdmin() et accepte une liste de rôles
 *   - la déconnexion supprime aussi le cookie de session
 */

/**
 * Connecte l'utilisateur : appelée UNIQUEMENT après un password_verify() réussi.
 */
function connecter(array $utilisateur): void
{
    // Nouvel identifiant de session après authentification (TP11 étape 5) :
    // empêche la "fixation de session" (un pirate qui aurait imposé un ID connu).
    session_regenerate_id(true);

    // On ne stocke que le nécessaire. JAMAIS le mot de passe, même haché (TP12 3.6).
    $_SESSION['idUtilisateur'] = $utilisateur['id'];
    $_SESSION['nom']           = $utilisateur['nom'];
    $_SESSION['prenom']        = $utilisateur['prenom'];
    $_SESSION['role']          = $utilisateur['role'];
    $_SESSION['photo']         = $utilisateur['photo'] ?? null;   // nom du fichier, pour l'avatar du menu
}

/**
 * Déconnecte l'utilisateur : vide la session, supprime le cookie, détruit la session.
 */
function deconnecter(): void
{
    $_SESSION = [];   // 1. vider les données

    // 2. supprimer le cookie PHPSESSID côté navigateur (date dans le passé)
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }

    session_destroy(); // 3. supprimer le fichier de session côté serveur
}

/** true si quelqu'un est connecté */
function estConnecte(): bool
{
    return isset($_SESSION['idUtilisateur']);
}

/**
 * Vérifie, CÔTÉ SERVEUR, que l'utilisateur connecté a un des rôles autorisés.
 * Appelée automatiquement par public/index.php pour chaque page protégée.
 *
 * Rappel TP12 (4.4) : cacher un lien ne protège rien, quelqu'un peut taper l'URL.
 * C'est cette fonction qui protège vraiment la page.
 *
 * @param string[] $rolesAutorises ex : ['comptable'] ou ['visiteur', 'comptable']
 */
function verifierRole(array $rolesAutorises): void
{
    if (!estConnecte()) {
        rediriger('connexion');               // pas connecté => formulaire de connexion
    }
    if (!in_array($_SESSION['role'], $rolesAutorises, true)) {
        afficherErreur(403, "Vous n'avez pas accès à cette page."); // connecté mais mauvais rôle
    }
}

/** Raccourcis lisibles pour les vues */
function estVisiteur(): bool
{
    return ($_SESSION['role'] ?? '') === 'visiteur';
}

function estComptable(): bool
{
    return ($_SESSION['role'] ?? '') === 'comptable';
}

function estAdmin(): bool
{
    return ($_SESSION['role'] ?? '') === 'admin';
}

/** Comptable ou admin : accès aux pages de la comptabilité (validation, paiements). */
function aAccesComptabilite(): bool
{
    return estComptable() || estAdmin();
}

/** Libellé lisible d'un rôle, pour l'affichage. */
function libelleRole(string $role): string
{
    return ['visiteur' => 'Visiteur médical', 'comptable' => 'Service comptable', 'admin' => 'Administrateur'][$role] ?? $role;
}
