<?php
/**
 * Contrôleur "saisirFrais" — UC2 Renseigner la fiche de frais du mois.
 * Accessible au rôle 'visiteur' uniquement (vérifié dans public/index.php).
 *
 * Actions :
 *   (aucune)             GET  afficher la fiche du mois
 *   majForfait           POST enregistrer quantités et montants dépensés (frais forfaitisés)
 *   ajouterJustificatifs POST déposer un ou plusieurs justificatifs pour un type de frais
 *   supprimerJustificatif POST retirer un justificatif déposé
 *   majCommentaire       POST enregistrer le commentaire pour le service comptable
 *   ajouterHorsForfait   POST ajouter une ligne hors forfait
 *   supprimerHorsForfait POST supprimer une ligne hors forfait
 *
 * Schéma suivi pour chaque formulaire (pattern POST -> redirection -> GET) :
 *   - données valides  : on enregistre, message de succès, REDIRECTION vers l'affichage
 *     (actualiser la page ne renvoie pas le formulaire une 2e fois)
 *   - données invalides : on réaffiche directement la page avec les erreurs
 *     et les valeurs saisies (pour ne pas tout retaper)
 */

/** @var string $action  action demandée (?action=...), définie dans public/index.php avant le require de ce contrôleur */

// Le visiteur et le mois viennent de la SESSION et de l'HORLOGE du serveur,
// jamais du formulaire : impossible de saisir sur la fiche d'un autre ou d'un autre mois.
$idVisiteur = $_SESSION['idUtilisateur'];
$mois = getMoisCourant();

// Valeurs par défaut transmises à la vue
$erreursForfait = [];      // ['REP' => ['quantite' => '...', 'montant' => '...'], ...]
$erreursHorsForfait = [];  // ['date' => '...', 'libelle' => '...', 'montant' => '...']
$saisieForfait = null;     // ['quantites' => [...], 'montants' => [...]] à réafficher en cas d'erreur
$saisieCommentaire = null; // commentaire à réafficher en cas d'erreur
$erreurCommentaire = null;
$saisieHorsForfait = ['date' => '', 'libelle' => '', 'montant' => ''];

// ---------------------------------------------------------------------
// Traitement des formulaires (POST)
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Fichiers plus lourds que post_max_size (php.ini) : PHP vide alors $_POST ET $_FILES,
    // le jeton CSRF disparaît aussi. On l'explique plutôt que d'afficher « Formulaire expiré ».
    if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > tailleMaxPost()) {
        ajouterMessage('erreur', 'Envoi trop volumineux : déposez moins de fichiers à la fois (5 Mo maximum par fichier).');
        rediriger('saisirFrais');
    }
    verifierJetonCsrf();

    $fiche = getFicheFrais($idVisiteur, $mois);

    // RG9 : une fiche qui n'est plus "en cours de saisie" n'est plus modifiable
    if ($fiche && $fiche['idEtat'] !== 'CR') {
        ajouterMessage('erreur', 'Cette fiche est clôturée : elle ne peut plus être modifiée.');
        rediriger('saisirFrais');
    }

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
                creerFicheSiPremiereSaisie($idVisiteur, $mois, $fiche);
                majLignesFraisForfait($idVisiteur, $mois, $controle['lignes']);
                ajouterMessage('succes', 'Les frais forfaitisés ont été enregistrés.');
                rediriger('saisirFrais');
            }
            break;   // erreurs : on continue vers l'affichage

        case 'ajouterJustificatifs':
            // Type de frais : contrôle par liste blanche (les forfaits de la base)
            $idFrais = $_POST['idFrais'] ?? '';
            $typesFrais = array_column(getLignesFraisForfait($idVisiteur, $mois), 'id');
            $fichiers = listeFichiersEnvoyes($_FILES['justificatifs'] ?? null);

            if (!in_array($idFrais, $typesFrais, true)) {
                ajouterMessage('erreur', 'Choisissez le type de frais concerné par ce justificatif.');
            } elseif (empty($fichiers)) {
                ajouterMessage('erreur', 'Choisissez au moins un fichier (photo du ticket ou PDF).');
            } elseif (count($fichiers) > JUSTIFICATIF_NB_MAX) {
                ajouterMessage('erreur', 'Déposez au maximum ' . JUSTIFICATIF_NB_MAX . ' fichiers à la fois.');
            } else {
                creerFicheSiPremiereSaisie($idVisiteur, $mois, $fiche);
                $nbDeposes = 0;
                foreach ($fichiers as $fichier) {
                    $resultat = traiterJustificatif($fichier, $idVisiteur, $mois);
                    if (isset($resultat['erreur'])) {
                        ajouterMessage('erreur', $resultat['erreur']);
                        continue;   // les autres fichiers sont quand même traités
                    }
                    try {
                        ajouterJustificatif($idVisiteur, $mois, $idFrais, $resultat['fichier'], nomOrigineJustificatif($fichier['name']));
                    } catch (PDOException $e) {
                        supprimerFichierJustificatif($resultat['fichier']);   // pas de fichier orphelin si la base échoue
                        throw $e;
                    }
                    $nbDeposes++;
                }
                if ($nbDeposes > 0) {
                    ajouterMessage('succes', $nbDeposes > 1 ? "$nbDeposes justificatifs déposés." : 'Justificatif déposé.');
                }
            }
            rediriger('saisirFrais');

        case 'supprimerJustificatif':
            $idJustificatif = filter_var($_POST['idJustificatif'] ?? '', FILTER_VALIDATE_INT);
            $fichier = $idJustificatif !== false ? supprimerJustificatif($idJustificatif, $idVisiteur, $mois) : null;
            if ($fichier !== null) {
                supprimerFichierJustificatif($fichier);
                ajouterMessage('succes', 'Le justificatif a été retiré.');
            } else {
                ajouterMessage('erreur', 'Justificatif introuvable sur votre fiche du mois.');
            }
            rediriger('saisirFrais');

        case 'majCommentaire':
            $saisieCommentaire = trim((string) (is_string($_POST['commentaire'] ?? null) ? $_POST['commentaire'] : ''));
            if (mb_strlen($saisieCommentaire) > 500) {
                $erreurCommentaire = 'Le commentaire ne doit pas dépasser 500 caractères';
                break;
            }
            creerFicheSiPremiereSaisie($idVisiteur, $mois, $fiche);
            majCommentaire($idVisiteur, $mois, $saisieCommentaire !== '' ? $saisieCommentaire : null);
            ajouterMessage('succes', $saisieCommentaire !== '' ? 'Le commentaire a été enregistré.' : 'Le commentaire a été effacé.');
            rediriger('saisirFrais');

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
                $montant = montantVersSql($saisieHorsForfait['montant']);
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

// Récapitulatif : même calcul que RG12 / RG13 (surplus pas encore accepté = non compté)
$recap = recapitulerFiche($lignesForfait, $lignesHorsForfait);

afficherVue('v_saisirFrais', [
    'mois'               => $mois,
    'fiche'              => $fiche,
    'lignesForfait'      => $lignesForfait,
    'lignesHorsForfait'  => $lignesHorsForfait,
    'justificatifs'      => $fiche ? getJustificatifs($idVisiteur, $mois) : [],
    'recap'              => $recap,
    'erreursForfait'     => $erreursForfait,
    'erreursHorsForfait' => $erreursHorsForfait,
    'saisieForfait'      => $saisieForfait,
    'saisieHorsForfait'  => $saisieHorsForfait,
    'commentaire'        => $saisieCommentaire ?? ($fiche['commentaire'] ?? ''),
    'erreurCommentaire'  => $erreurCommentaire,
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
    } elseif (!estMontantValide($saisie['montant']) || (float) montantVersSql($saisie['montant']) <= 0) {
        $erreurs['montant'] = 'Valeur numérique attendue';
    }

    return $erreurs;
}
