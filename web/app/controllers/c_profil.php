<?php
/**
 * Contrôleur "profil" — page « Mon profil » : identité et photo de profil.
 * Accessible à tous les utilisateurs connectés (vérifié dans public/index.php).
 * Chacun ne gère que SA photo : l'identifiant vient toujours de la session.
 *
 * Actions (POST + jeton CSRF) :
 *   changerPhoto    envoi d'une nouvelle photo (remplace l'ancienne)
 *   supprimerPhoto  retour aux initiales
 */

/** @var string $action  action demandée (?action=...), définie dans public/index.php */

$idUtilisateur = $_SESSION['idUtilisateur'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Fichier plus lourd que post_max_size (php.ini) : PHP vide alors $_POST ET $_FILES,
    // le jeton CSRF disparaît aussi. On l'explique plutôt que d'afficher « Formulaire expiré ».
    if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > tailleMaxPost()) {
        ajouterMessage('erreur', 'La photo ne doit pas dépasser 2 Mo.');
        rediriger('profil');
    }
    verifierJetonCsrf();
    $anciennePhoto = getPhotoUtilisateur($idUtilisateur);

    switch ($action) {
        case 'changerPhoto':
            $resultat = traiterPhotoProfil($_FILES['photo'] ?? [], $idUtilisateur);
            if (isset($resultat['erreur'])) {
                ajouterMessage('erreur', $resultat['erreur']);
                rediriger('profil');
            }
            try {
                majPhotoUtilisateur($idUtilisateur, $resultat['fichier']);
            } catch (PDOException $e) {
                supprimerFichierPhoto($resultat['fichier']);   // pas de fichier orphelin si la base échoue
                throw $e;
            }
            supprimerFichierPhoto($anciennePhoto);
            $_SESSION['photo'] = $resultat['fichier'];          // affichage immédiat dans le menu
            ajouterMessage('succes', 'Photo de profil enregistrée.');
            rediriger('profil');

        case 'supprimerPhoto':
            if ($anciennePhoto !== null) {
                majPhotoUtilisateur($idUtilisateur, null);
                supprimerFichierPhoto($anciennePhoto);
                ajouterMessage('succes', 'Photo de profil supprimée.');
            }
            $_SESSION['photo'] = null;
            rediriger('profil');

        default:
            rediriger('profil');
    }
}

afficherVue('v_profil', ['utilisateur' => getUtilisateurParId($idUtilisateur)], 'Mon profil');
