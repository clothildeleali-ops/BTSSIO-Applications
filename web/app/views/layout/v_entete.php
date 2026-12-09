<?php
/**
 * En-tête commun à toutes les pages.
 * Si un utilisateur est connecté : barre latérale (menu selon son rôle)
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
<div class="application">

<!-- Barre latérale : logo, menu selon le rôle, identité + déconnexion en bas -->
<aside class="barre-laterale">
    <a class="marque" href="<?= e(url('accueil')) ?>">
        <img src="images/logo.jpg" alt="Logo GSB"> <span>GSB Frais</span>
    </a>

    <nav class="menu" aria-label="Menu principal">
        <p class="menu-titre"><?= estVisiteur() ? 'Mes frais' : 'Comptabilité' ?></p>
        <a href="<?= e(url('accueil')) ?>" class="<?= $classeMenu('accueil') ?>"><?= icone('accueil') ?> <span>Accueil</span></a>
        <?php if (estVisiteur()): ?>
            <a href="<?= e(url('saisirFrais')) ?>" class="<?= $classeMenu('saisirFrais') ?>"><?= icone('saisir') ?> <span>Saisir mes frais</span></a>
            <a href="<?= e(url('consulterFrais')) ?>" class="<?= $classeMenu('consulterFrais') ?>"><?= icone('fiches') ?> <span>Mes fiches</span></a>
        <?php else: ?>
            <a href="<?= e(url('validerFrais')) ?>" class="<?= $classeMenu('validerFrais') ?>"><?= icone('valider') ?> <span>Valider les fiches</span></a>
            <a href="<?= e(url('suivrePaiement')) ?>" class="<?= $classeMenu('suivrePaiement') ?>"><?= icone('paiement') ?> <span>Suivi des paiements</span></a>
        <?php endif; ?>
        <?php if (estAdmin()): ?>
            <p class="menu-titre menu-titre-suite">Administration</p>
            <a href="<?= e(url('gererUtilisateurs')) ?>" class="<?= $classeMenu('gererUtilisateurs') ?>"><?= icone('utilisateurs') ?> <span>Utilisateurs</span></a>
            <a href="<?= e(url('creerUtilisateur')) ?>" class="<?= $classeMenu('creerUtilisateur') ?>"><?= icone('ajouter-utilisateur') ?> <span>Créer un compte</span></a>
        <?php endif; ?>
        <p class="menu-titre menu-titre-suite">Mon compte</p>
        <a href="<?= e(url('profil')) ?>" class="menu-profil <?= $classeMenu('profil') ?>"><?= icone('profil') ?> <span>Mon profil</span></a>
    </nav>

    <div class="profil">
        <!-- Clic sur l'avatar ou le nom : page « Mon profil » -->
        <a class="lien-profil <?= $classeMenu('profil') ?>" href="<?= e(url('profil')) ?>" title="Mon profil">
            <?= avatar($_SESSION['idUtilisateur'], $_SESSION['prenom'], $_SESSION['nom'], $_SESSION['photo'] ?? null) ?>
            <span class="identite">
                <strong><?= e($_SESSION['prenom'] . ' ' . $_SESSION['nom']) ?></strong>
                <small><?= e(libelleRole($_SESSION['role'])) ?> · <?= e($_SESSION['idUtilisateur']) ?></small>
            </span>
        </a>
        <!-- Déconnexion = petit formulaire POST avec jeton CSRF (pas un simple lien) -->
        <form method="post" action="<?= e(url('connexion', 'deconnexion')) ?>">
            <?= champCsrf() ?>
            <button type="submit" class="bouton-icone" title="Se déconnecter" aria-label="Se déconnecter"><?= icone('sortie') ?></button>
        </form>
    </div>
</aside>

<div class="zone-principale">
<main class="contenu">
    <?php foreach (lireMessages() as $message): ?>
        <p class="alerte alerte-<?= e($message['type']) ?>" role="status"><?= e($message['texte']) ?></p>
    <?php endforeach; ?>
<?php endif; ?>
