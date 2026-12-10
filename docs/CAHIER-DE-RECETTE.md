# Cahier de recette — GSB Frais (application web)

| | |
|---|---|
| **Application** | GSB Frais, application web (modules Visiteur et Comptable) |
| **Version testée** | 0.9.0 — évolution « frais réels plafonnés » (RG13) : suppression du forfait étape, montant dépensé, justificatifs, commentaire |
| **Date de la recette** | 10/12/2026 (première recette : 09/12/2026, version 0.7.0) |
| **Référence** | Cahier des charges, §9.3 « Critères de recette » et §7 « Exigences non fonctionnelles » ; évolution RG13 décrite dans la documentation technique (§5.1) |
| **Testeuse** | Clothilde Leali |
| **Décision** | **Recette prononcée, avec 2 réserves** (voir §5) |

---

## 1. Conditions de test

| Élément | Valeur |
|---|---|
| Base de données | **base neuve** : `sql/01_structure.sql` puis `sql/02_jeu_essai.sql` |
| Date du système | 10/12/2026 → mois courant **202612** (le jeu d'essai contient les fiches de septembre à novembre 2026) |
| Serveur | PHP 8.3 (serveur intégré `php -S`), MariaDB 10.11 |
| Navigateur (contrôles d'affichage) | Chromium, largeurs 1024 px et 390 px |
| Comptes utilisés | visiteur `lvillachane` (Louis Villechalane, a131) · comptable `sdurand` (Sophie Durand, k01) · visiteur `dandre` (a17) pour les fiches d'un autre visiteur |

**Méthode** : les scénarios sont automatisés dans `web/tests/recette.sh` (111 vérifications). Le script pilote l'application comme un navigateur (connexion, jetons CSRF, formulaires), puis contrôle **à la fois la page affichée et le contenu de la base**. Il peut être relancé à tout moment :

```bash
cd web
php -S localhost:8000 -t public          # dans un premier terminal
bash tests/recette.sh                     # dans un second terminal
```

> ⚠️ Le script **réinitialise la base `gsb_frais`**. À n'utiliser qu'en local.

**Ordre de passage** : les critères suivent le déroulement réel d'une campagne. Le script de clôture (critère 11) est donc joué **avant** la validation (critère 8), puisque UC4 a pour précondition des fiches clôturées.

---

## 2. Synthèse des critères de recette (§9.3)

| # | Critère du cahier des charges | Vérifications | Résultat |
|---|---|---|---|
| 1 | Connexion visiteur et comptable ; refus avec identifiants erronés ; déconnexion | 7 | ✅ Conforme |
| 2 | Un visiteur ne peut pas ouvrir une page Comptable ni la fiche d'un autre visiteur (test par URL) | 6 | ✅ Conforme |
| 3 | Première saisie du mois : fiche créée à 0 et fiche précédente clôturée | 7 | ✅ Conforme |
| 4 | Contrôles de saisie des forfaits et hors forfait avec les messages attendus | 15 | ✅ Conforme |
| 5 | Suppression d'un hors forfait après confirmation | 4 | ✅ Conforme |
| 6 | Fiche clôturée non modifiable par le visiteur | 7 | ✅ Conforme |
| 7 | Consultation d'une fiche passée avec état, date et montant | 5 | ✅ Conforme |
| 8 | Validation : correction d'un forfait, refus (« REFUSE : »), report sur le mois suivant avec création de fiche | 8 | ✅ Conforme (voir écart E1) |
| 9 | Montant validé conforme à RG12 | 5 | ✅ Conforme |
| 10 | Passage VA puis RB avec mise à jour de la date | 5 | ✅ Conforme |
| 11 | Script de clôture : toutes les fiches CR du mois passent en CL | 7 | ✅ Conforme |
| 12 | Mots de passe hachés en base, requêtes préparées, sorties échappées | 10 | ✅ Conforme |
| 13 | *Évolution* — Frais réels : dépassement du plafond en rouge, justificatifs, commentaire | 17 | ✅ Conforme |
| 14 | *Évolution* — Dépassement de plafond : le comptable accepte ou refuse le surplus (RG13) | 8 | ✅ Conforme |
| | **Total** | **111** | **111 OK, 0 KO** |

---

## 3. Détail des scénarios

### Critère 1 — Connexion / déconnexion (UC1)

| Action | Résultat attendu | Résultat obtenu |
|---|---|---|
| Connexion `lvillachane` / mot de passe correct | accueil visiteur, identité affichée | ✅ |
| Connexion `sdurand` / mot de passe correct | accueil comptable (« Fiches clôturées à valider ») | ✅ |
| `lvillachane` + mauvais mot de passe | « Login ou mot de passe incorrect. » | ✅ |
| Login inconnu | **même** message (on ne révèle pas quels logins existent) | ✅ |
| Bouton de déconnexion, puis `?uc=accueil` | session détruite, retour à la connexion | ✅ |

### Critère 2 — Cloisonnement par URL

| Action (connecté en visiteur) | Résultat attendu | Résultat obtenu |
|---|---|---|
| `?uc=validerFrais` | 403 | ✅ |
| `?uc=validerFrais&visiteur=a17&mois=202611` | 403 | ✅ |
| `?uc=suivrePaiement` | 403 | ✅ |
| `?uc=gererUtilisateurs` | 403 | ✅ |
| `?uc=consulterFrais&mois=202611&visiteur=a17` | aucune donnée de a17 (« Péage autoroute A20 » absent) : c'est **sa** fiche de novembre qui s'affiche | ✅ |

### Critère 3 — Première saisie du mois (RG7)

| Action | Résultat attendu | Résultat obtenu |
|---|---|---|
| Ouvrir la page de saisie en décembre | aucune fiche 202612 créée en base (simple affichage) | ✅ |
| Enregistrer 1 nuitée pour 75 €, 3 repas pour 90 €, 120 km | fiche 202612 créée à l'état CR, datée du jour, 3 lignes de forfait (plus de forfait étape) | ✅ |
| | quantités et montants dépensés en base ; pas de montant pour les km | ✅ |
| | fiche 202611 passée de CR à **CL**, date mise à jour (RG11) | ✅ |
| | message « Les frais forfaitisés ont été enregistrés. » | ✅ |

### Critère 4 — Contrôles de saisie (UC2)

| Saisie | Message attendu | Résultat obtenu |
|---|---|---|
| Quantités `-1`, `2.5`, `abc` | 3 × « Valeur numérique attendue », rien enregistré | ✅ |
| 2 nuitées sans montant | « Saisissez le montant dépensé » | ✅ |
| Montant `12,505` (3 décimales) | « Montant invalide (ex : 48,50) » | ✅ |
| 20 € pour 0 nuitée | « Indiquez la quantité correspondant à ce montant », rien enregistré | ✅ |
| Date, libellé et montant vides | « Le champ date / libellé / montant doit être renseigné » | ✅ |
| Date 31/02/2026 | « La date d'engagement doit être valide » | ✅ |
| Date d'il y a 13 mois | « La date d'engagement doit se situer dans l'année écoulée » | ✅ |
| Montant `abc` | « Valeur numérique attendue » | ✅ |
| Libellé de 101 caractères (RG1) | « Le libellé ne doit pas dépasser 100 caractères », aucune ligne ajoutée | ✅ |
| Saisie valide, montant `12,50` | ligne ajoutée (virgule acceptée, 12.50 en base) | ✅ |

### Critère 5 — Suppression d'un hors forfait

| Action | Résultat attendu | Résultat obtenu |
|---|---|---|
| Bouton « Supprimer » | demande de confirmation (`confirm('Supprimer ce frais hors forfait ?')`) | ✅ |
| Envoi du formulaire avec l'id d'une ligne de a17 | ligne **non** supprimée | ✅ |
| Suppression de sa propre ligne | ligne supprimée, message de confirmation | ✅ |

### Critère 6 — Fiche clôturée non modifiable (RG9)

| Action | Résultat attendu | Résultat obtenu |
|---|---|---|
| Consulter la fiche de novembre (CL) | état « Saisie clôturée », pas de bouton « Modifier » | ✅ |
| Fiche du mois passée en CL, puis ouverture de la saisie | champs désactivés | ✅ |
| Envoi forcé du formulaire de quantités | « Cette fiche est clôturée : elle ne peut plus être modifiée. », quantité inchangée en base | ✅ |

> Pour ce scénario, la fiche du mois courant est passée en CL directement en base (le script de clôture refuse, à juste titre, de clôturer le mois en cours), puis remise en CR.

### Critère 7 — Consultation d'une fiche passée (UC3)

| Action | Résultat attendu | Résultat obtenu |
|---|---|---|
| `?uc=consulterFrais&mois=202610` | état « Validée et mise en paiement », date 13/11/2026, montant validé 873,60 € | ✅ |
| | lignes hors forfait, frais refusé « Cadeau praticien » signalé « Refusé » | ✅ |

### Critère 11 — Script de clôture (UC6, RG8)

| Action | Résultat attendu | Résultat obtenu |
|---|---|---|
| `php scripts/cloturer.php 202611 --simulation` | la fiche de a17 est listée, **rien n'est modifié** | ✅ |
| `php scripts/cloturer.php 202611` | code de retour 0, plus aucune fiche CR en novembre, fiche de a17 en CL datée du jour | ✅ |
| | fiche du mois courant non touchée | ✅ |
| `php scripts/cloturer.php 202612` (mois en cours) | refusé, code de retour 1 | ✅ |

### Critère 8 — Validation (UC4)

Fiche de Louis Villechalane, novembre 2026 (état CL).

| Action | Résultat attendu | Résultat obtenu |
|---|---|---|
| Ouverture de la fiche | commentaire du visiteur affiché | ✅ |
| Correction du montant des nuitées 228,00 → 220,00 € | enregistrée (RG10 : pas d'historique) | ✅ |
| Refus de « Location salle conférence Cahors » | ligne **conservée**, marquée refusée, affichée barrée avec le badge « Refusé » (RG4) | ✅ |
| Report de « Péage autoroute A20 » (a17, qui n'a pas de fiche en décembre) | fiche 202612 de a17 **créée** (CR, 3 forfaits), ligne rattachée à décembre (RG5) | ✅ |
| Report de « Taxi gare - hôpital » (a131, fiche de décembre existante) | ligne rattachée à la fiche de décembre | ✅ |

### Critère 9 — Montant validé (RG12)

| Action | Résultat attendu | Résultat obtenu |
|---|---|---|
| Validation avec 1 justificatif | état **VA**, montant **668,40 €**, 1 justificatif, comptable k01, date du jour | ✅ |
| Contre-calcul indépendant en SQL | nuitées 220,00 (sous le plafond de 240) + repas 231,40 (dépassement accepté) + 350 × 0,62 = **668,40 €** ; hors forfait retenus : 0 € (salle refusée, taxi reporté) | ✅ |
| Seconde validation (double clic) | refusée, fiche inchangée | ✅ |
| Côté visiteur | montant validé 668,40 € visible, avec « Dépassement accepté » sur les repas | ✅ |

### Critère 10 — Passage VA puis RB (UC5)

| Action | Résultat attendu | Résultat obtenu |
|---|---|---|
| Page « Suivi des paiements » | fiche listée dans « Mises en paiement » | ✅ |
| « Marquer comme remboursée » | état **RB**, date de modification passée à la date du jour, message de confirmation | ✅ |
| Tentative de rembourser une fiche CR | refusée (pas de saut d'état) | ✅ |
| Côté visiteur | fiche affichée « Remboursée » | ✅ |

### Critère 12 — Sécurité

| Contrôle | Résultat attendu | Résultat obtenu |
|---|---|---|
| Mots de passe en base | tous au format bcrypt (`$2y$`, 60 caractères), aucun en clair | ✅ |
| Requêtes SQL (relecture automatique du code de `app/` et `scripts/`) | aucune requête `query()`/`exec()` ni `prepare()` construite avec une variable | ✅ |
| Libellé `<script>alert(1)</script>` | affiché comme du texte côté visiteur **et** côté comptable | ✅ |
| Formulaire envoyé sans jeton CSRF | 403 | ✅ |
| Injection dans l'URL (`visiteur=a131' OR '1'='1`) | paramètre ignoré, page normale | ✅ |

### Critère 13 — Évolution : frais réels, justificatifs, commentaire (visiteur)

Fiche de décembre de Louis Villechalane (1 nuitée pour 75 €, 3 repas pour 90 €, 120 km).

| Action | Résultat attendu | Résultat obtenu |
|---|---|---|
| Afficher la saisie | ligne des repas en **rouge** : 90 € > plafond 3 × 25 = 75 € ; « Dépasse le plafond de 15,00 € » | ✅ |
| | remboursé provisoirement : 75,00 € (le plafond) ; dépassement signalé dans le récapitulatif | ✅ |
| | repas sans ticket : « Aucun justificatif déposé » | ✅ |
| Déposer en une fois une photo, un PDF et un script PHP renommé `pirate.jpg` | photo et PDF déposés (« 2 justificatifs déposés. ») ; `pirate.jpg` refusé (« format non accepté ») | ✅ |
| | fichiers dans `stockage/justificatifs/` sous un nom choisi par le serveur, aucune copie dans `public/` | ✅ |
| Ouvrir le justificatif | visiteur propriétaire : 200 (image/jpeg) ; autre visiteur (a17) : **404** ; comptable : 200 | ✅ |
| a17 tente de retirer le justificatif de a131 | refusé | ✅ |
| Le visiteur retire son PDF | supprimé de la base **et** du disque | ✅ |
| Commentaire de 501 caractères | « Le commentaire ne doit pas dépasser 500 caractères » | ✅ |
| Commentaire valide | enregistré sur la fiche ; affiché échappé côté comptable (critère 12) | ✅ |
| Fiche clôturée (critère 6) | dépôt de justificatif et commentaire refusés | ✅ |

### Critère 14 — Évolution : décision du comptable sur un dépassement (RG13)

Fiche de novembre de Louis Villechalane : 8 repas pour 231,40 €, plafond 200 €.

| Action | Résultat attendu | Résultat obtenu |
|---|---|---|
| Ouvrir la fiche | dépassement de 31,40 € listé, bouton « Accepter le dépassement » ; par défaut, surplus non remboursé | ✅ |
| Accepter, puis refuser, puis accepter | la décision change à chaque fois (dernier état : accepté) | ✅ |
| « Accepter » forcé à la main sur les km | refusé (pas de dépassement possible sur les km), message d'erreur | ✅ |
| Montant validé (critère 9) | le dépassement accepté est remboursé : 231,40 € pour les repas | ✅ |

---

## 4. Exigences non fonctionnelles (§7)

| Domaine | Exigence | Vérification | Résultat |
|---|---|---|---|
| Authentification | session régénérée à la connexion, détruite à la déconnexion | critère 1 ; `session_regenerate_id(true)` dans `connecter()` | ✅ |
| Autorisations | rôle contrôlé côté serveur sur chaque page | critère 2 ; table des routes de `public/index.php` | ✅ |
| Mots de passe | `password_hash` / `password_verify` | critère 12 | ✅ |
| Injections SQL | requêtes préparées PDO exclusivement | critère 12 | ✅ |
| XSS | données échappées (`htmlspecialchars` via `e()`) | critère 12 | ✅ |
| CSRF | jeton dans les formulaires qui modifient des données | critère 12 | ✅ |
| Transport | HTTPS obligatoire | non vérifiable en local (serveur HTTP). Le cookie de session passe automatiquement en `Secure` quand le site est en HTTPS | ⚠️ Réserve R1 |
| RGPD | données limitées, jeu d'essai anonymisé | jeu d'essai GSB fictif + une comptable fictive ; aucun mot de passe réel dans le dépôt (`config.php` ignoré par Git) | ✅ |
| Ergonomie | maquettes, messages explicites, montants à 2 décimales | écrans comparés aux maquettes ; montants « 1 988,60 € » | ✅ |
| Compatibilité | Chrome, Firefox, Edge, Safari ; dès 1024 px | toutes les pages des deux profils sans débordement à 1024 px (et 390 px) sous Chromium. Firefox, Edge et Safari : à contrôler à la main | ⚠️ Réserve R2 |
| Maintenabilité | MVC, code commenté, nommage GSB | `c_` / `v_` / `m_`, paramètres `uc` et `action`, guide de développement | ✅ |

---

## 5. Écarts, anomalies et réserves

### Écarts assumés par rapport au cahier des charges

| # | Écart | Justification |
|---|---|---|
| E1 | Un frais refusé n'a **pas** son libellé préfixé par « REFUSE : » : il est marqué par la colonne `refuse` (booléen). | Adaptation n°3 prévue au §6 du cahier des charges. Avantages : le libellé saisi par le visiteur reste intact (pas de troncature), un refus peut être annulé, et les totaux se calculent simplement avec `refuse = FALSE`. À l'écran, la ligne est barrée avec un badge « Refusé ». |
| E2 | Ajout d'un rôle **administrateur** (gestion des comptes). | Le cahier des charges ne prévoit que visiteurs et comptables. L'admin n'a pas accès aux pages des visiteurs. Intégré au MCD version 2 (ADMINISTRATEUR, sous-type de COMPTABLE) et au MLD (`docs/MCD-MLD_GSB-Frais.pdf`). |
| E3 | **Évolution RG13** : le forfait étape (ETP) est supprimé ; pour les nuitées et les repas, le visiteur saisit le montant réellement dépensé, le montant unitaire devient un plafond, et le comptable accepte ou refuse le dépassement. Ajout des justificatifs déposés en ligne et d'un commentaire sur la fiche. | Demande de la maîtrise d'ouvrage après la première recette. Règle et données décrites dans la documentation technique (§5.1), migration `sql/05_frais_reels.sql`. Le cahier des charges (PDF/Word) reste à mettre à jour. |

### Anomalie détectée pendant la recette

| # | Anomalie | Gravité | Correction | Statut |
|---|---|---|---|---|
| A1 | Sur téléphone (390 px), les tableaux de la page de saisie dépassaient à droite (page de 460 px de large). | Mineure (hors exigence, qui fixe 1024 px minimum) | `v_saisirFrais.php` : classe `tableau-adaptatif` et attributs `data-label` ajoutés, comme sur les autres pages. Les lignes s'affichent en cartes sur petit écran. | ✅ Corrigée et retestée |

### Réserves

| # | Réserve | Action à mener |
|---|---|---|
| R1 | HTTPS non testé (environnement local). | Vérifier au déploiement : certificat, redirection HTTP → HTTPS, cookie `GSBFRAIS` marqué `Secure`. |
| R2 | Affichage contrôlé sous Chromium uniquement. | Ouvrir les écrans principaux dans Firefox et Safari (Mac) à 1024 px de large. Edge utilise le même moteur que Chrome. |

---

## 6. Décision

Les **12 critères de recette** du §9.3 sont **conformes** (76 vérifications, 0 échec), et l'anomalie A1 a été corrigée.

La recette est **prononcée sous les réserves R1 et R2**. Une fois ces deux points levés, la version peut être fusionnée dans `main` et livrée avec le tag `web-v1.0`.

| Rôle | Nom | Date | Visa |
|---|---|---|---|
| Développeuse | Clothilde Leali | 09/12/2026 | |
| Recetteur (client GSB) | | | |
