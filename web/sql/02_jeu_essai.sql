-- =====================================================================
-- GSB Frais — Script 2/2 : jeu d'essai
-- ---------------------------------------------------------------------
-- À exécuter APRÈS 01_structure.sql.
-- Données fictives (jeu d'essai GSB d'origine + une comptable fictive).
-- Les mots de passe sont stockés HACHÉS (password_hash, algorithme bcrypt) :
-- c'est ce qu'on a appris au TP11/TP12, ici appliqué au contexte GSB.
-- Les mots de passe en clair des comptes de test sont listés dans
-- web/README.md (uniquement pour les tests en local).
-- =====================================================================
SET NAMES utf8mb4;
USE gsb_frais;

INSERT INTO etat (id, libelle) VALUES
('CR', 'Fiche créée, saisie en cours'),
('CL', 'Saisie clôturée'),
('VA', 'Validée et mise en paiement'),
('RB', 'Remboursée');

-- montant : plafond par unité (NUI, REP) ou barème (KM, montant calculé)
INSERT INTO fraisforfait (id, libelle, montant, saisieMontant) VALUES
('NUI', 'Nuitée hôtel', 80.00, TRUE),
('REP', 'Repas restaurant', 25.00, TRUE),
('KM',  'Frais kilométrique', 0.62, FALSE);

INSERT INTO utilisateur (id, nom, prenom, login, mdp, adresse, cp, ville, dateEmbauche, role) VALUES
('a131', 'Villechalane', 'Louis', 'lvillachane', '$2y$10$ApM2rGtXjCratlWJR/EI7u1LUijW3VU/aRnauJAXQeXvrVhnYdgzu', '8 rue des Charmes', '46000', 'Cahors', '2005-12-21', 'visiteur'),
('a17', 'Andre', 'David', 'dandre', '$2y$10$.GmjRpH/9N6RPjicIv5Wy.QvgjIhc0rLYH7O8OMOcIoB.b/QuP6CC', '1 rue Petit', '46200', 'Lalbenque', '1998-11-23', 'visiteur'),
('a55', 'Bedos', 'Christian', 'cbedos', '$2y$10$X6smXpPdLKM.DazmFtJurO79StSd.Ndh7HfU2MvE57s8.QHNi5Lnq', '1 rue Peranud', '46250', 'Montcuq', '1995-01-12', 'visiteur'),
('a93', 'Tusseau', 'Louis', 'ltusseau', '$2y$10$01tikLQ615BX.xP7a8XIvOkrpf5JyDQxK7WBXObrqjLDtihLYLo3m', '22 rue des Ternes', '46123', 'Gramat', '2000-05-01', 'visiteur'),
('b13', 'Bentot', 'Pascal', 'pbentot', '$2y$10$iC2qJRyVrrroHdIMpOwmwe8Dk9RnJndXI4M12mFLzCZyRX2iUs4kS', '11 allée des Cerises', '46512', 'Bessines', '1992-07-09', 'visiteur'),
('b16', 'Bioret', 'Luc', 'lbioret', '$2y$10$EGcRZslA848BC.CMIcB5UeOxBmaq0SwrEq3lhLWV5dyNLGEZ9ok/e', '1 Avenue gambetta', '46000', 'Cahors', '1998-05-11', 'visiteur'),
('b19', 'Bunisset', 'Francis', 'fbunisset', '$2y$10$B8NC5l00jg4zub6RPD3AAONOaMR9boOJUoeWSKKUrx7NldEqglUNK', '10 rue des Perles', '93100', 'Montreuil', '1987-10-21', 'visiteur'),
('b25', 'Bunisset', 'Denise', 'dbunisset', '$2y$10$yZNmAvhfctMemCVhRY..iePiiQNCQKGcyAgQ1hRkkmXVlOe8qW0dW', '23 rue Manin', '75019', 'Paris', '2010-12-05', 'visiteur'),
('k01', 'Durand', 'Sophie', 'sdurand', '$2y$10$CwVq3tdDEwzkQv/7MzMdIu637ARPJvjnJl4OoizEhsbsNTultTHfu', '1 rue de la Comptabilité', '75015', 'Paris', '2015-03-02', 'comptable');

-- ---------------------------------------------------------------------
-- Quelques fiches pour Louis Villechalane (a131), comme sur les maquettes
-- ---------------------------------------------------------------------
INSERT INTO fichefrais (idVisiteur, mois, nbJustificatifs, montantValide, dateModif, idEtat, idComptable) VALUES
('a131', '202609', 1, 772.50, '2026-10-28', 'RB', 'k01'),
('a131', '202610', 1, 873.60, '2026-11-13', 'VA', 'k01'),
('a131', '202611', 0, NULL,    '2026-11-04', 'CR', NULL),
('a17',  '202611', 0, NULL,    '2026-11-02', 'CR', NULL);

-- montantDepense : ce que le visiteur a réellement payé (NULL pour les km).
-- a131 novembre : 8 repas pour 231,40 € > plafond 8 × 25 = 200 € -> dépassement de 31,40 € (RG13)
INSERT INTO lignefraisforfait (idVisiteur, mois, idFraisForfait, quantite, montantDepense, surplusAccepte) VALUES
('a131', '202609', 'NUI', 3, 228.00, FALSE), ('a131', '202609', 'REP', 8,  200.00, FALSE), ('a131', '202609', 'KM', 500, NULL, FALSE),
('a131', '202610', 'NUI', 4, 305.00, FALSE), ('a131', '202610', 'REP', 10, 250.00, FALSE), ('a131', '202610', 'KM', 410, NULL, FALSE),
('a131', '202611', 'NUI', 3, 228.00, FALSE), ('a131', '202611', 'REP', 8,  231.40, FALSE), ('a131', '202611', 'KM', 350, NULL, FALSE),
('a17',  '202611', 'NUI', 2, 160.00, FALSE), ('a17',  '202611', 'REP', 5,  118.00, FALSE), ('a17',  '202611', 'KM', 220, NULL, FALSE);

-- Commentaire du visiteur pour le service comptable
UPDATE fichefrais SET commentaire = 'Repas du 18/11 avec deux praticiens de l''hôpital de Cahors : addition plus élevée que d''habitude.'
WHERE idVisiteur = 'a131' AND mois = '202611';

INSERT INTO lignefraishorsforfait (idVisiteur, mois, libelle, date, montant, refuse) VALUES
('a131', '202609', 'Parking aéroport Toulouse',        '2026-09-14', 34.50, FALSE),
('a131', '202610', 'Repas avec praticiens',            '2026-10-09', 64.40, FALSE),
('a131', '202610', 'Cadeau praticien',                 '2026-10-21', 45.00, TRUE),
('a131', '202611', 'Location salle conférence Cahors', '2026-11-06', 250.00, FALSE),
('a131', '202611', 'Taxi gare - hôpital',              '2026-11-18', 76.50, FALSE),
('a17',  '202611', 'Péage autoroute A20',              '2026-11-12', 18.70, FALSE);
