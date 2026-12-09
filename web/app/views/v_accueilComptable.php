<?php
/**
 * Vue : accueil du comptable (maquette écran 5, version simplifiée).
 * Variables : $compteurs (['CR' => n, ...]), $fichesAValider (fiches à l'état CL),
 *             $nbUtilisateurs (admin seulement : comptes par rôle)
 */
$libellesEtats = ['CR' => 'Saisie en cours', 'CL' => 'Clôturées à valider',
                  'VA' => 'Validées / mises en paiement', 'RB' => 'Remboursées'];
$jour = (int) date('d');
?>
<!-- Bannière d'accueil : bienvenue + campagne de validation -->
<section class="banniere">
    <div class="banniere-texte">
        <p class="date-jour"><?= e(formatDateLongue()) ?></p>
        <h1>Bonjour <?= e($_SESSION['prenom']) ?></h1>
        <p class="banniere-sous-titre">
            <?= estAdmin()
                ? 'Gérez les comptes et suivez la validation et le paiement des fiches de frais.'
                : 'Suivez la validation et le paiement des fiches de frais des visiteurs.' ?>
        </p>
        <p class="banniere-statut">
            <span class="pastille-mois"><?= icone('calendrier') ?> Campagne de validation</span>
            <?php if ($jour >= 10 && $jour <= 20): ?>
                En cours, jusqu'au 20 du mois.
            <?php else: ?>
                Prochaine campagne : du 10 au 20 du mois.
            <?php endif; ?>
        </p>
    </div>

    <?php require __DIR__ . '/layout/v_illustrationFrais.php'; ?>
</section>

<?php if (estAdmin()): ?>
<!-- Réservé à l'admin : résumé des comptes et accès à leur gestion -->
<section class="carte carte-entete carte-admin">
    <div>
        <h2><?= icone('utilisateurs') ?> Comptes utilisateurs</h2>
        <p class="discret sans-marge">
            <?= (int) $nbUtilisateurs['visiteur'] ?> visiteurs · <?= (int) $nbUtilisateurs['comptable'] ?> comptable(s) · <?= (int) $nbUtilisateurs['admin'] ?> administrateur(s)
        </p>
    </div>
    <div class="actions sans-marge">
        <a class="bouton bouton-contour" href="<?= e(url('gererUtilisateurs')) ?>"><?= icone('utilisateurs') ?> Voir les utilisateurs</a>
        <a class="bouton bouton-plein" href="<?= e(url('creerUtilisateur')) ?>"><?= icone('ajouter-utilisateur') ?> Créer un compte</a>
    </div>
</section>
<?php endif; ?>

<div class="compteurs">
    <?php foreach ($libellesEtats as $code => $libelle): ?>
        <div class="carte compteur">
            <?= badgeEtat($code, $code) ?>
            <strong><?= e($compteurs[$code] ?? 0) ?></strong>
            <small><?= e($libelle) ?></small>
        </div>
    <?php endforeach; ?>
</div>

<section class="carte">
    <h2>Fiches clôturées à valider</h2>

    <?php if (empty($fichesAValider)): ?>
        <p>Aucune fiche clôturée en attente de validation.</p>
    <?php else: ?>
        <table class="tableau tableau-adaptatif">
            <thead>
                <tr><th>Visiteur</th><th>Mois</th><th>Clôturée le</th><th></th></tr>
            </thead>
            <tbody>
            <?php foreach ($fichesAValider as $fiche): ?>
                <tr>
                    <td data-label="Visiteur"><?= e($fiche['prenom'] . ' ' . $fiche['nom']) ?> <small>(<?= e($fiche['idVisiteur']) ?>)</small></td>
                    <td data-label="Mois"><?= e(formatMois($fiche['mois'])) ?></td>
                    <td data-label="Clôturée le"><?= e(formatDate($fiche['dateModif'])) ?></td>
                    <td data-label="Action" class="nombre"><a href="<?= e(url('validerFrais', '', ['visiteur' => $fiche['idVisiteur'], 'mois' => $fiche['mois']])) ?>">Valider →</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>
