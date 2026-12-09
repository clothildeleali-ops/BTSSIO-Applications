<?php
/**
 * Vue : formulaire de connexion (maquette écran 1).
 * Variables : $erreur (string|null), $login (string)
 * Une vue ne fait QUE de l'affichage : pas de SQL, pas de traitement.
 */
?>
<div class="connexion">
    <section class="connexion-visuel">
        <div class="marque"><img src="images/logo.jpg" alt="Logo GSB"> GSB Frais</div>
        <div>
            <h1>Vos frais de visite, saisis et suivis en ligne.</h1>
            <p>Saisie mensuelle des frais forfaitisés et hors forfait, suivi daté de chaque fiche — de la saisie jusqu'au remboursement.</p>
        </div>
        <ul class="etapes">
            <li>Saisie</li><li>Clôture</li><li>Validation</li><li>Mise en paiement</li><li>Remboursement</li>
        </ul>
    </section>

    <section class="connexion-formulaire">
        <form method="post" action="<?= e(url('connexion', 'valideConnexion')) ?>" class="carte" novalidate>
            <h2>Connexion</h2>
            <p class="sous-titre">Espace visiteur médical et service comptable</p>

            <?php if (!empty($erreur)): ?>
                <p class="alerte alerte-erreur" role="alert"><?= e($erreur) ?></p>
            <?php endif; ?>

            <?= champCsrf() ?>

            <label for="login">Identifiant</label>
            <input type="text" id="login" name="login" value="<?= e($login) ?>"
                   maxlength="20" autocomplete="username" required autofocus>

            <label for="mdp">Mot de passe</label>
            <input type="password" id="mdp" name="mdp" autocomplete="current-password" required>

            <button type="submit" class="bouton bouton-plein">Se connecter</button>

            <p class="note">Profil visiteur ou comptable activé automatiquement.</p>
        </form>
    </section>
</div>
