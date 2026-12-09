<?php
/**
 * Vue : liste des comptes utilisateurs, avec leur photo de profil (admin).
 * Variables : $utilisateurs, $compteurs (['visiteur' => n, ...])
 */
?>
<p class="fil"><a href="<?= e(url('accueil')) ?>">Accueil</a> / Utilisateurs</p>
<div class="entete-page entete-utilisateurs">
    <div>
        <h1>Utilisateurs</h1>
        <div class="pastilles-roles">
            <span class="badge badge-role-visiteur"><?= e($compteurs['visiteur']) ?> visiteur<?= $compteurs['visiteur'] > 1 ? 's' : '' ?></span>
            <span class="badge badge-role-comptable"><?= e($compteurs['comptable']) ?> comptable<?= $compteurs['comptable'] > 1 ? 's' : '' ?></span>
            <span class="badge badge-role-admin"><?= e($compteurs['admin']) ?> admin<?= $compteurs['admin'] > 1 ? 's' : '' ?></span>
        </div>
    </div>
    <a class="bouton bouton-plein" href="<?= e(url('creerUtilisateur')) ?>"><?= icone('ajouter-utilisateur') ?> Créer un compte</a>
</div>

<section class="carte carte-liste">
    <table class="tableau tableau-adaptatif">
        <thead>
            <tr><th>Utilisateur</th><th>Matricule</th><th>Login</th><th>Rôle</th><th>Ville</th><th>Embauche</th></tr>
        </thead>
        <tbody>
        <?php foreach ($utilisateurs as $u): ?>
            <tr>
                <td data-label="Utilisateur">
                    <span class="cellule-utilisateur">
                        <?= avatar($u['id'], $u['prenom'], $u['nom'], $u['photo'], 'avatar-liste') ?>
                        <strong><?= e($u['nom'] . ' ' . $u['prenom']) ?></strong>
                    </span>
                </td>
                <td data-label="Matricule"><span class="code"><?= e($u['id']) ?></span></td>
                <td data-label="Login"><?= e($u['login']) ?></td>
                <td data-label="Rôle"><span class="badge badge-role-<?= e($u['role']) ?>"><?= e(libelleRole($u['role'])) ?></span></td>
                <td data-label="Ville"><?= e($u['ville'] ?? '—') ?></td>
                <td data-label="Embauche"><?= e(formatDate($u['dateEmbauche'])) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>
