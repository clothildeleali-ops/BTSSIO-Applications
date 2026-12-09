<?php
/**
 * Connexion à la base de données avec PDO.
 *
 * Reprend le fichier config/database.php du TP12, avec une différence :
 * la connexion est créée UNE SEULE FOIS puis réutilisée (variable static).
 * Tous les modèles appellent getPdo() au lieu de recréer une connexion.
 */

function getPdo(): PDO
{
    // "static" : la variable garde sa valeur entre deux appels de la fonction.
    static $pdo = null;

    if ($pdo === null) {
        // DSN = chaîne qui indique à PDO le serveur, le port, la base et l'encodage
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // erreur SQL => exception
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // résultats en tableaux associatifs
            PDO::ATTR_EMULATE_PREPARES   => false,                  // vraies requêtes préparées
        ];

        // Si la connexion échoue, PDO lance une PDOException :
        // elle est attrapée dans public/index.php qui affiche un message générique.
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    }

    return $pdo;
}
