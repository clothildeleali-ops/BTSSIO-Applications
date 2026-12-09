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
 ─────────── ✅ FAIT ───────────
 7. UC3 Consulter ses fiches ← lecture seule, réutilise les modèles de l'étape 6
 8. UC6 Script de clôture    ← fait passer les fiches CR → CL (prérequis de UC4)
 9. UC4 Valider une fiche    ← le plus complexe : corrections, refus, report, RG12
10. UC5 Suivi du paiement    ← simple : VA → RB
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

## ⏭️ Étape 7 — UC3 Consulter mes fiches (branche `web/consultation`)

Liste des mois existants depuis le 1ᵉʳ janvier de l'année précédente, puis détail du mois choisi. Le mois choisi vient de l'URL : vérifier qu'il appartient bien **au visiteur connecté** (requête avec `idVisiteur` de la session). Lignes refusées affichées barrées.

## ⏭️ Étape 8 — UC6 Script de clôture (branche `web/cloture`)

Un script en ligne de commande `web/scripts/cloturer.php` (hors de `public/` !) :
`UPDATE fichefrais SET idEtat = 'CL', dateModif = CURDATE() WHERE mois = ? AND idEtat = 'CR'`.
Lancé à la main pour la démo (`php scripts/cloturer.php 202611`), ou par une tâche planifiée (cron) en production.

## ⏭️ Étape 9 — UC4 Valider une fiche (branche `web/validation`)

Choix visiteur + mois, correction des quantités, refus (`refuse = TRUE`, RG4), report (RG5 : déplacer la ligne vers `mois + 1`, créer la fiche si besoin — réutiliser `creerNouvelleFiche`), nombre de justificatifs, puis validation : calcul **RG12** en SQL, état VA, `dateModif`, `idComptable`. Tout dans une transaction.

## ⏭️ Étape 10 — UC5 Suivi des paiements (branche `web/paiement`)

Liste des fiches VA, détail, bouton « Marquer remboursée » → RB + `dateModif`. Refuser si la fiche n'est pas en VA (pas de retour arrière).

## ⏭️ Étape 11 — Recette et livraison

Dérouler la liste « Critères de recette » du cahier des charges (§9.3), remplir le cahier de recette dans `docs/`, fusionner dans `main`, puis `git tag web-v1.0`.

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

> Si tu n'as pas encore fusionné `web/authentification` dans `main`, fais-le d'abord (sinon la nouvelle branche ne contiendra pas la connexion).
