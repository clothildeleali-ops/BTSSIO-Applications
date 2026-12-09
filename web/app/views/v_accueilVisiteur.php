<?php
/**
 * Vue : accueil du visiteur (maquette écran 2).
 *
 * Ordre de lecture voulu, du plus important au moins important :
 *   1. bannière : bienvenue + situation du mois + action principale
 *   2. vue d'ensemble chiffrée (4 cartes)
 *   3. rappel administratif (seulement quand il est utile)
 *   4. dernières fiches
 *
 * Variables : $moisCourant, $ficheDuMois (array|false), $totalDuMois, $synthese,
 *             $dernierRembours (array|false), $fiches, $afficherRappel
 */
$nomMois = formatMois($moisCourant);
?>

<!-- ============ 1. Bannière d'accueil : bienvenue + action principale ============ -->
<section class="banniere">
    <div class="banniere-texte">
        <p class="date-jour"><?= e(formatDateLongue()) ?></p>
        <h1>Bonjour <?= e($_SESSION['prenom']) ?></h1>
        <p class="banniere-sous-titre">Retrouvez ici le suivi de vos notes de frais.</p>

        <!-- Situation de la fiche du mois, puis bouton adapté -->
        <p class="banniere-statut">
            <span class="pastille-mois"><?= icone('calendrier') ?> <?= e($nomMois) ?></span>
            <?php if (!$ficheDuMois): ?>
                Votre fiche du mois n'est pas encore créée.
            <?php elseif ($ficheDuMois['idEtat'] === 'CR'): ?>
                Fiche en cours · total provisoire <strong><?= e(formatMontant($totalDuMois)) ?></strong>
            <?php else: ?>
                Fiche du mois : <?= e(mb_strtolower($ficheDuMois['libelleEtat'])) ?>
            <?php endif; ?>
        </p>

        <div class="banniere-actions">
            <?php if (!$ficheDuMois): ?>
                <a class="bouton bouton-blanc" href="<?= e(url('saisirFrais')) ?>"><?= icone('saisir') ?> Saisir mes frais</a>
            <?php elseif ($ficheDuMois['idEtat'] === 'CR'): ?>
                <a class="bouton bouton-blanc" href="<?= e(url('saisirFrais')) ?>"><?= icone('crayon') ?> Continuer la saisie</a>
            <?php endif; ?>
            <a class="bouton bouton-transparent" href="<?= e(url('consulterFrais')) ?>"><?= icone('fiches') ?> Mes fiches</a>
        </div>
    </div>

    <?php require __DIR__ . '/layout/v_illustrationFrais.php'; ?>
</section>

<!-- ============ 2. Vue d'ensemble ============ -->
<h2 class="titre-section">Vue d'ensemble</h2>
<div class="kpis">
    <div class="carte kpi kpi-carte-bleu">
        <span class="kpi-icone kpi-bleu"><?= icone('crayon') ?></span>
        <small>Fiche <?= e(deMois($moisCourant)) ?></small>
        <strong><?= $ficheDuMois ? e(formatMontant($totalDuMois)) : '—' ?></strong>
        <span class="kpi-detail"><?= $ficheDuMois ? 'Total provisoire' : 'Pas encore créée' ?></span>
    </div>

    <div class="carte kpi kpi-carte-orange">
        <span class="kpi-icone kpi-orange"><?= icone('horloge') ?></span>
        <small>En attente de paiement</small>
        <strong><?= e(formatMontant($synthese['montantEnAttente'])) ?></strong>
        <span class="kpi-detail">
            <?= (int) $synthese['nbEnAttente'] ?> fiche<?= $synthese['nbEnAttente'] > 1 ? 's' : '' ?> validée<?= $synthese['nbEnAttente'] > 1 ? 's' : '' ?>
            <?php if ($synthese['nbClotureesAValider'] > 0): ?>
                · <?= (int) $synthese['nbClotureesAValider'] ?> en cours de validation
            <?php endif; ?>
        </span>
    </div>

    <div class="carte kpi kpi-carte-vert">
        <span class="kpi-icone kpi-vert"><?= icone('valider') ?></span>
        <small>Dernier remboursement</small>
        <strong><?= $dernierRembours ? e(formatMontant($dernierRembours['montantValide'])) : '—' ?></strong>
        <span class="kpi-detail">
            <?= $dernierRembours
                ? 'Fiche ' . e(deMois($dernierRembours['mois'])) . ' · le ' . e(formatDate($dernierRembours['dateModif']))
                : 'Aucun remboursement pour le moment' ?>
        </span>
    </div>

    <div class="carte kpi kpi-carte-bleu">
        <span class="kpi-icone kpi-bleu"><?= icone('paiement') ?></span>
        <small>Remboursé en <?= e(date('Y')) ?></small>
        <strong><?= e(formatMontant($synthese['rembourseAnnee'])) ?></strong>
        <span class="kpi-detail">Depuis le 1er janvier</span>
    </div>
</div>

<!-- ============ 3. Rappel (seulement du 1er au 10) ============ -->
<?php if ($afficherRappel): ?>
    <p class="rappel">
        <?= icone('info') ?>
        <span><strong>Rappel</strong> · Transmettez vos factures acquittées des frais hors forfait au service comptable avant le 10 du mois.</span>
    </p>
<?php endif; ?>

<!-- ============ 4. Dernières fiches ============ -->
<section class="carte">
    <div class="carte-entete">
        <h2>Mes dernières fiches</h2>
        <a class="lien-fleche" href="<?= e(url('consulterFrais')) ?>">Voir toutes mes fiches <?= icone('fleche') ?></a>
    </div>

    <?php if (empty($fiches)): ?>
        <p>Vous n'avez encore aucune fiche de frais. Elle sera créée à votre première saisie.</p>
    <?php else: ?>
        <table class="tableau tableau-adaptatif">
            <thead>
                <tr><th>Mois</th><th>État</th><th>Dernière modification</th><th class="nombre">Montant validé</th><th class="nombre">Action</th></tr>
            </thead>
            <tbody>
            <?php foreach ($fiches as $fiche):
                // Seule la fiche du mois en cours de saisie est modifiable (RG9)
                $modifiable = $fiche['mois'] === $moisCourant && $fiche['idEtat'] === 'CR';
            ?>
                <tr>
                    <td data-label="Mois"><strong><?= e(formatMois($fiche['mois'])) ?></strong></td>
                    <td data-label="État"><?= badgeEtat($fiche['idEtat'], $fiche['libelleEtat']) ?></td>
                    <td data-label="Modifiée le"><?= e(formatDate($fiche['dateModif'])) ?></td>
                    <td data-label="Montant validé" class="nombre">
                        <?= $fiche['montantValide'] !== null ? e(formatMontant($fiche['montantValide'])) : '<span class="discret">Non validé</span>' ?>
                    </td>
                    <td data-label="Action" class="nombre">
                        <?php if ($modifiable): ?>
                            <a class="bouton bouton-petit bouton-plein" href="<?= e(url('saisirFrais')) ?>">Modifier</a>
                        <?php else: ?>
                            <a class="bouton bouton-petit bouton-contour" href="<?= e(url('consulterFrais', '', ['mois' => $fiche['mois']])) ?>">Consulter</a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>
