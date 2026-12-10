<?php
/**
 * Vue : suivi des paiements (maquette écran 7, UC5).
 *
 * Variables : $etat ('VA' ou 'RB'), $fiches, $compteurs (['VA' => n, 'RB' => n, ...]),
 *             $ficheChoisie (ou null), $selectionIntrouvable, $recap (voir recapitulerFiche())
 */
$libellesBadge = ['VA' => 'Mise en paiement', 'RB' => 'Remboursée'];
// RG11 : la base ne garde que la date du DERNIER changement d'état
$libelleDate = $etat === 'VA' ? 'Validée le' : 'Remboursée le';

$estChoisie = fn(array $f): bool => $ficheChoisie !== null
    && $f['idVisiteur'] === $ficheChoisie['idVisiteur'] && $f['mois'] === $ficheChoisie['mois'];
$urlFiche = fn(array $f): string => url('suivrePaiement', '', ['etat' => $etat, 'visiteur' => $f['idVisiteur'], 'mois' => $f['mois']]);
$urlOnglet = fn(string $code): string => url('suivrePaiement', '', ['etat' => $code]);
?>
<p class="fil"><a href="<?= e(url('accueil')) ?>">Accueil</a> / Suivi des paiements</p>

<div class="entete-page entete-paiement">
    <h1 class="sans-marge">Suivi des paiements</h1>
    <!-- Onglets = simples liens GET : la page reste en lecture seule tant qu'on ne clique pas sur le bouton -->
    <nav class="onglets" aria-label="État des fiches">
        <a href="<?= e($urlOnglet('VA')) ?>" class="<?= $etat === 'VA' ? 'actif' : '' ?>" <?= $etat === 'VA' ? 'aria-current="page"' : '' ?>>
            Mises en paiement (<?= e($compteurs['VA'] ?? 0) ?>)
        </a>
        <a href="<?= e($urlOnglet('RB')) ?>" class="<?= $etat === 'RB' ? 'actif' : '' ?>" <?= $etat === 'RB' ? 'aria-current="page"' : '' ?>>
            Remboursées (<?= e($compteurs['RB'] ?? 0) ?>)
        </a>
    </nav>
</div>

<?php if ($selectionIntrouvable): ?>
    <p class="alerte alerte-info">
        Cette fiche ne figure pas parmi les fiches <?= $etat === 'VA' ? 'validées et mises en paiement' : 'remboursées' ?>.
    </p>
<?php endif; ?>

<?php if (empty($fiches)): ?>
    <section class="carte">
        <p class="discret sans-marge">
            <?= $etat === 'VA'
                ? 'Aucune fiche en attente de remboursement. Les fiches apparaissent ici dès leur validation.'
                : 'Aucune fiche remboursée pour le moment.' ?>
        </p>
    </section>

<?php else: ?>
<div class="grille-saisie grille-paiement">

    <!-- ================= Liste des fiches de l'onglet ================= -->
    <section class="carte carte-liste">
        <table class="tableau tableau-adaptatif">
            <thead>
                <tr><th>Visiteur</th><th>Mois</th><th><?= e($libelleDate) ?></th><th class="nombre">Montant validé</th><th>État</th></tr>
            </thead>
            <tbody>
            <?php foreach ($fiches as $f): ?>
                <tr class="<?= $estChoisie($f) ? 'ligne-choisie' : '' ?>">
                    <td data-label="Visiteur">
                        <a href="<?= e($urlFiche($f)) ?>" <?= $estChoisie($f) ? 'aria-current="true"' : '' ?>>
                            <?= e($f['nom'] . ' ' . $f['prenom']) ?>
                        </a>
                    </td>
                    <td data-label="Mois"><?= e(formatMois($f['mois'])) ?></td>
                    <td data-label="<?= e($libelleDate) ?>"><?= e(formatDate($f['dateModif'])) ?></td>
                    <td data-label="Montant validé" class="nombre"><?= e(formatMontant($f['montantValide'])) ?></td>
                    <td data-label="État"><?= badgeEtat($etat, $libellesBadge[$etat]) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>

    <!-- ================= Détail de la fiche sélectionnée ================= -->
    <aside class="carte recap detail-paiement">
        <div class="detail-entete">
            <div>
                <h2 class="sans-marge"><?= e($ficheChoisie['nom'] . ' ' . $ficheChoisie['prenom']) ?></h2>
                <div class="discret"><?= e($ficheChoisie['idVisiteur']) ?> · <?= e(mb_strtolower(formatMois($ficheChoisie['mois']))) ?></div>
            </div>
            <?= badgeEtat($etat, $libellesBadge[$etat]) ?>
        </div>

        <p><span>Frais forfaitisés</span> <strong><?= e(formatMontant($recap['forfait'])) ?></strong></p>
        <?php if ($recap['surplusAcceptes'] > 0): ?>
            <p><span>dont dépassements acceptés</span> <strong><?= e(formatMontant($recap['surplusAcceptes'])) ?></strong></p>
        <?php endif; ?>
        <p><span>Hors forfait retenus (<?= e($recap['nbRetenus']) ?>)</span> <strong><?= e(formatMontant($recap['retenus'])) ?></strong></p>
        <?php if ($recap['refuses'] > 0): ?>
            <p><span>Hors forfait refusés</span> <strong class="montant-refuse">− <?= e(formatMontant($recap['refuses'])) ?></strong></p>
        <?php endif; ?>
        <p><span>Justificatifs</span> <strong><?= e($ficheChoisie['nbJustificatifs']) ?></strong></p>
        <p><span><?= e($libelleDate) ?></span> <strong><?= e(formatDate($ficheChoisie['dateModif'])) ?></strong></p>

        <p class="total">
            <span><?= $etat === 'VA' ? 'Montant à rembourser' : 'Montant remboursé' ?></span>
            <strong><?= e(formatMontant($ficheChoisie['montantValide'])) ?></strong>
        </p>

        <?php if ($etat === 'VA'): ?>
            <!-- UC5 étape 3 : POST + jeton CSRF + confirmation (le changement est définitif) -->
            <form method="post" action="<?= e(url('suivrePaiement', 'rembourser')) ?>"
                  onsubmit="return confirm('Confirmer le remboursement de cette fiche ? Ce changement est définitif.');">
                <?= champCsrf() ?>
                <input type="hidden" name="visiteur" value="<?= e($ficheChoisie['idVisiteur']) ?>">
                <input type="hidden" name="mois" value="<?= e($ficheChoisie['mois']) ?>">
                <button type="submit" class="bouton bouton-succes bouton-large"><?= icone('valider') ?> Marquer comme remboursée</button>
            </form>
            <small>La fiche passe à l'état « Remboursée » et sa date de modification est mise à jour.</small>
        <?php endif; ?>

        <a class="lien-fleche lien-detail" href="<?= e(url('validerFrais', '', ['visiteur' => $ficheChoisie['idVisiteur'], 'mois' => $ficheChoisie['mois']])) ?>">
            Voir le détail complet de la fiche <?= icone('fleche') ?>
        </a>
    </aside>

</div>
<?php endif; ?>
