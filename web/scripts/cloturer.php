<?php
/**
 * GSB Frais — UC6 Clôturer les fiches du mois (script système).
 *
 * Au début de la campagne de validation (le 10 du mois), passe à l'état CL
 * toutes les fiches du mois écoulé encore en CR (RG8). Les visiteurs ne
 * peuvent alors plus les modifier (RG9) et le comptable peut les valider (UC4).
 *
 * Utilisation, depuis le dossier web/ :
 *   php scripts/cloturer.php                  clôture le mois précédent
 *   php scripts/cloturer.php 202611           clôture novembre 2026
 *   php scripts/cloturer.php 202611 --simulation
 *                                             affiche ce qui serait fait, sans rien modifier
 *
 * En production, une tâche planifiée (cron) le lance automatiquement, par exemple
 * le 10 de chaque mois à 6 h :   0 6 10 * *  php /chemin/vers/web/scripts/cloturer.php
 *
 * Sécurité : ce fichier est HORS de public/, donc aucune URL ne permet de l'atteindre.
 * En plus, il refuse de s'exécuter s'il n'est pas lancé en ligne de commande.
 */

// ---------------------------------------------------------------------
// 0. Uniquement en ligne de commande (CLI), jamais depuis un navigateur
// ---------------------------------------------------------------------
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Ce script se lance uniquement en ligne de commande.');
}

// ---------------------------------------------------------------------
// 1. Chargement de la configuration et des fonctions (comme public/index.php)
// ---------------------------------------------------------------------
$fichierConfig = __DIR__ . '/../config/config.php';
if (!file_exists($fichierConfig)) {
    fwrite(STDERR, "Configuration manquante : copiez config/config.example.php en config/config.php.\n");
    exit(1);
}
require_once $fichierConfig;
require_once __DIR__ . '/../app/includes/fonctions.php';
require_once __DIR__ . '/../app/models/database.php';
require_once __DIR__ . '/../app/models/m_fichefrais.php';

date_default_timezone_set('Europe/Paris');

// ---------------------------------------------------------------------
// 2. Lecture des arguments : mois (facultatif) et option --simulation
//    $argv contient les mots tapés après "php" : [0] = nom du script, puis les arguments
// ---------------------------------------------------------------------
$arguments = array_slice($argv, 1);
$simulation = in_array('--simulation', $arguments, true);
$arguments = array_values(array_diff($arguments, ['--simulation']));

// Par défaut : le mois précédent (c'est lui qu'on clôture le 10)
$mois = $arguments[0] ?? date('Ym', strtotime('first day of last month'));

// Contrôles : format AAAAMM, mois entre 01 et 12, mois déjà terminé
if (!preg_match('/^\d{4}(0[1-9]|1[0-2])$/', $mois)) {
    fwrite(STDERR, "Mois invalide « $mois » : format attendu AAAAMM (ex : 202611).\n");
    exit(1);
}
if ($mois >= getMoisCourant()) {
    fwrite(STDERR, "Refusé : on ne clôture que les mois terminés (" . formatMois($mois) . " ne l'est pas).\n");
    exit(1);
}

// ---------------------------------------------------------------------
// 3. Clôture
// ---------------------------------------------------------------------
try {
    $fiches = getFichesEnCoursDuMois($mois);

    echo 'Clôture des fiches de ' . formatMois($mois) . ($simulation ? ' (SIMULATION : rien ne sera modifié)' : '') . "\n";
    echo str_repeat('-', 60) . "\n";

    if (empty($fiches)) {
        echo "Aucune fiche en cours de saisie pour ce mois : rien à faire.\n";
        exit(0);
    }

    foreach ($fiches as $fiche) {
        echo '  ' . $fiche['idVisiteur'] . '  ' . $fiche['prenom'] . ' ' . $fiche['nom'] . "\n";
    }

    if ($simulation) {
        echo count($fiches) . " fiche(s) seraient passées de CR à CL.\n";
        exit(0);
    }

    $nombre = cloturerFichesMois($mois);
    echo "$nombre fiche(s) clôturée(s) : état CR → CL, date de modification mise à jour.\n";
    exit(0);

} catch (PDOException $e) {
    // Erreur de base de données : message sur la sortie d'erreur, code de retour 1
    // (une tâche planifiée peut ainsi détecter l'échec)
    fwrite(STDERR, 'Erreur de base de données : ' . $e->getMessage() . "\n");
    exit(1);
}
