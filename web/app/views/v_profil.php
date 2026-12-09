<?php
/**
 * Vue : « Mon profil » — identité de l'utilisateur connecté et photo de profil.
 * Chaque utilisateur VOIT toutes les informations de son compte mais ne peut modifier
 * QUE sa photo : les informations sont affichées en texte, sans formulaire.
 * Variables : $utilisateur (id, nom, prenom, login, role, adresse, cp, ville, dateEmbauche, photo)
 */
$u = $utilisateur;
?>
<p class="fil"><a href="<?= e(url('accueil')) ?>">Accueil</a> / Mon profil</p>
<h1>Mon profil</h1>

<div class="grille-profil">

    <!-- ================= Photo ================= -->
    <section class="carte carte-photo">
        <?= avatar($u['id'], $u['prenom'], $u['nom'], $u['photo'], 'avatar-grand') ?>
        <h2><?= e($u['prenom'] . ' ' . $u['nom']) ?></h2>
        <p class="discret sans-marge"><?= e(libelleRole($u['role'])) ?></p>
    </section>

    <div>
        <!-- ================= Changer la photo ================= -->
        <section class="carte">
            <h2>Photo de profil</h2>
            <p class="sous-titre">Facultative. Elle remplace vos initiales dans le menu. Vous pouvez la supprimer à tout moment.</p>

            <!-- enctype multipart/form-data : obligatoire pour envoyer un fichier -->
            <form method="post" action="<?= e(url('profil', 'changerPhoto')) ?>" enctype="multipart/form-data" class="form-photo">
                <?= champCsrf() ?>
                <label for="photo" class="label-bloc">Choisir une image</label>
                <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" required>
                <small class="discret">JPEG, PNG ou WebP · 2 Mo maximum · l'image est recadrée en carré.</small>
                <div class="actions">
                    <button type="submit" class="bouton bouton-plein">Enregistrer la photo</button>
                </div>
            </form>

            <?php if (photoDisponible($u['photo'])): ?>
                <form method="post" action="<?= e(url('profil', 'supprimerPhoto')) ?>" class="form-supprimer-photo"
                      onsubmit="return confirm('Supprimer votre photo de profil ?');">
                    <?= champCsrf() ?>
                    <button type="submit" class="bouton bouton-danger bouton-petit">Supprimer la photo</button>
                </form>
            <?php endif; ?>
        </section>

        <!-- ================= Identité (lecture seule) ================= -->
        <section class="carte">
            <h2>Mes informations</h2>
            <p class="sous-titre">Consultation seule : seule votre photo est modifiable. Pour corriger une information, contactez l'administrateur.</p>
            <dl class="infos-profil">
                <dt>Nom</dt>             <dd><?= e($u['nom']) ?></dd>
                <dt>Prénom</dt>          <dd><?= e($u['prenom']) ?></dd>
                <dt>Matricule</dt>       <dd><span class="code"><?= e($u['id']) ?></span></dd>
                <dt>Login</dt>           <dd><?= e($u['login']) ?></dd>
                <dt>Profil</dt>          <dd><span class="badge badge-role-<?= e($u['role']) ?>"><?= e(libelleRole($u['role'])) ?></span></dd>
                <dt>Adresse</dt>         <dd><?= e($u['adresse'] ?? '—') ?></dd>
                <dt>Code postal, ville</dt><dd><?= e(trim(($u['cp'] ?? '') . ' ' . ($u['ville'] ?? '')) ?: '—') ?></dd>
                <dt>Date d'embauche</dt> <dd><?= e(formatDate($u['dateEmbauche'])) ?></dd>
            </dl>
        </section>
    </div>
</div>
