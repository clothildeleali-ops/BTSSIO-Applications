<?php
/**
 * Vue : saisie de la fiche du mois (maquette écran 3).
 *
 * Variables : $mois, $fiche (false si pas encore créée), $lignesForfait, $lignesHorsForfait,
 *             $totalForfait, $totalHorsForfait, $erreursForfait, $erreursHorsForfait,
 *             $saisieForfait, $saisieHorsForfait, $modifiable
 */
?>
<p class="fil"><a href="<?= e(url('accueil')) ?>">Accueil</a> / Saisie</p>

<div class="entete-page">
    <h1>Fiche de frais — <?= e(mb_strtolower(formatMois($mois))) ?></h1>
    <?php if ($fiche): ?>
        <span class="etat-fiche">
            <?= badgeEtat($fiche['idEtat'], $fiche['libelleEtat']) ?>
            <small>modifiée le <?= e(formatDate($fiche['dateModif'])) ?></small>
        </span>
    <?php else: ?>
        <span class="badge badge-CR">Pas encore créée : elle le sera à votre première saisie</span>
    <?php endif; ?>
</div>

<?php if (!$modifiable): ?>
    <p class="alerte alerte-info">Cette fiche est clôturée : vous pouvez la consulter mais plus la modifier.</p>
<?php endif; ?>

<div class="grille-saisie">
<div>

<!-- ================= Frais forfaitisés ================= -->
<section class="carte">
    <h2>Frais forfaitisés</h2>
    <p class="sous-titre">Saisissez uniquement les quantités. Aucun justificatif à joindre.</p>

    <form method="post" action="<?= e(url('saisirFrais', 'majForfait')) ?>">
        <?= champCsrf() ?>
        <table class="tableau tableau-adaptatif">
            <thead>
                <tr><th>Type de frais</th><th class="nombre">Montant unitaire</th><th class="nombre">Quantité</th><th class="nombre">Total</th></tr>
            </thead>
            <tbody>
            <?php foreach ($lignesForfait as $ligne):
                $id = $ligne['id'];
                // En cas d'erreur, on réaffiche ce que le visiteur avait tapé
                $valeur = $saisieForfait[$id] ?? $ligne['quantite'];
            ?>
                <tr>
                    <td data-label="Type de frais"><span class="code"><?= e($id) ?></span> <?= e($ligne['libelle']) ?></td>
                    <td data-label="Montant unitaire" class="nombre"><?= e(formatMontant($ligne['montant'])) ?><?= $id === 'KM' ? ' / km' : '' ?></td>
                    <td data-label="Quantité" class="nombre">
                        <input type="text" inputmode="numeric" class="champ-quantite <?= isset($erreursForfait[$id]) ? 'champ-erreur' : '' ?>"
                               name="quantites[<?= e($id) ?>]" value="<?= e(is_scalar($valeur) ? $valeur : '') ?>"
                               aria-label="Quantité <?= e($ligne['libelle']) ?>" <?= $modifiable ? '' : 'disabled' ?>>
                        <?php if (isset($erreursForfait[$id])): ?>
                            <small class="texte-erreur"><?= e($erreursForfait[$id]) ?></small>
                        <?php endif; ?>
                    </td>
                    <td data-label="Total" class="nombre"><?= e(formatMontant($ligne['quantite'] * $ligne['montant'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <?php if ($modifiable): ?>
            <div class="actions">
                <a class="bouton bouton-contour" href="<?= e(url('saisirFrais')) ?>">Annuler</a>
                <button type="submit" class="bouton bouton-plein">Enregistrer les quantités</button>
            </div>
        <?php endif; ?>
    </form>
</section>

<!-- ================= Frais hors forfait ================= -->
<section class="carte">
    <h2>Frais hors forfait</h2>
    <p class="sous-titre">Facture acquittée à envoyer au service comptable avant le 10 du mois suivant.</p>

    <?php if (empty($lignesHorsForfait)): ?>
        <p>Aucun frais hors forfait ce mois-ci.</p>
    <?php else: ?>
        <table class="tableau tableau-adaptatif">
            <thead>
                <tr><th>Date</th><th>Libellé</th><th class="nombre">Montant</th><?php if ($modifiable): ?><th class="nombre">Action</th><?php endif; ?></tr>
            </thead>
            <tbody>
            <?php foreach ($lignesHorsForfait as $ligne): ?>
                <tr class="<?= $ligne['refuse'] ? 'refuse' : '' ?>">
                    <td data-label="Date"><?= e(formatDate($ligne['date'])) ?></td>
                    <td data-label="Libellé"><?= e($ligne['libelle']) ?></td>
                    <td data-label="Montant" class="nombre"><?= e(formatMontant($ligne['montant'])) ?></td>
                    <?php if ($modifiable): ?>
                    <td data-label="Action" class="nombre">
                        <!-- Suppression : formulaire POST + jeton + confirmation JavaScript -->
                        <form method="post" action="<?= e(url('saisirFrais', 'supprimerHorsForfait')) ?>"
                              onsubmit="return confirm('Supprimer ce frais hors forfait ?');">
                            <?= champCsrf() ?>
                            <input type="hidden" name="idLigne" value="<?= e($ligne['id']) ?>">
                            <button type="submit" class="bouton bouton-danger">Supprimer</button>
                        </form>
                    </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <?php if ($modifiable): ?>
    <form method="post" action="<?= e(url('saisirFrais', 'ajouterHorsForfait')) ?>" class="ajout-hf" novalidate>
        <?= champCsrf() ?>
        <h3>Ajouter un frais hors forfait</h3>
        <div class="champs-hf">
            <?php
            // Un champ = libellé + input + message d'erreur éventuel
            $champs = [
                'date'    => ["Date d'engagement", 'date', ''],
                'libelle' => ['Libellé <small>(100 caractères max.)</small>', 'text', 'maxlength="100"'],
                'montant' => ['Montant (€)', 'text', 'inputmode="decimal" placeholder="0,00"'],
            ];
            foreach ($champs as $nom => [$label, $type, $attributs]): ?>
                <div class="champ-<?= $nom ?>">
                    <label for="hf-<?= $nom ?>"><?= $label ?></label>
                    <input type="<?= $type ?>" id="hf-<?= $nom ?>" name="<?= $nom ?>" <?= $attributs ?>
                           value="<?= e($saisieHorsForfait[$nom]) ?>"
                           class="<?= isset($erreursHorsForfait[$nom]) ? 'champ-erreur' : '' ?>">
                    <?php if (isset($erreursHorsForfait[$nom])): ?>
                        <small class="texte-erreur"><?= e($erreursHorsForfait[$nom]) ?></small>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="actions">
            <button type="submit" class="bouton bouton-plein">+ Ajouter la ligne</button>
        </div>
    </form>
    <?php endif; ?>
</section>

</div>

<!-- ================= Récapitulatif ================= -->
<aside class="carte recap">
    <h2>Récapitulatif</h2>
    <p><span>Frais forfaitisés</span> <strong><?= e(formatMontant($totalForfait)) ?></strong></p>
    <p><span>Hors forfait (<?= count($lignesHorsForfait) ?> ligne<?= count($lignesHorsForfait) > 1 ? 's' : '' ?>)</span>
       <strong><?= e(formatMontant($totalHorsForfait)) ?></strong></p>
    <p class="total"><span>Total provisoire</span> <strong><?= e(formatMontant($totalForfait + $totalHorsForfait)) ?></strong></p>
    <small>Le montant définitif est calculé par le service comptable lors de la validation.
        La fiche sera clôturée automatiquement au début de la campagne de validation.</small>
</aside>

</div>
