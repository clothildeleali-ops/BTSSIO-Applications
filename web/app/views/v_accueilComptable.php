<?php
/**
 * Vue : accueil du comptable (maquette écran 5, version simplifiée).
 * Variables : $compteurs (['CR' => n, ...]), $fichesAValider (fiches à l'état CL)
 */
$libellesEtats = ['CR' => 'Saisie en cours', 'CL' => 'Clôturées à valider',
                  'VA' => 'Validées / mises en paiement', 'RB' => 'Remboursées'];
$jour = (int) date('d');
?>
<div class="entete-page bandeau">
    <div>
        <p class="date-jour"><?= e(formatDateLongue()) ?></p>
        <h1>Bonjour <?= e($_SESSION['prenom']) ?></h1>
    </div>
</div>

<p class="rappel">
    <?= icone('info') ?>
    <?php if ($jour >= 10 && $jour <= 20): ?>
        Campagne de validation en cours (du 10 au 20 du mois).
    <?php else: ?>
        Prochaine campagne de validation : du 10 au 20 du mois.
    <?php endif; ?>
</p>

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
