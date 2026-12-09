<?php
/**
 * Contrôleur "gererUtilisateurs" — liste des comptes utilisateurs, avec leur photo
 * (rôle admin uniquement, vérifié dans public/index.php).
 *
 * Page en lecture seule (GET). La création d'un compte est une page à part :
 * voir c_creerUtilisateur.php.
 */

afficherVue('v_gererUtilisateurs', [
    'utilisateurs' => getUtilisateurs(),
    'compteurs'    => compterUtilisateursParRole(),
], 'Utilisateurs');
