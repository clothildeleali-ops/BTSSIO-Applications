<?php
/**
 * GSB Frais — création d'un compte administrateur (ligne de commande).
 *
 * Pourquoi un script ? La page « Utilisateurs » est réservée aux admins : il faut
 * donc un premier admin pour l'ouvrir. Ce script le crée, comme initdb.php au TP12,
 * mais SANS mot de passe écrit dans le code ni dans le dépôt : il est tapé au clavier,
 * sans s'afficher, puis haché avec password_hash() avant d'être enregistré.
 *
 * Utilisation, depuis le dossier web/ :
 *   php scripts/creerAdmin.php <matricule> <login> <nom> <prénom>
 *   ex : php scripts/creerAdmin.php ad01 cleali Leali Clothilde
 *
 * Le mot de passe est demandé deux fois (saisie + confirmation). Il doit faire au moins
 * 12 caractères, avec une majuscule, une minuscule, un chiffre et un caractère spécial.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Ce script se lance uniquement en ligne de commande.');
}

$fichierConfig = __DIR__ . '/../config/config.php';
if (!file_exists($fichierConfig)) {
    fwrite(STDERR, "Configuration manquante : copiez config/config.example.php en config/config.php.\n");
    exit(1);
}
require_once $fichierConfig;
require_once __DIR__ . '/../app/includes/fonctions.php';
require_once __DIR__ . '/../app/includes/auth.php';
require_once __DIR__ . '/../app/models/database.php';
require_once __DIR__ . '/../app/models/m_utilisateur.php';

// ---------------------------------------------------------------------
// 1. Arguments
// ---------------------------------------------------------------------
if ($argc !== 5) {
    fwrite(STDERR, "Utilisation : php scripts/creerAdmin.php <matricule> <login> <nom> <prénom>\n");
    fwrite(STDERR, "Exemple     : php scripts/creerAdmin.php ad01 cleali Leali Clothilde\n");
    exit(1);
}
[, $matricule, $login, $nom, $prenom] = $argv;

// ---------------------------------------------------------------------
// 2. Saisie du mot de passe sans l'afficher
//    stty -echo coupe l'affichage des caractères tapés dans le Terminal (Mac, Linux).
// ---------------------------------------------------------------------
function demanderMotDePasse(string $question): string
{
    echo $question;
    $terminal = function_exists('posix_isatty') ? posix_isatty(STDIN) : stream_isatty(STDIN);
    if ($terminal) {
        shell_exec('stty -echo');
    }
    $mdp = rtrim((string) fgets(STDIN), "\r\n");
    if ($terminal) {
        shell_exec('stty echo');
        echo "\n";
    }
    return $mdp;
}

$mdp = demanderMotDePasse('Mot de passe : ');
$confirmation = demanderMotDePasse('Confirmation : ');

// ---------------------------------------------------------------------
// 3. Mêmes contrôles que la page « Utilisateurs », puis création
// ---------------------------------------------------------------------
try {
    $saisie = [
        'id' => mb_strtolower(trim($matricule)), 'login' => mb_strtolower(trim($login)),
        'nom' => trim($nom), 'prenom' => trim($prenom),
        'mdp' => $mdp, 'confirmation' => $confirmation, 'role' => 'admin',
        'adresse' => '', 'cp' => '', 'ville' => '', 'dateEmbauche' => '',
    ];

    $erreurs = controlerNouvelUtilisateur($saisie);
    if (!empty($erreurs)) {
        fwrite(STDERR, "Compte NON créé :\n");
        foreach ($erreurs as $champ => $message) {
            fwrite(STDERR, "  - $champ : $message\n");
        }
        exit(1);
    }

    creerUtilisateur($saisie);
    echo "Administrateur créé : {$saisie['prenom']} {$saisie['nom']} (matricule {$saisie['id']}, login {$saisie['login']}).\n";
    echo "Connectez-vous à l'application avec ce login : le menu « Utilisateurs » permet de créer les autres comptes.\n";
    exit(0);

} catch (PDOException $e) {
    fwrite(STDERR, 'Erreur de base de données : ' . $e->getMessage() . "\n");
    exit(1);
}
