-- =====================================================================
-- GSB Frais — Script 1/2 : création de la base et des tables
-- ---------------------------------------------------------------------
-- Point de départ : base "gsb_frais" fournie par GSB (2011).
-- Adaptations (cf. cahier des charges §6 et MLD dans docs/) :
--   1. Visiteur -> utilisateur + colonne role ('visiteur' / 'comptable' / 'admin')
--   2. mdp en VARCHAR(255) pour stocker un hachage password_hash()
--   3. lignefraishorsforfait.refuse (booléen) au lieu du préfixe "REFUSE :"
--   4. fichefrais.idComptable : quel comptable a validé la fiche
--   5. utilisateur.photo : photo de profil facultative (nom du fichier, image hors de public/)
--   6. Frais réels plafonnés (le forfait étape ETP est supprimé) :
--      - fraisforfait.saisieMontant : le visiteur saisit le montant réellement dépensé
--        (repas, nuitée) ; le montant unitaire devient un PLAFOND par unité.
--        Pour les km, pas de montant saisi : remboursement = km × barème.
--      - lignefraisforfait.montantDepense + surplusAccepte : montant dépensé et
--        décision du comptable quand il dépasse le plafond (RG13)
--      - fichefrais.commentaire : commentaire du visiteur pour le service comptable
--      - table justificatif : tickets et factures déposés (photo ou PDF)
-- Noms de tables en minuscules : évite les soucis de casse entre
-- Windows (WAMP) et macOS/Linux (MAMP / serveur).
--
-- Utilisation : phpMyAdmin > onglet SQL > coller et exécuter,
-- ou en ligne de commande :  mysql -u root -p < 01_structure.sql
-- =====================================================================

-- Encodage de la connexion : sans cette ligne, les accents peuvent être mal enregistrés
SET NAMES utf8mb4;

DROP DATABASE IF EXISTS gsb_frais;
CREATE DATABASE gsb_frais CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE gsb_frais;

-- ---------------------------------------------------------------------
-- Tables de référence (créées en premier car les autres pointent dessus)
-- ---------------------------------------------------------------------

-- États possibles d'une fiche : CR, CL, VA, RB
CREATE TABLE etat (
    id      CHAR(2)     NOT NULL,
    libelle VARCHAR(30) NOT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB;

-- Frais forfaitisés : le montant est en base, jamais codé en dur dans le PHP
-- montant = barème par unité. Si saisieMontant = TRUE, c'est un PLAFOND : le visiteur
-- saisit ce qu'il a réellement dépensé (ex. repas : 25 € max par repas).
CREATE TABLE fraisforfait (
    id            CHAR(3)      NOT NULL,
    libelle       VARCHAR(30)  NOT NULL,
    montant       DECIMAL(5,2) NOT NULL,
    saisieMontant BOOLEAN      NOT NULL DEFAULT TRUE,   -- FALSE pour les km (montant calculé)
    PRIMARY KEY (id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Utilisateurs (ex-table Visiteur)
-- Un utilisateur a UN seul profil : visiteur, comptable ou admin.
-- admin : gère les comptes utilisateurs et a aussi accès aux fonctions du comptable.
-- ---------------------------------------------------------------------
CREATE TABLE utilisateur (
    id           CHAR(4)      NOT NULL,              -- matricule GSB (ex : a131)
    nom          VARCHAR(30)  NOT NULL,
    prenom       VARCHAR(30)  NOT NULL,
    login        VARCHAR(20)  NOT NULL,
    mdp          VARCHAR(255) NOT NULL,              -- hachage, jamais en clair
    adresse      VARCHAR(50)  DEFAULT NULL,
    cp           CHAR(5)      DEFAULT NULL,
    ville        VARCHAR(30)  DEFAULT NULL,
    dateEmbauche DATE         DEFAULT NULL,
    role         ENUM('visiteur','comptable','admin') NOT NULL DEFAULT 'visiteur',
    photo        VARCHAR(60)  DEFAULT NULL,             -- nom du fichier dans web/stockage/photos/ (facultatif)
    PRIMARY KEY (id),
    UNIQUE KEY uk_utilisateur_login (login)          -- deux comptes ne peuvent pas avoir le même login
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Fiche de frais : une par visiteur et par mois (AAAAMM)
-- ---------------------------------------------------------------------
CREATE TABLE fichefrais (
    idVisiteur      CHAR(4)       NOT NULL,
    mois            CHAR(6)       NOT NULL,          -- ex : 202612
    nbJustificatifs INT           NOT NULL DEFAULT 0,
    montantValide   DECIMAL(10,2) DEFAULT NULL,      -- calculé à la validation (RG12)
    dateModif       DATE          NOT NULL,          -- mise à jour à chaque changement d'état (RG11)
    idEtat          CHAR(2)       NOT NULL DEFAULT 'CR',
    idComptable     CHAR(4)       DEFAULT NULL,      -- renseigné à la validation
    commentaire     VARCHAR(500)  DEFAULT NULL,      -- message du visiteur au service comptable
    PRIMARY KEY (idVisiteur, mois),
    CONSTRAINT fk_fiche_visiteur  FOREIGN KEY (idVisiteur)  REFERENCES utilisateur(id),
    CONSTRAINT fk_fiche_etat      FOREIGN KEY (idEtat)      REFERENCES etat(id),
    CONSTRAINT fk_fiche_comptable FOREIGN KEY (idComptable) REFERENCES utilisateur(id)
) ENGINE=InnoDB;

-- Quantité et montant dépensé pour chaque forfait d'une fiche (association porteuse CONTENIR)
CREATE TABLE lignefraisforfait (
    idVisiteur     CHAR(4)       NOT NULL,
    mois           CHAR(6)       NOT NULL,
    idFraisForfait CHAR(3)       NOT NULL,
    quantite       INT           NOT NULL DEFAULT 0,
    montantDepense DECIMAL(10,2) DEFAULT NULL,           -- NULL quand le forfait ne le demande pas (km)
    surplusAccepte BOOLEAN       NOT NULL DEFAULT FALSE, -- RG13 : décision du comptable sur le dépassement
    PRIMARY KEY (idVisiteur, mois, idFraisForfait),
    CONSTRAINT fk_lff_fiche   FOREIGN KEY (idVisiteur, mois) REFERENCES fichefrais(idVisiteur, mois),
    CONSTRAINT fk_lff_forfait FOREIGN KEY (idFraisForfait)   REFERENCES fraisforfait(id)
) ENGINE=InnoDB;

-- Lignes hors forfait d'une fiche
CREATE TABLE lignefraishorsforfait (
    id         INT           NOT NULL AUTO_INCREMENT,
    idVisiteur CHAR(4)       NOT NULL,
    mois       CHAR(6)       NOT NULL,
    libelle    VARCHAR(100)  NOT NULL,               -- RG1 : 100 caractères max
    date       DATE          NOT NULL,               -- date d'engagement
    montant    DECIMAL(10,2) NOT NULL,
    refuse     BOOLEAN       NOT NULL DEFAULT FALSE, -- RG4 : refusé mais jamais supprimé
    PRIMARY KEY (id),
    CONSTRAINT fk_lhf_fiche FOREIGN KEY (idVisiteur, mois) REFERENCES fichefrais(idVisiteur, mois)
) ENGINE=InnoDB;

-- Justificatifs (tickets, factures) déposés par le visiteur pour un type de frais forfaitisé.
-- Plusieurs justificatifs possibles par type. Seul le NOM du fichier est en base :
-- le fichier est rangé dans web/stockage/justificatifs/, hors de public/.
CREATE TABLE justificatif (
    id             INT          NOT NULL AUTO_INCREMENT,
    idVisiteur     CHAR(4)      NOT NULL,
    mois           CHAR(6)      NOT NULL,
    idFraisForfait CHAR(3)      NOT NULL,
    fichier        VARCHAR(60)  NOT NULL,                -- nom choisi par le serveur
    nomOrigine     VARCHAR(100) NOT NULL,                -- nom du fichier chez le visiteur (affichage)
    dateDepot      DATE         NOT NULL,
    PRIMARY KEY (id),
    CONSTRAINT fk_just_fiche   FOREIGN KEY (idVisiteur, mois) REFERENCES fichefrais(idVisiteur, mois),
    CONSTRAINT fk_just_forfait FOREIGN KEY (idFraisForfait)   REFERENCES fraisforfait(id)
) ENGINE=InnoDB;
