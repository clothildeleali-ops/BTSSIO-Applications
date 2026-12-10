/**
 * Saisie des frais forfaitisés : recalcule le plafond (quantité × montant unitaire)
 * pendant la frappe et met en rouge un montant dépensé qui le dépasse.
 *
 * Ce n'est qu'une aide à la saisie : le vrai contrôle et le vrai calcul sont faits
 * par le serveur (PHP) à l'enregistrement. Sans JavaScript, la page fonctionne pareil,
 * le rouge apparaît simplement après l'enregistrement.
 */
document.querySelectorAll('.ligne-forfait').forEach(function (ligne) {
    var champQuantite = ligne.querySelector('.champ-quantite');
    var champMontant = ligne.querySelector('.champ-montant');
    var cellulePlafond = ligne.querySelector('.cellule-plafond');
    var texteDepassement = ligne.querySelector('.texte-depassement');
    var montantUnitaire = parseFloat(ligne.dataset.montantUnitaire);

    // 1234.5 => "1 234,50 €" (même format que formatMontant() en PHP)
    function enEuros(nombre) {
        return nombre.toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €';
    }

    function lireNombre(champ) {
        var valeur = parseFloat((champ.value || '0').replace(',', '.'));
        return isNaN(valeur) ? 0 : valeur;
    }

    function actualiser() {
        var plafond = Math.round(lireNombre(champQuantite) * montantUnitaire * 100) / 100;
        cellulePlafond.textContent = enEuros(plafond);
        if (!champMontant) {
            return;   // frais kilométriques : pas de montant saisi
        }
        var depassement = Math.round((lireNombre(champMontant) - plafond) * 100) / 100;
        ligne.classList.toggle('depassement', depassement > 0);
        texteDepassement.hidden = depassement <= 0;
        texteDepassement.querySelector('.montant-depassement').textContent = enEuros(Math.max(depassement, 0));
    }

    champQuantite.addEventListener('input', actualiser);
    if (champMontant) {
        champMontant.addEventListener('input', actualiser);
    }
});
