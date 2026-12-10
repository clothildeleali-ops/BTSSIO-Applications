<?php
/**
 * Contrôleur "validerFrais" — UC4 Valider une fiche de frais.
 * Accessible au rôle 'comptable' uniquement (vérifié dans public/index.php).
 *
 * Paramètres : visiteur (matricule) et mois (AAAAMM), en GET pour l'affichage,
 * en champs cachés POST pour les actions.
 *
 * Actions (toutes en POST + jeton CSRF, et seulement si la fiche est à l'état CL) :
 *   majForfait            corriger quantités et montants dépensés (RG10 : non historisé)
 *   accepterSurplus       rembourser le dépassement de plafond d'un frais forfaitisé (RG13)
 *   refuserSurplus        ne rembourser que le plafond (décision par défaut)
 *   refuserHorsForfait    refuser une ligne hors forfait (RG4)
 *   retablirHorsForfait   annuler un refus fait par erreur
 *   reporterHorsForfait   reporter une ligne sur le mois suivant (RG5)
 *   valider               nombre de justificatifs + calcul RG12 + état VA
 *
 * Après chaque action réussie : redirection vers l'affichage de la même fiche
 * (schéma POST -> redirection -> GET, comme pour UC2).
 */

/** @var string $action  action demandée (?action=...), définie dans public/index.php avant le require de ce contrôleur */

$visiteurs = getVisiteurs();
$idsVisiteurs = array_column($visiteurs, 'id');
$moisDisponibles = getMoisAvecFiches();

// ---------------------------------------------------------------------
// 1. Visiteur et mois choisis (GET pour afficher, POST pour agir)
//    Contrôle par liste blanche : le visiteur doit exister et être un visiteur.
// ---------------------------------------------------------------------
$source = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
$idVisiteur = $source['visiteur'] ?? '';
$idVisiteur = in_array($idVisiteur, $idsVisiteurs, true) ? $idVisiteur : null;
$mois = $source['mois'] ?? '';
$mois = (is_string($mois) && preg_match('/^\d{4}(0[1-9]|1[0-2])$/', $mois)) ? $mois : null;

$parametresFiche = ['visiteur' => $idVisiteur, 'mois' => $mois];
$fiche = ($idVisiteur && $mois) ? getFicheFrais($idVisiteur, $mois) : false;

$erreursForfait = [];
$saisieForfait = null;

// ---------------------------------------------------------------------
// 2. Actions (POST)
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifierJetonCsrf();

    if (!$fiche) {
        ajouterMessage('erreur', 'Pas de fiche de frais pour ce visiteur ce mois.');
        rediriger('validerFrais');
    }
    // Précondition de UC4 : seule une fiche clôturée se valide ou se corrige
    if ($fiche['idEtat'] !== 'CL') {
        ajouterMessage('erreur', 'Cette fiche n\'est pas à l\'état « Saisie clôturée » : elle ne peut pas être modifiée.');
        rediriger('validerFrais', '', $parametresFiche);
    }

    $idLigne = filter_var($_POST['idLigne'] ?? '', FILTER_VALIDATE_INT);

    switch ($action) {

        case 'majForfait':
            $saisieForfait = ['quantites' => $_POST['quantites'] ?? [], 'montants' => $_POST['montants'] ?? []];
            $controle = controlerLignesForfait(
                getLignesFraisForfait($idVisiteur, $mois),
                $saisieForfait['quantites'],
                $saisieForfait['montants']
            );
            $erreursForfait = $controle['erreurs'];
            if (empty($erreursForfait)) {
                majLignesFraisForfait($idVisiteur, $mois, $controle['lignes']);
                ajouterMessage('succes', 'Correction enregistrée.');
                rediriger('validerFrais', '', $parametresFiche);
            }
            break;   // erreurs : on réaffiche la page avec les valeurs saisies

        case 'accepterSurplus':
        case 'refuserSurplus':
            $accepter = $action === 'accepterSurplus';
            $idFrais = $_POST['idFrais'] ?? '';
            if (is_string($idFrais) && changerSurplus($idFrais, $idVisiteur, $mois, $accepter)) {
                ajouterMessage('succes', $accepter
                    ? 'Dépassement accepté : le montant dépensé sera remboursé en totalité.'
                    : 'Dépassement refusé : seul le plafond sera remboursé.');
            } else {
                ajouterMessage('erreur', 'Frais introuvable sur cette fiche.');
            }
            rediriger('validerFrais', '', $parametresFiche);

        case 'refuserHorsForfait':
        case 'retablirHorsForfait':
            $refuser = $action === 'refuserHorsForfait';
            if ($idLigne !== false && changerRefusHorsForfait($idLigne, $idVisiteur, $mois, $refuser)) {
                ajouterMessage('succes', $refuser ? 'Frais refusé.' : 'Refus annulé : le frais est de nouveau retenu.');
            } else {
                ajouterMessage('erreur', 'Ligne introuvable sur cette fiche.');
            }
            rediriger('validerFrais', '', $parametresFiche);

        case 'reporterHorsForfait':
            $erreur = $idLigne === false ? 'Ligne introuvable sur cette fiche.' : reporterHorsForfait($idLigne, $idVisiteur, $mois);
            if ($erreur === null) {
                ajouterMessage('succes', 'Frais reporté sur la fiche ' . deMois(moisSuivant($mois)) . '.');
            } else {
                ajouterMessage('erreur', $erreur);
            }
            rediriger('validerFrais', '', $parametresFiche);

        case 'valider':
            $nb = trim((string) ($_POST['nbJustificatifs'] ?? ''));
            if (!estEntierPositif($nb, 3)) {
                ajouterMessage('erreur', 'Nombre de justificatifs : valeur numérique attendue.');
            } elseif (validerFiche($idVisiteur, $mois, (int) $nb, $_SESSION['idUtilisateur'])) {
                $ficheValidee = getFicheFrais($idVisiteur, $mois);
                ajouterMessage('succes', 'Fiche validée et mise en paiement : ' . formatMontant($ficheValidee['montantValide']) . '.');
            } else {
                ajouterMessage('erreur', 'La fiche n\'a pas pu être validée (elle a peut-être déjà été validée).');
            }
            rediriger('validerFrais', '', $parametresFiche);

        default:
            rediriger('validerFrais', '', $parametresFiche);
    }
}

// ---------------------------------------------------------------------
// 3. Affichage
// ---------------------------------------------------------------------
$lignesForfait = $fiche ? getLignesFraisForfait($idVisiteur, $mois) : [];
$lignesHorsForfait = $fiche ? getLignesHorsForfait($idVisiteur, $mois) : [];

// Récapitulatif (même calcul que RG12, détaillé pour l'affichage ; partagé avec UC5)
$recap = recapitulerFiche($lignesForfait, $lignesHorsForfait);

// Nom du visiteur choisi, pour l'en-tête de la fiche
$visiteurChoisi = null;
foreach ($visiteurs as $v) {
    if ($v['id'] === $idVisiteur) {
        $visiteurChoisi = $v;
    }
}

afficherVue('v_validerFrais', [
    'visiteurs'         => $visiteurs,
    'moisDisponibles'   => $moisDisponibles,
    'idVisiteur'        => $idVisiteur,
    'mois'              => $mois,
    'visiteurChoisi'    => $visiteurChoisi,
    'fiche'             => $fiche,
    'lignesForfait'     => $lignesForfait,
    'lignesHorsForfait' => $lignesHorsForfait,
    'recap'             => $recap,
    'justificatifs'     => $fiche ? getJustificatifs($idVisiteur, $mois) : [],
    'nbDeposes'         => $fiche ? compterJustificatifs($idVisiteur, $mois) : 0,
    'erreursForfait'    => $erreursForfait,
    'saisieForfait'     => $saisieForfait,
    'modifiable'        => $fiche && $fiche['idEtat'] === 'CL',
    'fichesAValider'    => getFichesParEtat('CL'),
    'moisSuivant'       => $mois ? moisSuivant($mois) : null,
], 'Valider les fiches');
