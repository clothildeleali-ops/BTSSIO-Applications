<?php
/**
 * Modèle "fiche de frais" : requêtes sur fichefrais et ses lignes.
 * Regroupé par cas d'utilisation : accueils, saisie (UC2), consultation (UC3),
 * clôture (UC6), validation (UC4) et suivi du paiement (UC5).
 */

/**
 * Les dernières fiches d'un visiteur, de la plus récente à la plus ancienne.
 */
function getDernieresFiches(string $idVisiteur, int $limite = 4): array
{
    $requete = getPdo()->prepare(
        'SELECT f.mois, f.idEtat, e.libelle AS libelleEtat, f.dateModif, f.montantValide
         FROM fichefrais f
         INNER JOIN etat e ON e.id = f.idEtat
         WHERE f.idVisiteur = ?
         ORDER BY f.mois DESC
         LIMIT ?'
    );
    // bindValue avec PDO::PARAM_INT : LIMIT attend un entier, pas une chaîne
    $requete->bindValue(1, $idVisiteur);
    $requete->bindValue(2, $limite, PDO::PARAM_INT);
    $requete->execute();

    return $requete->fetchAll();
}

/**
 * Nombre de fiches par état, ex : ['CR' => 2, 'CL' => 0, 'VA' => 1, 'RB' => 1].
 * Sert aux compteurs de l'accueil comptable.
 */
function getNbFichesParEtat(): array
{
    // LEFT JOIN : on garde aussi les états qui n'ont aucune fiche (compteur à 0)
    $resultat = getPdo()->query(
        'SELECT e.id, COUNT(f.idVisiteur) AS nb
         FROM etat e
         LEFT JOIN fichefrais f ON f.idEtat = e.id
         GROUP BY e.id'
    );

    $compteurs = [];
    foreach ($resultat->fetchAll() as $ligne) {
        $compteurs[$ligne['id']] = (int) $ligne['nb'];
    }
    return $compteurs;
}

/**
 * Fiches d'un état donné avec le nom du visiteur (ex : les fiches 'CL' à valider).
 */
function getFichesParEtat(string $idEtat): array
{
    $requete = getPdo()->prepare(
        'SELECT f.idVisiteur, u.nom, u.prenom, f.mois, f.dateModif, f.nbJustificatifs
         FROM fichefrais f
         INNER JOIN utilisateur u ON u.id = f.idVisiteur
         WHERE f.idEtat = ?
         ORDER BY f.mois, u.nom'
    );
    $requete->execute([$idEtat]);

    return $requete->fetchAll();
}

/**
 * Chiffres de synthèse de l'accueil visiteur (cartes "KPI").
 * Une seule requête avec des SUM(CASE ...) : on calcule plusieurs totaux
 * en un passage sur la table, au lieu de faire une requête par carte.
 */
function getSyntheseVisiteur(string $idVisiteur, string $annee): array
{
    $requete = getPdo()->prepare(
        "SELECT
            COALESCE(SUM(CASE WHEN idEtat = 'VA' THEN montantValide END), 0) AS montantEnAttente,
            SUM(idEtat = 'VA')                                               AS nbEnAttente,
            SUM(idEtat = 'CL')                                               AS nbClotureesAValider,
            COALESCE(SUM(CASE WHEN idEtat = 'RB' AND LEFT(mois, 4) = ? THEN montantValide END), 0) AS rembourseAnnee
         FROM fichefrais
         WHERE idVisiteur = ?"
    );
    $requete->execute([$annee, $idVisiteur]);

    return $requete->fetch();
}

/**
 * Dernière fiche remboursée (montant + date du remboursement), ou false s'il n'y en a pas.
 */
function getDernierRemboursement(string $idVisiteur): array|false
{
    $requete = getPdo()->prepare(
        "SELECT mois, montantValide, dateModif
         FROM fichefrais
         WHERE idVisiteur = ? AND idEtat = 'RB'
         ORDER BY mois DESC
         LIMIT 1"
    );
    $requete->execute([$idVisiteur]);

    return $requete->fetch();
}

/**
 * Total d'une fiche selon RG12 : forfaits remboursés (RG13) + hors forfait NON refusés.
 * RG13, pour chaque forfait :
 *   - km (saisieMontant = FALSE) : quantité × barème ;
 *   - repas, nuitée : montant dépensé, plafonné à quantité × montant unitaire,
 *     sauf si le comptable a accepté le surplus (surplusAccepte = TRUE).
 * Même calcul que montantRembourseLigne() en PHP (fonctions.php).
 * Sert au total provisoire (accueil) et au montant validé (UC4).
 */
function calculerTotalFiche(string $idVisiteur, string $mois): float
{
    $requete = getPdo()->prepare(
        'SELECT
            (SELECT COALESCE(SUM(
                        CASE
                            WHEN f.saisieMontant = FALSE THEN l.quantite * f.montant
                            WHEN l.surplusAccepte = TRUE THEN COALESCE(l.montantDepense, 0)
                            ELSE LEAST(COALESCE(l.montantDepense, 0), l.quantite * f.montant)
                        END), 0)
               FROM lignefraisforfait l
               INNER JOIN fraisforfait f ON f.id = l.idFraisForfait
              WHERE l.idVisiteur = ? AND l.mois = ?)
          + (SELECT COALESCE(SUM(montant), 0)
               FROM lignefraishorsforfait
              WHERE idVisiteur = ? AND mois = ? AND refuse = FALSE) AS total'
    );
    $requete->execute([$idVisiteur, $mois, $idVisiteur, $mois]);

    return (float) $requete->fetchColumn();
}

// =====================================================================
// UC2 — Renseigner la fiche de frais du mois
// =====================================================================

/**
 * Infos générales d'une fiche (état, date, justificatifs, montant).
 * @return array|false  false si la fiche n'existe pas encore
 */
function getFicheFrais(string $idVisiteur, string $mois): array|false
{
    $requete = getPdo()->prepare(
        'SELECT f.mois, f.idEtat, e.libelle AS libelleEtat, f.dateModif,
                f.nbJustificatifs, f.montantValide, f.commentaire
         FROM fichefrais f
         INNER JOIN etat e ON e.id = f.idEtat
         WHERE f.idVisiteur = ? AND f.mois = ?'
    );
    $requete->execute([$idVisiteur, $mois]);

    return $requete->fetch();
}

/**
 * RG7 — Crée la fiche du mois : état CR, une ligne à 0 pour CHAQUE forfait,
 * et clôture la fiche précédente si elle est encore en cours de saisie.
 *
 * Ces 3 requêtes forment un tout : soit elles réussissent toutes, soit aucune.
 * C'est le rôle de la TRANSACTION (beginTransaction / commit / rollBack).
 * Sans elle, une panne entre deux requêtes laisserait une fiche sans ses lignes.
 */
function creerNouvelleFiche(string $idVisiteur, string $mois): void
{
    $pdo = getPdo();
    // Si on est déjà dans une transaction (cas du report d'un frais, UC4), on s'y intègre :
    // MySQL n'accepte pas deux transactions imbriquées.
    $transactionLocale = !$pdo->inTransaction();
    if ($transactionLocale) {
        $pdo->beginTransaction();
    }

    try {
        // 1. Clôturer la (ou les) fiche(s) antérieure(s) encore en CR
        $requete = $pdo->prepare(
            "UPDATE fichefrais SET idEtat = 'CL', dateModif = CURDATE()
             WHERE idVisiteur = ? AND mois < ? AND idEtat = 'CR'"
        );
        $requete->execute([$idVisiteur, $mois]);

        // 2. Créer la fiche du mois
        $requete = $pdo->prepare(
            "INSERT INTO fichefrais (idVisiteur, mois, nbJustificatifs, montantValide, dateModif, idEtat)
             VALUES (?, ?, 0, NULL, CURDATE(), 'CR')"
        );
        $requete->execute([$idVisiteur, $mois]);

        // 3. Une ligne à 0 par forfait (montant dépensé à 0, ou NULL pour les km). INSERT ... SELECT : les forfaits sont lus
        //    dans la table fraisforfait, rien n'est codé en dur (si GSB ajoute un
        //    forfait demain, il apparaîtra automatiquement).
        $requete = $pdo->prepare(
            'INSERT INTO lignefraisforfait (idVisiteur, mois, idFraisForfait, quantite, montantDepense)
             SELECT ?, ?, id, 0, IF(saisieMontant, 0, NULL) FROM fraisforfait'
        );
        $requete->execute([$idVisiteur, $mois]);

        if ($transactionLocale) {
            $pdo->commit();      // tout s'est bien passé : on valide
        }
    } catch (PDOException $e) {
        if ($transactionLocale) {
            $pdo->rollBack();    // une erreur : on annule TOUT
        }
        throw $e;                // et on laisse index.php afficher l'erreur 500
    }
}

/**
 * Les forfaits avec la quantité et le montant dépensé saisis sur la fiche.
 * LEFT JOIN : si la fiche n'existe pas encore, on obtient quand même tous les
 * forfaits avec une quantité 0 (affichage avant la première saisie).
 * Les colonnes booléennes sont converties en vrais booléens PHP (MySQL renvoie "0"/"1").
 */
function getLignesFraisForfait(string $idVisiteur, string $mois): array
{
    $requete = getPdo()->prepare(
        'SELECT ff.id, ff.libelle, ff.montant, ff.saisieMontant,
                COALESCE(l.quantite, 0) AS quantite,
                IF(ff.saisieMontant, COALESCE(l.montantDepense, 0), NULL) AS montantDepense,
                COALESCE(l.surplusAccepte, FALSE) AS surplusAccepte
         FROM fraisforfait ff
         LEFT JOIN lignefraisforfait l
                ON l.idFraisForfait = ff.id AND l.idVisiteur = ? AND l.mois = ?
         ORDER BY ff.montant DESC'   // du plus cher au moins cher : NUI, REP, KM (ordre des maquettes)
    );
    $requete->execute([$idVisiteur, $mois]);

    $lignes = $requete->fetchAll();
    foreach ($lignes as &$ligne) {        // & : on modifie la ligne du tableau, pas une copie
        $ligne['saisieMontant'] = (bool) $ligne['saisieMontant'];
        $ligne['surplusAccepte'] = (bool) $ligne['surplusAccepte'];
    }
    unset($ligne);                        // casse la référence (bonne pratique après un foreach par &)
    return $lignes;
}

/**
 * Enregistre quantités et montants dépensés (déjà contrôlés par controlerLignesForfait()).
 * $lignes = ['REP' => ['quantite' => 8, 'montantDepense' => '231.40'],
 *            'KM'  => ['quantite' => 350, 'montantDepense' => null], ...]
 */
function majLignesFraisForfait(string $idVisiteur, string $mois, array $lignes): void
{
    $pdo = getPdo();
    $pdo->beginTransaction();

    try {
        // On prépare UNE fois et on exécute plusieurs fois : c'est l'intérêt de prepare()
        $requete = $pdo->prepare(
            'UPDATE lignefraisforfait SET quantite = ?, montantDepense = ?
             WHERE idVisiteur = ? AND mois = ? AND idFraisForfait = ?'
        );
        foreach ($lignes as $idFrais => $ligne) {
            $requete->execute([$ligne['quantite'], $ligne['montantDepense'], $idVisiteur, $mois, $idFrais]);
        }
        majDateModif($idVisiteur, $mois);
        $pdo->commit();
    } catch (PDOException $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** Lignes hors forfait d'une fiche, par date d'engagement. */
function getLignesHorsForfait(string $idVisiteur, string $mois): array
{
    $requete = getPdo()->prepare(
        'SELECT id, date, libelle, montant, refuse
         FROM lignefraishorsforfait
         WHERE idVisiteur = ? AND mois = ?
         ORDER BY date, id'
    );
    $requete->execute([$idVisiteur, $mois]);

    return $requete->fetchAll();
}

/** Ajoute une ligne hors forfait ($date au format AAAA-MM-JJ). */
function ajouterHorsForfait(string $idVisiteur, string $mois, string $date, string $libelle, string $montant): void
{
    $requete = getPdo()->prepare(
        'INSERT INTO lignefraishorsforfait (idVisiteur, mois, date, libelle, montant)
         VALUES (?, ?, ?, ?, ?)'
    );
    $requete->execute([$idVisiteur, $mois, $date, $libelle, $montant]);
    majDateModif($idVisiteur, $mois);
}

/**
 * Supprime une ligne hors forfait.
 * Le WHERE contient AUSSI idVisiteur et mois : un visiteur qui modifierait l'id
 * dans le formulaire ne pourrait pas supprimer la ligne d'un autre visiteur,
 * ni une ligne d'une fiche déjà clôturée.
 *
 * @return bool  true si une ligne a vraiment été supprimée
 */
function supprimerHorsForfait(int $idLigne, string $idVisiteur, string $mois): bool
{
    $requete = getPdo()->prepare(
        'DELETE FROM lignefraishorsforfait
         WHERE id = ? AND idVisiteur = ? AND mois = ?'
    );
    $requete->execute([$idLigne, $idVisiteur, $mois]);

    if ($requete->rowCount() === 0) {   // rowCount = nombre de lignes touchées
        return false;
    }
    majDateModif($idVisiteur, $mois);
    return true;
}

/** Met la date de modification de la fiche à aujourd'hui. */
function majDateModif(string $idVisiteur, string $mois): void
{
    $requete = getPdo()->prepare(
        'UPDATE fichefrais SET dateModif = CURDATE() WHERE idVisiteur = ? AND mois = ?'
    );
    $requete->execute([$idVisiteur, $mois]);
}

/** Enregistre le commentaire du visiteur (null = pas de commentaire). */
function majCommentaire(string $idVisiteur, string $mois, ?string $commentaire): void
{
    $requete = getPdo()->prepare(
        'UPDATE fichefrais SET commentaire = ?, dateModif = CURDATE() WHERE idVisiteur = ? AND mois = ?'
    );
    $requete->execute([$commentaire, $idVisiteur, $mois]);
}

// ---------------------------------------------------------------------
// Justificatifs (tickets, factures) déposés par le visiteur
// ---------------------------------------------------------------------

/**
 * Justificatifs d'une fiche, regroupés par type de frais :
 * ['REP' => [['id' => 4, 'nomOrigine' => 'ticket.jpg', ...], ...], 'NUI' => [...]]
 */
function getJustificatifs(string $idVisiteur, string $mois): array
{
    $requete = getPdo()->prepare(
        'SELECT id, idFraisForfait, fichier, nomOrigine, dateDepot
         FROM justificatif
         WHERE idVisiteur = ? AND mois = ?
         ORDER BY idFraisForfait, id'
    );
    $requete->execute([$idVisiteur, $mois]);

    $parType = [];
    foreach ($requete->fetchAll() as $justificatif) {
        $parType[$justificatif['idFraisForfait']][] = $justificatif;
    }
    return $parType;
}

/** Un justificatif par son id (pour l'envoyer au navigateur), ou false. */
function getJustificatif(int $id): array|false
{
    $requete = getPdo()->prepare(
        'SELECT id, idVisiteur, mois, idFraisForfait, fichier, nomOrigine FROM justificatif WHERE id = ?'
    );
    $requete->execute([$id]);

    return $requete->fetch();
}

/** Nombre de justificatifs déposés sur une fiche. */
function compterJustificatifs(string $idVisiteur, string $mois): int
{
    $requete = getPdo()->prepare('SELECT COUNT(*) FROM justificatif WHERE idVisiteur = ? AND mois = ?');
    $requete->execute([$idVisiteur, $mois]);

    return (int) $requete->fetchColumn();
}

/** Enregistre en base un justificatif dont le fichier est déjà rangé dans stockage/justificatifs/. */
function ajouterJustificatif(string $idVisiteur, string $mois, string $idFrais, string $fichier, string $nomOrigine): void
{
    $requete = getPdo()->prepare(
        'INSERT INTO justificatif (idVisiteur, mois, idFraisForfait, fichier, nomOrigine, dateDepot)
         VALUES (?, ?, ?, ?, ?, CURDATE())'
    );
    $requete->execute([$idVisiteur, $mois, $idFrais, $fichier, $nomOrigine]);
    majDateModif($idVisiteur, $mois);
}

/**
 * Supprime un justificatif de la base. Comme pour les hors forfait, le WHERE contient
 * visiteur + mois : impossible de supprimer celui d'un autre en changeant l'id.
 *
 * @return string|null  le nom du fichier à effacer du disque, ou null si rien n'a été supprimé
 */
function supprimerJustificatif(int $id, string $idVisiteur, string $mois): ?string
{
    $requete = getPdo()->prepare('SELECT fichier FROM justificatif WHERE id = ? AND idVisiteur = ? AND mois = ?');
    $requete->execute([$id, $idVisiteur, $mois]);
    $fichier = $requete->fetchColumn();
    if ($fichier === false) {
        return null;
    }
    getPdo()->prepare('DELETE FROM justificatif WHERE id = ?')->execute([$id]);
    majDateModif($idVisiteur, $mois);
    return $fichier;
}

// =====================================================================
// UC3 — Consulter mes fiches de frais
// =====================================================================

/**
 * Mois pour lesquels le visiteur a une fiche, à partir de $moisMin (AAAAMM),
 * du plus récent au plus ancien. Filtres facultatifs : année et état.
 *
 * La requête est construite morceau par morceau selon les filtres choisis,
 * mais les VALEURS passent toujours par des "?" : jamais de concaténation
 * d'une donnée de l'utilisateur dans le SQL (pas d'injection possible).
 */
function getMoisDisponibles(string $idVisiteur, string $moisMin, ?string $annee = null, ?string $idEtat = null): array
{
    $sql = 'SELECT mois, idEtat FROM fichefrais WHERE idVisiteur = ? AND mois >= ?';
    $parametres = [$idVisiteur, $moisMin];

    if ($annee !== null) {
        $sql .= ' AND LEFT(mois, 4) = ?';
        $parametres[] = $annee;
    }
    if ($idEtat !== null) {
        $sql .= ' AND idEtat = ?';
        $parametres[] = $idEtat;
    }
    $sql .= ' ORDER BY mois DESC';

    $requete = getPdo()->prepare($sql);
    $requete->execute($parametres);

    return $requete->fetchAll();
}

// =====================================================================
// UC6 — Clôturer les fiches du mois (script lancé par le système)
// =====================================================================

/**
 * RG8 : passe à l'état CL toutes les fiches du mois encore en CR,
 * et met leur date de modification à aujourd'hui (RG11).
 * Une seule requête UPDATE pour toutes les fiches : rapide et sans boucle.
 *
 * @return int  nombre de fiches clôturées
 */
function cloturerFichesMois(string $mois): int
{
    $requete = getPdo()->prepare(
        "UPDATE fichefrais SET idEtat = 'CL', dateModif = CURDATE()
         WHERE mois = ? AND idEtat = 'CR'"
    );
    $requete->execute([$mois]);

    return $requete->rowCount();
}

/** Les fiches d'un mois encore en cours de saisie (pour l'affichage du script). */
function getFichesEnCoursDuMois(string $mois): array
{
    $requete = getPdo()->prepare(
        "SELECT f.idVisiteur, u.prenom, u.nom
         FROM fichefrais f
         INNER JOIN utilisateur u ON u.id = f.idVisiteur
         WHERE f.mois = ? AND f.idEtat = 'CR'
         ORDER BY u.nom, u.prenom"
    );
    $requete->execute([$mois]);

    return $requete->fetchAll();
}

// =====================================================================
// UC4 — Valider une fiche de frais (comptable)
// =====================================================================

/** Liste des visiteurs (pour la liste déroulante du comptable). */
function getVisiteurs(): array
{
    return getPdo()->query(
        "SELECT id, nom, prenom FROM utilisateur WHERE role = 'visiteur' ORDER BY nom, prenom"
    )->fetchAll();
}

/** Les mois pour lesquels au moins une fiche existe, du plus récent au plus ancien. */
function getMoisAvecFiches(): array
{
    return getPdo()->query(
        'SELECT DISTINCT mois FROM fichefrais ORDER BY mois DESC'
    )->fetchAll(PDO::FETCH_COLUMN);   // FETCH_COLUMN : un simple tableau de valeurs
}

/**
 * RG4 : refuse (ou rétablit) une ligne hors forfait. La ligne n'est JAMAIS supprimée.
 * Le WHERE contient visiteur + mois : l'id seul ne suffit pas à toucher une ligne.
 *
 * @return bool  true si la ligne a changé
 */
function changerRefusHorsForfait(int $idLigne, string $idVisiteur, string $mois, bool $refuse): bool
{
    $requete = getPdo()->prepare(
        'UPDATE lignefraishorsforfait SET refuse = ?
         WHERE id = ? AND idVisiteur = ? AND mois = ? AND refuse <> ?'
    );
    $requete->execute([(int) $refuse, $idLigne, $idVisiteur, $mois, (int) $refuse]);

    if ($requete->rowCount() === 0) {
        return false;
    }
    majDateModif($idVisiteur, $mois);
    return true;
}

/**
 * RG13 : le comptable accepte (ou refuse) le surplus d'un frais qui dépasse son plafond.
 * Seulement pour les forfaits à montant saisi (pas les km).
 *
 * @return bool  true si la décision a changé
 */
function changerSurplus(string $idFrais, string $idVisiteur, string $mois, bool $accepte): bool
{
    $requete = getPdo()->prepare(
        'UPDATE lignefraisforfait l
         INNER JOIN fraisforfait f ON f.id = l.idFraisForfait
         SET l.surplusAccepte = ?
         WHERE l.idFraisForfait = ? AND l.idVisiteur = ? AND l.mois = ?
           AND f.saisieMontant = TRUE AND l.surplusAccepte <> ?'
    );
    $requete->execute([(int) $accepte, $idFrais, $idVisiteur, $mois, (int) $accepte]);

    if ($requete->rowCount() === 0) {
        return false;
    }
    majDateModif($idVisiteur, $mois);
    return true;
}

/** '202612' => '202701' : le mois suivant, au format AAAAMM. */
function moisSuivant(string $mois): string
{
    return date('Ym', strtotime(substr($mois, 0, 4) . '-' . substr($mois, 4, 2) . '-01 +1 month'));
}

/**
 * RG5 : reporte une ligne hors forfait sur la fiche du mois suivant
 * (facture reçue après le 10). La fiche suivante est créée si elle n'existe pas.
 * Tout se fait dans une transaction : création de fiche + déplacement de la ligne.
 *
 * @return string|null  null si tout va bien, sinon le message d'erreur à afficher
 */
function reporterHorsForfait(int $idLigne, string $idVisiteur, string $mois): ?string
{
    $pdo = getPdo();
    $moisCible = moisSuivant($mois);

    $pdo->beginTransaction();
    try {
        $ficheCible = getFicheFrais($idVisiteur, $moisCible);

        if ($ficheCible === false) {
            creerNouvelleFiche($idVisiteur, $moisCible);   // s'intègre à NOTRE transaction
            // Si ce mois est déjà terminé, sa saisie est close : la fiche naît clôturée
            // pour être validée pendant la campagne, comme les autres.
            if ($moisCible < getMoisCourant()) {
                $pdo->prepare("UPDATE fichefrais SET idEtat = 'CL' WHERE idVisiteur = ? AND mois = ?")
                    ->execute([$idVisiteur, $moisCible]);
            }
        } elseif (in_array($ficheCible['idEtat'], ['VA', 'RB'], true)) {
            $pdo->rollBack();
            return 'Report impossible : la fiche de ' . mb_strtolower(formatMois($moisCible)) . ' est déjà validée.';
        }

        // Déplacement de la ligne : on change simplement son mois de rattachement
        $requete = $pdo->prepare(
            'UPDATE lignefraishorsforfait SET mois = ?
             WHERE id = ? AND idVisiteur = ? AND mois = ? AND refuse = FALSE'
        );
        $requete->execute([$moisCible, $idLigne, $idVisiteur, $mois]);

        if ($requete->rowCount() === 0) {
            $pdo->rollBack();   // annule aussi la création éventuelle de la fiche
            return 'Ligne introuvable sur cette fiche (ou déjà refusée).';
        }

        majDateModif($idVisiteur, $mois);
        majDateModif($idVisiteur, $moisCible);
        $pdo->commit();
        return null;
    } catch (PDOException $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/**
 * UC4 étape 6 : valide la fiche. Calcule le montant (RG12), enregistre le nombre de
 * justificatifs, le comptable, passe l'état à VA et met à jour la date (RG11).
 * La condition idEtat = 'CL' garantit qu'on ne valide qu'une fiche clôturée,
 * et une seule fois.
 *
 * @return bool  true si la fiche a été validée
 */
function validerFiche(string $idVisiteur, string $mois, int $nbJustificatifs, string $idComptable): bool
{
    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        $montant = calculerTotalFiche($idVisiteur, $mois);   // RG12, calculé par MySQL

        $requete = $pdo->prepare(
            "UPDATE fichefrais
             SET montantValide = ?, nbJustificatifs = ?, idComptable = ?,
                 idEtat = 'VA', dateModif = CURDATE()
             WHERE idVisiteur = ? AND mois = ? AND idEtat = 'CL'"
        );
        $requete->execute([$montant, $nbJustificatifs, $idComptable, $idVisiteur, $mois]);

        $valide = $requete->rowCount() === 1;
        $valide ? $pdo->commit() : $pdo->rollBack();
        return $valide;
    } catch (PDOException $e) {
        $pdo->rollBack();
        throw $e;
    }
}

// =====================================================================
// UC5 — Suivre le paiement des fiches (comptable)
// =====================================================================

/**
 * Fiches d'un état de paiement (VA : validées et mises en paiement, RB : remboursées),
 * avec le nom du visiteur et le montant validé. Les plus récentes d'abord.
 * dateModif = date du dernier changement d'état (RG11) : date de validation pour une
 * fiche VA, date de remboursement pour une fiche RB.
 */
function getFichesPaiement(string $idEtat): array
{
    $requete = getPdo()->prepare(
        'SELECT f.idVisiteur, u.nom, u.prenom, f.mois, f.dateModif,
                f.nbJustificatifs, f.montantValide
         FROM fichefrais f
         INNER JOIN utilisateur u ON u.id = f.idVisiteur
         WHERE f.idEtat = ?
         ORDER BY f.dateModif DESC, f.mois DESC, u.nom, u.prenom'
    );
    $requete->execute([$idEtat]);

    return $requete->fetchAll();
}

/**
 * UC5 étape 3 : la fiche passe à l'état RB et sa date est mise à jour (RG11).
 * La condition idEtat = 'VA' garantit qu'on ne rembourse qu'une fiche validée,
 * une seule fois, et sans retour arrière possible (cycle de vie à sens unique).
 *
 * @return bool  true si la fiche a été marquée remboursée
 */
function rembourserFiche(string $idVisiteur, string $mois): bool
{
    $requete = getPdo()->prepare(
        "UPDATE fichefrais SET idEtat = 'RB', dateModif = CURDATE()
         WHERE idVisiteur = ? AND mois = ? AND idEtat = 'VA'"
    );
    $requete->execute([$idVisiteur, $mois]);

    return $requete->rowCount() === 1;
}
