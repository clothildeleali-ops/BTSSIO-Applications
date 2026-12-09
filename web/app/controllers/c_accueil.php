<?php
/**
 * Contrôleur "accueil" — page d'arrivée après connexion.
 * Équivalent du welcome.php des TP : le contenu dépend du rôle en session.
 * (Le contrôle "connecté + rôle autorisé" a déjà été fait par public/index.php.)
 */

if (estComptable()) {
    // Accueil comptable : compteurs par état + fiches clôturées à valider
    afficherVue('v_accueilComptable', [
        'compteurs'      => getNbFichesParEtat(),
        'fichesAValider' => getFichesParEtat('CL'),
    ], 'Accueil comptable');
} else {
    // Accueil visiteur. On passe l'id de la SESSION, jamais un id venant
    // de l'URL : un visiteur ne voit que SES fiches.
    $idVisiteur = $_SESSION['idUtilisateur'];
    $moisCourant = getMoisCourant();
    $ficheDuMois = getFicheFrais($idVisiteur, $moisCourant);   // false si pas encore créée

    afficherVue('v_accueilVisiteur', [
        'moisCourant'       => $moisCourant,
        'ficheDuMois'       => $ficheDuMois,
        'totalDuMois'       => $ficheDuMois ? calculerTotalFiche($idVisiteur, $moisCourant) : 0.0,
        'synthese'          => getSyntheseVisiteur($idVisiteur, date('Y')),
        'dernierRembours'   => getDernierRemboursement($idVisiteur),
        'fiches'            => getDernieresFiches($idVisiteur, 4),
        // Le rappel des factures n'a de sens qu'avant le 10 (date limite d'envoi, RG3)
        'afficherRappel'    => (int) date('j') <= 10,
    ], 'Accueil');
}
