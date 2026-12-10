-- =====================================================================
-- GSB Frais — Script 5 : frais réels plafonnés, justificatifs, commentaire (migration)
-- ---------------------------------------------------------------------
-- À exécuter UNE fois sur une base gsb_frais déjà installée (scripts 1 à 4).
-- (Une base recréée avec la version actuelle de 01_structure.sql n'en a pas besoin.)
--
-- Ce qui change :
--   1. Le forfait étape (ETP) est supprimé.
--   2. Pour les repas et les nuitées, le visiteur saisit le montant RÉELLEMENT dépensé.
--      Le montant unitaire devient un plafond : quantité × montant unitaire.
--      Au-delà, le comptable accepte ou refuse le surplus (RG13).
--      Les km restent calculés : km × 0,62 €.
--   3. Le visiteur dépose ses justificatifs (photo ou PDF de tickets, factures).
--   4. Le visiteur peut laisser un commentaire sur sa fiche.
--
-- ⚠️  Les lignes ETP des fiches existantes sont supprimées. Le montant des fiches déjà
--     validées ou remboursées (fichefrais.montantValide) n'est PAS modifié : il reste
--     le montant réellement mis en paiement à l'époque.
-- =====================================================================
SET NAMES utf8mb4;
USE gsb_frais;

-- 1. Saisie du montant dépensé : oui pour tous les forfaits, sauf les km
ALTER TABLE fraisforfait
    ADD COLUMN saisieMontant BOOLEAN NOT NULL DEFAULT TRUE AFTER montant;
UPDATE fraisforfait SET saisieMontant = FALSE WHERE id = 'KM';

-- 2. Montant dépensé et décision du comptable sur le dépassement
ALTER TABLE lignefraisforfait
    ADD COLUMN montantDepense DECIMAL(10,2) DEFAULT NULL AFTER quantite,
    ADD COLUMN surplusAccepte BOOLEAN NOT NULL DEFAULT FALSE AFTER montantDepense;

-- Fiches existantes : on considère que le visiteur a dépensé exactement le plafond
-- (c'est ce qui était remboursé jusqu'ici). Les totaux ne changent donc pas.
UPDATE lignefraisforfait l
INNER JOIN fraisforfait f ON f.id = l.idFraisForfait
SET l.montantDepense = l.quantite * f.montant
WHERE f.saisieMontant = TRUE;

-- 3. Suppression du forfait étape (les lignes d'abord, à cause de la clé étrangère)
DELETE FROM lignefraisforfait WHERE idFraisForfait = 'ETP';
DELETE FROM fraisforfait WHERE id = 'ETP';

-- 4. Commentaire du visiteur
ALTER TABLE fichefrais
    ADD COLUMN commentaire VARCHAR(500) DEFAULT NULL AFTER idComptable;

-- 5. Justificatifs déposés (le fichier est dans web/stockage/justificatifs/)
CREATE TABLE justificatif (
    id             INT          NOT NULL AUTO_INCREMENT,
    idVisiteur     CHAR(4)      NOT NULL,
    mois           CHAR(6)      NOT NULL,
    idFraisForfait CHAR(3)      NOT NULL,
    fichier        VARCHAR(60)  NOT NULL,
    nomOrigine     VARCHAR(100) NOT NULL,
    dateDepot      DATE         NOT NULL,
    PRIMARY KEY (id),
    CONSTRAINT fk_just_fiche   FOREIGN KEY (idVisiteur, mois) REFERENCES fichefrais(idVisiteur, mois),
    CONSTRAINT fk_just_forfait FOREIGN KEY (idFraisForfait)   REFERENCES fraisforfait(id)
) ENGINE=InnoDB;
