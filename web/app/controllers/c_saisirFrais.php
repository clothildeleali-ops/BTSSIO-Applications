<?php
/**
 * Contrôleur "saisirFrais" — UC2 Renseigner la fiche de frais du mois.
 * Accessible au rôle 'visiteur' uniquement (vérifié dans public/index.php).
 *
 * Actions :
 *   (aucune)             GET  afficher la fiche du mois
 *   majForfait           POST enregistrer les quantités forfaitisées
 *   ajouterHorsForfait   POST ajouter une ligne hors forfait
 *   supprimerHorsForfait POST supprimer une ligne hors forfait
 *
 * Schéma suivi pour chaque formulaire (pattern POST -> redirection -> GET) :
 *   - données valides  : on enregistre, message de succès, REDIRECTION vers l'affichage
 *     (actualiser la page ne renvoie pas le formulaire une 2e fois)
 *   - données invalides : on réaffiche directement la page avec les erreurs
 *     et les valeurs saisies (pour ne pas tout retaper)
 */

// Le visiteur et le mois viennent de la SESSION et de l'HORLOGE du serveur,
// jamais du formulaire : impossible de saisir sur la fiche d'un autre ou d'un autre mois.
$idVisiteur = $_SESSION['idUtilisateur'];
$mois = getMoisCourant();

// Valeurs par défaut transmises à la vue
$erreursForfait = [];      // ['ETP' => 'Valeur numérique attendue', ...]
$erreursHorsForfait = [];  // ['date' => '...', 'libelle' => '...', 'montant' => '...']
$saisieForfait = null;     // quantités saisies à réafficher en cas d'erreur
$saisieHorsForfait = ['date' => '', 'libelle' => '', 'montant' => ''];

// ---------------------------------------------------------------------
// Traitement des formulaires (POST)
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifierJetonCsrf();

    $fiche = getFicheFrais($idVisiteur, $mois);

    // RG9 : une fiche qui n'est plus "en cours de saisie" n'est plus modifiable
    if ($fiche && $fiche['idEtat'] !== 'CR') {
        ajouterMessage('erreur', 'Cette fiche est clôturée : elle ne peut plus être modifiée.');
        rediriger('saisirFrais');
    }

    switch ($action) {

        case 'majForfait':
            $saisieForfait = $_POST['quantites'] ?? [];
            if (!is_array($saisieForfait)) {
                $saisieForfait = [];
            }

            // On parcourt les forfaits DE LA BASE (pas ceux envoyés par le formulaire) :
            // un champ ajouté à la main dans le HTML serait simplement ignoré.
            $quantites = [];
            foreach (getLignesFraisForfait($idVisiteur, $mois) as $forfait) {
                $valeur = trim((string) ($saisieForfait[$forfait['id']] ?? ''));
                if (!estEntierPositif($valeur)) {
                    $erreursForfait[$forfait['id']] = 'Valeur numérique attendue';
                } else {
                    $quantites[$forfait['id']] = (int) $valeur;
                }
            }

            if (empty($erreursForfait)) {
                creerFicheSiPremiereSaisie($idVisiteur, $mois, $fiche);
                majLignesFraisForfait($idVisiteur, $mois, $quantites);
                ajouterMessage('succes', 'Les quantités ont été enregistrées.');
                rediriger('saisirFrais');
            }
            break;   // erreurs : on continue vers l'affichage

        case 'ajouterHorsForfait':
            $saisieHorsForfait = [
                'date'    => trim((string) ($_POST['date'] ?? '')),
                'libelle' => trim((string) ($_POST['libelle'] ?? '')),
                'montant' => trim((string) ($_POST['montant'] ?? '')),
            ];
            $erreursHorsForfait = controlerHorsForfait($saisieHorsForfait);

            if (empty($erreursHorsForfait)) {
                creerFicheSiPremiereSaisie($idVisiteur, $mois, $fiche);
                // "12,50" -> "12.50" : MySQL attend un point décimal
                $montant = str_replace(',', '.', $saisieHorsForfait['montant']);
                ajouterHorsForfait($idVisiteur, $mois, $saisieHorsForfait['date'], $saisieHorsForfait['libelle'], $montant);
                ajouterMessage('succes', 'La ligne hors forfait a été ajoutée.');
                rediriger('saisirFrais');
            }
            break;

        case 'supprimerHorsForfait':
            $idLigne = filter_var($_POST['idLigne'] ?? '', FILTER_VALIDATE_INT);
            if ($idLigne !== false && supprimerHorsForfait($idLigne, $idVisiteur, $mois)) {
                ajouterMessage('succes', 'La ligne hors forfait a été supprimée.');
            } else {
                ajouterMessage('erreur', 'Ligne introuvable sur votre fiche du mois.');
            }
            rediriger('saisirFrais');

        default:
            rediriger('saisirFrais');
    }
}

// ---------------------------------------------------------------------
// Affichage (GET, ou POST avec erreurs)
// ---------------------------------------------------------------------
$fiche = getFicheFrais($idVisiteur, $mois);
$lignesForfait = getLignesFraisForfait($idVisiteur, $mois);
$lignesHorsForfait = getLignesHorsForfait($idVisiteur, $mois);

// Récapitulatif : total provisoire = forfaits + hors forfait non refusés (même calcul que RG12)
$totalForfait = 0;
foreach ($lignesForfait as $ligne) {
    $totalForfait += $ligne['quantite'] * $ligne['montant'];
}
$totalHorsForfait = 0;
foreach ($lignesHorsForfait as $ligne) {
    if (!$ligne['refuse']) {
        $totalHorsForfait += $ligne['montant'];
    }
}

afficherVue('v_saisirFrais', [
    'mois'               => $mois,
    'fiche'              => $fiche,
    'lignesForfait'      => $lignesForfait,
    'lignesHorsForfait'  => $lignesHorsForfait,
    'totalForfait'       => $totalForfait,
    'totalHorsForfait'   => $totalHorsForfait,
    'erreursForfait'     => $erreursForfait,
    'erreursHorsForfait' => $erreursHorsForfait,
    'saisieForfait'      => $saisieForfait,
    'saisieHorsForfait'  => $saisieHorsForfait,
    'modifiable'         => !$fiche || $fiche['idEtat'] === 'CR',
], 'Saisir mes frais');


// =====================================================================
// Fonctions propres à ce contrôleur
// =====================================================================

/**
 * RG7 : si c'est la première saisie du mois, on crée la fiche
 * (ce qui clôture aussi la fiche précédente).
 */
function creerFicheSiPremiereSaisie(string $idVisiteur, string $mois, array|false $fiche): void
{
    if ($fiche === false) {
        creerNouvelleFiche($idVisiteur, $mois);
    }
}

/** "0", "12", "640" => true ; "", "-3", "2.5", "abc" => false */
function estEntierPositif(string $valeur): bool
{
    // ctype_digit : uniquement des chiffres ; strlen <= 6 : évite les nombres absurdes
    return $valeur !== '' && ctype_digit($valeur) && strlen($valeur) <= 6;
}

/**
 * Contrôles d'une ligne hors forfait, avec les messages du cahier des charges (UC2).
 * @return array  les erreurs par champ (vide si tout est correct)
 */
function controlerHorsForfait(array $saisie): array
{
    $erreurs = [];

    // --- Date (RG2) ---
    if ($saisie['date'] === '') {
        $erreurs['date'] = 'Le champ date doit être renseigné';
    } else {
        // Le champ <input type="date"> envoie AAAA-MM-JJ. createFromFormat + la
        // comparaison avec format() refuse aussi les dates impossibles (31/02).
        $date = DateTime::createFromFormat('!Y-m-d', $saisie['date']);
        if ($date === false || $date->format('Y-m-d') !== $saisie['date']) {
            $erreurs['date'] = "La date d'engagement doit être valide";
        } elseif ($date < new DateTime('-1 year midnight')) {
            $erreurs['date'] = "La date d'engagement doit se situer dans l'année écoulée";
        } elseif ($date > new DateTime('today')) {
            $erreurs['date'] = "La date d'engagement ne peut pas être dans le futur";
        }
    }

    // --- Libellé (RG1 : 100 caractères max) ---
    if ($saisie['libelle'] === '') {
        $erreurs['libelle'] = 'Le champ libellé doit être renseigné';
    } elseif (mb_strlen($saisie['libelle']) > 100) {
        $erreurs['libelle'] = 'Le libellé ne doit pas dépasser 100 caractères';
    }

    // --- Montant : nombre positif, 2 décimales max, virgule ou point acceptés ---
    if ($saisie['montant'] === '') {
        $erreurs['montant'] = 'Le champ montant doit être renseigné';
    } elseif (!preg_match('/^\d{1,8}([.,]\d{1,2})?$/', $saisie['montant'])
              || (float) str_replace(',', '.', $saisie['montant']) <= 0) {
        $erreurs['montant'] = 'Valeur numérique attendue';
    }

    return $erreurs;
}
