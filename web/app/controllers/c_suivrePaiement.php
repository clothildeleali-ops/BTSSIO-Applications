<?php
/**
 * Contrôleur "suivrePaiement" — UC5 Suivre le paiement des fiches.
 * Accessible aux rôles 'comptable' et 'admin' (vérifié dans public/index.php).
 *
 * GET  ?uc=suivrePaiement[&etat=RB][&visiteur=a131&mois=202610]
 *        liste des fiches validées (VA, par défaut) ou remboursées (RB)
 *        + détail de la fiche sélectionnée (la première de la liste si aucune)
 * POST ?uc=suivrePaiement&action=rembourser   (jeton CSRF + visiteur + mois en champs cachés)
 *        la fiche passe de VA à RB et sa date est mise à jour (RG11)
 *
 * Le cycle de vie n'a pas de retour arrière : une fiche RB ne redevient jamais VA,
 * et seule une fiche VA peut être marquée remboursée.
 */

/** @var string $action  action demandée (?action=...), définie dans public/index.php */

// Visiteurs indexés par matricule : sert de liste blanche ET à afficher le nom
$visiteurs = array_column(getVisiteurs(), null, 'id');

// ---------------------------------------------------------------------
// 1. Paramètres (liste blanche / expression régulière, comme en UC4)
// ---------------------------------------------------------------------
$etat = $_GET['etat'] ?? 'VA';
$etat = in_array($etat, ['VA', 'RB'], true) ? $etat : 'VA';   // seulement les 2 états de UC5

$source = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
$idVisiteur = $source['visiteur'] ?? '';
$idVisiteur = (is_string($idVisiteur) && isset($visiteurs[$idVisiteur])) ? $idVisiteur : null;
$mois = $source['mois'] ?? '';
$mois = (is_string($mois) && preg_match('/^\d{4}(0[1-9]|1[0-2])$/', $mois)) ? $mois : null;

// ---------------------------------------------------------------------
// 2. Action (POST) : marquer comme remboursée
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifierJetonCsrf();

    if ($action === 'rembourser' && $idVisiteur && $mois && rembourserFiche($idVisiteur, $mois)) {
        $v = $visiteurs[$idVisiteur];
        ajouterMessage('succes', 'Fiche de ' . $v['nom'] . ' ' . $v['prenom']
            . ' (' . mb_strtolower(formatMois($mois)) . ') marquée comme remboursée le ' . date('d/m/Y') . '.');
    } else {
        // Fiche inexistante, pas encore validée, ou déjà remboursée (double clic, autre onglet…)
        ajouterMessage('erreur', 'Cette fiche n\'est pas à l\'état « Validée et mise en paiement » : '
            . 'elle ne peut pas être marquée comme remboursée.');
    }
    // POST -> redirection -> GET : actualiser la page ne renvoie pas le formulaire
    rediriger('suivrePaiement');
}

// ---------------------------------------------------------------------
// 3. Affichage : liste de l'onglet + fiche sélectionnée
// ---------------------------------------------------------------------
$fiches = getFichesPaiement($etat);

// La fiche affichée doit faire partie de la liste de l'onglet :
// impossible d'ouvrir par l'URL une fiche CR ou CL dans cette page.
$ficheChoisie = null;
foreach ($fiches as $f) {
    if ($f['idVisiteur'] === $idVisiteur && $f['mois'] === $mois) {
        $ficheChoisie = $f;
    }
}
$selectionDemandee = isset($_GET['visiteur']) || isset($_GET['mois']);
$selectionIntrouvable = $selectionDemandee && $ficheChoisie === null;
$ficheChoisie ??= $fiches[0] ?? null;   // par défaut : la première de la liste (comme la maquette)

$recap = null;
if ($ficheChoisie) {
    $recap = recapitulerFiche(
        getLignesFraisForfait($ficheChoisie['idVisiteur'], $ficheChoisie['mois']),
        getLignesHorsForfait($ficheChoisie['idVisiteur'], $ficheChoisie['mois'])
    );
}

afficherVue('v_suivrePaiement', [
    'etat'                 => $etat,
    'fiches'               => $fiches,
    'compteurs'            => getNbFichesParEtat(),
    'ficheChoisie'         => $ficheChoisie,
    'selectionIntrouvable' => $selectionIntrouvable,
    'recap'                => $recap,
], 'Suivi des paiements');
