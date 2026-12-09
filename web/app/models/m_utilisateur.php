<?php
/**
 * Modèle "utilisateur" : toutes les requêtes SQL sur la table utilisateur.
 * Règle du projet : AUCUNE requête SQL ailleurs que dans app/models/.
 */

/**
 * Cherche un utilisateur par son login.
 * Équivalent du SELECT ... WHERE email = ? du TP12 (étape 3.3).
 *
 * @return array|false  la ligne trouvée, ou false si le login n'existe pas
 */
function getUtilisateurParLogin(string $login): array|false
{
    // Requête préparée : le "?" est remplacé par PDO de façon sûre (pas d'injection SQL)
    $requete = getPdo()->prepare(
        'SELECT id, nom, prenom, login, mdp, role
         FROM utilisateur
         WHERE login = ?'
    );
    $requete->execute([$login]);

    return $requete->fetch();
}
