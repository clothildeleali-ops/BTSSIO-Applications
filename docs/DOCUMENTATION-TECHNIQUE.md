# Documentation technique — GSB Frais (application web)

Version 0.8.0 · Clothilde Leali · BTS SIO SLAM

Ce document décrit **comment l'application est construite** : environnement, architecture, pages de chaque module, fichiers et fonctions, base de données, sécurité et bibliothèques. Pour l'installation pas à pas, voir [`web/README.md`](../web/README.md). Pour l'ordre de développement et les tests de chaque étape, voir [`GUIDE-DEVELOPPEMENT.md`](GUIDE-DEVELOPPEMENT.md).

---

## 1. Environnement technique

| Élément | Version / choix | Remarque |
|---|---|---|
| Langage serveur | **PHP 8.1 ou plus** | le type de retour `never` (fonctions `rediriger()`, `afficherErreur()`) n'existe qu'à partir de PHP 8.1 |
| Extensions PHP | `pdo_mysql`, `mbstring`, `ctype`, `gd` (+ `exif`, facultative) | présentes par défaut dans XAMPP, MAMP et WAMP ; `gd` sert à la photo de profil |
| Base de données | **MySQL 5.7+ / MariaDB 10+**, moteur InnoDB, encodage `utf8mb4` | InnoDB pour les clés étrangères et les transactions |
| Serveur web | Apache (XAMPP / MAMP / WAMP) ou serveur intégré `php -S` | racine web = `web/public/` |
| Front | HTML5, CSS3, JavaScript minimal (`confirm()` avant les actions définitives) | aucun framework |
| Navigateurs | Chrome, Firefox, Edge, Safari récents ; dès 1024 px de large | mise en page adaptée jusqu'à 390 px (téléphone) |
| Gestion de version | Git / GitHub, dépôt `BTSSIO-Applications` | une branche par fonctionnalité, tag par version |

---

## 2. Architecture

### 2.1 MVC avec point d'entrée unique

Toutes les requêtes passent par **`public/index.php`** (*front controller*) sous la forme `index.php?uc=<page>&action=<action>`. Ce fichier :

1. charge la configuration et les fichiers communs ;
2. démarre une session sécurisée ;
3. cherche la page dans la **table des routes**, et répond 404 si elle n'existe pas ;
4. vérifie la connexion et le **rôle** de l'utilisateur (`verifierRole()`), sinon redirige vers la connexion ou répond 403 ;
5. appelle le **contrôleur** de la page ;
6. intercepte toute erreur de base de données (`PDOException`) et affiche une page 500 neutre.

```mermaid
sequenceDiagram
    participant N as Navigateur
    participant I as public/index.php
    participant C as Contrôleur c_*.php
    participant M as Modèle m_*.php
    participant V as Vue v_*.php
    N->>I: GET/POST index.php?uc=…&action=…
    I->>I: session, route connue ?, rôle autorisé ?
    I->>C: require du contrôleur
    C->>C: contrôle des paramètres et du jeton CSRF
    C->>M: appel de fonctions (requêtes préparées)
    M-->>C: tableaux de données
    alt POST réussi
        C-->>N: redirection 302 (message flash en session)
    else affichage
        C->>V: afficherVue('v_…', données)
        V-->>N: HTML (données échappées avec e())
    end
```

| Couche | Dossier | Contient | Ne contient jamais |
|---|---|---|---|
| Modèle | `app/models/` | toutes les requêtes SQL | HTML, `$_GET`, `$_POST` |
| Vue | `app/views/` | le HTML, chaque donnée passée par `e()` | SQL, logique métier |
| Contrôleur | `app/controllers/` | lecture et contrôle des paramètres, appels aux modèles, choix de la vue | SQL, HTML |

### 2.2 Arborescence

```
web/
├── app/
│   ├── controllers/   un contrôleur par page (c_accueil, c_connexion, c_saisirFrais…)
│   ├── includes/      fonctions communes : auth.php, csrf.php, fonctions.php
│   ├── models/        database.php (connexion PDO), m_utilisateur.php, m_fichefrais.php
│   └── views/         une vue par page + layout/ (en-tête, pied, illustration)
├── config/            config.example.php (modèle versionné) → config.php (local, ignoré par Git)
├── public/            SEUL dossier accessible au navigateur
│   ├── index.php      point d'entrée unique
│   ├── css/style.css  feuille de style unique
│   ├── fonts/         police Source Sans 3 (fichiers locaux + licence)
│   └── images/        logo GSB
├── scripts/           scripts en ligne de commande : cloturer.php, creerAdmin.php, changerMotDePasse.php
├── sql/               01_structure.sql, 02_jeu_essai.sql, migrations 03_role_admin.sql, 04_photo_profil.sql et 05_frais_reels.sql
├── stockage/photos/   photos de profil envoyées (hors de public/, ignorées par Git)
├── stockage/justificatifs/  tickets et factures déposés (hors de public/, ignorés par Git)
└── tests/             recette.sh (recette automatisée)
```

Seul `public/` est exposé : la configuration (mots de passe de la base), le code, les scripts et les photos envoyées sont hors d'atteinte d'une URL.

### 2.3 Pourquoi des fonctions et pas des classes

L'application est écrite en **PHP procédural organisé** : chaque fichier regroupe des fonctions d'un même domaine (le modèle `m_fichefrais.php` regroupe toutes les requêtes sur les fiches). C'est la structure de l'application GSB d'origine (`gsbMVC`) et celle des TP. La séparation des responsabilités vient de l'organisation MVC, pas de la programmation objet. La seule classe utilisée est **`PDO`**, fournie par PHP.

Une évolution possible serait une classe par modèle (`FicheFrais`, `Utilisateur`), avec la connexion PDO en propriété. Le découpage actuel en fonctions s'y prête directement.

---

## 3. Arborescence des pages par module

Les droits sont centralisés dans la table des routes de `public/index.php` : ajouter une page, c'est ajouter une ligne.

### 3.1 Commun

| Page | URL | Méthode | Contrôleur → vue | Rôles | UC / maquette |
|---|---|---|---|---|---|
| Connexion | `?uc=connexion` | GET | `c_connexion` → `v_connexion` | public | UC1 · écran 1 |
| Vérifier les identifiants | `?uc=connexion&action=valideConnexion` | POST | `c_connexion` | public | UC1 |
| Déconnexion | `?uc=connexion&action=deconnexion` | POST | `c_connexion` | public (sans effet si non connecté) | UC1 |
| Accueil | `?uc=accueil` | GET | `c_accueil` → `v_accueilVisiteur` ou `v_accueilComptable` selon le rôle | visiteur, comptable, admin | écrans 2 et 5 |
| Mon profil (identité + photo) | `?uc=profil` | GET | `c_profil` → `v_profil` | visiteur, comptable, admin | ajout |
| Envoyer / supprimer sa photo | `?uc=profil&action=changerPhoto` / `supprimerPhoto` | POST (multipart) | `c_profil` | visiteur, comptable, admin | ajout |
| Image d'une photo de profil | `?uc=photo&id=…` | GET | `c_photo` (envoie un JPEG) | chacun la sienne ; l'admin toutes | ajout |
| Ouvrir un justificatif (ticket, facture) | `?uc=justificatif&id=…` | GET | `c_justificatif` (envoie un JPEG ou un PDF) | le visiteur les siens ; comptable et admin tous | évolution RG13 |
| Erreurs 403 / 404 / 500 | (automatique) | — | `afficherErreur()` → `v_erreur` | — | — |

### 3.2 Module Visiteur

| Page | URL | Méthode | Contrôleur → vue | Rôles | UC / maquette |
|---|---|---|---|---|---|
| Saisir la fiche du mois | `?uc=saisirFrais` | GET | `c_saisirFrais` → `v_saisirFrais` | visiteur | UC2 · écran 3 |
| Enregistrer quantités et montants dépensés | `?uc=saisirFrais&action=majForfait` | POST | `c_saisirFrais` | visiteur | UC2 (RG13) |
| Déposer des justificatifs | `?uc=saisirFrais&action=ajouterJustificatifs` | POST (multipart) | `c_saisirFrais` | visiteur | UC2 (évolution) |
| Retirer un justificatif | `?uc=saisirFrais&action=supprimerJustificatif` | POST | `c_saisirFrais` | visiteur | UC2 (évolution) |
| Enregistrer le commentaire | `?uc=saisirFrais&action=majCommentaire` | POST | `c_saisirFrais` | visiteur | UC2 (évolution) |
| Ajouter un hors forfait | `?uc=saisirFrais&action=ajouterHorsForfait` | POST | `c_saisirFrais` | visiteur | UC2 |
| Supprimer un hors forfait | `?uc=saisirFrais&action=supprimerHorsForfait` | POST | `c_saisirFrais` | visiteur | UC2 |
| Consulter mes fiches | `?uc=consulterFrais[&mois=AAAAMM][&annee=AAAA][&etat=XX]` | GET | `c_consulterFrais` → `v_consulterFrais` | visiteur | UC3 · écran 4 |

### 3.3 Module Comptable

| Page | URL | Méthode | Contrôleur → vue | Rôles | UC / maquette |
|---|---|---|---|---|---|
| Valider une fiche (choix + détail) | `?uc=validerFrais[&visiteur=…&mois=…]` | GET | `c_validerFrais` → `v_validerFrais` | comptable, admin | UC4 · écran 6 |
| Corriger les forfaits (quantités, montants dépensés) | `…&action=majForfait` | POST | `c_validerFrais` | comptable, admin | UC4 (RG10) |
| Accepter / refuser un dépassement de plafond | `…&action=accepterSurplus` / `refuserSurplus` | POST | `c_validerFrais` | comptable, admin | UC4 (RG13) |
| Refuser / rétablir un hors forfait | `…&action=refuserHorsForfait` / `retablirHorsForfait` | POST | `c_validerFrais` | comptable, admin | UC4 (RG4) |
| Reporter un hors forfait | `…&action=reporterHorsForfait` | POST | `c_validerFrais` | comptable, admin | UC4 (RG5) |
| Valider la fiche | `…&action=valider` | POST | `c_validerFrais` | comptable, admin | UC4 (RG12) |
| Suivi des paiements | `?uc=suivrePaiement[&etat=VA\|RB][&visiteur=…&mois=…]` | GET | `c_suivrePaiement` → `v_suivrePaiement` | comptable, admin | UC5 · écran 7 |
| Marquer comme remboursée | `?uc=suivrePaiement&action=rembourser` | POST | `c_suivrePaiement` | comptable, admin | UC5 |

### 3.4 Administration (ajout au cahier des charges)

| Page | URL | Méthode | Contrôleur → vue | Rôles |
|---|---|---|---|---|
| Liste des comptes, avec leur photo | `?uc=gererUtilisateurs` | GET | `c_gererUtilisateurs` → `v_gererUtilisateurs` | admin |
| Formulaire de création | `?uc=creerUtilisateur` | GET | `c_creerUtilisateur` → `v_creerUtilisateur` | admin |
| Créer le compte | `?uc=creerUtilisateur&action=creer` | POST | `c_creerUtilisateur` (puis retour à la liste) | admin |

### 3.5 Système (ligne de commande, hors navigateur)

| Script | Rôle | UC |
|---|---|---|
| `scripts/cloturer.php [AAAAMM] [--simulation]` | clôture les fiches CR du mois (par défaut le mois précédent) ; à planifier le 10 du mois | UC6 (RG8) |
| `scripts/creerAdmin.php <matricule> <login> <nom> <prénom>` | crée le premier administrateur, mot de passe saisi masqué | — |
| `scripts/changerMotDePasse.php` | redéfinit le mot de passe d'un compte | — |

Les trois refusent de s'exécuter s'ils ne sont pas lancés en ligne de commande (`PHP_SAPI !== 'cli'`) et renvoient un code de retour 0 (succès) ou 1 (erreur).

---

## 4. Fichiers et fonctions

### 4.1 `app/includes/` — fonctions communes

**`fonctions.php`** : outils généraux.

| Fonction | Rôle |
|---|---|
| `e($valeur)` | échappe une donnée avant affichage (`htmlspecialchars`) : protection XSS |
| `url($uc, $action, $parametres)` | construit une URL interne `index.php?uc=…` |
| `rediriger($uc, $action, $parametres)` | redirection HTTP puis arrêt du script |
| `afficherVue($vue, $donnees, $titre)` | affiche en-tête + vue + pied ; les clés de `$donnees` deviennent des variables |
| `afficherErreur($code, $message)` | page d'erreur 403 / 404 / 500 puis arrêt |
| `ajouterMessage($type, $texte)` / `lireMessages()` | messages « flash » conservés en session à travers une redirection |
| `getMoisCourant()`, `formatMois()`, `deMois()`, `formatDate()`, `formatDateLongue()` | dates et mois (`202611` → « Novembre 2026 », « d'octobre 2026 ») |
| `formatMontant($montant)` | `1988.6` → « 1 988,60 € » avec espaces insécables |
| `icone($nom)`, `badgeEtat($idEtat, $libelle)`, `libelleCourtEtat($idEtat)` | icônes SVG intégrées, badges colorés des états |
| `estEntierPositif($valeur, $longueurMax)` | contrôle d'une quantité (chiffres uniquement) |
| `estMontantValide($valeur)`, `montantVersSql($valeur)` | contrôle d'un montant (2 décimales, virgule ou point) ; `"12,50"` → `"12.50"` pour MySQL |
| `plafondLigne($ligne)`, `depassementLigne($ligne)`, `montantRembourseLigne($ligne)` | RG13 : plafond (quantité × montant unitaire), dépassement en euros, montant remboursé (même calcul que `calculerTotalFiche` en SQL) |
| `controlerLignesForfait($forfaits, $quantites, $montants)` | contrôle des quantités et montants dépensés, partagé par la saisie (UC2) et la correction (UC4) |
| `recapitulerFiche($lignesForfait, $lignesHorsForfait)` | totaux détaillés d'une fiche (forfaits remboursés, dépassements acceptés ou en attente, hors forfait retenus et refusés), partagé par UC2, UC4 et UC5 |
| `controlerMotDePasse($mdp)`, `controlerNouvelUtilisateur($saisie)` | contrôles d'un nouveau compte (partagés par la page admin et `creerAdmin.php`) |

**`auth.php`** : authentification et autorisations.

| Fonction | Rôle |
|---|---|
| `connecter($utilisateur)` | après un `password_verify` réussi : régénère l'identifiant de session, y range id, nom, prénom, rôle |
| `deconnecter()` | vide la session, supprime le cookie, détruit la session |
| `estConnecte()` | quelqu'un est-il connecté ? |
| `verifierRole($rolesAutorises)` | non connecté → page de connexion ; mauvais rôle → 403 |
| `estVisiteur()`, `estComptable()`, `estAdmin()`, `aAccesComptabilite()` | raccourcis pour les vues et le menu |
| `libelleRole($role)` | « Visiteur médical », « Service comptable »… |

**`photo.php`** : photo de profil.

| Fonction | Rôle |
|---|---|
| `traiterPhotoProfil($fichier, $idUtilisateur)` | contrôle l'envoi (erreur, 2 Mo), vérifie le contenu (`getimagesize` : JPEG, PNG, WebP), les dimensions, redresse selon l'EXIF, recadre en carré et **redessine** l'image en JPEG 256 × 256 sous un nom aléatoire |
| `dossierPhotos()`, `cheminPhoto($fichier)` | dossier `stockage/photos/` ; chemin d'un fichier seulement si son nom a la forme attendue (pas de `../`) |
| `photoDisponible($fichier)` | nom valide et fichier présent : sinon on affiche les initiales |
| `avatar($id, $prenom, $nom, $photo, $classe)` | HTML de l'avatar (photo ou initiales), partagé par le menu, « Mon profil » et la liste des utilisateurs |
| `supprimerFichierPhoto($fichier)` | supprime l'ancien fichier lors d'un remplacement ou d'une suppression |
| `tailleMaxPost()` | valeur de `post_max_size` en octets, pour reconnaître un envoi trop lourd |

**`justificatif.php`** : justificatifs de frais (tickets, factures), mêmes principes que la photo de profil.

| Fonction | Rôle |
|---|---|
| `traiterJustificatif($fichier, $idVisiteur, $mois)` | contrôle l'envoi (5 Mo) ; un PDF est reconnu à sa signature `%PDF-` et gardé tel quel ; une image (`getimagesize` : JPEG, PNG, WebP) est redressée selon l'EXIF, réduite à 2000 px et **redessinée** en JPEG ; nom aléatoire choisi par le serveur |
| `listeFichiersEnvoyes($_FILES[...])` | remet à l'endroit le tableau `$_FILES` d'un champ `multiple` (une entrée par fichier) |
| `nomOrigineJustificatif($nom)` | nom d'origine nettoyé (sans chemin, 100 caractères) pour l'affichage |
| `dossierJustificatifs()`, `cheminJustificatif($fichier)` | dossier `stockage/justificatifs/` ; chemin seulement si le nom a la forme attendue (pas de `../`) |
| `supprimerFichierJustificatif($fichier)` | efface le fichier quand le visiteur retire un justificatif |

**`csrf.php`** : protection CSRF.

| Fonction | Rôle |
|---|---|
| `getJetonCsrf()` | jeton aléatoire de 64 caractères (`random_bytes`), un par session |
| `champCsrf()` | champ caché à placer dans chaque formulaire POST |
| `verifierJetonCsrf()` | comparaison en temps constant (`hash_equals`) ; 403 si absent ou faux |

### 4.2 `app/models/` — accès aux données

**`database.php`** : `getPdo()` renvoie **une seule** connexion PDO par requête HTTP (variable `static`), avec `ERRMODE_EXCEPTION`, `FETCH_ASSOC` et `EMULATE_PREPARES => false` (vraies requêtes préparées côté MySQL).

**`m_utilisateur.php`** :

| Fonction | Rôle |
|---|---|
| `getUtilisateurParLogin($login)` | utilisateur et hachage pour la connexion |
| `getUtilisateurs()`, `compterUtilisateursParRole()` | liste et compteurs pour l'administration (sans les hachages) |
| `matriculeExiste($id)`, `loginExiste($login)` | contrôles d'unicité avant création |
| `creerUtilisateur($donnees)` | crée un compte ; **seul endroit** où `password_hash()` écrit un mot de passe |
| `majMotDePasse($login, $mdp)` | change un mot de passe (script en ligne de commande) |
| `getUtilisateurParId($id)` | toutes les informations de la page « Mon profil » (sans le hachage) |
| `getPhotoUtilisateur($id)`, `majPhotoUtilisateur($id, $fichier)` | lit / enregistre le nom du fichier de la photo (`NULL` : pas de photo) |

**`m_fichefrais.php`**, regroupé par cas d'utilisation :

| Domaine | Fonctions |
|---|---|
| Accueils | `getDernieresFiches`, `getNbFichesParEtat`, `getFichesParEtat`, `getSyntheseVisiteur`, `getDernierRemboursement`, `calculerTotalFiche` (RG12 et RG13, en SQL) |
| UC2 Saisie | `getFicheFrais`, `creerNouvelleFiche` (RG7, transaction), `getLignesFraisForfait`, `majLignesFraisForfait` (quantités + montants dépensés), `getLignesHorsForfait`, `ajouterHorsForfait`, `supprimerHorsForfait`, `majDateModif`, `majCommentaire` |
| Justificatifs | `getJustificatifs` (regroupés par type de frais), `getJustificatif`, `compterJustificatifs`, `ajouterJustificatif`, `supprimerJustificatif` (WHERE visiteur + mois) |
| UC3 Consultation | `getMoisDisponibles` (filtres année / état) |
| UC6 Clôture | `cloturerFichesMois` (RG8), `getFichesEnCoursDuMois` |
| UC4 Validation | `getVisiteurs`, `getMoisAvecFiches`, `changerRefusHorsForfait` (RG4), `changerSurplus` (RG13), `moisSuivant`, `reporterHorsForfait` (RG5, transaction), `validerFiche` (RG12, VA) |
| UC5 Paiement | `getFichesPaiement`, `rembourserFiche` (VA → RB) |

Les fonctions qui changent l'état d'une fiche testent l'état de départ dans leur `WHERE` (`AND idEtat = 'CL'`, `AND idEtat = 'VA'`…) et renvoient `true` seulement si une ligne a changé. Cela empêche les retours en arrière et les doubles validations.

### 4.3 `app/controllers/` — logique des pages

| Contrôleur | Actions | Points particuliers |
|---|---|---|
| `c_connexion.php` | `demandeConnexion`, `valideConnexion`, `deconnexion` | même message pour login inconnu et mauvais mot de passe |
| `c_accueil.php` | — | choisit la vue selon le rôle |
| `c_saisirFrais.php` | `majForfait`, `ajouterJustificatifs`, `supprimerJustificatif`, `majCommentaire`, `ajouterHorsForfait`, `supprimerHorsForfait` | visiteur et mois pris dans la session et l'horloge du serveur ; fonctions locales `creerFicheSiPremiereSaisie()` (RG7) et `controlerHorsForfait()` (messages du cahier des charges) |
| `c_consulterFrais.php` | — (lecture seule) | paramètres `mois`, `annee`, `etat` en liste blanche |
| `c_validerFrais.php` | `majForfait`, `accepterSurplus`, `refuserSurplus`, `refuserHorsForfait`, `retablirHorsForfait`, `reporterHorsForfait`, `valider` | toute action exige une fiche à l'état CL ; affiche le commentaire et les justificatifs du visiteur |
| `c_suivrePaiement.php` | `rembourser` | onglets VA / RB, fiche affichée seulement si elle est dans la liste de l'onglet |
| `c_profil.php` | `changerPhoto`, `supprimerPhoto` | l'utilisateur vient toujours de la session : chacun ne gère que sa photo |
| `c_photo.php` | — | lit le fichier hors de `public/` et l'envoie en `image/jpeg` avec `nosniff` ; chacun obtient sa photo, l'admin celle de tous, sinon 403 ; 404 si pas de photo |
| `c_justificatif.php` | — | envoie un justificatif (JPEG ou PDF) avec `nosniff`, `Content-Security-Policy: sandbox` et sans cache ; le visiteur n'ouvre que les siens, comptable et admin tous ; sinon 404 |
| `c_gererUtilisateurs.php` | — (lecture seule) | liste des comptes avec photo et compteurs par rôle |
| `c_creerUtilisateur.php` | `creer` | formulaire réaffiché avec les valeurs saisies, sauf les mots de passe ; succès : retour à la liste |

Tous suivent le schéma **POST → redirection → GET** : une action réussie redirige vers l'affichage, ce qui empêche un double envoi en actualisant la page.

### 4.4 `app/views/` — affichage

Une vue par page (`v_connexion`, `v_accueilVisiteur`, `v_accueilComptable`, `v_saisirFrais`, `v_consulterFrais`, `v_validerFrais`, `v_suivrePaiement`, `v_gererUtilisateurs`, `v_creerUtilisateur`, `v_profil`, `v_erreur`) et un dossier `layout/` :

- `v_entete.php` : barre latérale, menu selon le rôle, identité de l'utilisateur avec sa photo ou ses initiales (lien vers « Mon profil »), bouton de déconnexion, messages flash ;
- `v_pied.php` : pied de page avec la version (`APP_VERSION`) ;
- `v_illustrationFrais.php` : illustration SVG de la bannière d'accueil.

Seul script JavaScript de l'application : `public/js/saisieFrais.js`, chargé par `v_saisirFrais`. Il recalcule le plafond pendant la frappe et met en rouge un montant qui le dépasse. C'est une aide : sans JavaScript, la page fonctionne et le rouge apparaît après l'enregistrement.

Chaque vue indique en commentaire d'en-tête les variables qu'elle reçoit.

---

## 5. Base de données

Le modèle complet (MCD version 2, dictionnaire de données, MLD avec types et clés) est dans [`MCD-MLD_GSB-Frais.pdf`](MCD-MLD_GSB-Frais.pdf).

| Script | Rôle |
|---|---|
| `sql/01_structure.sql` | supprime puis recrée la base `gsb_frais` et ses 7 tables |
| `sql/02_jeu_essai.sql` | états, forfaits, 8 visiteurs et 1 comptable fictifs (mots de passe déjà hachés), fiches de septembre à novembre 2026 |
| `sql/03_role_admin.sql` | migration d'une base créée avant l'ajout du rôle admin (données conservées) |
| `sql/04_photo_profil.sql` | migration : ajout de la colonne `utilisateur.photo` |
| `sql/05_frais_reels.sql` | migration : suppression du forfait étape (ETP), montants dépensés, décision sur les dépassements, commentaire, table `justificatif` |

Adaptations par rapport à la base GSB d'origine : table `utilisateur` avec `role`, `mdp` en `VARCHAR(255)` pour un hachage, colonne `refuse` sur les hors forfait, colonne `idComptable` sur la fiche, `login` unique, colonne `photo` (nom du fichier, facultative).

### 5.1 Évolution : frais réels plafonnés (RG13)

Le forfait étape (ETP) est supprimé. Il reste trois frais forfaitisés : nuitée (80 €), repas (25 €) et kilomètres (0,62 €).

| Élément | Ce qui est stocké |
|---|---|
| `fraisforfait.saisieMontant` | `TRUE` pour les nuitées et les repas : le visiteur saisit ce qu'il a réellement payé et le montant unitaire devient un **plafond par unité**. `FALSE` pour les km : remboursement = km × 0,62 €. |
| `lignefraisforfait.montantDepense` | montant réellement dépensé (`NULL` pour les km) |
| `lignefraisforfait.surplusAccepte` | décision du comptable sur un dépassement (par défaut `FALSE` : seul le plafond est remboursé) |
| `fichefrais.commentaire` | message facultatif du visiteur au service comptable (500 caractères) |
| `justificatif` | tickets et factures déposés : plusieurs par type de frais ; seul le nom du fichier est en base, le fichier est dans `stockage/justificatifs/` (ignoré par Git) |

**RG13 — montant remboursé d'un frais forfaitisé** :
- km : quantité × barème ;
- nuitée, repas : le montant dépensé, dans la limite du plafond (quantité × montant unitaire). Si le montant dépasse le plafond, il s'affiche en rouge. Le surplus n'est remboursé que si le comptable l'accepte.

Exemple : 8 repas pour 231,40 €. Le plafond est de 8 × 25 = 200 €. Si le comptable refuse le dépassement, 200 € sont remboursés ; s'il l'accepte, 231,40 €. 3 repas pour 60 € : 60 € remboursés (on ne rembourse jamais plus que la dépense).

RG12 devient : montant validé = somme des forfaits remboursés selon RG13 + hors forfait non refusés.

La migration considère que, sur les fiches existantes, le visiteur a dépensé exactement le plafond : leurs totaux ne changent pas. Les lignes ETP sont supprimées, mais le `montantValide` des fiches déjà validées ou remboursées n'est pas modifié (c'est le montant réellement payé à l'époque).

---

## 6. Sécurité

| Risque / exigence (§7) | Mesure | Où |
|---|---|---|
| Accès sans connexion | contrôle centralisé avant chaque page | `index.php` + `verifierRole()` |
| Accès à une page d'un autre profil | rôles autorisés par route, 403 sinon | table des routes de `index.php` |
| Lecture des fiches d'un autre visiteur | l'id du visiteur vient **toujours de la session**, jamais de l'URL | `c_saisirFrais`, `c_consulterFrais`, `c_accueil` |
| Mots de passe | `password_hash` (bcrypt) / `password_verify` ; robustesse imposée à la création (12 caractères, 4 types) | `m_utilisateur.php`, `controlerMotDePasse()` |
| Vol de session | `session_regenerate_id(true)` à la connexion, cookie `HttpOnly` + `SameSite=Lax` + `Secure` en HTTPS, `use_strict_mode`, nom de cookie propre (`GSBFRAIS`) | `connecter()`, `index.php` |
| Injection SQL | requêtes préparées exclusivement, `EMULATE_PREPARES` désactivé ; listes blanches et expressions régulières sur les paramètres | `app/models/`, contrôleurs |
| XSS | toute donnée affichée passe par `e()` | `app/views/` |
| CSRF | jeton par session dans chaque formulaire POST ; déconnexion en POST | `csrf.php` |
| Champs ajoutés à la main dans le HTML | les forfaits enregistrés sont lus **en base**, les champs inconnus sont ignorés | `c_saisirFrais`, `c_validerFrais` |
| Modification d'une ligne d'une autre fiche | `WHERE id = ? AND idVisiteur = ? AND mois = ?` | `m_fichefrais.php` |
| Fuite d'informations techniques | message neutre en cas d'erreur, détail seulement si `APP_DEBUG` | `index.php` |
| Identifiants dans le dépôt | `config/config.php` ignoré par Git ; aucun mot de passe en dur dans les scripts | `.gitignore`, `creerAdmin.php` |
| Scripts système | hors de `public/`, refus hors ligne de commande | `scripts/` |
| Fichier piégé envoyé comme photo | contenu vérifié (`getimagesize`), image **redessinée** en JPEG par GD (code caché et EXIF supprimés), nom aléatoire, stockage hors de `public/`, envoi par un contrôleur avec `nosniff` | `photo.php`, `c_photo.php` |
| Image démesurée (saturation mémoire) | 2 Mo et 40 millions de pixels maximum | `traiterPhotoProfil()` |
| Fichier piégé envoyé comme justificatif | PDF reconnu à sa signature, image vérifiée puis **redessinée** par GD ; nom aléatoire, extension imposée par le serveur (`.jpg` / `.pdf`), stockage hors de `public/` ; envoi avec `nosniff` et `Content-Security-Policy: sandbox` (un PDF piégé ne peut exécuter aucun script) | `justificatif.php`, `c_justificatif.php` |
| Justificatif d'un autre visiteur | ouverture : visiteur propriétaire, comptable ou admin, sinon 404 ; suppression : `WHERE id = ? AND idVisiteur = ? AND mois = ?` | `c_justificatif.php`, `supprimerJustificatif()` |

---

## 7. Configuration

`config/config.php`, créé à partir de `config/config.example.php` :

| Constante | Rôle |
|---|---|
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` | connexion MySQL (MAMP : port 8889, `root` / `root`) |
| `APP_DEBUG` | `true` en local pour voir les erreurs ; **toujours `false` en production** |

`APP_VERSION` est défini dans `public/index.php` et affiché en pied de page.

---

## 8. Bibliothèques et ressources utilisées

L'application n'utilise **aucune bibliothèque externe**, ni PHP (pas de Composer), ni JavaScript, ni CSS. Elle ne charge rien depuis Internet : elle fonctionne hors connexion et n'envoie aucune donnée à un service tiers.

| Ressource | Origine | Licence |
|---|---|---|
| PDO, `password_hash`, `random_bytes`, `mbstring`, GD (images) | fonctions et extensions natives de PHP | licence PHP |
| Police **Source Sans 3** (400, 600, 700) | Adobe, fichiers `.woff2` hébergés dans `public/fonts/` | SIL Open Font License 1.1 (`public/fonts/OFL-LICENSE.txt`) |
| Icônes | tracés SVG écrits pour le projet (`icone()`) | — |
| Illustration de l'accueil | dessin SVG original (`v_illustrationFrais.php`) | — |
| Logo GSB | fourni avec le contexte GSB | usage pédagogique |

Outils de développement et de test (non livrés avec l'application) : Git, XAMPP, phpMyAdmin, et pour la recette `bash`, `curl` et le client `mysql`.

---

## 9. Conventions de développement

| Élément | Convention | Exemple |
|---|---|---|
| Contrôleurs / vues / modèles | préfixes `c_`, `v_`, `m_` (normes GSB, application `gsbMVC`) | `c_validerFrais.php`, `v_validerFrais.php` |
| Paramètres d'URL | `uc` (cas d'utilisation), `action` | `?uc=validerFrais&action=valider` |
| Fonctions et variables | camelCase, en français, verbe d'action pour les fonctions | `getFichesPaiement()`, `$idVisiteur` |
| Tables et colonnes | minuscules pour les tables, camelCase pour les colonnes (base GSB d'origine) | `fichefrais.idVisiteur` |
| Commentaires | en-tête de chaque fichier (rôle, actions, variables) + règle de gestion citée (`RG7`, `UC4`) | |
| Commits | préfixe `[web]`, `[docs]` ou `[global]` ; une branche par fonctionnalité | `[web] UC5 suivi des paiements` |

---

## 10. Tests

- Chaque étape du développement a été testée. Les tableaux de tests sont dans le [guide de développement](GUIDE-DEVELOPPEMENT.md).
- **Recette** : `web/tests/recette.sh` déroule automatiquement les 12 critères du cahier des charges et les 2 critères de l'évolution RG13 (frais réels, justificatifs, commentaire, dépassements) sur une base neuve (111 vérifications). Les résultats sont dans le [cahier de recette](CAHIER-DE-RECETTE.md).
