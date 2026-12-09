<?php
/**
 * Contrôleur "gererUtilisateurs" — gestion des comptes (rôle admin uniquement,
 * vérifié dans public/index.php).
 *
 * C'est la version GSB du register.php / register_process.php du TP12 :
 * l'inscription n'est pas publique, seul un administrateur crée les comptes
 * et choisit leur rôle.
 *
 * Actions :
 *   (aucune)  GET   liste des comptes + formulaire de création
 *   creer     POST  contrôle puis création du compte (mot de passe haché)
 */

/** @var string $action  action demandée (?action=...), définie dans public/index.php avant le require de ce contrôleur */

$champsVides = ['id' => '', 'nom' => '', 'prenom' => '', 'login' => '', 'role' => 'visiteur',
                'adresse' => '', 'cp' => '', 'ville' => '', 'dateEmbauche' => ''];
$saisie = $champsVides;
$erreurs = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'creer') {
    verifierJetonCsrf();

    // trim() sur les champs texte, PAS sur les mots de passe (TP11) ;
    // matricule et login en minuscules pour éviter les doublons A131 / a131
    foreach ($champsVides as $champ => $defaut) {
        $saisie[$champ] = trim((string) ($_POST[$champ] ?? $defaut));
    }
    $saisie['id'] = mb_strtolower($saisie['id']);
    $saisie['login'] = mb_strtolower($saisie['login']);
    $saisie['mdp'] = (string) ($_POST['mdp'] ?? '');
    $saisie['confirmation'] = (string) ($_POST['confirmation'] ?? '');

    $erreurs = controlerNouvelUtilisateur($saisie);

    if (empty($erreurs)) {
        creerUtilisateur($saisie);
        ajouterMessage('succes', 'Compte créé : ' . $saisie['prenom'] . ' ' . $saisie['nom']
            . ' (' . libelleRole($saisie['role']) . ', login ' . $saisie['login'] . ').');
        rediriger('gererUtilisateurs');
    }
    // Erreurs : on réaffiche le formulaire avec les valeurs saisies (jamais les mots de passe)
}

afficherVue('v_gererUtilisateurs', [
    'utilisateurs' => getUtilisateurs(),
    'compteurs'    => compterUtilisateursParRole(),
    'saisie'       => $saisie,
    'erreurs'      => $erreurs,
], 'Utilisateurs');
