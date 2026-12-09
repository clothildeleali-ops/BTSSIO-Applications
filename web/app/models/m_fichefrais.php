<?php
/**
 * Modèle "fiche de frais" : requêtes sur fichefrais et ses lignes.
 * Pour l'instant : uniquement ce dont les pages d'accueil ont besoin.
 * Les fonctions de saisie (UC2), consultation (UC3), validation (UC4)
 * et paiement (UC5) viendront s'ajouter ici aux étapes suivantes.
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
 * Total d'une fiche selon RG12 : somme(quantité × montant forfaitaire)
 * + somme des hors forfait NON refusés.
 * Sert au total provisoire (accueil) et servira au montant validé (UC4).
 */
function calculerTotalFiche(string $idVisiteur, string $mois): float
{
    $requete = getPdo()->prepare(
        'SELECT
            (SELECT COALESCE(SUM(l.quantite * f.montant), 0)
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
                f.nbJustificatifs, f.montantValide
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
    $pdo->beginTransaction();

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

        // 3. Une ligne à 0 par forfait. INSERT ... SELECT : les forfaits sont lus
        //    dans la table fraisforfait, rien n'est codé en dur (si GSB ajoute un
        //    forfait demain, il apparaîtra automatiquement).
        $requete = $pdo->prepare(
            'INSERT INTO lignefraisforfait (idVisiteur, mois, idFraisForfait, quantite)
             SELECT ?, ?, id, 0 FROM fraisforfait'
        );
        $requete->execute([$idVisiteur, $mois]);

        $pdo->commit();      // tout s'est bien passé : on valide
    } catch (PDOException $e) {
        $pdo->rollBack();    // une erreur : on annule TOUT
        throw $e;            // et on laisse index.php afficher l'erreur 500
    }
}

/**
 * Les forfaits avec la quantité saisie sur la fiche.
 * LEFT JOIN : si la fiche n'existe pas encore, on obtient quand même les
 * 4 forfaits avec une quantité 0 (affichage avant la première saisie).
 */
function getLignesFraisForfait(string $idVisiteur, string $mois): array
{
    $requete = getPdo()->prepare(
        'SELECT ff.id, ff.libelle, ff.montant, COALESCE(l.quantite, 0) AS quantite
         FROM fraisforfait ff
         LEFT JOIN lignefraisforfait l
                ON l.idFraisForfait = ff.id AND l.idVisiteur = ? AND l.mois = ?
         ORDER BY ff.montant DESC'   // du plus cher au moins cher : ETP, NUI, REP, KM (ordre des maquettes)
    );
    $requete->execute([$idVisiteur, $mois]);

    return $requete->fetchAll();
}

/**
 * Enregistre les quantités. $quantites = ['ETP' => 3, 'NUI' => 5, ...]
 * (déjà contrôlées par le contrôleur).
 */
function majLignesFraisForfait(string $idVisiteur, string $mois, array $quantites): void
{
    $pdo = getPdo();
    $pdo->beginTransaction();

    try {
        // On prépare UNE fois et on exécute plusieurs fois : c'est l'intérêt de prepare()
        $requete = $pdo->prepare(
            'UPDATE lignefraisforfait SET quantite = ?
             WHERE idVisiteur = ? AND mois = ? AND idFraisForfait = ?'
        );
        foreach ($quantites as $idFrais => $quantite) {
            $requete->execute([$quantite, $idVisiteur, $mois, $idFrais]);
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
