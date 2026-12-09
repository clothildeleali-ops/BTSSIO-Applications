<?php
/**
 * Vue : création d'un compte utilisateur (admin).
 * Variables : $saisie (valeurs tapées, réaffichées en cas d'erreur), $erreurs
 */

// Un champ du formulaire : libellé + input + message d'erreur éventuel
$champ = function (string $nom, string $libelle, string $type = 'text', string $attributs = '') use ($saisie, $erreurs): string {
    $valeur = $type === 'password' ? '' : ($saisie[$nom] ?? '');   // un mot de passe n'est jamais réaffiché
    return '<div class="champ-form">'
        . '<label for="u-' . e($nom) . '">' . $libelle . '</label>'
        . '<input type="' . e($type) . '" id="u-' . e($nom) . '" name="' . e($nom) . '" value="' . e($valeur) . '" '
        . $attributs . ' class="' . (isset($erreurs[$nom]) ? 'champ-erreur' : '') . '">'
        . (isset($erreurs[$nom]) ? '<small class="texte-erreur">' . e($erreurs[$nom]) . '</small>' : '')
        . '</div>';
};
?>
<p class="fil"><a href="<?= e(url('accueil')) ?>">Accueil</a> / <a href="<?= e(url('gererUtilisateurs')) ?>">Utilisateurs</a> / Créer un compte</p>
<h1>Créer un compte</h1>
<p class="sous-titre">Seul un administrateur crée les comptes et choisit leur rôle. L'utilisateur pourra ensuite ajouter sa photo depuis « Mon profil ».</p>

<?php if (!empty($erreurs)): ?>
    <p class="alerte alerte-erreur" role="alert">Le compte n'a pas été créé : corrigez les champs signalés.</p>
<?php endif; ?>

<form method="post" action="<?= e(url('creerUtilisateur', 'creer')) ?>" class="carte form-creation" novalidate>
    <?= champCsrf() ?>

    <fieldset>
        <legend>Identité</legend>
        <div class="champs-2">
            <?= $champ('nom', 'Nom', 'text', 'maxlength="30" required') ?>
            <?= $champ('prenom', 'Prénom', 'text', 'maxlength="30" required') ?>
            <?= $champ('id', 'Matricule', 'text', 'maxlength="4" placeholder="ex : a245" required') ?>
            <div class="champ-form">
                <label for="u-role">Rôle</label>
                <select id="u-role" name="role" class="<?= isset($erreurs['role']) ? 'champ-erreur' : '' ?>">
                    <?php foreach (['visiteur', 'comptable', 'admin'] as $role): ?>
                        <option value="<?= e($role) ?>" <?= $saisie['role'] === $role ? 'selected' : '' ?>><?= e(libelleRole($role)) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($erreurs['role'])): ?><small class="texte-erreur"><?= e($erreurs['role']) ?></small><?php endif; ?>
            </div>
        </div>
    </fieldset>

    <fieldset>
        <legend>Connexion</legend>
        <?= $champ('login', 'Login', 'text', 'maxlength="20" autocomplete="off" required') ?>
        <div class="champs-2">
            <?= $champ('mdp', 'Mot de passe', 'password', 'autocomplete="new-password" required') ?>
            <?= $champ('confirmation', 'Confirmation du mot de passe', 'password', 'autocomplete="new-password" required') ?>
        </div>
        <small class="discret">12 caractères minimum, avec une majuscule, une minuscule, un chiffre et un caractère spécial.</small>
    </fieldset>

    <fieldset>
        <legend>Facultatif</legend>
        <?= $champ('adresse', 'Adresse', 'text', 'maxlength="50"') ?>
        <div class="champs-cp-ville">
            <?= $champ('cp', 'Code postal', 'text', 'maxlength="5" inputmode="numeric"') ?>
            <?= $champ('ville', 'Ville', 'text', 'maxlength="30"') ?>
        </div>
        <?= $champ('dateEmbauche', "Date d'embauche", 'date') ?>
    </fieldset>

    <div class="actions">
        <a class="bouton bouton-contour" href="<?= e(url('gererUtilisateurs')) ?>">Annuler</a>
        <button type="submit" class="bouton bouton-plein">Créer le compte</button>
    </div>
</form>
