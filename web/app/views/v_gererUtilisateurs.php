<?php
/**
 * Vue : gestion des comptes utilisateurs (admin).
 * Variables : $utilisateurs, $compteurs (['visiteur' => n, ...]), $saisie, $erreurs
 */

// Un champ du formulaire : libellé + input + message d'erreur éventuel
$champ = function (string $nom, string $libelle, string $type = 'text', string $attributs = '') use ($saisie, $erreurs): string {
    $valeur = in_array($type, ['password'], true) ? '' : ($saisie[$nom] ?? '');   // un mot de passe n'est jamais réaffiché
    return '<div class="champ-form">'
        . '<label for="u-' . e($nom) . '">' . $libelle . '</label>'
        . '<input type="' . e($type) . '" id="u-' . e($nom) . '" name="' . e($nom) . '" value="' . e($valeur) . '" '
        . $attributs . ' class="' . (isset($erreurs[$nom]) ? 'champ-erreur' : '') . '">'
        . (isset($erreurs[$nom]) ? '<small class="texte-erreur">' . e($erreurs[$nom]) . '</small>' : '')
        . '</div>';
};
?>
<p class="fil"><a href="<?= e(url('accueil')) ?>">Accueil</a> / Utilisateurs</p>
<div class="entete-page">
    <div>
        <h1>Utilisateurs</h1>
        <p class="sous-titre sans-marge">Seul un administrateur crée les comptes et choisit leur rôle.</p>
    </div>
    <div class="pastilles-roles">
        <span class="badge badge-role-visiteur"><?= e($compteurs['visiteur']) ?> visiteurs</span>
        <span class="badge badge-role-comptable"><?= e($compteurs['comptable']) ?> comptable<?= $compteurs['comptable'] > 1 ? 's' : '' ?></span>
        <span class="badge badge-role-admin"><?= e($compteurs['admin']) ?> admin<?= $compteurs['admin'] > 1 ? 's' : '' ?></span>
    </div>
</div>

<?php if (!empty($erreurs)): ?>
    <p class="alerte alerte-erreur" role="alert">Le compte n'a pas été créé : corrigez les champs signalés.</p>
<?php endif; ?>

<div class="grille-saisie grille-utilisateurs">

<!-- ================= Liste des comptes ================= -->
<section class="carte">
    <h2>Comptes existants</h2>
    <table class="tableau tableau-adaptatif">
        <thead>
            <tr><th>Matricule</th><th>Nom</th><th>Login</th><th>Rôle</th><th>Ville</th><th>Embauche</th></tr>
        </thead>
        <tbody>
        <?php foreach ($utilisateurs as $u): ?>
            <tr>
                <td data-label="Matricule"><span class="code"><?= e($u['id']) ?></span></td>
                <td data-label="Nom"><strong><?= e($u['nom'] . ' ' . $u['prenom']) ?></strong></td>
                <td data-label="Login"><?= e($u['login']) ?></td>
                <td data-label="Rôle"><span class="badge badge-role-<?= e($u['role']) ?>"><?= e(libelleRole($u['role'])) ?></span></td>
                <td data-label="Ville"><?= e($u['ville'] ?? '—') ?></td>
                <td data-label="Embauche"><?= e(formatDate($u['dateEmbauche'])) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>

<!-- ================= Création d'un compte ================= -->
<aside class="carte">
    <h2>Créer un compte</h2>
    <form method="post" action="<?= e(url('gererUtilisateurs', 'creer')) ?>" class="form-utilisateur" novalidate>
        <?= champCsrf() ?>

        <?= $champ('id', 'Matricule', 'text', 'maxlength="4" placeholder="ex : a245" required') ?>
        <?= $champ('nom', 'Nom', 'text', 'maxlength="30" required') ?>
        <?= $champ('prenom', 'Prénom', 'text', 'maxlength="30" required') ?>
        <?= $champ('login', 'Login', 'text', 'maxlength="20" autocomplete="off" required') ?>
        <?= $champ('mdp', 'Mot de passe <small>(12 car. min., majuscule, minuscule, chiffre, spécial)</small>', 'password', 'autocomplete="new-password" required') ?>
        <?= $champ('confirmation', 'Confirmation du mot de passe', 'password', 'autocomplete="new-password" required') ?>

        <div class="champ-form">
            <label for="u-role">Rôle</label>
            <select id="u-role" name="role" class="<?= isset($erreurs['role']) ? 'champ-erreur' : '' ?>">
                <?php foreach (['visiteur', 'comptable', 'admin'] as $role): ?>
                    <option value="<?= e($role) ?>" <?= $saisie['role'] === $role ? 'selected' : '' ?>><?= e(libelleRole($role)) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if (isset($erreurs['role'])): ?><small class="texte-erreur"><?= e($erreurs['role']) ?></small><?php endif; ?>
        </div>

        <p class="titre-section">Facultatif</p>
        <?= $champ('adresse', 'Adresse', 'text', 'maxlength="50"') ?>
        <div class="champs-cp-ville">
            <?= $champ('cp', 'Code postal', 'text', 'maxlength="5" inputmode="numeric"') ?>
            <?= $champ('ville', 'Ville', 'text', 'maxlength="30"') ?>
        </div>
        <?= $champ('dateEmbauche', "Date d'embauche", 'date') ?>

        <button type="submit" class="bouton bouton-plein bouton-large">Créer le compte</button>
    </form>
</aside>

</div>
