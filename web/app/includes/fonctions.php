<?php
/**
 * Fonctions utilitaires communes à toute l'application.
 */

/**
 * Échappe une valeur avant de l'afficher dans du HTML (protection XSS).
 * Raccourci de htmlspecialchars() vu aux TP08/11/12 : à utiliser sur
 * TOUTE donnée affichée qui vient de la base ou de l'utilisateur.
 */
function e(mixed $valeur): string
{
    return htmlspecialchars((string) $valeur, ENT_QUOTES, 'UTF-8');
}

/**
 * Construit une URL interne : url('accueil') => index.php?uc=accueil
 */
function url(string $uc, string $action = '', array $parametres = []): string
{
    $parametres = ['uc' => $uc] + ($action !== '' ? ['action' => $action] : []) + $parametres;
    return 'index.php?' . http_build_query($parametres);
}

/**
 * Redirige vers une autre page puis arrête le script.
 * Le "exit" est indispensable : sans lui, le code suivant s'exécuterait quand même.
 */
function rediriger(string $uc, string $action = '', array $parametres = []): never
{
    header('Location: ' . url($uc, $action, $parametres));
    exit;
}

/**
 * Affiche une vue entourée de l'en-tête et du pied de page.
 *
 * @param string $vue      nom du fichier dans app/views (sans .php), ex : 'v_connexion'
 * @param array  $donnees  variables transmises à la vue : ['erreur' => '...'] devient $erreur
 */
function afficherVue(string $vue, array $donnees = [], string $titre = 'GSB Frais'): void
{
    extract($donnees);   // transforme les clés du tableau en variables
    require __DIR__ . '/../views/layout/v_entete.php';
    require __DIR__ . '/../views/' . $vue . '.php';
    require __DIR__ . '/../views/layout/v_pied.php';
}

/**
 * Affiche une page d'erreur (403, 404, 500) puis arrête le script.
 */
function afficherErreur(int $codeHttp, string $message): never
{
    http_response_code($codeHttp);
    afficherVue('v_erreur', ['codeHttp' => $codeHttp, 'message' => $message], 'Erreur ' . $codeHttp);
    exit;
}

// ---------------------------------------------------------------------
// Messages "flash" : affichés UNE fois sur la page suivante.
// Utilisés après une redirection (POST -> redirection -> GET) : on ne peut pas
// passer de variable à la page suivante, alors on range le message en session.
// ---------------------------------------------------------------------

/** $type : 'succes' ou 'erreur' */
function ajouterMessage(string $type, string $texte): void
{
    $_SESSION['messages'][] = ['type' => $type, 'texte' => $texte];
}

/** Renvoie les messages en attente et les efface (ils ne s'affichent qu'une fois). */
function lireMessages(): array
{
    $messages = $_SESSION['messages'] ?? [];
    unset($_SESSION['messages']);
    return $messages;
}

// ---------------------------------------------------------------------
// Dates, mois et montants (le "mois" GSB est une chaîne AAAAMM)
// ---------------------------------------------------------------------

/** Mois courant au format AAAAMM, ex : '202612' */
function getMoisCourant(): string
{
    return date('Ym');
}

/** '202611' => 'Novembre 2026' */
function formatMois(string $mois): string
{
    $noms = ['Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet',
             'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];
    $annee = substr($mois, 0, 4);
    $numero = (int) substr($mois, 4, 2);
    return $noms[$numero - 1] . ' ' . $annee;
}

/** '2026-11-13' => '13/11/2026' */
function formatDate(?string $dateSql): string
{
    if ($dateSql === null || $dateSql === '') {
        return '—';
    }
    return date('d/m/Y', strtotime($dateSql));
}

/** 1988.6 => '1 988,60 €' (exigence : montants en euros à 2 décimales) */
function formatMontant(float|string|null $montant): string
{
    if ($montant === null) {
        return '—';
    }
    // Espaces insécables (\u{00A0}) : « 1 988,60 € » ne sera jamais coupé en fin de ligne
    return number_format((float) $montant, 2, ',', "\u{00A0}") . "\u{00A0}€";
}

/** Date du jour en toutes lettres : 'Mercredi 9 décembre 2026' (sans extension intl). */
function formatDateLongue(?DateTimeInterface $date = null): string
{
    $date ??= new DateTime();
    $jours = ['Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'];
    $mois = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet',
             'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    return $jours[(int) $date->format('w')] . ' ' . $date->format('j') . ' '
         . $mois[(int) $date->format('n') - 1] . ' ' . $date->format('Y');
}

// ---------------------------------------------------------------------
// Icônes : petits dessins SVG intégrés au HTML (aucune bibliothèque externe).
// aria-hidden : les lecteurs d'écran ignorent l'icône, le texte à côté suffit.
// ---------------------------------------------------------------------
function icone(string $nom): string
{
    $traces = [
        'accueil'    => '<path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z"/>',
        'saisir'     => '<path d="M12 5v14M5 12h14"/>',
        'fiches'     => '<path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5M10 13h6M10 17h6"/>',
        'valider'    => '<path d="M20 6 9 17l-5-5"/>',
        'paiement'   => '<path d="M17 6.5A7 7 0 1 0 17 17.5M4 10h9M4 14h9"/>',
        'crayon'     => '<path d="M4 20h4L19 9l-4-4L4 16z"/>',
        'cadenas'    => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'horloge'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'calendrier' => '<rect x="4" y="5" width="16" height="16" rx="2"/><path d="M4 10h16M9 3v4M15 3v4"/>',
        'info'       => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
        'fleche'     => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'profil'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.4 3.6-8 8-8s8 3.6 8 8"/>',
        'ajouter-utilisateur' => '<circle cx="10" cy="8" r="4"/><path d="M2.5 21c0-4.2 3.4-7.5 7.5-7.5 1.6 0 3.1.5 4.3 1.4M19 14v6M16 17h6"/>',
        'utilisateurs' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6.5 6.5-6.5s6.5 2.9 6.5 6.5M16 4.5a3.5 3.5 0 0 1 0 7M18 13.8c2 .8 3.5 3 3.5 6.2"/>',
        'sortie'     => '<path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3M10 17l5-5-5-5M15 12H4"/>',
    ];
    return '<svg class="icone" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" '
         . 'stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . ($traces[$nom] ?? '') . '</svg>';
}

/** Badge coloré d'un état de fiche, avec son icône (CR crayon, CL cadenas, VA horloge, RB valider). */
function badgeEtat(string $idEtat, string $libelle): string
{
    $icones = ['CR' => 'crayon', 'CL' => 'cadenas', 'VA' => 'horloge', 'RB' => 'valider'];
    return '<span class="badge badge-' . e($idEtat) . '">' . icone($icones[$idEtat] ?? 'info') . e($libelle) . '</span>';
}

/** Libellés courts des états, pour les listes et les filtres. */
function libelleCourtEtat(string $idEtat): string
{
    return ['CR' => 'En cours', 'CL' => 'Clôturée', 'VA' => 'Validée', 'RB' => 'Remboursée'][$idEtat] ?? $idEtat;
}

/**
 * '202610' => "d'octobre 2026", '202611' => 'de novembre 2026'.
 * Élision devant une voyelle (avril, août, octobre) : « fiche d'octobre ».
 */
function deMois(string $mois): string
{
    $texte = mb_strtolower(formatMois($mois));
    return (preg_match('/^[aeiouyàâéèêîôû]/u', $texte) ? "d'" : 'de ') . $texte;
}

/**
 * "0", "12", "640" => true ; "", "-3", "2.5", "abc" => false.
 * Partagée par la saisie (UC2) et la validation (UC4).
 */
function estEntierPositif(string $valeur, int $longueurMax = 6): bool
{
    // ctype_digit : uniquement des chiffres ; la longueur max évite les nombres absurdes
    return $valeur !== '' && ctype_digit($valeur) && strlen($valeur) <= $longueurMax;
}

/**
 * "12,50" / "12.5" / "0" => true ; "", "-3", "12,505", "abc" => false.
 * Montant en euros positif ou nul, 2 décimales max, virgule ou point.
 */
function estMontantValide(string $valeur): bool
{
    return (bool) preg_match('/^\d{1,8}([.,]\d{1,2})?$/', $valeur);
}

/** "12,50" => "12.50" : MySQL attend un point décimal. */
function montantVersSql(string $valeur): string
{
    return str_replace(',', '.', $valeur);
}

// ---------------------------------------------------------------------
// Frais forfaitisés : plafond, dépassement et montant remboursé (RG12 / RG13)
// Une ligne = le résultat de getLignesFraisForfait() :
//   quantite, montant (barème par unité), saisieMontant, montantDepense, surplusAccepte
// ---------------------------------------------------------------------

/** Plafond remboursable de la ligne : quantité × montant unitaire (ex. 8 repas × 25 € = 200 €). */
function plafondLigne(array $ligne): float
{
    return round($ligne['quantite'] * $ligne['montant'], 2);
}

/** Dépassement du plafond en euros (0 si pas de dépassement, ou si c'est un forfait km). */
function depassementLigne(array $ligne): float
{
    if (!$ligne['saisieMontant']) {
        return 0.0;
    }
    return max(0.0, round((float) $ligne['montantDepense'] - plafondLigne($ligne), 2));
}

/**
 * RG13 — montant remboursé pour une ligne forfaitisée :
 *   - km : quantité × barème ;
 *   - repas, nuitée : le montant dépensé, dans la limite du plafond ;
 *     le surplus n'est remboursé que si le comptable l'a accepté.
 */
function montantRembourseLigne(array $ligne): float
{
    if (!$ligne['saisieMontant']) {
        return plafondLigne($ligne);
    }
    $depense = (float) $ligne['montantDepense'];
    return $ligne['surplusAccepte'] ? $depense : min($depense, plafondLigne($ligne));
}

/**
 * Récapitulatif d'une fiche pour l'affichage : même calcul que RG12, mais détaillé.
 * Partagé par la saisie (UC2), la validation (UC4) et le suivi des paiements (UC5).
 *
 * @return array{forfait: float, surplusAcceptes: float, surplusEnAttente: float,
 *               retenus: float, refuses: float, nbRetenus: int}
 *   forfait          : total remboursé sur les forfaits (surplus acceptés compris)
 *   surplusAcceptes  : part de "forfait" qui dépasse les plafonds, acceptée par le comptable
 *   surplusEnAttente : dépassements non acceptés (non remboursés tant que le comptable ne les accepte pas)
 */
function recapitulerFiche(array $lignesForfait, array $lignesHorsForfait): array
{
    $recap = ['forfait' => 0.0, 'surplusAcceptes' => 0.0, 'surplusEnAttente' => 0.0,
              'retenus' => 0.0, 'refuses' => 0.0, 'nbRetenus' => 0];
    foreach ($lignesForfait as $ligne) {
        $recap['forfait'] += montantRembourseLigne($ligne);
        $depassement = depassementLigne($ligne);
        if ($ligne['surplusAccepte']) {
            $recap['surplusAcceptes'] += $depassement;
        } else {
            $recap['surplusEnAttente'] += $depassement;
        }
    }
    foreach ($lignesHorsForfait as $ligne) {
        if ($ligne['refuse']) {
            $recap['refuses'] += $ligne['montant'];
        } else {
            $recap['retenus'] += $ligne['montant'];
            $recap['nbRetenus']++;
        }
    }
    return $recap;
}

/**
 * Contrôle des lignes forfaitisées envoyées par un formulaire (saisie UC2 et correction UC4).
 * On parcourt les forfaits DE LA BASE : un champ ajouté à la main dans le HTML est ignoré.
 *
 * @param array $forfaits   résultat de getLignesFraisForfait()
 * @param mixed $quantites  $_POST['quantites'] : ['REP' => '8', ...]
 * @param mixed $montants   $_POST['montants']  : ['REP' => '231,40', ...]
 * @return array{lignes: array, erreurs: array}
 *   lignes  : ['REP' => ['quantite' => 8, 'montantDepense' => '231.40'], 'KM' => [..., 'montantDepense' => null]]
 *   erreurs : ['REP' => ['quantite' => '...', 'montant' => '...']]
 */
function controlerLignesForfait(array $forfaits, mixed $quantites, mixed $montants): array
{
    $quantites = is_array($quantites) ? $quantites : [];
    $montants = is_array($montants) ? $montants : [];
    $lignes = [];
    $erreurs = [];

    foreach ($forfaits as $forfait) {
        $id = $forfait['id'];
        $quantite = trim((string) (is_scalar($quantites[$id] ?? null) ? $quantites[$id] : ''));
        $montant = trim((string) (is_scalar($montants[$id] ?? null) ? $montants[$id] : ''));

        if (!estEntierPositif($quantite)) {
            $erreurs[$id]['quantite'] = 'Valeur numérique attendue';
        }

        $montantSql = null;
        if ($forfait['saisieMontant']) {
            if ($montant === '' && $quantite === '0') {
                $montant = '0';                       // rien dépensé : champ vide accepté
            }
            if ($montant === '') {
                $erreurs[$id]['montant'] = 'Saisissez le montant dépensé';
            } elseif (!estMontantValide($montant)) {
                $erreurs[$id]['montant'] = 'Montant invalide (ex : 48,50)';
            } elseif (estEntierPositif($quantite)) {
                $montantSql = montantVersSql($montant);
                if ($quantite === '0' && (float) $montantSql > 0) {
                    $erreurs[$id]['quantite'] = 'Indiquez la quantité correspondant à ce montant';
                } elseif ((int) $quantite > 0 && (float) $montantSql == 0) {
                    $erreurs[$id]['montant'] = 'Saisissez le montant dépensé';
                }
            }
        }

        if (!isset($erreurs[$id])) {
            $lignes[$id] = ['quantite' => (int) $quantite, 'montantDepense' => $montantSql];
        }
    }
    return ['lignes' => $lignes, 'erreurs' => $erreurs];
}

// ---------------------------------------------------------------------
// Comptes utilisateurs : contrôles partagés par la page d'administration
// et par le script scripts/creerAdmin.php
// ---------------------------------------------------------------------

/**
 * Robustesse du mot de passe (recommandation CNIL) : au moins 12 caractères,
 * avec une majuscule, une minuscule, un chiffre et un caractère spécial.
 * @return string|null  null si correct, sinon le message d'erreur
 */
function controlerMotDePasse(string $mdp): ?string
{
    if (mb_strlen($mdp) < 12
        || !preg_match('/[A-Z]/', $mdp) || !preg_match('/[a-z]/', $mdp)
        || !preg_match('/\d/', $mdp) || !preg_match('/[^A-Za-z0-9]/', $mdp)) {
        return 'Au moins 12 caractères, avec une majuscule, une minuscule, un chiffre et un caractère spécial';
    }
    return null;
}

/**
 * Contrôle complet d'un nouveau compte.
 * @param array $saisie  id, nom, prenom, login, mdp, confirmation, role, adresse, cp, ville, dateEmbauche
 * @return array  erreurs par champ (vide si tout est correct)
 */
function controlerNouvelUtilisateur(array $saisie): array
{
    $erreurs = [];

    // Matricule GSB : une lettre puis 1 à 3 lettres ou chiffres (ex : a131, k01)
    if (!preg_match('/^[a-z][a-z0-9]{1,3}$/', $saisie['id'])) {
        $erreurs['id'] = 'Une lettre minuscule puis 1 à 3 lettres ou chiffres (ex : a131)';
    } elseif (matriculeExiste($saisie['id'])) {
        $erreurs['id'] = 'Ce matricule est déjà utilisé';
    }

    foreach (['nom' => 'nom', 'prenom' => 'prénom'] as $champ => $libelle) {
        if ($saisie[$champ] === '') {
            $erreurs[$champ] = "Le champ $libelle doit être renseigné";
        } elseif (mb_strlen($saisie[$champ]) > 30) {
            $erreurs[$champ] = '30 caractères maximum';
        }
    }

    if (!preg_match('/^[a-z0-9._-]{3,20}$/', $saisie['login'])) {
        $erreurs['login'] = '3 à 20 caractères : minuscules, chiffres, point, tiret';
    } elseif (loginExiste($saisie['login'])) {
        $erreurs['login'] = 'Ce login est déjà utilisé';
    }

    if (($message = controlerMotDePasse($saisie['mdp'])) !== null) {
        $erreurs['mdp'] = $message;
    } elseif ($saisie['mdp'] !== $saisie['confirmation']) {
        $erreurs['confirmation'] = 'Les deux mots de passe ne correspondent pas';
    }

    if (!in_array($saisie['role'], ['visiteur', 'comptable', 'admin'], true)) {
        $erreurs['role'] = 'Rôle inconnu';
    }

    // Champs facultatifs : contrôlés seulement s'ils sont remplis
    if (mb_strlen($saisie['adresse']) > 50) {
        $erreurs['adresse'] = '50 caractères maximum';
    }
    if ($saisie['cp'] !== '' && !preg_match('/^\d{5}$/', $saisie['cp'])) {
        $erreurs['cp'] = '5 chiffres';
    }
    if (mb_strlen($saisie['ville']) > 30) {
        $erreurs['ville'] = '30 caractères maximum';
    }
    if ($saisie['dateEmbauche'] !== '') {
        $date = DateTime::createFromFormat('!Y-m-d', $saisie['dateEmbauche']);
        if ($date === false || $date->format('Y-m-d') !== $saisie['dateEmbauche']) {
            $erreurs['dateEmbauche'] = 'Date invalide';
        } elseif ($date > new DateTime('today')) {
            $erreurs['dateEmbauche'] = 'La date ne peut pas être dans le futur';
        }
    }

    return $erreurs;
}
