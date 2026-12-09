<?php
/**
 * Vue : page d'erreur (403 accès refusé, 404 page introuvable, 500 erreur technique).
 * Variables : $codeHttp, $message
 */
?>
<div class="<?= estConnecte() ? '' : 'page-centree' ?>">
    <section class="carte erreur">
        <p class="code-erreur"><?= e($codeHttp) ?></p>
        <h1><?= e($message) ?></h1>
        <a class="bouton bouton-plein" href="<?= e(url(estConnecte() ? 'accueil' : 'connexion')) ?>">
            Retour <?= estConnecte() ? "à l'accueil" : 'à la connexion' ?>
        </a>
    </section>
</div>
