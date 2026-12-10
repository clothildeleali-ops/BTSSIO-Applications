# Guide de développement — GSB Frais (application web)

Ce guide explique **dans quel ordre** construire l'application et **pourquoi**, en partant de ce qu'on a appris dans les TP de connexion :

| TP | Ce qu'on y a appris | Où on le retrouve dans GSB Frais |
|---|---|---|
| **TP08** Formulaire de connexion | formulaire POST, `$_SESSION`, page protégée, déconnexion | `v_connexion.php`, `c_connexion.php`, `c_accueil.php` |
| **TP11** Inscription sécurisée | `require_once`, `trim`, `password_hash` / `password_verify`, `session_regenerate_id`, `htmlspecialchars` | `includes/`, `auth.php`, fonction `e()` |
| **TP12** MySQL avec PDO | base + clés étrangères, `config/database.php`, requêtes préparées, rôles en session, `verifierConnexion()` / `verifierAdmin()` | `sql/`, `models/database.php`, `m_utilisateur.php`, `verifierRole()` |

---

## L'ordre de construction (et pourquoi cet ordre)

On construit **de bas en haut** : d'abord ce dont tout le reste dépend.

```
 1. Base de données          ← tout le reste lit/écrit dedans
 2. Connexion PDO + config   ← nécessaire pour lire la base
 3. Squelette MVC            ← le "cadre" où ranger chaque page
 4. UC1 Connexion            ← sans elle, aucune page protégée n'est testable
 5. Accueils par rôle        ← vérifie que visiteur et comptable sont bien séparés
 6. UC2 Saisir la fiche      ← crée les données dont dépendent toutes les suites
 7. UC3 Consulter ses fiches ← lecture seule, réutilise les modèles de l'étape 6
 8. UC6 Script de clôture    ← fait passer les fiches CR → CL (prérequis de UC4)
 9. UC4 Valider une fiche    ← le plus complexe : corrections, refus, report, RG12
10. UC5 Suivi du paiement    ← simple : VA → RB
 ─────────── ✅ FAIT ───────────
11. Recette + tag web-v1.0
```

Le module Visiteur passe avant le module Comptable parce que le comptable **valide des fiches que le visiteur a saisies** : sans UC2, rien à valider.

---

## ✅ Étape 1 — La base de données (`web/sql/`)

**Point de départ** : la base `gsb_frais` fournie par GSB (`ContexteGSB-V1.2/.../GSB-BDD`).
**Adaptations** (cahier des charges §6 et ton MLD) :

1. `Visiteur` devient **`utilisateur`** avec une colonne **`role`** (`visiteur` / `comptable`).
   → Même idée que la table `roles` du TP12, mais en plus simple : on n'a que 2 rôles fixes, un `ENUM` suffit.
2. `mdp` passe de `CHAR(20)` à **`VARCHAR(255)`** : un hachage bcrypt fait 60 caractères (TP12 : « VARCHAR(255) permet de stocker le hachage »).
3. `lignefraishorsforfait.refuse` (booléen) : un frais refusé n'est jamais supprimé (RG4).
4. `fichefrais.idComptable` : trace quel comptable a validé (association VALIDER de ton MCD).
5. `login` est **UNIQUE** (comme `email UNIQUE` au TP12).

Les mots de passe du jeu d'essai sont **déjà hachés** dans `02_jeu_essai.sql` : c'est le rôle que jouait `initdb.php` au TP12, sans avoir à laisser un script dangereux sur le serveur.

> `SET NAMES utf8mb4;` en tête des scripts : sans ça, selon le client MySQL, « Remboursée » peut être enregistré en « RemboursÃ©e ».

## ✅ Étape 2 — Connexion PDO (`config/` + `app/models/database.php`)

- `config/config.php` contient les identifiants → **ignoré par Git** (`.gitignore`). Sur GitHub il n'y a que `config.example.php`.
- `getPdo()` = le `config/database.php` du TP12 mis dans une fonction. Le mot-clé `static` fait que la connexion est **créée une seule fois** par page, même si 5 modèles l'utilisent.
- Les mêmes options que le TP12 : `ERRMODE_EXCEPTION`, `FETCH_ASSOC`, `EMULATE_PREPARES => false`.

## ✅ Étape 3 — Le squelette MVC (`public/index.php`)

Aux TP, chaque page (`login.php`, `welcome.php`…) était un fichier appelé directement et devait recopier `session_start()` + la vérification de connexion. Avec plus de 10 pages, on finit par en oublier une → faille.

**Solution MVC + point d'entrée unique** : toutes les URL passent par `index.php?uc=...&action=...`.

```
Navigateur ──► public/index.php  (session, sécurité, choix de la page)
                    │
                    ▼
            controllers/c_xxx.php  (logique : lit $_POST, appelle les modèles)
               │            │
               ▼            ▼
      models/m_xxx.php   views/v_xxx.php
      (SQL uniquement)   (HTML uniquement)
```

- **Modèle** : seul endroit où il y a du SQL.
- **Vue** : seul endroit où il y a du HTML. Chaque donnée affichée passe par `e()` (= `htmlspecialchars`).
- **Contrôleur** : fait le lien, ne contient ni SQL ni HTML.
- Seul `public/` est accessible au navigateur : `config/` et `app/` sont hors de portée (c'est la version propre du `data/.htaccess` du TP11).

La **table des routes** dans `index.php` dit pour chaque page quel contrôleur appeler et **quels rôles ont le droit** :

```php
'accueil'      => ['controleur' => 'c_accueil.php',      'roles' => ['visiteur', 'comptable']],
'validerFrais' => ['controleur' => 'c_validerFrais.php', 'roles' => ['comptable']],
```

Ajouter une page = ajouter une ligne. La vérification est **automatique** : un visiteur qui tape `?uc=validerFrais` dans l'URL reçoit une erreur 403 (critère de recette « test par URL »).

Nommage repris de l'appli GSB d'origine (`gsbMVC`) : `c_` pour les contrôleurs, `v_` pour les vues, paramètres `uc` et `action`.

## ✅ Étape 4 — UC1 Se connecter / se déconnecter

C'est exactement le `login.php` final du TP12, réparti en MVC :

| TP12 `login.php` | GSB Frais |
|---|---|
| `$sql = $pdo->prepare("SELECT ... WHERE email = ?")` | `getUtilisateurParLogin()` dans `m_utilisateur.php` |
| `if ($user && password_verify(...))` | identique dans `c_connexion.php` |
| `session_regenerate_id(true); $_SESSION[...] = ...` | `connecter()` dans `auth.php` |
| `echo "Email ou mot de passe incorrect."` | `afficherVue('v_connexion', ['erreur' => ...])` |
| `logout.php` | `deconnecter()` dans `auth.php` |

Ce qui a été **ajouté** par rapport au TP :

- **Jeton CSRF** (`csrf.php`) : exigé par le cahier des charges. Chaque formulaire contient un champ caché aléatoire ; sans lui la requête est refusée (403).
- **Déconnexion en POST** (bouton dans un petit formulaire) au lieu d'un lien : un site externe ne peut pas déconnecter l'utilisateur à son insu.
- **Message d'erreur identique** pour un login inconnu et un mauvais mot de passe : on ne révèle pas quels logins existent.
- Le **login est réaffiché** après une erreur (pas le mot de passe).
- **Cookie de session** `HttpOnly` (illisible en JavaScript) et `SameSite=Lax`.
- La déconnexion **supprime aussi le cookie** du navigateur.

## ✅ Étape 5 — Accueils par rôle

`c_accueil.php` = le `welcome.php` du TP12 : le contenu change selon `$_SESSION['role']`.

- Visiteur : ses dernières fiches. ⚠️ L'id passé au modèle vient **de la session**, jamais de l'URL : un visiteur ne peut pas lire les fiches d'un autre.
- Comptable : compteurs par état + fiches clôturées à valider.

### Tests effectués (tous OK)

| Test | Résultat attendu |
|---|---|
| Accès à `?uc=accueil` sans être connecté | redirection vers la connexion |
| Mauvais mot de passe / login inconnu / champs vides | message d'erreur, login réaffiché |
| Formulaire envoyé sans jeton CSRF | 403 |
| Connexion `lvillachane` / `jux7g` | accueil visiteur, identifiant de session changé |
| Connexion `sdurand` / `compta26` | accueil comptable |
| `?uc=connexion` alors que connecté | redirection vers l'accueil |
| Page inexistante | 404 |
| Déconnexion par simple lien GET | refusée (reste connecté) |
| Déconnexion par le bouton | session détruite, accueil inaccessible |
| `<script>` saisi dans le login | affiché comme texte (échappé) |

---

## ✅ Étape 6 — UC2 Saisir la fiche du mois (branche `web/saisie-frais`)

**Fichiers** : `c_saisirFrais.php`, `v_saisirFrais.php`, fonctions ajoutées dans `m_fichefrais.php`, messages « flash » dans `fonctions.php` et `v_entete.php`, route `saisirFrais` (rôle `visiteur`) dans `index.php`.

### Le principe de la page

Une seule page, trois formulaires (quantités, ajout hors forfait, suppression), chacun avec son `action` :

```
GET  ?uc=saisirFrais                              → affiche la fiche du mois
POST ?uc=saisirFrais&action=majForfait            → enregistre les 4 quantités
POST ?uc=saisirFrais&action=ajouterHorsForfait    → ajoute une ligne
POST ?uc=saisirFrais&action=supprimerHorsForfait  → supprime une ligne
```

**Schéma POST → redirection → GET** : si les données sont bonnes, on enregistre puis on **redirige** vers l'affichage avec un message de succès. Sinon, on **réaffiche** la page directement avec les erreurs et les valeurs tapées. Pourquoi rediriger ? Si l'utilisateur actualise la page après un ajout, le navigateur renverrait le formulaire et la ligne serait ajoutée **deux fois**. Après une redirection, actualiser ne fait qu'un simple GET.

Comme on ne peut pas passer de variable à travers une redirection, le message de succès est rangé en session (`ajouterMessage()`), puis affiché et effacé par la page suivante (`lireMessages()`). C'est ce qu'on appelle un message *flash*.

### RG7 — Première saisie du mois

La fiche n'est **pas** créée quand on ouvre la page : elle l'est au **premier enregistrement valide** (`creerFicheSiPremiereSaisie()`). Avant, la page affiche les forfaits à 0 grâce à un `LEFT JOIN` sur `fraisforfait`. Ainsi :
- respect littéral de RG7 (« à la première saisie ») ;
- une simple visite de la page (GET) ne modifie jamais la base ;
- une saisie invalide ne crée rien.

`creerNouvelleFiche()` fait 3 requêtes dans une **transaction** : clôturer la fiche précédente encore en CR, créer la fiche (CR), créer une ligne à 0 par forfait (`INSERT ... SELECT` depuis `fraisforfait` : aucun forfait codé en dur). `beginTransaction()` / `commit()` / `rollBack()` garantissent que c'est « tout ou rien ».

### Contrôles de saisie (messages du cahier des charges)

| Saisie | Contrôle | Message |
|---|---|---|
| Quantité | chiffres uniquement (`ctype_digit`), donc ni négatif ni décimal | Valeur numérique attendue |
| Champ hors forfait vide | `=== ''` après `trim` | Le champ date / libellé / montant doit être renseigné |
| Date | `DateTime::createFromFormat('!Y-m-d')` + relecture : refuse le 31/02 | La date d'engagement doit être valide |
| Date | plus vieille qu'un an (RG2) | La date d'engagement doit se situer dans l'année écoulée |
| Date | dans le futur (ajout de bon sens) | La date d'engagement ne peut pas être dans le futur |
| Libellé | > 100 caractères (RG1), `mb_strlen` pour compter les accents comme 1 | Le libellé ne doit pas dépasser 100 caractères |
| Montant | regex `^\d{1,8}([.,]\d{1,2})?$` et > 0, virgule acceptée | Valeur numérique attendue |

Les attributs HTML (`maxlength`, `type="date"`) aident l'utilisateur, mais **seul le contrôle PHP compte** : n'importe qui peut modifier le HTML ou envoyer une requête à la main.

### Sécurité propre à cette page

- Visiteur **et** mois viennent de la session et de l'horloge du serveur, jamais du formulaire.
- Les forfaits enregistrés sont ceux **de la base** : un champ `quantites[XXX]` ajouté à la main est ignoré.
- Suppression : `DELETE ... WHERE id = ? AND idVisiteur = ? AND mois = ?`. Changer l'id dans le formulaire ne permet pas de supprimer la ligne d'un autre visiteur ni celle d'une fiche passée (« Ligne introuvable »).
- RG9 : si la fiche n'est plus en CR, tout POST est refusé et les champs sont désactivés.
- Suppression en POST + jeton CSRF + `confirm()` JavaScript.
- Chaque modification met à jour `dateModif`.

### Tests effectués (tous OK)

| Test | Résultat |
|---|---|
| Ouvrir la page en décembre sans fiche | forfaits à 0, « Pas encore créée », rien en base |
| Quantités `abc`, `-1`, `2.5` | 3 × « Valeur numérique attendue », aucune fiche créée |
| Première saisie valide (3 / 5 / 12 / 640) | fiche 202612 en CR, fiche 202611 passée en **CL** (RG7), 4 lignes |
| Champ `quantites[XXX]` ajouté à la main | ignoré |
| Hors forfait vide / 31 février / > 1 an / futur / montant `abc` ou `-5` / libellé de 101 caractères | message attendu pour chaque cas |
| Ajout `86,50` (virgule) puis `240` | total provisoire **1 753,30 €** (= maquette) |
| Libellé contenant `<b>` | affiché comme texte (XSS bloqué) |
| Supprimer la ligne d'un autre visiteur (id modifié) | « Ligne introuvable », ligne intacte |
| Supprimer sa ligne | supprimée |
| Formulaire sans jeton CSRF | 403 |
| Fiche passée en CL puis tentative de modification | refusée, champs désactivés (RG9) |
| Comptable qui ouvre `?uc=saisirFrais` | 403 |
| Comptable après la saisie de Louis | sa fiche de novembre apparaît dans « Fiches clôturées à valider » |

## ✅ Étape 7 — UC3 Consulter mes fiches (branche `web/consultation`)

**Fichiers** : `c_consulterFrais.php`, `v_consulterFrais.php`, `getMoisDisponibles()` dans `m_fichefrais.php`, `libelleCourtEtat()` et `deMois()` dans `fonctions.php`, route `consulterFrais` (rôle `visiteur`).

### Le principe

Page en **lecture seule**, donc uniquement en GET (aucun jeton CSRF nécessaire : rien n'est modifié). Trois paramètres d'URL, tous facultatifs :

| Paramètre | Exemple | Rôle |
|---|---|---|
| `mois` | `202610` | fiche à afficher (par défaut : la plus récente) |
| `annee` | `2026` | filtre la liste des mois |
| `etat` | `RB` | filtre la liste des mois |

À gauche, les filtres et la liste des mois ; à droite, le détail de la fiche : état, date, justificatifs, montant, frise CR → CL → VA → RB, frais forfaitisés et hors forfait (refusés barrés).

### Réutilisation

`getFicheFrais()`, `getLignesFraisForfait()`, `getLignesHorsForfait()` (écrites pour UC2) et `calculerTotalFiche()` (écrite pour l'accueil) sont réutilisées telles quelles. C'est l'intérêt de mettre le SQL dans des fonctions de modèle.

### Règles

- **Période** : les fiches depuis le 1ᵉʳ janvier de l'année précédente (UC3 du cahier des charges). Une fiche plus ancienne demandée par l'URL n'est pas affichée.
- **Montant** : si la fiche est validée, on affiche `montantValide` (figé en base). Sinon, un **total provisoire** calculé selon RG12.
- **Frise** : la base ne garde que la date du **dernier** changement d'état (`dateModif`). La frise colore les étapes passées, et seule l'étape actuelle porte une date. On n'invente pas de dates qu'on n'a pas.
- **Bouton « Modifier »** : seulement pour la fiche du mois courant encore en CR (RG9).

### Sécurité

- Toutes les requêtes utilisent l'id du visiteur **en session**. `?mois=202610` affiche **sa** fiche d'octobre, jamais celle d'un autre visiteur (testé avec une fiche d'octobre existant chez un autre visiteur).
- **Liste blanche** pour les paramètres : `annee` doit être l'une des 2 années proposées, `etat` l'un des 4 codes, `mois` 6 chiffres (expression régulière). Toute autre valeur est ignorée.
- Les filtres construisent la requête morceau par morceau (`$sql .= ' AND idEtat = ?'`), mais les **valeurs passent toujours par des `?`**. On ajoute du SQL écrit par nous, jamais une donnée de l'utilisateur.

### Détails d'affichage corrigés pendant les tests

- **Élision** : « Fiche **d'**octobre » et non « Fiche de octobre » (fonction `deMois()`, aussi utilisée sur l'accueil).
- **Montants insécables** : `formatMontant()` utilise des espaces insécables, donc « 1 988,60 € » n'est jamais coupé sur deux lignes.
- **Débordement sur téléphone** : une colonne de grille CSS ne rétrécit pas sous la largeur de son contenu. Il faut `min-width: 0` sur les enfants de la grille.

### Tests effectués (tous OK)

| Test | Résultat |
|---|---|
| Page sans paramètre | liste des mois depuis janvier 2025, fiche la plus récente affichée |
| `?mois=202610` | fiche d'octobre, 1 988,60 €, frais « Cadeau » barré avec badge « Refusé », frise à l'étape Validée |
| Filtre année 2025 / état Remboursée / 2026 + Validée | uniquement les mois correspondants |
| Clic sur un mois avec un filtre actif | le filtre est conservé |
| Fiche de décembre 2024 (avant la période) | « Pas de fiche de frais pour ce mois » |
| Mois sans fiche | même message |
| Mois existant chez un autre visiteur seulement | aucune de ses données affichée |
| `mois=abc`, `annee=1999`, `etat=ZZ' OR 1=1`, paramètres en tableau | ignorés, pas d'erreur |
| Fiche de novembre (pas le mois courant) | lecture seule, pas de bouton Modifier |
| Comptable sur `?uc=consulterFrais` | 403 |
| Visiteur sans aucune fiche | « Aucune fiche à afficher » |
| Largeur téléphone (390 px) sur accueil, saisie, consultation | aucun débordement |

## ✅ Étape 8 — UC6 Script de clôture (branche `web/cloture`)

**Fichiers** : `web/scripts/cloturer.php`, et `cloturerFichesMois()` + `getFichesEnCoursDuMois()` dans `m_fichefrais.php`.

### Pourquoi un script et pas une page ?

L'acteur de UC6 est le **Système**, pas un utilisateur : la clôture doit se faire automatiquement le 10 du mois, même si personne n'est connecté. C'est le rôle d'une **tâche planifiée** (cron sous Linux, Planificateur de tâches sous Windows) qui lance un script PHP **en ligne de commande** :

```
0 6 10 * *   php /chemin/vers/web/scripts/cloturer.php
│ │ │  │ │
│ │ │  │ └─ tous les jours de la semaine
│ │ │  └─── tous les mois
│ │ └────── le 10
│ └──────── à 6 h
└────────── minute 0
```

### Ce que fait le script

1. Refuse de tourner s'il n'est pas lancé en ligne de commande (`PHP_SAPI !== 'cli'`).
2. Charge la configuration, la connexion PDO et le modèle, **exactement les mêmes fichiers que l'application web**. Aucune requête n'est dupliquée.
3. Lit le mois à clôturer (par défaut le mois précédent) et le contrôle : format `AAAAMM`, mois de 01 à 12, **mois terminé uniquement** (on ne clôture jamais le mois en cours).
4. Affiche les fiches concernées, puis exécute **une seule requête** :
   ```sql
   UPDATE fichefrais SET idEtat = 'CL', dateModif = CURDATE()
   WHERE mois = ? AND idEtat = 'CR'
   ```
5. Renvoie un **code de retour** : `0` si tout va bien, `1` en cas d'erreur. Une tâche planifiée peut ainsi détecter un échec et alerter.

L'option `--simulation` affiche ce qui serait fait sans rien modifier : utile pour vérifier avant, et pour la démonstration à l'oral.

### Lien avec RG7

Les deux règles clôturent des fiches, mais pas au même moment :
- **RG7** (UC2) : quand un visiteur fait sa première saisie du mois N, **sa** fiche N-1 est clôturée.
- **RG8** (UC6) : le 10, **toutes** les fiches restées en CR sont clôturées. Ce sont celles des visiteurs qui n'ont encore rien saisi le mois suivant.

Les deux combinées garantissent qu'au début de la campagne, toutes les fiches du mois écoulé sont prêtes à être validées.

### Sécurité

- Le fichier est dans `web/scripts/`, **hors de `public/`** : aucune URL ne permet de l'atteindre (testé : 404).
- Même si un serveur était mal configuré et exposait tout le dossier `web/`, le contrôle `PHP_SAPI` renvoie une erreur 403 (testé).
- Le mois passe par une expression régulière puis par une requête préparée : `202611' OR 1=1` est refusé.

### Tests effectués (tous OK)

| Test | Résultat |
|---|---|
| `--simulation` sans mois | liste les 2 fiches de novembre en CR, ne modifie rien |
| `202611` | 2 fiches passées en CL, `dateModif` = aujourd'hui, code 0 |
| Relance sur le même mois | « rien à faire », code 0 |
| Fiches des autres mois | inchangées |
| `2026-11`, `202613`, `202611' OR 1=1` | « Mois invalide », code 1 |
| Mois en cours, mois futur | « Refusé : on ne clôture que les mois terminés », code 1 |
| Base de données arrêtée | message d'erreur, code 1 |
| `config.php` absent | message explicite, code 1 |
| Appel depuis le navigateur | 404 (hors de `public/`) ; 403 si le dossier était exposé |
| Après clôture | les fiches apparaissent dans « à valider » chez la comptable, le visiteur ne peut plus les modifier |

### Pour la démonstration (XAMPP sur Mac)

```bash
cd ~/Desktop/Cours/SLAM/BTSSIO-Applications/web
/Applications/XAMPP/xamppfiles/bin/php scripts/cloturer.php --simulation
/Applications/XAMPP/xamppfiles/bin/php scripts/cloturer.php
```

## ✅ Étape 9 — UC4 Valider une fiche (branche `web/validation`)

**Fichiers** : `c_validerFrais.php`, `v_validerFrais.php`, fonctions UC4 dans `m_fichefrais.php`, route `validerFrais` (rôle `comptable`). `estEntierPositif()` a été déplacée de `c_saisirFrais.php` vers `fonctions.php` pour être partagée, et `rediriger()` accepte maintenant des paramètres.

### Le déroulement (UC4 du cahier des charges)

1. Le comptable choisit un **visiteur** et un **mois** (formulaire GET), ou clique sur une fiche de la liste « Fiches clôturées à valider ».
2. Il **corrige** les quantités forfaitisées si besoin (RG10 : la correction n'est pas historisée).
3. Pour chaque frais hors forfait, il peut :
   - **Refuser** (RG4) : `refuse = TRUE`, la ligne reste visible mais barrée et n'est pas comptée. **Rétablir** annule un refus fait par erreur.
   - **Reporter** (RG5) : la ligne part sur la fiche du mois suivant, **créée si elle n'existe pas**.
4. Il saisit le **nombre de justificatifs** et **valide** : calcul RG12, état **VA**, date de modification, et enregistrement du comptable (`idComptable`).

### Les règles techniques importantes

| Point | Solution |
|---|---|
| Précondition « fiche clôturée » | toute action POST vérifie `idEtat = 'CL'`. Une fiche CR (en saisie) ou VA/RB (déjà validée) est en lecture seule |
| Valider une seule fois | la requête de validation contient `WHERE ... AND idEtat = 'CL'` : un double clic ou un rechargement ne peut pas revalider |
| RG12 | `calculerTotalFiche()` (écrite pour l'accueil) calcule le montant **en SQL**, au moment de la validation, dans la transaction |
| Report = plusieurs requêtes liées | une **transaction** : création éventuelle de la fiche suivante + déplacement de la ligne + dates. En cas d'erreur, tout est annulé |
| Transactions imbriquées | `creerNouvelleFiche()` (UC2) ouvrait sa propre transaction. Elle teste maintenant `$pdo->inTransaction()` et s'intègre à celle du report, car MySQL n'accepte pas deux transactions imbriquées |
| Fiche reportée sur un mois déjà terminé | elle est créée directement en **CL**, pour être validée pendant la campagne comme les autres |
| Report vers une fiche déjà validée | refusé avec un message (on ne modifie pas une fiche payée) |
| Report d'une ligne refusée | impossible (une ligne refusée ne doit pas être remboursée ailleurs) |

### Sécurité

- Le visiteur choisi passe par une **liste blanche** : il doit exister et avoir le rôle `visiteur`. Un matricule de comptable ou une injection SQL est ignoré.
- Refus, rétablissement et report utilisent `WHERE id = ? AND idVisiteur = ? AND mois = ?` : impossible d'agir sur la ligne d'une autre fiche en modifiant l'id (testé).
- Toutes les actions sont en POST avec jeton CSRF. Report et validation demandent une **confirmation** JavaScript, car elles sont lourdes de conséquences.
- Un visiteur qui tente d'ouvrir ou d'envoyer la page reçoit une erreur 403.

### Tests effectués (scénario de recette complet, tous OK)

Préparation : base neuve, puis `php scripts/cloturer.php 202611` (UC6).

| Test | Résultat |
|---|---|
| Page sans choix | liste des 2 fiches clôturées, boutons « Valider » |
| Quantité `x` | « Valeur numérique attendue », rien d'enregistré |
| Correction ETP 9 → 10 (plus un champ `XXX` ajouté à la main) | « Correction enregistrée », champ inventé ignoré |
| Refuser / Rétablir / Refuser « Location salle » | `refuse` vaut bien 1, 0, puis 1 |
| Refuser la ligne d'un autre visiteur via cette fiche | « Ligne introuvable », ligne intacte |
| Reporter « Taxi » alors que la fiche de décembre n'existe pas | fiche 202612 créée (CR, 4 lignes forfait), ligne déplacée |
| Reporter une ligne refusée | refusé |
| Justificatifs `abc` | message d'erreur |
| **Validation** | état **VA**, **1 757,00 €** = 10×110 + 3×80 + 8×25 + 350×0,62 (salle refusée, taxi reporté), 1 justificatif, comptable k01, date du jour |
| Revalider, ou corriger une fiche VA | refusé |
| Reporter vers une fiche déjà validée | « Report impossible : la fiche de novembre 2026 est déjà validée » |
| Agir sur une fiche CR | refusé |
| Visiteur sans fiche ce mois | « Pas de fiche de frais pour ce visiteur ce mois » |
| Matricule de comptable, mois `202613`, injection | ignorés |
| POST sans jeton CSRF | 403, fiche inchangée |
| Visiteur connecté (GET et POST) | 403 |
| Côté visiteur après validation | « Montant validé », badge VA, frais refusé barré |

## ✅ Étape 9 bis — Rôle administrateur et gestion des comptes

**Fichiers** : `sql/03_role_admin.sql` (migration), `01_structure.sql` (ENUM), `c_gererUtilisateurs.php`, `v_gererUtilisateurs.php`, `scripts/creerAdmin.php`, fonctions ajoutées dans `m_utilisateur.php`, `auth.php` et `fonctions.php`, routes dans `index.php`.

C'est la suite logique du TP12 : l'inscription n'est pas publique, seul un administrateur crée les comptes et choisit leur rôle. Ce rôle est un **ajout au cahier des charges**, qui ne prévoyait que visiteurs et comptables : le MCD a été mis à jour (version 2 dans `docs/MCD-MLD_GSB-Frais.pdf` : ADMINISTRATEUR est un sous-type de COMPTABLE) et le MLD traduit les spécialisations par la colonne `role`.

### Droits de chaque rôle

| Page | Visiteur | Comptable | Admin |
|---|---|---|---|
| Accueil | oui (accueil visiteur) | oui (accueil comptable) | oui (accueil comptable + bloc « Comptes utilisateurs ») |
| Saisir / consulter ses fiches (UC2, UC3) | oui | non | non |
| Valider les fiches (UC4), suivi des paiements (UC5) | non | oui | oui |
| Gérer les utilisateurs | non | non | oui |

L'admin n'a pas accès aux pages du visiteur : il n'a pas de fiches de frais à lui, et ces pages travaillent sur les fiches **de l'utilisateur connecté**. « Accès à tout » veut donc dire : tout ce qui concerne la gestion (comptabilité + comptes).

Les droits restent centralisés dans la table des routes de `index.php` : il a suffi d'ajouter `'admin'` aux rôles autorisés. Deux endroits supposaient « comptable, sinon visiteur » (l'accueil et le menu) : sans correction, un admin aurait reçu l'accueil d'un visiteur. Ils utilisent maintenant `aAccesComptabilite()` et `estAdmin()`.

### Créer un compte (page Utilisateurs)

Contrôles de `controlerNouvelUtilisateur()` (dans `fonctions.php`, partagée avec le script) :

| Champ | Règle |
|---|---|
| Matricule | une lettre minuscule puis 1 à 3 lettres ou chiffres, unique |
| Nom, prénom | obligatoires, 30 caractères maximum |
| Login | 3 à 20 caractères (minuscules, chiffres, point, tiret), unique |
| Mot de passe | au moins 12 caractères avec majuscule, minuscule, chiffre et caractère spécial (recommandation CNIL), confirmation identique |
| Rôle | visiteur, comptable ou admin (liste blanche) |
| Adresse, code postal, ville, date d'embauche | facultatifs ; code postal à 5 chiffres, date valide et pas dans le futur |

Le mot de passe est haché par `password_hash()` dans `creerUtilisateur()`, le seul endroit du code qui écrit un mot de passe en base. En cas d'erreur, le formulaire est réaffiché avec les valeurs tapées, sauf les mots de passe.

### Le premier administrateur

Pour ouvrir la page Utilisateurs, il faut déjà être admin. Le premier compte se crée donc en ligne de commande :

```bash
php scripts/creerAdmin.php <matricule> <login> <nom> <prénom>
```

Le mot de passe est **tapé au clavier, sans s'afficher** (`stty -echo`), deux fois. Il n'apparaît ni dans le code, ni dans le dépôt, ni dans l'historique du Terminal : contrairement à `initdb.php` au TP12, aucun mot de passe n'est écrit en dur.

### Tests effectués (tous OK)

| Test | Résultat |
|---|---|
| Migration `03_role_admin.sql` sur une base à l'ancien format | ENUM étendu, 9 comptes conservés |
| Script : arguments manquants, mot de passe faible, confirmation différente, matricule et login déjà pris | refusés avec le message, code 1 |
| Script : création | compte admin, mot de passe haché (`$2y$`, 60 caractères) |
| Droits par rôle (5 pages × 3 rôles) | conformes au tableau ci-dessus (200 ou 403) |
| Formulaire vide, valeurs invalides, rôle inventé `superadmin` | un message par champ |
| `<b>` dans le nom | réaffiché échappé ; mots de passe jamais réaffichés |
| Création valide (matricule et login tapés en majuscules) | enregistrés en minuscules, le nouveau compte se connecte |
| POST sans jeton CSRF | 403, rien créé |
| Un comptable tente de créer un compte admin | 403, rien créé |
| L'admin valide une fiche | `idComptable` = son matricule |

## ✅ Étape 10 — UC5 Suivi des paiements (branche `web/paiement`)

**Fichiers** : `c_suivrePaiement.php`, `v_suivrePaiement.php`, `getFichesPaiement()` et `rembourserFiche()` dans `m_fichefrais.php`, `recapitulerFiche()` dans `fonctions.php`, route `suivrePaiement` (rôles `comptable` et `admin`), styles « 11 quater » dans `style.css`. Version 0.7.0.

### Le déroulement (UC5 du cahier des charges, maquette écran 7)

1. Le système liste les fiches **validées et mises en paiement** (VA). Un second onglet liste les fiches **remboursées** (RB), pour garder une trace.
2. Le comptable clique sur une fiche : son détail s'affiche à droite (forfaits, hors forfait retenus et refusés, justificatifs, date, montant). Sans choix, c'est la première de la liste.
3. Il clique sur **« Marquer comme remboursée »** : la fiche passe à l'état **RB** et sa date est mise à jour (RG11). Message : « Fiche de Villechalane Louis (octobre 2026) marquée comme remboursée le 09/12/2026. »

Le lien « Voir le détail complet de la fiche » ouvre la page de validation (UC4), qui affiche une fiche VA ou RB en **lecture seule** : aucune page à dupliquer.

### Les règles techniques importantes

| Point | Solution |
|---|---|
| Pas de retour arrière (cycle de vie à sens unique) | la requête contient `WHERE ... AND idEtat = 'VA'` : une fiche CR, CL ou déjà RB ne bouge pas, et `rowCount()` dit si le changement a eu lieu |
| Double clic, rechargement, deux comptables en même temps | même condition : le 2ᵉ envoi ne trouve plus de fiche en VA et reçoit un message d'erreur |
| Une seule requête | pas besoin de transaction (contrairement à UC4) : un `UPDATE` est déjà « tout ou rien » |
| Date affichée | la base ne garde que la date du **dernier** changement d'état : c'est la date de validation dans l'onglet VA, la date de remboursement dans l'onglet RB (colonnes renommées en conséquence) |
| Montant | `montantValide`, figé à la validation (UC4). Il n'est jamais recalculé ici |
| Récapitulatif | `recapitulerFiche()` : le calcul détaillé qui était écrit dans `c_validerFrais.php` a été **déplacé dans une fonction** pour servir aux deux pages. UC4 affiche exactement les mêmes montants qu'avant (testé) |
| Pas de colonne « remboursé par » | le cahier des charges ne demande que l'état et la date ; ajouter le comptable demanderait une nouvelle colonne (évolution possible) |

### Sécurité

- Onglet par **liste blanche** (`VA` ou `RB`), visiteur par liste blanche (matricule d'un visiteur existant), mois par expression régulière.
- La fiche affichée doit appartenir à la liste de l'onglet : `?visiteur=a131&mois=202611` (fiche CR) affiche « Cette fiche ne figure pas parmi les fiches validées et mises en paiement » au lieu de son détail.
- Remboursement en **POST + jeton CSRF + confirmation** JavaScript (changement définitif). Les onglets et la sélection sont de simples liens GET qui ne modifient rien.
- Schéma POST → redirection → GET, comme dans UC2 et UC4.

### Tests effectués (tous OK, 49 vérifications automatisées)

Préparation : base neuve + une seconde fiche VA (Andre David, novembre).

| Test | Résultat |
|---|---|
| Page sans paramètre | onglet « Mises en paiement (2) », « Remboursées (1) », la plus récente sélectionnée |
| Sélection d'octobre de Louis | 1 924,20 € de forfaits + 64,40 € retenus (1) − 45,00 € refusés = **1 988,60 €**, validée le 13/11/2026 |
| Onglet Remboursées | fiche de septembre, colonne « Remboursée le », pas de bouton |
| Fiche CR demandée par l'URL | message, pas de détail |
| `etat=ZZ' OR 1=1`, visiteur avec injection, `mois=abc`, paramètres en tableau | ignorés, page normale |
| POST sans jeton CSRF | 403, fiche inchangée |
| **Remboursement** | état **RB**, date du jour, montant inchangé, message de succès, compteurs 1 / 2 |
| Second envoi du même formulaire | refusé, date inchangée |
| Rembourser une fiche CR, une fiche déjà RB, un matricule de comptable, une fiche inexistante, une injection | refusé à chaque fois, base inchangée |
| Action inconnue | simple redirection, rien de modifié |
| Page de validation (UC4) sur une fiche RB | « consultation seule », récapitulatif identique |
| Visiteur connecté (GET et POST) | 403 |
| Non connecté | redirection vers la connexion |
| Administrateur | accès à la page, peut marquer une fiche remboursée |
| Plus aucune fiche VA | « Aucune fiche en attente de remboursement » |
| Largeur ordinateur (1366 px) et téléphone (390 px) | conforme à la maquette, aucun débordement |

## ✅ Étape 10 bis — Photo de profil (branche `web/photo-profil`)

**Fichiers** : `app/includes/photo.php` (nouveau), `c_profil.php`, `c_photo.php`, `v_profil.php`, fonctions ajoutées dans `m_utilisateur.php`, `auth.php` (photo mise en session), `v_entete.php` (avatar cliquable), routes `profil` et `photo` (3 rôles), `sql/04_photo_profil.sql` (migration) et colonne `photo` dans `01_structure.sql`, dossier `web/stockage/photos/`. Version 0.8.0.

Ajout au cahier des charges : chaque utilisateur peut mettre une photo à la place de ses initiales, depuis la page **Mon profil** (clic sur son nom en bas du menu). La photo est **facultative et supprimable** : c'est une donnée personnelle (RGPD).

### Le principe : ne jamais garder le fichier envoyé tel quel

Un fichier envoyé par un utilisateur est la porte d'entrée classique d'une attaque : un script PHP renommé `photo.jpg`, une vraie image avec du code caché à la fin, une image minuscule qui annonce 50 000 × 50 000 pixels pour saturer la mémoire… D'où cinq étapes dans `traiterPhotoProfil()` :

| Étape | Comment | Ce que ça bloque |
|---|---|---|
| 1. Envoi correct | code d'erreur de `$_FILES`, taille ≤ 2 Mo, `is_uploaded_file()` | fichiers trop lourds, chemins inventés |
| 2. Vraie image | `getimagesize()` lit le **contenu** du fichier : seuls JPEG, PNG et WebP passent. L'extension et le type annoncés par le navigateur ne sont pas crus | script ou texte renommé en `.jpg`, GIF |
| 3. Dimensions | 64 × 64 px minimum, 40 millions de pixels maximum | « bombe » de décompression |
| 4. Image **redessinée** | GD lit l'image, la recadre en carré au centre et la redessine en **JPEG 256 × 256** | code caché dans le fichier, métadonnées EXIF (position GPS d'une photo de téléphone) |
| 5. Stockage | nom choisi par le serveur (`a131_<16 caractères aléatoires>.jpg`), dans `web/stockage/photos/`, **hors de `public/`** | exécution du fichier, nom piégé, URL devinée |

L'image est ensuite envoyée au navigateur par **`c_photo.php`**, réservé aux utilisateurs connectés, avec l'en-tête `X-Content-Type-Options: nosniff`. Le fichier est désigné par la base et la session, jamais par l'URL : `?v=...` ne sert qu'à forcer le navigateur à recharger l'image quand elle change.

### Détails pris en compte

- **Photo de téléphone couchée** : l'appareil enregistre l'image dans un sens et note la rotation dans les données EXIF. Elle est appliquée avant le recadrage (si l'extension `exif` est présente).
- **PNG transparent** : fond blanc sous l'image (sinon noir en JPEG).
- **Remplacement** : l'ancien fichier est supprimé, donc un seul fichier par utilisateur. Si l'enregistrement en base échoue, le nouveau fichier est supprimé aussi.
- **Fichier plus lourd que `post_max_size`** (8 Mo par défaut) : PHP vide alors tout le formulaire, jeton CSRF compris. `tailleMaxPost()` détecte ce cas pour afficher « La photo ne doit pas dépasser 2 Mo » au lieu de « Formulaire expiré ».
- **Fichier absent du disque** (base copiée sur un autre poste, les photos n'étant pas dans Git) : `photoDisponible()` revient aux initiales au lieu d'afficher une image cassée.
- Les photos sont **exclues du dépôt** (`.gitignore`) : ce sont des données personnelles.

> L'extension **GD** de PHP est nécessaire. Elle est incluse dans XAMPP, MAMP et WAMP.

### Tests effectués (tous OK, 52 vérifications automatisées)

| Test | Résultat |
|---|---|
| Page sans photo | initiales, pas de bouton Supprimer ; non connecté : redirection |
| JPEG 1200 × 800 | enregistré en JPEG 256 × 256, nom aléatoire, photo dans le menu, servie en `image/jpeg` + `nosniff` |
| PNG transparent, WebP | acceptés, fond blanc, ancien fichier supprimé (un seul fichier conservé) |
| Photo avec orientation EXIF 6 | redressée ; métadonnées EXIF absentes du fichier enregistré |
| Texte renommé `.jpg`, script PHP renommé `.jpg`, GIF | « Format non accepté », photo actuelle inchangée |
| Image de 32 × 32 / PNG de 10 000 × 5 000 (48 Ko) / PNG de 3,3 Mo | « trop petite » / « trop grande » / « 2 Mo maximum » |
| Vraie image + `<?php …` ajouté à la fin, nommée `.php.jpg` | acceptée **mais** redessinée : le code a disparu, fichier en `.jpg` |
| Envoi sans jeton CSRF | 403, photo inchangée |
| Fichier de 9 Mo (au-delà de `post_max_size`) | « La photo ne doit pas dépasser 2 Mo. » |
| Serveur réglé à 40 Mo, photo de 3,3 Mo | refusée par le contrôle de l'application (2 Mo) |
| La comptable demande `?uc=photo&id=a131` | 404 : chacun ne reçoit que sa propre photo |
| Envoi avec un champ `idUtilisateur=a131` ajouté | ignoré : c'est la photo de la comptable qui change |
| Nom piégé `../../config/config.php` écrit en base | refusé (404), aucun fichier lu |
| Reconnexion | la photo est dans le menu |
| Suppression (avec confirmation) | base à NULL, fichier supprimé, retour aux initiales |
| Fichier absent du disque | initiales, aucune image cassée |
| Migration `04_photo_profil.sql` sur une base existante | colonne ajoutée, 9 comptes conservés |
| Recette complète (`tests/recette.sh`) | 76 OK : aucune régression |
| Ordinateur 1280 px, téléphone 390 px | aucun débordement |

## ✅ Étape 10 ter — Administration en deux pages, photos dans la liste, menu « Mon profil »

**Fichiers** : `c_creerUtilisateur.php` et `v_creerUtilisateur.php` (nouveaux, la création sort de `c_gererUtilisateurs.php`), `v_gererUtilisateurs.php` (liste seule), `c_photo.php` (photo d'un autre utilisateur pour l'admin), fonction `avatar()` dans `photo.php`, `v_profil.php` (toutes les informations), `v_entete.php` (menu), `v_accueilComptable.php`, route `creerUtilisateur` (admin).

| Demande | Réalisation |
|---|---|
| Séparer la liste et la création des comptes | deux pages et deux entrées de menu (« Utilisateurs », « Créer un compte ») ; après une création réussie, retour à la liste avec le message de confirmation |
| Voir la photo de chaque utilisateur dans la liste | colonne « Utilisateur » avec la photo, ou les initiales s'il n'y en a pas |
| Chacun accède à son compte, voit ses informations, ne modifie que sa photo | entrée « Mon profil » dans le menu pour tous ; toutes les informations du compte affichées **en texte**, sans aucun champ de saisie ; seuls les formulaires de la photo existent |

**Qui voit quelle photo ?** `?uc=photo&id=…` : chacun obtient **sa** photo, l'administrateur obtient **celle de n'importe quel compte** (pour la liste), et tout autre cas renvoie **403**. Le fichier envoyé est toujours celui indiqué par la base pour ce matricule.

**Une seule fonction pour l'avatar** : `avatar($id, $prenom, $nom, $photo, $classe)` renvoie la photo ou les initiales. Le menu, « Mon profil » et la liste l'utilisent : le même affichage n'est écrit qu'une fois.

**Sur téléphone**, l'entrée « Mon profil » du menu est masquée : la barre d'icônes serait trop large, et l'avatar en haut à droite mène déjà au profil.

### Tests effectués (tous OK, 47 vérifications automatisées)

| Test | Résultat |
|---|---|
| Liste (admin) | plus de formulaire ; bouton « Créer un compte » ; photo de Louis (avec texte alternatif) ; initiales pour les comptes sans photo ; un avatar par compte |
| L'admin demande la photo de Louis / d'un compte sans photo / d'un compte inexistant / `id[]=` | 200 / 404 / 404 / 404 |
| Menu admin | « Utilisateurs » actif sur la liste, « Créer un compte », « Mon profil » ; boutons sur l'accueil admin |
| Page de création | formulaire seul ; erreurs affichées sur la même page, valeurs réaffichées échappées, mot de passe jamais réaffiché |
| Création réussie (matricule et login en majuscules) | redirection vers la liste, message « Compte créé », nouveau compte avec ses initiales |
| Création sans jeton CSRF | 403 |
| Comptable / visiteur sur la liste ou la création | 403 ; pas d'entrée d'administration dans le menu |
| La comptable demande la photo de Louis | 403 |
| Louis demande sa propre photo (avec ou sans `id`) | 200 |
| Mon profil | nom, prénom, matricule, login, profil, adresse, code postal et ville, date d'embauche affichés ; 3 formulaires seulement (photo, suppression de la photo, déconnexion) ; aucun champ de saisie |
| POST forgé vers le profil avec `nom`, `ville`, `role`, `login` | rien n'est modifié en base |
| Envoi de photo avec `nom` et `role` ajoutés | seule la photo change |
| Non-régression | photo de profil 52 OK, recette 76 OK |
| Ordinateur 1280 px, téléphone 390 px | aucun débordement |

## ✅ Étape 10 quater — Frais réels plafonnés, justificatifs, commentaire (branche `web/frais-reels`)

**Demande** : supprimer le forfait étape ; pour chaque frais, le visiteur indique la quantité **et le montant exact dépensé**, avec un justificatif (ticket). Exemple : repas remboursé 25 € maximum ; le visiteur saisit son nombre de repas et ce qu'il a payé. Si ça dépasse, le montant passe en rouge et le comptable décide de rembourser ou non le surplus. Une case commentaire permet au visiteur de s'expliquer.

**Choix validés avec la MOA** : un commentaire **par fiche** ; **plusieurs** justificatifs par type de frais ; pour les **km**, seulement le nombre de km (remboursement = km × 0,62 €, jamais de dépassement) ; pour un dépassement, le comptable **accepte ou refuse** le surplus (pas de montant intermédiaire).

**Fichiers** : migration `sql/05_frais_reels.sql` (+ `01_structure.sql`, `02_jeu_essai.sql`), `justificatif.php` et `c_justificatif.php` (nouveaux), `public/js/saisieFrais.js` (nouveau), `fonctions.php`, `m_fichefrais.php`, `c_saisirFrais.php`, `v_saisirFrais.php`, `c_validerFrais.php`, `v_validerFrais.php`, `c_consulterFrais.php`, `v_consulterFrais.php`, `v_suivrePaiement.php`, `style.css`, route `justificatif` dans `index.php`, `APP_VERSION` 0.9.0.

### La règle (RG13)

| Frais | Le visiteur saisit | Remboursé |
|---|---|---|
| Nuitée (80 €), repas (25 €) | quantité + montant dépensé | le montant dépensé, dans la limite du **plafond** = quantité × montant unitaire ; le surplus seulement si le comptable l'accepte |
| Kilomètres (0,62 €) | nombre de km | km × 0,62 € |

Le calcul existe à deux endroits, qui doivent donner le même résultat : `calculerTotalFiche()` en SQL (montant validé) et `montantRembourseLigne()` en PHP (affichage). La recette vérifie le montant validé par un contre-calcul SQL indépendant.

### Les règles techniques importantes

- `fraisforfait.saisieMontant` dit si un forfait demande un montant : rien n'est codé en dur (pas de `if ($id === 'KM')`).
- Un seul contrôle des lignes forfaitisées, `controlerLignesForfait()`, partagé par la saisie (UC2) et la correction (UC4) : quantité entière, montant à 2 décimales, montant obligatoire si quantité > 0, quantité obligatoire si montant > 0.
- La mise en rouge est faite **par le serveur** (classe `depassement`) ; `saisieFrais.js` ne fait que l'anticiper pendant la frappe.
- Le formulaire des justificatifs est en `multipart/form-data` avec `name="justificatifs[]" multiple` ; `listeFichiersEnvoyes()` remet `$_FILES` à l'endroit. Un fichier refusé n'empêche pas les autres d'être déposés.
- Par défaut un dépassement **n'est pas** remboursé (`surplusAccepte = FALSE`) : le comptable doit l'accepter explicitement.

### Sécurité

- Justificatifs : PDF reconnu à sa signature `%PDF-`, image vérifiée puis redessinée par GD, nom et extension choisis par le serveur, rangés dans `stockage/justificatifs/` (hors de `public/`, ignoré par Git).
- Envoi au navigateur par `c_justificatif.php` : visiteur propriétaire, comptable ou admin, sinon 404 ; en-têtes `nosniff`, `Content-Security-Policy: sandbox` (un PDF piégé ne peut exécuter aucun script) et `no-store`.
- Suppression : `WHERE id = ? AND idVisiteur = ? AND mois = ?`, comme les hors forfait. Commentaire limité à 500 caractères et affiché avec `e()` + `nl2br()`.
- Fiche clôturée (RG9) : dépôt, retrait de justificatif et commentaire refusés comme les autres actions.

### Tests effectués (tous OK, recette complète : 111 vérifications automatisées)

| Test | Résultat |
|---|---|
| 3 repas pour 90 € | ligne en rouge, « Dépasse le plafond de 15,00 € », remboursé provisoire 75,00 € |
| 2 nuitées sans montant / montant `12,505` / 20 € pour 0 nuitée | « Saisissez le montant dépensé » / « Montant invalide » / « Indiquez la quantité… », rien enregistré |
| Photo + PDF + script PHP renommé `.jpg` envoyés ensemble | 2 déposés, le faux `.jpg` refusé |
| Justificatif de a131 ouvert par a17 / par la comptable | 404 / 200 |
| Retrait d'un PDF | supprimé de la base et du disque |
| Commentaire de 501 caractères / avec `<b>` | refusé / enregistré, affiché échappé au comptable |
| Comptable : accepter, refuser, accepter le dépassement des repas | 1, 0, 1 en base |
| « Accepter » forcé sur les km | refusé |
| Validation : nuitées 220 + repas 231,40 (accepté) + 350 km | **668,40 €** |
| Migration `05_frais_reels.sql` sur une base 0.8.0 | ETP supprimé, montants dépensés = plafond (totaux inchangés), table `justificatif` créée |
| Ordinateur 1400 px | aucun débordement |

## 🟡 Étape 11 — Recette et livraison

- ✅ Critères de recette du cahier des charges (§9.3) déroulés : voir `docs/CAHIER-DE-RECETTE.md` et `web/tests/recette.sh`.
- ⏭️ Lever les réserves (HTTPS, test dans Firefox et Safari), passer `APP_VERSION` à 1.0.0, fusionner dans `main`, puis `git tag web-v1.0`.

---

## Git : enregistrer ces étapes

Convention du dépôt : une branche par fonctionnalité, commits préfixés `[web]` / `[docs]`.

```bash
cd BTSSIO-Applications
git checkout -b web/authentification

git add web/sql
git commit -m "[web] base gsb_frais adaptée (utilisateur + rôle, mdp hachés, refuse) et jeu d'essai"

git add web/config/config.example.php web/app/models/database.php
git commit -m "[web] connexion PDO centralisée"

git add web/public/index.php web/app/includes/fonctions.php web/app/views/layout web/app/views/v_erreur.php web/public/css web/public/images
git commit -m "[web] squelette MVC : front controller, routes avec rôles, mise en page"

git add web/app/includes/auth.php web/app/includes/csrf.php web/app/models/m_utilisateur.php web/app/controllers/c_connexion.php web/app/views/v_connexion.php
git commit -m "[web] UC1 connexion / déconnexion sécurisées (password_verify, CSRF)"

git add web/app web/README.md docs/GUIDE-DEVELOPPEMENT.md
git commit -m "[web] accueils visiteur et comptable + documentation"

git push -u origin web/authentification
# puis, une fois testé chez toi :
git checkout main && git merge web/authentification && git push
```

Vérifie avec `git status` que **`web/config/config.php` n'apparaît pas** (il doit rester ignoré).

### Étape 6 (UC2)

```bash
git checkout main && git pull
git checkout -b web/saisie-frais

git add web/app/models/m_fichefrais.php
git commit -m "[web] UC2 modèle : création de fiche (RG7, transaction), forfaits, hors forfait"

git add web/app/includes/fonctions.php web/app/views/layout/v_entete.php
git commit -m "[web] messages flash après redirection"

git add web/app/controllers/c_saisirFrais.php web/app/views/v_saisirFrais.php web/public/index.php web/public/css/style.css
git commit -m "[web] UC2 saisie de la fiche du mois : contrôles de saisie, suppression avec confirmation"

git add docs/GUIDE-DEVELOPPEMENT.md
git commit -m "[docs] guide : étape UC2"

git push -u origin web/saisie-frais
```

### Étape 7 (UC3)

```bash
git checkout main
git checkout -b web/consultation
git add web docs/GUIDE-DEVELOPPEMENT.md
git commit -m "[web] UC3 consultation des fiches : liste des mois filtrable, détail, frise des états"
git push -u origin web/consultation
git checkout main && git merge web/consultation && git push
```

> Si tu n'as pas encore fusionné `web/authentification` dans `main`, fais-le d'abord (sinon la nouvelle branche ne contiendra pas la connexion).

### Étape 10 (UC5)

```bash
git checkout web/role-admin && git pull
git checkout -b web/paiement

git add web/app/models/m_fichefrais.php web/app/includes/fonctions.php web/app/controllers/c_validerFrais.php
git commit -m "[web] UC5 modèle : fiches mises en paiement, remboursement VA -> RB ; récapitulatif partagé avec UC4"

git add web/app/controllers/c_suivrePaiement.php web/app/views/v_suivrePaiement.php web/public/index.php web/public/css/style.css
git commit -m "[web] UC5 suivi des paiements : onglets, détail de la fiche, marquer comme remboursée"

git add docs/GUIDE-DEVELOPPEMENT.md
git commit -m "[docs] guide : étape UC5"
git push -u origin web/paiement
```

> `web/paiement` part de `web/role-admin` (pas encore fusionnée dans `main`) : UC5 est ouverte au rôle admin.

### Étape 10 bis (photo de profil)

```bash
git checkout -b web/photo-profil

git add web/sql web/app/models/m_utilisateur.php web/app/includes/auth.php web/.gitignore web/stockage/photos/.gitkeep
git commit -m "[web] photo de profil : colonne photo (migration 04), modèle, photo en session"

git add web/app/includes/photo.php web/app/controllers/c_profil.php web/app/controllers/c_photo.php web/app/views/v_profil.php web/app/views/layout/v_entete.php web/public web/README.md
git commit -m "[web] page Mon profil : envoi, recadrage et suppression de la photo, avatar dans le menu"

git add web/app/controllers/c_gererUtilisateurs.php web/app/controllers/c_creerUtilisateur.php web/app/views/v_gererUtilisateurs.php web/app/views/v_creerUtilisateur.php web/app/views/v_accueilComptable.php web/app/includes/fonctions.php
git commit -m "[web] administration : liste des comptes avec photos et création de compte sur deux pages séparées"

git add docs
git commit -m "[docs] photo de profil : guide, documentation technique, MCD/MLD"
```

Vérifie avec `git status` qu'**aucune photo** (`web/stockage/photos/*.jpg`) n'apparaît : elles doivent rester ignorées.

### Étape 10 quater (frais réels plafonnés)

```bash
git checkout -b web/frais-reels

git add web/sql web/.gitignore web/stockage/justificatifs/.gitkeep
git commit -m "[web] frais réels : suppression du forfait étape, montant dépensé, dépassement, commentaire, justificatifs (migration 05)"

git add web/app web/public web/README.md web/tests
git commit -m "[web] saisie au réel avec plafond, dépôt de justificatifs, commentaire ; décision du comptable sur les dépassements"

git add docs
git commit -m "[docs] frais réels plafonnés (RG13) : documentation technique, guide, cahier de recette"
```

Vérifie avec `git status` qu'**aucun justificatif** (`web/stockage/justificatifs/*.jpg` ou `*.pdf`) n'apparaît.

