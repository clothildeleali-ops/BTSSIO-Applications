# GSB Frais — Application web

Application web en **PHP 8 natif**, architecture **MVC**, base **MySQL/MariaDB** via **PDO**.
Gestion des fiches de frais des visiteurs médicaux GSB (module Visiteur + module Comptable).

## Arborescence

```
web/
├── app/
│   ├── controllers/   c_*.php  : un contrôleur par cas d'utilisation (uc)
│   ├── includes/      fonctions communes : auth.php, csrf.php, fonctions.php
│   ├── models/        requêtes SQL uniquement (database.php, m_*.php)
│   └── views/         v_*.php  : affichage uniquement (+ layout/ en-tête et pied)
├── config/            config.example.php (modèle) -> config.php (local, non versionné)
├── public/            SEUL dossier visible du navigateur : index.php, css/, fonts/, images/
├── scripts/           scripts en ligne de commande (cloturer.php, creerAdmin.php)
├── sql/               01_structure.sql, 02_jeu_essai.sql, migrations 03_role_admin.sql, 04_photo_profil.sql et 05_frais_reels.sql
├── stockage/photos/   photos de profil envoyées (hors de public/, ignorées par Git)
├── stockage/justificatifs/  tickets et factures déposés (hors de public/, ignorés par Git)
└── tests/             recette.sh : recette automatisée (réinitialise la base)
```

## Installation en local (MAMP / WAMP / XAMPP)

1. **Base de données** : dans phpMyAdmin, onglet *SQL*, exécuter `sql/01_structure.sql` puis `sql/02_jeu_essai.sql`.
   ⚠️ `01_structure.sql` supprime et recrée la base `gsb_frais`.
2. **Configuration** : copier `config/config.example.php` en `config/config.php` et adapter
   `DB_USER`, `DB_PASS`, `DB_PORT` (MAMP : `root` / `root`, port `8889`).
3. **Serveur** : faire pointer la racine web sur `web/public/`
   (MAMP : *Preferences > Server > Document Root*), ou lancer depuis `web/` :
   ```bash
   php -S localhost:8000 -t public
   ```
4. Ouvrir http://localhost:8000 (ou l'URL de votre serveur).

Extensions PHP utilisées : `pdo_mysql`, `mbstring` et **`gd`** (photo de profil), toutes incluses dans XAMPP, MAMP et WAMP. Les dossiers `stockage/photos/` et `stockage/justificatifs/` doivent être accessibles en écriture par le serveur web. Pour déposer plusieurs justificatifs à la fois, `upload_max_filesize` (php.ini) doit être d'au moins 5 Mo et `post_max_size` assez grand pour l'ensemble.

## Rôle administrateur

Trois rôles : **visiteur**, **comptable** et **admin**. L'admin crée les comptes (menu « Utilisateurs ») et a aussi accès à toutes les fonctions du comptable.

- Base créée **avant** l'ajout du rôle admin : exécuter une fois `sql/03_role_admin.sql` (les données sont conservées).
- Base créée **avant** l'ajout de la photo de profil : exécuter une fois `sql/04_photo_profil.sql`.
- Base créée **avant** les frais réels plafonnés (suppression du forfait étape, justificatifs, commentaire) : exécuter une fois `sql/05_frais_reels.sql`.
- Créer le **premier administrateur**, depuis le dossier `web/` :
  ```bash
  php scripts/creerAdmin.php <matricule> <login> <nom> <prénom>
  ```
  Le mot de passe est demandé au clavier, sans s'afficher : il n'est jamais écrit dans le code ni dans le dépôt.
  Règle : au moins 12 caractères, avec une majuscule, une minuscule, un chiffre et un caractère spécial.

## Script de clôture (UC6)

À lancer au début de la campagne de validation (le 10 du mois), depuis le dossier `web/` :

```bash
php scripts/cloturer.php                       # clôture le mois précédent
php scripts/cloturer.php 202611                # clôture un mois précis
php scripts/cloturer.php 202611 --simulation   # affiche ce qui serait fait, sans rien modifier
```

Avec XAMPP sur Mac, remplacer `php` par `/Applications/XAMPP/xamppfiles/bin/php`.
En production, une tâche planifiée le lance automatiquement : `0 6 10 * * php /chemin/web/scripts/cloturer.php`.

## Comptes de test (jeu d'essai, local uniquement)

| Profil | Nom | Login | Mot de passe |
|---|---|---|---|
| Visiteur | Louis Villechalane (a131) | `lvillachane` | `jux7g` |
| Visiteur | David Andre (a17) | `dandre` | `oppg5` |
| Comptable | Sophie Durand (k01) | `sdurand` | `compta26` |

Autres visiteurs : voir `sql/02_jeu_essai.sql` (mots de passe d'origine du jeu d'essai GSB).
Aucun compte administrateur n'est fourni : chacun crée le sien avec `scripts/creerAdmin.php`.
En base, les mots de passe sont **hachés** (`password_hash`), jamais en clair.

## Sécurité mise en place

| Exigence (cahier des charges §7) | Où |
|---|---|
| Mots de passe hachés, `password_verify` | `sql/02_jeu_essai.sql`, `controllers/c_connexion.php` |
| Session régénérée à la connexion, détruite à la déconnexion | `includes/auth.php` |
| Contrôle du rôle côté serveur sur chaque page | table `$routes` + `verifierRole()` dans `public/index.php` |
| Requêtes préparées PDO | `models/` |
| Échappement XSS (`htmlspecialchars`) | fonction `e()` dans toutes les vues |
| Jeton CSRF dans les formulaires | `includes/csrf.php` |
| Cookie de session `HttpOnly` + `SameSite` | `public/index.php` |
| Photo de profil : contenu vérifié, image redessinée en JPEG, stockée hors de `public/` | `includes/photo.php` |

## Bibliothèques externes

Aucune bibliothèque de code (PHP natif + CSS maison).
Police **Source Sans 3** (licence libre SIL OFL 1.1), hébergée dans `public/fonts/` avec sa licence.
