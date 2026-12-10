<?php
/**
 * Vue : valider une fiche de frais (maquette écran 6).
 *
 * Variables : $visiteurs, $moisDisponibles, $idVisiteur, $mois, $visiteurChoisi, $fiche,
 *             $lignesForfait, $lignesHorsForfait, $recap (voir recapitulerFiche()),
 *             $justificatifs (par type de frais), $nbDeposes, $erreursForfait, $saisieForfait,
 *             $modifiable, $fichesAValider, $moisSuivant
 */

// Champs cachés communs à tous les formulaires d'action : jeton CSRF + fiche concernée
$champsFiche = champCsrf()
    . '<input type="hidden" name="visiteur" value="' . e($idVisiteur) . '">'
    . '<input type="hidden" name="mois" value="' . e($mois) . '">';
$urlAction = fn(string $action): string => url('validerFrais', $action);
$libellesFrais = array_column($lignesForfait, 'libelle', 'id');
// Frais forfaitisés qui dépassent leur plafond : le comptable décide pour chacun (RG13)
$lignesEnDepassement = array_filter($lignesForfait, fn(array $l): bool => depassementLigne($l) > 0);
?>
<p class="fil"><a href="<?= e(url('accueil')) ?>">Accueil</a> / Valider les fiches</p>
<h1>Valider une fiche de frais</h1>

<!-- ================= Choix du visiteur et du mois (GET : simple affichage) ================= -->
<form method="get" action="index.php" class="carte selection-fiche">
    <input type="hidden" name="uc" value="validerFrais">
    <div>
        <label for="choix-visiteur">Visiteur</label>
        <select id="choix-visiteur" name="visiteur" required>
            <option value="">Choisir un visiteur…</option>
            <?php foreach ($visiteurs as $v): ?>
                <option value="<?= e($v['id']) ?>" <?= $v['id'] === $idVisiteur ? 'selected' : '' ?>>
                    <?= e($v['nom'] . ' ' . $v['prenom'] . ' — ' . $v['id']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label for="choix-mois">Mois</label>
        <select id="choix-mois" name="mois" required>
            <option value="">Choisir un mois…</option>
            <?php foreach ($moisDisponibles as $m): ?>
                <option value="<?= e($m) ?>" <?= $m === $mois ? 'selected' : '' ?>><?= e(formatMois($m)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="bouton bouton-plein">Afficher la fiche</button>
</form>

<?php if (!$idVisiteur || !$mois): ?>
    <!-- ================= Rien de choisi : raccourcis vers les fiches à valider ================= -->
    <section class="carte">
        <h2>Fiches clôturées à valider</h2>
        <?php if (empty($fichesAValider)): ?>
            <p class="discret">Aucune fiche clôturée en attente. Le script de clôture (UC6) les prépare au début de la campagne.</p>
        <?php else: ?>
            <table class="tableau tableau-adaptatif">
                <thead><tr><th>Visiteur</th><th>Mois</th><th>Clôturée le</th><th class="nombre">Action</th></tr></thead>
                <tbody>
                <?php foreach ($fichesAValider as $f): ?>
                    <tr>
                        <td data-label="Visiteur"><?= e($f['prenom'] . ' ' . $f['nom']) ?> <small>(<?= e($f['idVisiteur']) ?>)</small></td>
                        <td data-label="Mois"><?= e(formatMois($f['mois'])) ?></td>
                        <td data-label="Clôturée le"><?= e(formatDate($f['dateModif'])) ?></td>
                        <td data-label="Action" class="nombre">
                            <a class="bouton bouton-petit bouton-plein" href="<?= e(url('validerFrais', '', ['visiteur' => $f['idVisiteur'], 'mois' => $f['mois']])) ?>">Valider</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

<?php elseif (!$fiche): ?>
    <!-- Exception de UC4, avec le message du cahier des charges -->
    <p class="alerte alerte-erreur">Pas de fiche de frais pour ce visiteur ce mois.</p>

<?php else: ?>
<div class="grille-saisie">
<div>

    <!-- ================= En-tête de la fiche ================= -->
    <section class="carte carte-entete">
        <div>
            <h2><?= e($visiteurChoisi['nom'] . ' ' . $visiteurChoisi['prenom']) ?> · <?= e(mb_strtolower(formatMois($mois))) ?></h2>
            <p class="discret sans-marge">Matricule <?= e($idVisiteur) ?> · fiche <?= e($mois) ?></p>
        </div>
        <span class="etat-fiche">
            <?= badgeEtat($fiche['idEtat'], $fiche['libelleEtat']) ?>
            <small>le <?= e(formatDate($fiche['dateModif'])) ?></small>
        </span>
    </section>

    <?php if (!$modifiable): ?>
        <p class="alerte alerte-info">
            <?= $fiche['idEtat'] === 'CR'
                ? "Cette fiche est encore en cours de saisie : elle sera validable après sa clôture (script de clôture ou saisie du mois suivant)."
                : 'Cette fiche est déjà validée : consultation seule.' ?>
        </p>
    <?php endif; ?>

    <?php if ($fiche['commentaire'] !== null): ?>
    <!-- ================= Commentaire laissé par le visiteur ================= -->
    <section class="carte">
        <h2>Commentaire du visiteur</h2>
        <p class="commentaire"><?= nl2br(e($fiche['commentaire'])) ?></p>
    </section>
    <?php endif; ?>

    <!-- ================= Frais forfaitisés : correction quantités / montants ================= -->
    <section class="carte">
        <h2>Frais forfaitisés</h2>
        <p class="sous-titre">Comparez avec les justificatifs et corrigez si nécessaire. Un montant en rouge dépasse son plafond (quantité × montant unitaire).</p>
        <form method="post" action="<?= e($urlAction('majForfait')) ?>">
            <?= $champsFiche ?>
            <table class="tableau tableau-adaptatif tableau-forfait">
                <thead>
                    <tr><th>Type</th><th class="nombre">Montant unitaire</th><th class="nombre">Quantité</th><th class="nombre">Plafond</th><th class="nombre">Dépensé</th><th class="nombre">Remboursé</th></tr>
                </thead>
                <tbody>
                <?php foreach ($lignesForfait as $ligne):
                    $id = $ligne['id'];
                    $quantite = $saisieForfait['quantites'][$id] ?? $ligne['quantite'];
                    $montant = $saisieForfait['montants'][$id] ?? number_format((float) $ligne['montantDepense'], 2, ',', '');
                    $nbJustificatifs = count($justificatifs[$id] ?? []);
                ?>
                    <tr class="<?= depassementLigne($ligne) > 0 ? 'depassement' : '' ?>">
                        <td data-label="Type">
                            <span class="code"><?= e($id) ?></span> <?= e($ligne['libelle']) ?>
                            <?php if ($nbJustificatifs > 0): ?>
                                <small class="info-justificatifs"><?= e($nbJustificatifs) ?> justificatif<?= $nbJustificatifs > 1 ? 's' : '' ?></small>
                            <?php elseif ($ligne['saisieMontant'] && $ligne['quantite'] > 0): ?>
                                <small class="info-justificatifs manquant">Aucun justificatif déposé</small>
                            <?php endif; ?>
                        </td>
                        <td data-label="Montant unitaire" class="nombre"><?= e(formatMontant($ligne['montant'])) ?><?= $ligne['saisieMontant'] ? ' max.' : ' / km' ?></td>
                        <td data-label="Quantité" class="nombre">
                            <input type="text" inputmode="numeric" name="quantites[<?= e($id) ?>]"
                                   class="champ-quantite <?= isset($erreursForfait[$id]['quantite']) ? 'champ-erreur' : '' ?>"
                                   value="<?= e(is_scalar($quantite) ? $quantite : '') ?>"
                                   aria-label="Quantité <?= e($ligne['libelle']) ?>" <?= $modifiable ? '' : 'disabled' ?>>
                            <?php if (isset($erreursForfait[$id]['quantite'])): ?>
                                <small class="texte-erreur"><?= e($erreursForfait[$id]['quantite']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td data-label="Plafond" class="nombre cellule-plafond"><?= e(formatMontant(plafondLigne($ligne))) ?></td>
                        <td data-label="Dépensé" class="nombre">
                            <?php if ($ligne['saisieMontant']): ?>
                                <input type="text" inputmode="decimal" name="montants[<?= e($id) ?>]"
                                       class="champ-montant <?= isset($erreursForfait[$id]['montant']) ? 'champ-erreur' : '' ?>"
                                       value="<?= e(is_scalar($montant) ? $montant : '') ?>"
                                       aria-label="Montant dépensé <?= e($ligne['libelle']) ?>" <?= $modifiable ? '' : 'disabled' ?>>
                                <?php if (isset($erreursForfait[$id]['montant'])): ?>
                                    <small class="texte-erreur"><?= e($erreursForfait[$id]['montant']) ?></small>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="discret">calculé</span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Remboursé" class="nombre"><strong><?= e(formatMontant(montantRembourseLigne($ligne))) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if ($modifiable): ?>
                <div class="actions">
                    <button type="submit" class="bouton bouton-contour">Enregistrer les corrections</button>
                </div>
            <?php endif; ?>
        </form>

        <?php if (!empty($lignesEnDepassement)): ?>
        <!-- RG13 : décision du comptable sur chaque dépassement de plafond -->
        <h3>Dépassements de plafond</h3>
        <?php foreach ($lignesEnDepassement as $ligne): ?>
            <div class="decision-surplus">
                <div>
                    <?php if ($ligne['surplusAccepte']): ?><span class="badge badge-accepte">Accepté</span><?php else: ?><span class="badge badge-refuse">Non remboursé</span><?php endif; ?>
                    <strong><?= e($ligne['libelle']) ?></strong> :
                    <span class="montant-refuse"><?= e(formatMontant($ligne['montantDepense'])) ?></span> dépensés pour un plafond de
                    <?= e(formatMontant(plafondLigne($ligne))) ?>, soit <strong><?= e(formatMontant(depassementLigne($ligne))) ?></strong> de dépassement.
                </div>
                <?php if ($modifiable): ?>
                    <form method="post" action="<?= e($urlAction($ligne['surplusAccepte'] ? 'refuserSurplus' : 'accepterSurplus')) ?>">
                        <?= $champsFiche ?><input type="hidden" name="idFrais" value="<?= e($ligne['id']) ?>">
                        <?php if ($ligne['surplusAccepte']): ?>
                            <button type="submit" class="bouton bouton-petit bouton-contour">Refuser le dépassement</button>
                        <?php else: ?>
                            <button type="submit" class="bouton bouton-petit bouton-plein">Accepter le dépassement</button>
                        <?php endif; ?>
                    </form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        <?php endif; ?>
    </section>

    <!-- ================= Justificatifs déposés par le visiteur ================= -->
    <section class="carte">
        <h2>Justificatifs déposés</h2>
        <?php if (empty($justificatifs)): ?>
            <p class="discret">Le visiteur n'a déposé aucun justificatif sur cette fiche.</p>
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
                    </li>
                <?php endforeach; ?>
                </ul>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

    <!-- ================= Frais hors forfait : refus / report ================= -->
    <section class="carte">
        <h2>Frais hors forfait</h2>
        <p class="sous-titre">Refusez un frais non valide, ou reportez-le sur la fiche <?= e(deMois($moisSuivant)) ?> si la facture est arrivée après le 10.</p>

        <?php if (empty($lignesHorsForfait)): ?>
            <p class="discret">Aucun frais hors forfait sur cette fiche.</p>
        <?php else: ?>
            <table class="tableau tableau-adaptatif">
                <thead>
                    <tr><th>Date</th><th>Libellé</th><th class="nombre">Montant</th><?php if ($modifiable): ?><th class="nombre">Décision</th><?php endif; ?></tr>
                </thead>
                <tbody>
                <?php foreach ($lignesHorsForfait as $ligne): ?>
                    <tr class="<?= $ligne['refuse'] ? 'refuse' : '' ?>">
                        <td data-label="Date"><?= e(formatDate($ligne['date'])) ?></td>
                        <td data-label="Libellé">
                            <?php if ($ligne['refuse']): ?><span class="badge badge-refuse">Refusé</span><?php endif; ?>
                            <?= e($ligne['libelle']) ?>
                        </td>
                        <td data-label="Montant" class="nombre"><strong><?= e(formatMontant($ligne['montant'])) ?></strong></td>
                        <?php if ($modifiable): ?>
                        <td data-label="Décision" class="nombre">
                            <div class="decisions">
                            <?php if ($ligne['refuse']): ?>
                                <form method="post" action="<?= e($urlAction('retablirHorsForfait')) ?>">
                                    <?= $champsFiche ?><input type="hidden" name="idLigne" value="<?= e($ligne['id']) ?>">
                                    <button type="submit" class="bouton bouton-petit bouton-contour">Rétablir</button>
                                </form>
                            <?php else: ?>
                                <form method="post" action="<?= e($urlAction('reporterHorsForfait')) ?>"
                                      onsubmit="return confirm('Reporter ce frais sur la fiche <?= e(deMois($moisSuivant)) ?> ?');">
                                    <?= $champsFiche ?><input type="hidden" name="idLigne" value="<?= e($ligne['id']) ?>">
                                    <button type="submit" class="bouton bouton-petit bouton-contour">Reporter</button>
                                </form>
                                <form method="post" action="<?= e($urlAction('refuserHorsForfait')) ?>">
                                    <?= $champsFiche ?><input type="hidden" name="idLigne" value="<?= e($ligne['id']) ?>">
                                    <button type="submit" class="bouton bouton-petit bouton-danger">Refuser</button>
                                </form>
                            <?php endif; ?>
                            </div>
                        </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</div>

<!-- ================= Colonne de droite : validation ================= -->
<aside class="carte recap">
    <h2>Validation</h2>
    <?php if ($modifiable): ?>
    <form method="post" action="<?= e($urlAction('valider')) ?>"
          onsubmit="return confirm('Valider cette fiche et la mettre en paiement ? Elle ne sera plus modifiable.');">
        <?= $champsFiche ?>
        <label for="nb-justificatifs" class="label-bloc">Nombre de justificatifs reçus</label>
        <input type="text" inputmode="numeric" id="nb-justificatifs" name="nbJustificatifs" class="champ-quantite"
               value="<?= e($fiche['nbJustificatifs'] ?: $nbDeposes) ?>" required>
        <small><?= e($nbDeposes) ?> déposé<?= $nbDeposes > 1 ? 's' : '' ?> en ligne, à compléter avec les factures papier des hors forfait.</small>
    <?php else: ?>
        <p><span>Justificatifs pris en compte</span> <strong><?= e($fiche['nbJustificatifs']) ?></strong></p>
    <?php endif; ?>

        <p><span>Forfaitisés</span> <strong><?= e(formatMontant($recap['forfait'])) ?></strong></p>
        <?php if ($recap['surplusAcceptes'] > 0): ?>
            <p><span>dont dépassements acceptés</span> <strong><?= e(formatMontant($recap['surplusAcceptes'])) ?></strong></p>
        <?php endif; ?>
        <?php if ($recap['surplusEnAttente'] > 0): ?>
            <p><span>Dépassements non remboursés</span> <strong class="montant-refuse">− <?= e(formatMontant($recap['surplusEnAttente'])) ?></strong></p>
        <?php endif; ?>
        <p><span>Hors forfait retenus</span> <strong><?= e(formatMontant($recap['retenus'])) ?></strong></p>
        <p><span>Hors forfait refusés</span> <strong class="montant-refuse">− <?= e(formatMontant($recap['refuses'])) ?></strong></p>
        <p class="total">
            <span>Montant <?= $fiche['montantValide'] !== null ? 'validé' : 'à valider' ?></span>
            <strong><?= e(formatMontant($fiche['montantValide'] ?? ($recap['forfait'] + $recap['retenus']))) ?></strong>
        </p>

    <?php if ($modifiable): ?>
        <button type="submit" class="bouton bouton-plein bouton-large">Valider et mettre en paiement</button>
        <small>La fiche passe à l'état « Validée et mise en paiement » et sa date de modification est mise à jour.</small>
    </form>
    <?php endif; ?>
</aside>

</div>
<?php endif; ?>
