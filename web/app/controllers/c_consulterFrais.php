<?php
/**
 * Contrôleur "consulterFrais" — UC3 Consulter mes fiches de frais.
 * Accessible au rôle 'visiteur' uniquement (vérifié dans public/index.php).
 * Lecture seule : aucune modification de la base, donc uniquement du GET.
 *
 * Paramètres d'URL (tous facultatifs) :
 *   mois  = AAAAMM   fiche à afficher (par défaut : la plus récente)
 *   annee = AAAA     filtre la liste des mois
 *   etat  = CR|CL|VA|RB  filtre la liste des mois
 *
 * Sécurité : TOUTES les requêtes utilisent l'id du visiteur EN SESSION.
 * Taper ?mois=202610 affiche SA fiche d'octobre, jamais celle d'un autre.
 */

$idVisiteur = $_SESSION['idUtilisateur'];

// UC3 : fiches disponibles depuis le début de l'année civile précédente
$anneeEnCours = (int) date('Y');
$moisMin = ($anneeEnCours - 1) . '01';            // ex : 202501
$anneesPossibles = [(string) $anneeEnCours, (string) ($anneeEnCours - 1)];
$etatsPossibles = ['CR', 'CL', 'VA', 'RB'];

// ---------------------------------------------------------------------
// 1. Lecture et contrôle des paramètres d'URL
//    Une valeur inattendue est simplement ignorée (liste blanche).
// ---------------------------------------------------------------------
$filtreAnnee = $_GET['annee'] ?? '';
$filtreAnnee = in_array($filtreAnnee, $anneesPossibles, true) ? $filtreAnnee : null;

$filtreEtat = $_GET['etat'] ?? '';
$filtreEtat = in_array($filtreEtat, $etatsPossibles, true) ? $filtreEtat : null;

$moisDemande = $_GET['mois'] ?? '';
$moisDemande = (is_string($moisDemande) && preg_match('/^\d{6}$/', $moisDemande)) ? $moisDemande : null;

// ---------------------------------------------------------------------
// 2. Liste des mois (colonne de gauche)
// ---------------------------------------------------------------------
$listeMois = getMoisDisponibles($idVisiteur, $moisMin, $filtreAnnee, $filtreEtat);

// ---------------------------------------------------------------------
// 3. Fiche à afficher : celle demandée, sinon la première de la liste
// ---------------------------------------------------------------------
$moisAffiche = $moisDemande ?? ($listeMois[0]['mois'] ?? null);
$fiche = false;

if ($moisAffiche !== null && $moisAffiche >= $moisMin) {
    $fiche = getFicheFrais($idVisiteur, $moisAffiche);
}

$lignesForfait = [];
$lignesHorsForfait = [];
$justificatifs = [];
$total = 0.0;

if ($fiche) {
    $lignesForfait = getLignesFraisForfait($idVisiteur, $moisAffiche);
    $lignesHorsForfait = getLignesHorsForfait($idVisiteur, $moisAffiche);
    $justificatifs = getJustificatifs($idVisiteur, $moisAffiche);
    // Fiche validée : montant figé en base. Sinon : total provisoire calculé (RG12).
    $total = $fiche['montantValide'] !== null
        ? (float) $fiche['montantValide']
        : calculerTotalFiche($idVisiteur, $moisAffiche);
}

afficherVue('v_consulterFrais', [
    'listeMois'         => $listeMois,
    'moisAffiche'       => $moisAffiche,
    'moisDemande'       => $moisDemande,
    'fiche'             => $fiche,
    'lignesForfait'     => $lignesForfait,
    'lignesHorsForfait' => $lignesHorsForfait,
    'justificatifs'     => $justificatifs,
    'total'             => $total,
    'filtreAnnee'       => $filtreAnnee,
    'filtreEtat'        => $filtreEtat,
    'anneesPossibles'   => $anneesPossibles,
    'etatsPossibles'    => $etatsPossibles,
    'moisMin'           => $moisMin,
    // Seule la fiche du mois courant encore en saisie est modifiable (RG9)
    'modifiable'        => $fiche && $moisAffiche === getMoisCourant() && $fiche['idEtat'] === 'CR',
], 'Mes fiches');
