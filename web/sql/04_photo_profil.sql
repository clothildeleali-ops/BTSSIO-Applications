-- =====================================================================
-- GSB Frais — Script 4 : photo de profil (migration)
-- ---------------------------------------------------------------------
-- À exécuter UNE fois sur une base gsb_frais déjà installée.
-- Les données sont conservées. (Une base recréée avec la version actuelle
-- de 01_structure.sql n'en a pas besoin.)
--
-- La colonne contient seulement le NOM du fichier (ex : a131_3f9c0b7e21d4a865.jpg).
-- L'image elle-même est rangée dans web/stockage/photos/, hors de public/.
-- =====================================================================
SET NAMES utf8mb4;
USE gsb_frais;

ALTER TABLE utilisateur
    ADD COLUMN photo VARCHAR(60) DEFAULT NULL AFTER role;
