<?php
/**
 * Configuration de l'application GSB Frais — MODÈLE.
 *
 * 1. Copier ce fichier en config/config.php
 * 2. Renseigner vos identifiants MySQL locaux.
 *
 * config.php est listé dans .gitignore : vos mots de passe ne partent jamais sur GitHub.
 * (Même principe que config/database.php dans le TP12, mais séparé du code.)
 */

// --- Base de données -------------------------------------------------
define('DB_HOST', 'localhost');
define('DB_PORT', '3306');       // MAMP : souvent 8889
define('DB_NAME', 'gsb_frais');
define('DB_USER', 'root');
define('DB_PASS', '');           // MAMP : 'root' ; XAMPP/WAMP : vide

// --- Application -----------------------------------------------------
// true en local pour voir les erreurs PHP ; TOUJOURS false en production.
define('APP_DEBUG', true);
