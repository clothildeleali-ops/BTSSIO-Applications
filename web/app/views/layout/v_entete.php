<?php
/**
 * En-tête commun à toutes les pages.
 * Si un utilisateur est connecté : barre de navigation selon son rôle
 * + identité affichée en permanence (exigence UC1).
 *
 * Variables : $titre (titre de l'onglet)
 */

// Page courante, pour surligner l'entrée du menu correspondante
$pageCourante = $_GET['uc'] ?? 'accueil';
$classeMenu = fn(string $page): string => $pageCourante === $page ? 'actif' : '';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($titre) ?> · GSB Frais</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body class="<?= estConnecte() ? 'page-app' : 'page-publique' ?>">

<?php if (estConnecte()): ?>
<header class="barre">
    <div class="barre-gauche">
        <a class="marque" href="<?= e(url('accueil')) ?>">
            <img src="images/logo.jpg" alt="Logo GSB"> GSB Frais
        </a>
        <nav class="menu">
            <a href="<?= e(url('accueil')) ?>" class="<?= $classeMenu('accueil') ?>"><?= icone('accueil') ?> Accueil</a>
            <?php if (estVisiteur()): ?>
                <a href="<?= e(url('saisirFrais')) ?>" class="<?= $classeMenu('saisirFrais') ?>"><?= icone('saisir') ?> Saisir mes frais</a>
                <a href="<?= e(url('consulterFrais')) ?>" class="<?= $classeMenu('consulterFrais') ?>"><?= icone('fiches') ?> Mes fiches</a>
            <?php else: ?>
                <a href="<?= e(url('validerFrais')) ?>" class="<?= $classeMenu('validerFrais') ?>"><?= icone('valider') ?> Valider les fiches</a>
                <a href="<?= e(url('suivrePaiement')) ?>" class="<?= $classeMenu('suivrePaiement') ?>"><?= icone('paiement') ?> Suivi des paiements</a>
            <?php endif; ?>
        </nav>
    </div>

    <div class="barre-droite">
        <span class="avatar"><?= e(mb_substr($_SESSION['prenom'], 0, 1) . mb_substr($_SESSION['nom'], 0, 1)) ?></span>
        <span class="identite">
            <strong><?= e($_SESSION['prenom'] . ' ' . $_SESSION['nom']) ?></strong>
            <small><?= estVisiteur() ? 'Visiteur médical' : 'Service comptable' ?> · <?= e($_SESSION['idUtilisateur']) ?></small>
        </span>
        <!-- Déconnexion = petit formulaire POST avec jeton CSRF (pas un simple lien) -->
        <form method="post" action="<?= e(url('connexion', 'deconnexion')) ?>">
            <?= champCsrf() ?>
            <button type="submit" class="bouton bouton-contour">Déconnexion</button>
        </form>
    </div>
</header>
<main class="contenu">
    <?php foreach (lireMessages() as $message): ?>
        <p class="alerte alerte-<?= e($message['type']) ?>" role="status"><?= e($message['texte']) ?></p>
    <?php endforeach; ?>
<?php endif; ?>
