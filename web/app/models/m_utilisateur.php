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

// =====================================================================
// Gestion des comptes (rôle admin)
// =====================================================================

/** Tous les utilisateurs (sans le hachage du mot de passe), triés par rôle puis par nom. */
function getUtilisateurs(): array
{
    return getPdo()->query(
        "SELECT id, nom, prenom, login, role, ville, dateEmbauche
         FROM utilisateur
         ORDER BY FIELD(role, 'admin', 'comptable', 'visiteur'), nom, prenom"
    )->fetchAll();
}

/** Nombre de comptes par rôle, ex : ['visiteur' => 8, 'comptable' => 1, 'admin' => 1]. */
function compterUtilisateursParRole(): array
{
    $resultat = getPdo()->query('SELECT role, COUNT(*) AS nb FROM utilisateur GROUP BY role');
    $compteurs = ['visiteur' => 0, 'comptable' => 0, 'admin' => 0];
    foreach ($resultat->fetchAll() as $ligne) {
        $compteurs[$ligne['role']] = (int) $ligne['nb'];
    }
    return $compteurs;
}

/** true si ce matricule ou ce login est déjà utilisé (la base l'interdit aussi : clé primaire et UNIQUE). */
function matriculeExiste(string $id): bool
{
    $requete = getPdo()->prepare('SELECT COUNT(*) FROM utilisateur WHERE id = ?');
    $requete->execute([$id]);
    return (int) $requete->fetchColumn() > 0;
}

function loginExiste(string $login): bool
{
    $requete = getPdo()->prepare('SELECT COUNT(*) FROM utilisateur WHERE login = ?');
    $requete->execute([$login]);
    return (int) $requete->fetchColumn() > 0;
}

/**
 * Crée un compte. Le mot de passe est reçu EN CLAIR et haché ici avec password_hash() :
 * c'est le seul endroit du code qui écrit un mot de passe en base (TP11/TP12).
 * $donnees : id, nom, prenom, login, mdp, role, adresse, cp, ville, dateEmbauche (déjà contrôlés)
 */
function creerUtilisateur(array $donnees): void
{
    $requete = getPdo()->prepare(
        'INSERT INTO utilisateur (id, nom, prenom, login, mdp, adresse, cp, ville, dateEmbauche, role)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $requete->execute([
        $donnees['id'],
        $donnees['nom'],
        $donnees['prenom'],
        $donnees['login'],
        password_hash($donnees['mdp'], PASSWORD_DEFAULT),
        $donnees['adresse'] !== '' ? $donnees['adresse'] : null,   // champ facultatif : NULL plutôt que ''
        $donnees['cp'] !== '' ? $donnees['cp'] : null,
        $donnees['ville'] !== '' ? $donnees['ville'] : null,
        $donnees['dateEmbauche'] !== '' ? $donnees['dateEmbauche'] : null,
        $donnees['role'],
    ]);
}

/**
 * Remplace le mot de passe d'un compte (reçu en clair, haché ici).
 * @return bool  true si le compte existe et a été mis à jour
 */
function majMotDePasse(string $login, string $mdp): bool
{
    $requete = getPdo()->prepare('UPDATE utilisateur SET mdp = ? WHERE login = ?');
    $requete->execute([password_hash($mdp, PASSWORD_DEFAULT), $login]);
    return $requete->rowCount() === 1;
}
