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
├── public/            SEUL dossier visible du navigateur : index.php, css/, images/
└── sql/               01_structure.sql, 02_jeu_essai.sql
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

## Comptes de test (jeu d'essai, local uniquement)

| Profil | Nom | Login | Mot de passe |
|---|---|---|---|
| Visiteur | Louis Villechalane (a131) | `lvillachane` | `jux7g` |
| Visiteur | David Andre (a17) | `dandre` | `oppg5` |
| Comptable | Sophie Durand (k01) | `sdurand` | `compta26` |

Autres visiteurs : voir `sql/02_jeu_essai.sql` (mots de passe d'origine du jeu d'essai GSB).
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

## Bibliothèques externes

Aucune pour l'instant (PHP natif + CSS maison).
