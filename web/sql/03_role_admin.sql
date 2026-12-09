-- =====================================================================
-- GSB Frais — Script 3 : ajout du rôle « admin » (migration)
-- ---------------------------------------------------------------------
-- À exécuter UNE fois sur une base gsb_frais déjà installée avec les scripts 1 et 2,
-- quand elle a été créée avant l'ajout du rôle admin. Les données sont conservées.
-- (Une base recréée avec la version actuelle de 01_structure.sql n'en a pas besoin.)
--
-- Le premier compte administrateur se crée ensuite avec le script :
--   php scripts/creerAdmin.php <matricule> <login> <nom> <prénom>
-- qui demande le mot de passe au clavier : aucun mot de passe n'est écrit dans le dépôt.
-- =====================================================================
SET NAMES utf8mb4;
USE gsb_frais;

-- MODIFY redéfinit la colonne : on ajoute 'admin' à la liste des valeurs autorisées
ALTER TABLE utilisateur
    MODIFY role ENUM('visiteur','comptable','admin') NOT NULL DEFAULT 'visiteur';
