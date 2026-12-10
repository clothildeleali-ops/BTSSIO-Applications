<?php
/**
 * Vue : consulter mes fiches (maquette écran 4).
 *
 * Variables : $listeMois, $moisAffiche, $moisDemande, $fiche (array|false),
 *             $lignesForfait, $lignesHorsForfait, $justificatifs, $total, $filtreAnnee, $filtreEtat,
 *             $anneesPossibles, $etatsPossibles, $moisMin, $modifiable
 */

// Filtres en cours, à conserver dans les liens de la liste
$filtres = ['annee' => $filtreAnnee, 'etat' => $filtreEtat];   // null = ignoré par http_build_query

// Frise : les 4 étapes dans l'ordre. Une étape est "faite" si l'état actuel est au moins à ce niveau.
$etapes = ['CR' => 'Créée', 'CL' => 'Clôturée', 'VA' => 'Validée', 'RB' => 'Remboursée'];
$rangActuel = $fiche ? array_search($fiche['idEtat'], array_keys($etapes), true) : -1;
?>
<p class="fil"><a href="<?= e(url('accueil')) ?>">Accueil</a> / Mes fiches</p>
<h1>Mes fiches de frais</h1>

<div class="grille-consultation">

<!-- ================= Colonne de gauche : filtres + liste des mois ================= -->
<aside class="carte liste-mois">
    <form method="get" action="index.php" class="filtres">
        <input type="hidden" name="uc" value="consulterFrais">
        <label for="filtre-annee">Année</label>
        <select id="filtre-annee" name="annee">
            <option value="">Toutes</option>
            <?php foreach ($anneesPossibles as $annee): ?>
                <option value="<?= e($annee) ?>" <?= $filtreAnnee === $annee ? 'selected' : '' ?>><?= e($annee) ?></option>
            <?php endforeach; ?>
        </select>

        <label for="filtre-etat">État</label>
        <select id="filtre-etat" name="etat">
            <option value="">Tous</option>
            <?php foreach ($etatsPossibles as $code): ?>
                <option value="<?= e($code) ?>" <?= $filtreEtat === $code ? 'selected' : '' ?>><?= e(libelleCourtEtat($code)) ?></option>
            <?php endforeach; ?>
        </select>

        <div class="filtres-actions">
            <button type="submit" class="bouton bouton-plein bouton-petit">Filtrer</button>
            <?php if ($filtreAnnee || $filtreEtat): ?>
                <a href="<?= e(url('consulterFrais')) ?>" class="bouton bouton-contour bouton-petit">Effacer</a>
            <?php endif; ?>
        </div>
    </form>

    <p class="titre-section">Choisir un mois</p>
    <?php if (empty($listeMois)): ?>
        <p class="discret">Aucune fiche ne correspond.</p>
    <?php else: ?>
        <nav aria-label="Mois disponibles">
            <ul>
            <?php foreach ($listeMois as $ligne): ?>
                <li>
                    <a href="<?= e(url('consulterFrais', '', ['mois' => $ligne['mois']] + $filtres)) ?>"
                       class="<?= $ligne['mois'] === $moisAffiche ? 'actif' : '' ?>"
                       <?= $ligne['mois'] === $moisAffiche ? 'aria-current="page"' : '' ?>>
                        <span><?= e(formatMois($ligne['mois'])) ?></span>
                        <?= badgeEtat($ligne['idEtat'], libelleCourtEtat($ligne['idEtat'])) ?>
                    </a>
                </li>
            <?php endforeach; ?>
            </ul>
        </nav>
    <?php endif; ?>
    <p class="discret note-liste">Fiches disponibles depuis <?= e(mb_strtolower(formatMois($moisMin))) ?>.</p>
</aside>

<!-- ================= Colonne de droite : détail de la fiche ================= -->
<div>
<?php if (!$fiche): ?>
    <section class="carte">
        <?php if ($moisDemande !== null): ?>
            <h2>Pas de fiche de frais pour ce mois</h2>
            <p>Aucune fiche n'existe pour <?= e(mb_strtolower(formatMois($moisDemande))) ?>, ou elle est antérieure à <?= e(mb_strtolower(formatMois($moisMin))) ?>.</p>
        <?php else: ?>
            <h2>Aucune fiche à afficher</h2>
            <p>Vos fiches apparaîtront ici après votre première saisie.</p>
        <?php endif; ?>
    </section>
<?php else: ?>

    <!-- En-tête de la fiche : état, chiffres clés, frise -->
    <section class="carte">
        <div class="carte-entete">
            <h2>Fiche <?= e(deMois($moisAffiche)) ?></h2>
            <?php if ($modifiable): ?>
                <a class="bouton bouton-plein bouton-petit" href="<?= e(url('saisirFrais')) ?>"><?= icone('crayon') ?> Modifier</a>
            <?php endif; ?>
        </div>

        <div class="infos-fiche">
            <div>
                <small>État</small>
                <?= badgeEtat($fiche['idEtat'], $fiche['libelleEtat']) ?>
            </div>
            <div>
                <small>Dernière modification</small>
                <strong><?= e(formatDate($fiche['dateModif'])) ?></strong>
            </div>
            <div>
                <small>Justificatifs pris en compte</small>
                <strong><?= e($fiche['nbJustificatifs']) ?></strong>
            </div>
            <div class="info-montant">
                <small><?= $fiche['montantValide'] !== null ? 'Montant validé' : 'Total provisoire' ?></small>
                <strong><?= e(formatMontant($total)) ?></strong>
            </div>
        </div>

        <!-- Frise du cycle de vie : CR → CL → VA → RB (la base ne garde que la date du dernier changement) -->
        <ol class="frise">
            <?php $rang = 0; foreach ($etapes as $code => $libelle): ?>
                <li class="<?= $rang < $rangActuel ? 'faite' : ($rang === $rangActuel ? 'actuelle' : '') ?>">
                    <?= e($libelle) ?>
                    <?php if ($rang === $rangActuel): ?>
                        <small>le <?= e(formatDate($fiche['dateModif'])) ?></small>
                    <?php endif; ?>
                </li>
            <?php $rang++; endforeach; ?>
        </ol>
    </section>

    <!-- Frais forfaitisés : dépensé, plafond, remboursé (RG13) -->
    <section class="carte">
        <h2>Frais forfaitisés</h2>
        <table class="tableau tableau-adaptatif tableau-compact">
            <thead>
                <tr><th>Type</th><th class="nombre">Quantité</th><th class="nombre">Plafond</th><th class="nombre">Dépensé</th><th class="nombre">Remboursé</th></tr>
            </thead>
            <tbody>
            <?php foreach ($lignesForfait as $ligne):
                $depassement = depassementLigne($ligne); ?>
                <tr class="<?= $depassement > 0 ? 'depassement' : '' ?>">
                    <td data-label="Type"><span class="code"><?= e($ligne['id']) ?></span> <?= e($ligne['libelle']) ?></td>
                    <td data-label="Quantité" class="nombre"><?= e($ligne['quantite']) ?><?= $ligne['saisieMontant'] ? '' : ' km' ?></td>
                    <td data-label="Plafond" class="nombre"><?= e(formatMontant(plafondLigne($ligne))) ?></td>
                    <td data-label="Dépensé" class="nombre">
                        <?php if ($ligne['saisieMontant']): ?>
                            <span class="montant-depense"><?= e(formatMontant($ligne['montantDepense'])) ?></span>
                            <?php if ($depassement > 0): ?>
                                <small class="texte-depassement">
                                    <?= $ligne['surplusAccepte'] ? 'Dépassement accepté' : (in_array($fiche['idEtat'], ['VA', 'RB'], true) ? 'Dépassement non remboursé' : 'Dépassement soumis au comptable') ?>
                                    (<?= e(formatMontant($depassement)) ?>)
                                </small>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="discret">au barème</span>
                        <?php endif; ?>
                    </td>
                    <td data-label="Remboursé" class="nombre"><strong><?= e(formatMontant(montantRembourseLigne($ligne))) ?></strong></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <?php if (!empty($justificatifs)):
            $libellesFrais = array_column($lignesForfait, 'libelle', 'id'); ?>
            <h3>Justificatifs déposés</h3>
            <ul class="liste-justificatifs">
            <?php foreach ($justificatifs as $idFrais => $liste): foreach ($liste as $justificatif): ?>
                <li>
                    <span class="code"><?= e($idFrais) ?></span>
                    <a href="<?= e(url('justificatif', '', ['id' => $justificatif['id']])) ?>" target="_blank" rel="noopener"><?= e($justificatif['nomOrigine']) ?></a>
                    <small class="discret"><?= e($libellesFrais[$idFrais] ?? '') ?> · déposé le <?= e(formatDate($justificatif['dateDepot'])) ?></small>
                </li>
            <?php endforeach; endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php if ($fiche['commentaire'] !== null): ?>
            <h3>Votre commentaire</h3>
            <p class="commentaire"><?= nl2br(e($fiche['commentaire'])) ?></p>
        <?php endif; ?>
    </section>

    <!-- Frais hors forfait (refusés : barrés + badge, RG4) -->
    <section class="carte">
        <h2>Frais hors forfait</h2>
        <?php if (empty($lignesHorsForfait)): ?>
            <p class="discret">Aucun frais hors forfait sur cette fiche.</p>
        <?php else: ?>
            <table class="tableau tableau-adaptatif">
                <thead>
                    <tr><th>Date</th><th>Libellé</th><th class="nombre">Montant</th></tr>
                </thead>
                <tbody>
                <?php foreach ($lignesHorsForfait as $ligne): ?>
                    <tr class="<?= $ligne['refuse'] ? 'refuse' : '' ?>">
                        <td data-label="Date"><?= e(formatDate($ligne['date'])) ?></td>
                        <td data-label="Libellé">
                            <?php if ($ligne['refuse']): ?><span class="badge badge-refuse">Refusé</span><?php endif; ?>
                            <?= e($ligne['libelle']) ?>
                        </td>
                        <td data-label="Montant" class="nombre"><?= e(formatMontant($ligne['montant'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if (array_filter($lignesHorsForfait, fn($l) => $l['refuse'])): ?>
                <p class="discret">Les frais barrés ont été refusés par le service comptable et ne sont pas remboursés.</p>
            <?php endif; ?>
        <?php endif; ?>
    </section>

<?php endif; ?>
</div>
</div>
