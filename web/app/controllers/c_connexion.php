<?php
/**
 * Contrôleur "connexion" — UC1 Se connecter / se déconnecter.
 *
 * C'est le login.php + logout.php des TP 08/11/12, rangé en MVC :
 *   - le SQL est dans le modèle (m_utilisateur.php)
 *   - le HTML est dans la vue (v_connexion.php)
 *   - ici on ne garde que la logique : vérifier, connecter, rediriger.
 *
 * Actions :
 *   demandeConnexion  (GET)  afficher le formulaire
 *   valideConnexion   (POST) vérifier login + mot de passe
 *   deconnexion       (POST) se déconnecter
 */

/** @var string $action  action demandée (?action=...), définie dans public/index.php avant le require de ce contrôleur */

switch ($action) {

    case 'valideConnexion':
        // On n'accepte que l'envoi du formulaire (POST), comme register_process.php au TP11
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            rediriger('connexion');
        }
        verifierJetonCsrf();

        // trim() sur le login mais PAS sur le mot de passe (TP11 étape 4)
        $login = trim($_POST['login'] ?? '');
        $mdp   = $_POST['mdp'] ?? '';

        if ($login === '' || $mdp === '') {
            afficherVue('v_connexion', [
                'erreur' => 'Veuillez saisir votre identifiant et votre mot de passe.',
                'login'  => $login,
            ], 'Connexion');
            break;
        }

        $utilisateur = getUtilisateurParLogin($login);

        // password_verify compare le mot de passe saisi au hachage stocké (TP11/TP12).
        // On vérifie les DEUX cas d'échec en une fois et on affiche le MÊME message :
        // on ne dit pas à un pirate si c'est le login ou le mot de passe qui est faux.
        if ($utilisateur && password_verify($mdp, $utilisateur['mdp'])) {
            connecter($utilisateur);
            rediriger('accueil');
        }

        afficherVue('v_connexion', [
            'erreur' => 'Login ou mot de passe incorrect.',
            'login'  => $login,   // on réaffiche le login pour éviter de le retaper
        ], 'Connexion');
        break;

    case 'deconnexion':
        // Déconnexion en POST + jeton : un site externe ne peut pas déconnecter l'utilisateur
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            verifierJetonCsrf();
            deconnecter();
        }
        rediriger('connexion');

    case 'demandeConnexion':
    default:
        // Déjà connecté ? Inutile de réafficher le formulaire.
        if (estConnecte()) {
            rediriger('accueil');
        }
        afficherVue('v_connexion', ['erreur' => null, 'login' => ''], 'Connexion');
        break;
}
