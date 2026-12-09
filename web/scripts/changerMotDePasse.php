<?php
/**
 * GSB Frais — redéfinir le mot de passe d'un compte (ligne de commande).
 *
 * Sert quand un utilisateur a oublié son mot de passe, ou pour corriger un mot de passe
 * mal saisi à la création. Comme creerAdmin.php, le nouveau mot de passe est tapé au
 * clavier sans s'afficher : il n'apparaît ni dans le code, ni dans l'historique du Terminal.
 *
 * Utilisation, depuis le dossier web/ :
 *   php scripts/changerMotDePasse.php <login>
 *   ex : php scripts/changerMotDePasse.php cleali
 *
 * Option --afficher : montre ce qui est tapé (utile pour vérifier une saisie,
 * à n'utiliser que seul devant l'écran).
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
require_once __DIR__ . '/../app/models/database.php';
require_once __DIR__ . '/../app/models/m_utilisateur.php';

$arguments = array_slice($argv, 1);
$afficher = in_array('--afficher', $arguments, true);
$arguments = array_values(array_diff($arguments, ['--afficher']));

if (count($arguments) !== 1) {
    fwrite(STDERR, "Utilisation : php scripts/changerMotDePasse.php <login> [--afficher]\n");
    exit(1);
}
$login = mb_strtolower(trim($arguments[0]));

/** Saisie au clavier, masquée sauf avec --afficher (stty -echo coupe l'affichage). */
function demanderMotDePasse(string $question, bool $afficher): string
{
    echo $question;
    $masquer = !$afficher && (function_exists('posix_isatty') ? posix_isatty(STDIN) : stream_isatty(STDIN));
    if ($masquer) {
        shell_exec('stty -echo');
    }
    $mdp = rtrim((string) fgets(STDIN), "\r\n");
    if ($masquer) {
        shell_exec('stty echo');
        echo "\n";
    }
    return $mdp;
}

try {
    $utilisateur = getUtilisateurParLogin($login);
    if ($utilisateur === false) {
        fwrite(STDERR, "Aucun compte avec le login « $login ».\n");
        exit(1);
    }
    echo "Compte : {$utilisateur['prenom']} {$utilisateur['nom']} ({$utilisateur['role']}, matricule {$utilisateur['id']})\n";

    $mdp = demanderMotDePasse('Nouveau mot de passe : ', $afficher);
    $confirmation = demanderMotDePasse('Confirmation : ', $afficher);

    if (($erreur = controlerMotDePasse($mdp)) !== null) {
        fwrite(STDERR, "Mot de passe refusé : $erreur.\n");
        exit(1);
    }
    if ($mdp !== $confirmation) {
        fwrite(STDERR, "Les deux mots de passe ne correspondent pas.\n");
        exit(1);
    }

    majMotDePasse($login, $mdp);
    // Vérification immédiate : relit le hachage en base et le compare au mot de passe tapé
    $verifie = password_verify($mdp, getUtilisateurParLogin($login)['mdp']);
    echo $verifie
        ? "Mot de passe mis à jour et vérifié ($login peut se connecter avec).\n"
        : "Attention : mot de passe enregistré mais la vérification a échoué.\n";
    exit($verifie ? 0 : 1);

} catch (PDOException $e) {
    fwrite(STDERR, 'Erreur de base de données : ' . $e->getMessage() . "\n");
    exit(1);
}
