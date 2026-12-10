<?php
/**
 * Vue : saisie de la fiche du mois (maquette écran 3).
 *
 * Variables : $mois, $fiche (false si pas encore créée), $lignesForfait, $lignesHorsForfait,
 *             $justificatifs (par type de frais), $recap (voir recapitulerFiche()),
 *             $erreursForfait, $erreursHorsForfait, $saisieForfait, $saisieHorsForfait,
 *             $commentaire, $erreurCommentaire, $modifiable
 */

// Libellés des forfaits, pour la liste des justificatifs et le menu déroulant
$libellesFrais = array_column($lignesForfait, 'libelle', 'id');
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

<!-- ================= Frais forfaitisés : quantité + montant réellement dépensé ================= -->
<section class="carte">
    <h2>Frais forfaitisés</h2>
    <p class="sous-titre">
        Indiquez la quantité et le montant <strong>réellement dépensé</strong>, puis déposez vos tickets ci-dessous.
        Chaque frais est remboursé dans la limite de son plafond (quantité × montant unitaire) ;
        au-delà, le montant s'affiche en rouge et le service comptable décide de rembourser ou non le surplus.
        Les kilomètres sont remboursés au barème.
    </p>

    <form method="post" action="<?= e(url('saisirFrais', 'majForfait')) ?>" id="form-forfait">
        <?= champCsrf() ?>
        <table class="tableau tableau-adaptatif tableau-forfait">
            <thead>
                <tr>
                    <th>Type de frais</th>
                    <th class="nombre">Montant unitaire</th>
                    <th class="nombre">Quantité</th>
                    <th class="nombre">Plafond</th>
                    <th class="nombre">Montant dépensé</th>
                    <th class="nombre">Remboursé</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($lignesForfait as $ligne):
                $id = $ligne['id'];
                // En cas d'erreur, on réaffiche ce que le visiteur avait tapé
                $quantite = $saisieForfait['quantites'][$id] ?? $ligne['quantite'];
                $montant = $saisieForfait['montants'][$id] ?? number_format((float) $ligne['montantDepense'], 2, ',', '');
                $depassement = depassementLigne($ligne);
                $nbJustificatifs = count($justificatifs[$id] ?? []);
            ?>
                <tr class="ligne-forfait <?= $depassement > 0 ? 'depassement' : '' ?>"
                    data-montant-unitaire="<?= e($ligne['montant']) ?>" data-saisie-montant="<?= $ligne['saisieMontant'] ? '1' : '0' ?>">
                    <td data-label="Type de frais">
                        <span class="code"><?= e($id) ?></span> <?= e($ligne['libelle']) ?>
                        <?php if ($nbJustificatifs > 0): ?>
                            <small class="info-justificatifs"><?= e($nbJustificatifs) ?> justificatif<?= $nbJustificatifs > 1 ? 's' : '' ?></small>
                        <?php elseif ($ligne['saisieMontant'] && $ligne['quantite'] > 0): ?>
                            <small class="info-justificatifs manquant">Aucun justificatif déposé</small>
                        <?php endif; ?>
                    </td>
                    <td data-label="Montant unitaire" class="nombre">
                        <?= e(formatMontant($ligne['montant'])) ?><?= $ligne['saisieMontant'] ? ' max.' : ' / km' ?>
                    </td>
                    <td data-label="Quantité" class="nombre">
                        <input type="text" inputmode="numeric" class="champ-quantite <?= isset($erreursForfait[$id]['quantite']) ? 'champ-erreur' : '' ?>"
                               name="quantites[<?= e($id) ?>]" value="<?= e(is_scalar($quantite) ? $quantite : '') ?>"
                               aria-label="Quantité <?= e($ligne['libelle']) ?>" <?= $modifiable ? '' : 'disabled' ?>>
                        <?php if (isset($erreursForfait[$id]['quantite'])): ?>
                            <small class="texte-erreur"><?= e($erreursForfait[$id]['quantite']) ?></small>
                        <?php endif; ?>
                    </td>
                    <td data-label="Plafond" class="nombre cellule-plafond"><?= e(formatMontant(plafondLigne($ligne))) ?></td>
                    <td data-label="Montant dépensé" class="nombre">
                        <?php if ($ligne['saisieMontant']): ?>
                            <input type="text" inputmode="decimal" placeholder="0,00"
                                   class="champ-montant <?= isset($erreursForfait[$id]['montant']) ? 'champ-erreur' : '' ?>"
                                   name="montants[<?= e($id) ?>]" value="<?= e(is_scalar($montant) ? $montant : '') ?>"
                                   aria-label="Montant dépensé <?= e($ligne['libelle']) ?>" <?= $modifiable ? '' : 'disabled' ?>> €
                            <?php if (isset($erreursForfait[$id]['montant'])): ?>
                                <small class="texte-erreur"><?= e($erreursForfait[$id]['montant']) ?></small>
                            <?php endif; ?>
                            <small class="texte-depassement" <?= $depassement > 0 ? '' : 'hidden' ?>>
                                Dépasse le plafond de <span class="montant-depassement"><?= e(formatMontant($depassement)) ?></span>
                            </small>
                        <?php else: ?>
                            <span class="discret">calculé</span>
                        <?php endif; ?>
                    </td>
                    <td data-label="Remboursé" class="nombre"><strong><?= e(formatMontant(montantRembourseLigne($ligne))) ?></strong></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <?php if ($recap['surplusEnAttente'] > 0): ?>
            <p class="alerte alerte-depassement">
                Dépassement de <?= e(formatMontant($recap['surplusEnAttente'])) ?> : il sera remboursé seulement si le service
                comptable l'accepte. Expliquez-le dans le commentaire et joignez vos tickets.
            </p>
        <?php endif; ?>

        <?php if ($modifiable): ?>
            <div class="actions">
                <a class="bouton bouton-contour" href="<?= e(url('saisirFrais')) ?>">Annuler</a>
                <button type="submit" class="bouton bouton-plein">Enregistrer les frais forfaitisés</button>
            </div>
        <?php endif; ?>
    </form>
</section>

<!-- ================= Justificatifs (tickets, factures) ================= -->
<section class="carte">
    <h2>Justificatifs</h2>
    <p class="sous-titre">Photo ou PDF de chaque ticket ou facture : vous pouvez en déposer plusieurs par type de frais (5 Mo maximum par fichier).</p>

    <?php if (empty($justificatifs)): ?>
        <p class="discret">Aucun justificatif déposé pour l'instant.</p>
    <?php else: ?>
        <?php foreach ($justificatifs as $idFrais => $liste): ?>
            <h3 class="titre-justificatifs"><span class="code"><?= e($idFrais) ?></span> <?= e($libellesFrais[$idFrais] ?? $idFrais) ?></h3>
            <ul class="liste-justificatifs">
            <?php foreach ($liste as $justificatif): ?>
                <li>
                    <a href="<?= e(url('justificatif', '', ['id' => $justificatif['id']])) ?>" target="_blank" rel="noopener">
                        <?= icone('fiches') ?> <?= e($justificatif['nomOrigine']) ?>
                    </a>
                    <small class="discret">déposé le <?= e(formatDate($justificatif['dateDepot'])) ?></small>
                    <?php if ($modifiable): ?>
                        <form method="post" action="<?= e(url('saisirFrais', 'supprimerJustificatif')) ?>"
                              onsubmit="return confirm('Retirer ce justificatif ?');">
                            <?= champCsrf() ?>
                            <input type="hidden" name="idJustificatif" value="<?= e($justificatif['id']) ?>">
                            <button type="submit" class="bouton bouton-petit bouton-danger">Retirer</button>
                        </form>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
            </ul>
        <?php endforeach; ?>
    <?php endif; ?>

    <?php if ($modifiable): ?>
    <!-- enctype multipart/form-data : obligatoire pour envoyer des fichiers -->
    <form method="post" action="<?= e(url('saisirFrais', 'ajouterJustificatifs')) ?>" enctype="multipart/form-data" class="ajout-justificatifs">
        <?= champCsrf() ?>
        <h3>Déposer des justificatifs</h3>
        <div class="champs-justificatifs">
            <div>
                <label for="just-type">Type de frais</label>
                <select id="just-type" name="idFrais" required>
                    <option value="">Choisir…</option>
                    <?php foreach ($libellesFrais as $idFrais => $libelle): ?>
                        <option value="<?= e($idFrais) ?>"><?= e($libelle) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="just-fichiers">Fichiers <small>(photo ou PDF, plusieurs possibles)</small></label>
                <input type="file" id="just-fichiers" name="justificatifs[]" multiple required
                       accept="image/jpeg,image/png,image/webp,application/pdf">
            </div>
        </div>
        <div class="actions">
            <button type="submit" class="bouton bouton-plein">Déposer</button>
        </div>
    </form>
    <?php endif; ?>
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

<!-- ================= Commentaire pour le service comptable ================= -->
<section class="carte">
    <h2>Commentaire</h2>
    <p class="sous-titre">Facultatif : une précision pour le service comptable (dépassement, ticket manquant, situation particulière…).</p>
    <?php if ($modifiable): ?>
        <form method="post" action="<?= e(url('saisirFrais', 'majCommentaire')) ?>">
            <?= champCsrf() ?>
            <label for="commentaire" class="visuellement-cache">Commentaire</label>
            <textarea id="commentaire" name="commentaire" rows="3" maxlength="500"
                      class="champ-commentaire <?= $erreurCommentaire ? 'champ-erreur' : '' ?>"
                      placeholder="Ex : repas du 18 avec deux praticiens, addition plus élevée que d'habitude."><?= e($commentaire) ?></textarea>
            <?php if ($erreurCommentaire): ?>
                <small class="texte-erreur"><?= e($erreurCommentaire) ?></small>
            <?php endif; ?>
            <div class="actions">
                <button type="submit" class="bouton bouton-contour">Enregistrer le commentaire</button>
            </div>
        </form>
    <?php elseif ($commentaire !== ''): ?>
        <p class="commentaire"><?= nl2br(e($commentaire)) ?></p>
    <?php else: ?>
        <p class="discret">Aucun commentaire.</p>
    <?php endif; ?>
</section>

</div>

<!-- ================= Récapitulatif ================= -->
<aside class="carte recap">
    <h2>Récapitulatif</h2>
    <p><span>Frais forfaitisés remboursables</span> <strong><?= e(formatMontant($recap['forfait'])) ?></strong></p>
    <?php if ($recap['surplusEnAttente'] > 0): ?>
        <p><span>Dépassement soumis au comptable</span> <strong class="montant-refuse"><?= e(formatMontant($recap['surplusEnAttente'])) ?></strong></p>
    <?php endif; ?>
    <p><span>Hors forfait (<?= count($lignesHorsForfait) ?> ligne<?= count($lignesHorsForfait) > 1 ? 's' : '' ?>)</span>
       <strong><?= e(formatMontant($recap['retenus'])) ?></strong></p>
    <p class="total"><span>Total provisoire</span> <strong><?= e(formatMontant($recap['forfait'] + $recap['retenus'])) ?></strong></p>
    <small>Le montant définitif est calculé par le service comptable lors de la validation
        (dépassements acceptés ou non). La fiche sera clôturée automatiquement au début de la campagne de validation.</small>
</aside>

</div>

<?php if ($modifiable): ?>
    <!-- Mise en rouge immédiate d'un montant qui dépasse son plafond, avant même l'enregistrement -->
    <script src="js/saisieFrais.js" defer></script>
<?php endif; ?>
