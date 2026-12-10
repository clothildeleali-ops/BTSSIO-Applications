#!/bin/bash
# =====================================================================
# GSB Frais — recette automatisée (critères §9.3 du cahier des charges)
# ---------------------------------------------------------------------
# ⚠️  RÉINITIALISE LA BASE gsb_frais (01_structure.sql + 02_jeu_essai.sql).
#     À lancer uniquement en local, jamais sur une base qui contient de vraies données.
#
# Prérequis : le site tourne (ex. depuis web/ : php -S localhost:8000 -t public)
# Lancement, depuis le dossier web/ :
#     bash tests/recette.sh
# Avec XAMPP sur Mac :
#     PHP=/Applications/XAMPP/xamppfiles/bin/php \
#     MYSQL="/Applications/XAMPP/xamppfiles/bin/mysql -uroot" bash tests/recette.sh
#
# Les dates attendues sont celles du jour : le scénario suppose que le mois
# courant n'a pas encore de fiche et que le jeu d'essai date de novembre 2026
# (prévu pour être joué en décembre 2026).
# =====================================================================
cd "$(dirname "$0")/.." || exit 1
B=${URL:-http://localhost:8000/index.php}
PHP=${PHP:-php}
MYSQL=${MYSQL:-mysql -uroot}
DB="$MYSQL gsb_frais -N -e"
AUJ=$(date +%F); AUJ_FR=$(date +%d/%m/%Y)
MC=$(date +%Y%m)                                  # mois courant ($MC)
TMP=$(mktemp -d)
IL_Y_A_13_MOIS=$($PHP -r 'echo date("Y-m-d", strtotime("-13 months"));')
ok=0; ko=0
section() { echo; echo "== $1"; }
check() { if [ "$1" = "$2" ]; then echo "  OK  $3"; ok=$((ok+1)); else echo "  KO  $3 (attendu [$2], obtenu [$1])"; ko=$((ko+1)); fi; }
has()   { if echo "$1" | grep -qF -- "$2"; then echo "  OK  $3"; ok=$((ok+1)); else echo "  KO  $3 (absent : $2)"; ko=$((ko+1)); fi; }
hasnt() { if echo "$1" | grep -qF -- "$2"; then echo "  KO  $3 (présent : $2)"; ko=$((ko+1)); else echo "  OK  $3"; ok=$((ok+1)); fi; }
csrf()  { grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//'; }
code()  { curl -s -o /dev/null -w '%{http_code}' -b $1 -c $1 "${@:2}"; }
get()   { curl -s -b $1 -c $1 "${@:2}"; }
post()  { curl -s -o /dev/null -b $1 -c $1 "${@:2}"; }   # POST puis on suit à la main
login() { rm -f $1; local T=$(get $1 "$B?uc=connexion" | csrf)
          curl -s -o /dev/null -w '%{http_code} %{redirect_url}' -b $1 -c $1 --data-urlencode "csrf=$T" --data-urlencode "login=$2" --data-urlencode "mdp=$3" "$B?uc=connexion&action=valideConnexion"; }

# Base neuve
$MYSQL < sql/01_structure.sql && $MYSQL < sql/02_jeu_essai.sql || { echo "Base inaccessible"; exit 1; }

section "R1 Connexion visiteur et comptable ; refus avec identifiants erronés ; déconnexion"
r=$(login $TMP/r_v.txt lvillachane jux7g); has "$r" "uc=accueil" "visiteur lvillachane : connecté, redirigé vers l'accueil"
has "$(get $TMP/r_v.txt "$B?uc=accueil")" "Villechalane" "identité du visiteur affichée"
r=$(login $TMP/r_c.txt sdurand compta26); has "$r" "uc=accueil" "comptable sdurand : connectée"
has "$(get $TMP/r_c.txt "$B?uc=accueil")" "Fiches clôturées à valider" "accueil comptable affiché"
rm -f $TMP/r_x.txt; T=$(get $TMP/r_x.txt "$B?uc=connexion" | csrf)
P=$(curl -s -b $TMP/r_x.txt -c $TMP/r_x.txt -d "csrf=$T&login=lvillachane&mdp=mauvais" "$B?uc=connexion&action=valideConnexion")
has "$P" "Login ou mot de passe incorrect." "mauvais mot de passe : message d'erreur"
P=$(curl -s -b $TMP/r_x.txt -c $TMP/r_x.txt -d "csrf=$T&login=inconnu&mdp=jux7g" "$B?uc=connexion&action=valideConnexion")
has "$P" "Login ou mot de passe incorrect." "login inconnu : même message"
login $TMP/r_d.txt dandre >/dev/null; r=$(login $TMP/r_d.txt lvillachane jux7g)
T=$(get $TMP/r_d.txt "$B?uc=accueil" | csrf)
post $TMP/r_d.txt -d "csrf=$T" "$B?uc=connexion&action=deconnexion"
check "$(code $TMP/r_d.txt "$B?uc=accueil")" "302" "déconnexion : l'accueil n'est plus accessible"

section "R2 Un visiteur ne peut pas ouvrir une page Comptable ni la fiche d'un autre visiteur (test par URL)"
check "$(code $TMP/r_v.txt "$B?uc=validerFrais")" "403" "visiteur sur ?uc=validerFrais : 403"
check "$(code $TMP/r_v.txt "$B?uc=validerFrais&visiteur=a17&mois=202611")" "403" "visiteur sur la fiche de a17 via validerFrais : 403"
check "$(code $TMP/r_v.txt "$B?uc=suivrePaiement")" "403" "visiteur sur ?uc=suivrePaiement : 403"
check "$(code $TMP/r_v.txt "$B?uc=gererUtilisateurs")" "403" "visiteur sur ?uc=gererUtilisateurs : 403"
P=$(get $TMP/r_v.txt "$B?uc=consulterFrais&mois=202611&visiteur=a17&idVisiteur=a17")
hasnt "$P" "Péage autoroute A20" "consulterFrais avec visiteur=a17 dans l'URL : aucune donnée de a17"
has "$P" "Location salle" "  ... c'est bien sa propre fiche de novembre qui s'affiche"

section "R3 Première saisie du mois : fiche créée à 0 et fiche précédente clôturée"
P=$(get $TMP/r_v.txt "$B?uc=saisirFrais")
check "$($DB "SELECT COUNT(*) FROM fichefrais WHERE idVisiteur='a131' AND mois='$MC'")" "0" "ouverture de la page : aucune fiche créée (rien n'est saisi)"
check "$($DB "SELECT idEtat FROM fichefrais WHERE idVisiteur='a131' AND mois='202611'")" "CR" "fiche de novembre encore en CR"
TV=$(echo "$P" | csrf)
post $TMP/r_v.txt -d "csrf=$TV&quantites[NUI]=1&montants[NUI]=75&quantites[REP]=3&montants[REP]=90&quantites[KM]=120" "$B?uc=saisirFrais&action=majForfait"
check "$($DB "SELECT CONCAT(idEtat,' ',dateModif) FROM fichefrais WHERE idVisiteur='a131' AND mois='$MC'")" "CR $AUJ" "fiche $MC créée en CR, datée du jour"
check "$($DB "SELECT COUNT(*) FROM lignefraisforfait WHERE idVisiteur='a131' AND mois='$MC'")" "3" "une ligne par forfait (3 : NUI, REP, KM ; plus de forfait étape)"
check "$($DB "SELECT GROUP_CONCAT(CONCAT(idFraisForfait,'=',quantite,'/',COALESCE(montantDepense,'-')) ORDER BY idFraisForfait) FROM lignefraisforfait WHERE idVisiteur='a131' AND mois='$MC'")" "KM=120/-,NUI=1/75.00,REP=3/90.00" "quantités et montants dépensés enregistrés (pas de montant pour les km)"
check "$($DB "SELECT CONCAT(idEtat,' ',dateModif) FROM fichefrais WHERE idVisiteur='a131' AND mois='202611'")" "CL $AUJ" "fiche 202611 clôturée (RG7), date mise à jour (RG11)"
P=$(get $TMP/r_v.txt "$B?uc=saisirFrais"); has "$P" "Les frais forfaitisés ont été enregistrés." "message de confirmation"

section "R4 Contrôles de saisie des forfaits et hors forfait avec les messages attendus"
P=$(curl -s -b $TMP/r_v.txt -d "csrf=$TV&quantites[NUI]=-1&montants[NUI]=10&quantites[REP]=2.5&montants[REP]=50&quantites[KM]=abc" "$B?uc=saisirFrais&action=majForfait")
check "$(echo "$P" | grep -c 'Valeur numérique attendue')" "3" "quantités -1, 2.5, abc : 3 × « Valeur numérique attendue »"
check "$($DB "SELECT quantite FROM lignefraisforfait WHERE idVisiteur='a131' AND mois='$MC' AND idFraisForfait='REP'")" "3" "  ... rien enregistré"
P=$(curl -s -b $TMP/r_v.txt -d "csrf=$TV&quantites[NUI]=2&montants[NUI]=&quantites[REP]=3&montants[REP]=12,505&quantites[KM]=0" "$B?uc=saisirFrais&action=majForfait")
has "$P" "Saisissez le montant dépensé" "2 nuitées sans montant : montant demandé"
has "$P" "Montant invalide (ex : 48,50)" "montant 12,505 (3 décimales) : refusé"
P=$(curl -s -b $TMP/r_v.txt -d "csrf=$TV&quantites[NUI]=0&montants[NUI]=20&quantites[REP]=3&montants[REP]=90&quantites[KM]=0" "$B?uc=saisirFrais&action=majForfait")
has "$P" "Indiquez la quantité correspondant à ce montant" "20 € dépensés pour 0 nuitée : quantité demandée"
check "$($DB "SELECT montantDepense FROM lignefraisforfait WHERE idVisiteur='a131' AND mois='$MC' AND idFraisForfait='NUI'")" "75.00" "  ... rien enregistré"
P=$(curl -s -b $TMP/r_v.txt -d "csrf=$TV&date=&libelle=&montant=" "$B?uc=saisirFrais&action=ajouterHorsForfait")
has "$P" "Le champ date doit être renseigné" "date vide"
has "$P" "Le champ libellé doit être renseigné" "libellé vide"
has "$P" "Le champ montant doit être renseigné" "montant vide"
P=$(curl -s -b $TMP/r_v.txt -d "csrf=$TV&date=2026-02-31&libelle=Test&montant=10" "$B?uc=saisirFrais&action=ajouterHorsForfait")
has "$P" "La date d&#039;engagement doit être valide" "31/02/2026 : date invalide"
P=$(curl -s -b $TMP/r_v.txt -d "csrf=$TV&date=$IL_Y_A_13_MOIS&libelle=Test&montant=10" "$B?uc=saisirFrais&action=ajouterHorsForfait")
has "$P" "La date d&#039;engagement doit se situer dans l&#039;année écoulée" "date d'il y a 13 mois : plus d'un an"
P=$(curl -s -b $TMP/r_v.txt -d "csrf=$TV&date=$AUJ&libelle=Test&montant=abc" "$B?uc=saisirFrais&action=ajouterHorsForfait")
has "$P" "Valeur numérique attendue" "montant abc"
L101=$(printf 'x%.0s' $(seq 1 101))
P=$(curl -s -b $TMP/r_v.txt -d "csrf=$TV&date=$AUJ&libelle=$L101&montant=10" "$B?uc=saisirFrais&action=ajouterHorsForfait")
has "$P" "Le libellé ne doit pas dépasser 100 caractères" "libellé de 101 caractères (RG1)"
check "$($DB "SELECT COUNT(*) FROM lignefraishorsforfait WHERE idVisiteur='a131' AND mois='$MC'")" "0" "  ... aucune ligne ajoutée"
post $TMP/r_v.txt -d "csrf=$TV&date=$AUJ&libelle=Parking Toulouse&montant=12,50" "$B?uc=saisirFrais&action=ajouterHorsForfait"
check "$($DB "SELECT CONCAT(libelle,' ',montant) FROM lignefraishorsforfait WHERE idVisiteur='a131' AND mois='$MC'")" "Parking Toulouse 12.50" "saisie valide (virgule acceptée) : ligne ajoutée"

section "R5 Suppression d'un hors forfait après confirmation"
P=$(get $TMP/r_v.txt "$B?uc=saisirFrais")
has "$P" "return confirm('Supprimer ce frais hors forfait ?')" "bouton Supprimer protégé par une confirmation"
ID=$($DB "SELECT id FROM lignefraishorsforfait WHERE idVisiteur='a131' AND mois='$MC'")
IDA17=$($DB "SELECT id FROM lignefraishorsforfait WHERE idVisiteur='a17'")
post $TMP/r_v.txt -d "csrf=$TV&idLigne=$IDA17" "$B?uc=saisirFrais&action=supprimerHorsForfait"
check "$($DB "SELECT COUNT(*) FROM lignefraishorsforfait WHERE id=$IDA17")" "1" "id d'une ligne d'un autre visiteur : non supprimée"
post $TMP/r_v.txt -d "csrf=$TV&idLigne=$ID" "$B?uc=saisirFrais&action=supprimerHorsForfait"
check "$($DB "SELECT COUNT(*) FROM lignefraishorsforfait WHERE id=$ID")" "0" "sa propre ligne : supprimée"
has "$(get $TMP/r_v.txt "$B?uc=saisirFrais")" "La ligne hors forfait a été supprimée." "message de confirmation"

section "R13 Frais réels : dépassement du plafond en rouge, justificatifs, commentaire"
P=$(get $TMP/r_v.txt "$B?uc=saisirFrais")
has "$P" 'class="ligne-forfait depassement"' "3 repas pour 90 € (plafond 75 €) : ligne en rouge"
has "$P" "Dépasse le plafond de <span class=\"montant-depassement\">15,00" "  ... dépassement de 15,00 € affiché"
has "$P" '<td data-label="Remboursé" class="nombre"><strong>75,00' "  ... remboursé provisoirement : le plafond (75,00 €)"
has "$P" "Dépassement soumis au comptable" "  ... dépassement signalé dans le récapitulatif"
has "$P" "Aucun justificatif déposé" "repas sans ticket : signalé"
# Fichiers de test : une vraie photo, un PDF, et un script PHP renommé en .jpg
$PHP -r '$i=imagecreatetruecolor(400,300);imagejpeg($i,$argv[1]);' $TMP/ticket.jpg
printf '%%PDF-1.4\n%%test\n' > $TMP/facture.pdf
echo '<?php echo "pirate"; ?>' > $TMP/pirate.jpg
post $TMP/r_v.txt -F "csrf=$TV" -F "idFrais=REP" -F "justificatifs[]=@$TMP/ticket.jpg" -F "justificatifs[]=@$TMP/facture.pdf" -F "justificatifs[]=@$TMP/pirate.jpg" "$B?uc=saisirFrais&action=ajouterJustificatifs"
P=$(get $TMP/r_v.txt "$B?uc=saisirFrais")
has "$P" "2 justificatifs déposés." "photo + PDF déposés ensemble pour les repas"
has "$P" "« pirate.jpg » : format non accepté" "script PHP déguisé en .jpg : refusé"
check "$($DB "SELECT GROUP_CONCAT(nomOrigine ORDER BY id) FROM justificatif WHERE idVisiteur='a131' AND mois='$MC' AND idFraisForfait='REP'")" "ticket.jpg,facture.pdf" "  ... 2 justificatifs en base, rattachés aux repas"
FJ=$($DB "SELECT fichier FROM justificatif WHERE nomOrigine='ticket.jpg'")
check "$(test -f stockage/justificatifs/$FJ && echo oui)" "oui" "fichier rangé dans stockage/justificatifs/ (hors de public/), nom choisi par le serveur"
check "$(find public -name "$FJ" | wc -l | tr -d ' ')" "0" "  ... aucune copie accessible dans public/"
IDJ=$($DB "SELECT id FROM justificatif WHERE nomOrigine='ticket.jpg'")
check "$(curl -s -o /dev/null -w '%{http_code} %{content_type}' -b $TMP/r_v.txt "$B?uc=justificatif&id=$IDJ")" "200 image/jpeg" "le visiteur ouvre son justificatif"
login $TMP/r_a17.txt dandre oppg5 >/dev/null
check "$(code $TMP/r_a17.txt "$B?uc=justificatif&id=$IDJ")" "404" "un autre visiteur (a17) ne peut pas l'ouvrir"
check "$(code $TMP/r_c.txt "$B?uc=justificatif&id=$IDJ")" "200" "le comptable peut l'ouvrir"
TA=$(get $TMP/r_a17.txt "$B?uc=saisirFrais" | csrf)
post $TMP/r_a17.txt -d "csrf=$TA&idJustificatif=$IDJ" "$B?uc=saisirFrais&action=supprimerJustificatif"
check "$($DB "SELECT COUNT(*) FROM justificatif WHERE id=$IDJ")" "1" "a17 tente de retirer le justificatif de a131 : refusé"
IDP=$($DB "SELECT id FROM justificatif WHERE nomOrigine='facture.pdf'"); FP=$($DB "SELECT fichier FROM justificatif WHERE id=$IDP")
post $TMP/r_v.txt -d "csrf=$TV&idJustificatif=$IDP" "$B?uc=saisirFrais&action=supprimerJustificatif"
check "$($DB "SELECT COUNT(*) FROM justificatif WHERE id=$IDP")$(test -f stockage/justificatifs/$FP && echo ' fichier encore là')" "0" "le visiteur retire son PDF : supprimé de la base ET du disque"
NBJ=$($DB "SELECT COUNT(*) FROM justificatif WHERE idVisiteur='a131' AND mois='$MC'")
C501=$(printf 'c%.0s' $(seq 1 501))
P=$(curl -s -b $TMP/r_v.txt -d "csrf=$TV&commentaire=$C501" "$B?uc=saisirFrais&action=majCommentaire")
has "$P" "Le commentaire ne doit pas dépasser 500 caractères" "commentaire de 501 caractères : refusé"
post $TMP/r_v.txt --data-urlencode "csrf=$TV" --data-urlencode "commentaire=Repas avec 3 praticiens <b>Cahors</b>" "$B?uc=saisirFrais&action=majCommentaire"
check "$($DB "SELECT commentaire FROM fichefrais WHERE idVisiteur='a131' AND mois='$MC'")" "Repas avec 3 praticiens <b>Cahors</b>" "commentaire enregistré sur la fiche"

section "R6 Fiche clôturée non modifiable par le visiteur"
P=$(get $TMP/r_v.txt "$B?uc=consulterFrais&mois=202611")
has "$P" "Saisie clôturée" "fiche de novembre affichée à l'état clôturé"
hasnt "$P" "Modifier</a>" "pas de bouton Modifier sur la fiche clôturée"
# Simulation : la fiche du mois courant passe en CL (comme le ferait le script le mois suivant)
$DB "UPDATE fichefrais SET idEtat='CL' WHERE idVisiteur='a131' AND mois='$MC'"
P=$(get $TMP/r_v.txt "$B?uc=saisirFrais"); has "$P" "disabled" "page de saisie : champs désactivés"
post $TMP/r_v.txt -d "csrf=$TV&quantites[NUI]=1&montants[NUI]=75&quantites[REP]=9&montants[REP]=200&quantites[KM]=120" "$B?uc=saisirFrais&action=majForfait"
has "$(get $TMP/r_v.txt "$B?uc=saisirFrais")" "Cette fiche est clôturée : elle ne peut plus être modifiée." "envoi forcé du formulaire : refusé avec message"
check "$($DB "SELECT quantite FROM lignefraisforfait WHERE idVisiteur='a131' AND mois='$MC' AND idFraisForfait='REP'")" "3" "  ... quantité inchangée"
post $TMP/r_v.txt -F "csrf=$TV" -F "idFrais=REP" -F "justificatifs[]=@$TMP/ticket.jpg" "$B?uc=saisirFrais&action=ajouterJustificatifs"
check "$($DB "SELECT COUNT(*) FROM justificatif WHERE idVisiteur='a131' AND mois='$MC'")" "$NBJ" "  ... dépôt de justificatif refusé aussi"
post $TMP/r_v.txt -d "csrf=$TV&commentaire=modifié après clôture" "$B?uc=saisirFrais&action=majCommentaire"
hasnt "$($DB "SELECT COALESCE(commentaire,'') FROM fichefrais WHERE idVisiteur='a131' AND mois='$MC'")" "après clôture" "  ... commentaire refusé aussi"
$DB "UPDATE fichefrais SET idEtat='CR' WHERE idVisiteur='a131' AND mois='$MC'"

section "R7 Consultation d'une fiche passée avec état, date et montant"
P=$(get $TMP/r_v.txt "$B?uc=consulterFrais&mois=202610")
has "$P" "Validée et mise en paiement" "état de la fiche d'octobre"
has "$P" "13/11/2026" "date du dernier changement d'état"
has "$P" "873,60" "montant validé 873,60 €"
has "$P" "Cadeau praticien" "lignes hors forfait (dont le frais refusé)"
has "$P" "Refusé" "frais refusé signalé"

section "R11 Script de clôture : toutes les fiches CR du mois passent en CL (lancé avant la validation, comme en vrai)"
OUT=$($PHP scripts/cloturer.php 202611 --simulation); has "$OUT" "a17" "simulation : la fiche de a17 est listée"
check "$($DB "SELECT idEtat FROM fichefrais WHERE idVisiteur='a17' AND mois='202611'")" "CR" "  ... simulation : rien modifié"
$PHP scripts/cloturer.php 202611 >/dev/null; check "$?" "0" "clôture de 202611 : code de retour 0"
check "$($DB "SELECT COUNT(*) FROM fichefrais WHERE mois='202611' AND idEtat='CR'")" "0" "plus aucune fiche CR en novembre"
check "$($DB "SELECT CONCAT(idEtat,' ',dateModif) FROM fichefrais WHERE idVisiteur='a17' AND mois='202611'")" "CL $AUJ" "fiche de a17 : CL, datée du jour"
check "$($DB "SELECT idEtat FROM fichefrais WHERE idVisiteur='a131' AND mois='$MC'")" "CR" "fiche du mois courant non touchée"
$PHP scripts/cloturer.php $MC >/dev/null 2>&1; check "$?" "1" "clôturer le mois en cours : refusé (code 1)"

section "R8 Validation : correction d'un forfait, refus, report sur le mois suivant avec création de fiche"
TC=$(get $TMP/r_c.txt "$B?uc=validerFrais" | csrf)
F="csrf=$TC&visiteur=a131&mois=202611"
P=$(get $TMP/r_c.txt "$B?uc=validerFrais&visiteur=a131&mois=202611")
has "$P" "Repas du 18/11 avec deux praticiens" "commentaire du visiteur affiché au comptable"
post $TMP/r_c.txt -d "$F&quantites[NUI]=3&montants[NUI]=220,00&quantites[REP]=8&montants[REP]=231,40&quantites[KM]=350" "$B?uc=validerFrais&action=majForfait"
check "$($DB "SELECT montantDepense FROM lignefraisforfait WHERE idVisiteur='a131' AND mois='202611' AND idFraisForfait='NUI'")" "220.00" "correction du montant des nuitées 228,00 -> 220,00 enregistrée"
SALLE=$($DB "SELECT id FROM lignefraishorsforfait WHERE libelle LIKE 'Location salle%'")
post $TMP/r_c.txt -d "$F&idLigne=$SALLE" "$B?uc=validerFrais&action=refuserHorsForfait"
check "$($DB "SELECT refuse FROM lignefraishorsforfait WHERE id=$SALLE")" "1" "« Location salle » refusée : ligne conservée, marquée refusée (RG4)"
P=$(get $TMP/r_c.txt "$B?uc=validerFrais&visiteur=a131&mois=202611"); has "$P" "badge-refuse" "  ... affichée barrée avec le badge « Refusé »"
# Report sur un mois sans fiche : a17 n'a pas de fiche en décembre
PEAGE=$($DB "SELECT id FROM lignefraishorsforfait WHERE idVisiteur='a17'")
check "$($DB "SELECT COUNT(*) FROM fichefrais WHERE idVisiteur='a17' AND mois='$MC'")" "0" "a17 n'a pas de fiche en décembre"
post $TMP/r_c.txt -d "csrf=$TC&visiteur=a17&mois=202611&idLigne=$PEAGE" "$B?uc=validerFrais&action=reporterHorsForfait"
check "$($DB "SELECT CONCAT(f.idEtat,' ',(SELECT COUNT(*) FROM lignefraisforfait l WHERE l.idVisiteur='a17' AND l.mois='$MC')) FROM fichefrais f WHERE idVisiteur='a17' AND mois='$MC'")" "CR 3" "report : fiche $MC de a17 créée (CR, 3 forfaits)"
check "$($DB "SELECT mois FROM lignefraishorsforfait WHERE id=$PEAGE")" "$MC" "  ... « Péage » rattaché à décembre"
TAXI=$($DB "SELECT id FROM lignefraishorsforfait WHERE libelle LIKE 'Taxi%'")
post $TMP/r_c.txt -d "$F&idLigne=$TAXI" "$B?uc=validerFrais&action=reporterHorsForfait"
check "$($DB "SELECT mois FROM lignefraishorsforfait WHERE id=$TAXI")" "$MC" "report de « Taxi » vers la fiche de décembre existante de a131"

section "R14 Dépassement de plafond : le comptable accepte ou refuse le surplus (RG13)"
P=$(get $TMP/r_c.txt "$B?uc=validerFrais&visiteur=a131&mois=202611")
has "$P" "Dépassements de plafond" "8 repas pour 231,40 € (plafond 200 €) : dépassement listé"
has "$P" "31,40" "  ... dépassement de 31,40 € affiché"
has "$P" "Accepter le dépassement" "  ... bouton d'acceptation"
check "$($DB "SELECT surplusAccepte FROM lignefraisforfait WHERE idVisiteur='a131' AND mois='202611' AND idFraisForfait='REP'")" "0" "par défaut : surplus non remboursé"
post $TMP/r_c.txt -d "$F&idFrais=REP" "$B?uc=validerFrais&action=accepterSurplus"
check "$($DB "SELECT surplusAccepte FROM lignefraisforfait WHERE idVisiteur='a131' AND mois='202611' AND idFraisForfait='REP'")" "1" "dépassement accepté"
post $TMP/r_c.txt -d "$F&idFrais=REP" "$B?uc=validerFrais&action=refuserSurplus"
check "$($DB "SELECT surplusAccepte FROM lignefraisforfait WHERE idVisiteur='a131' AND mois='202611' AND idFraisForfait='REP'")" "0" "changement d'avis : dépassement refusé"
post $TMP/r_c.txt -d "$F&idFrais=REP" "$B?uc=validerFrais&action=accepterSurplus"
post $TMP/r_c.txt -d "$F&idFrais=KM" "$B?uc=validerFrais&action=accepterSurplus"
check "$($DB "SELECT surplusAccepte FROM lignefraisforfait WHERE idVisiteur='a131' AND mois='202611' AND idFraisForfait='KM'")" "0" "accepter un « surplus » sur les km (forcé à la main) : refusé"
has "$(get $TMP/r_c.txt "$B?uc=validerFrais&visiteur=a131&mois=202611")" "Frais introuvable sur cette fiche." "  ... avec message d'erreur"

section "R9 Montant validé conforme à RG12"
post $TMP/r_c.txt -d "$F&nbJustificatifs=1" "$B?uc=validerFrais&action=valider"
# Nuitées 220,00 (sous le plafond de 240) + repas 231,40 (dépassement accepté) + 350 km × 0,62 = 217,00
# = 668,40 ; salle refusée, taxi reporté
check "$($DB "SELECT CONCAT(idEtat,' ',montantValide,' ',nbJustificatifs,' ',idComptable,' ',dateModif) FROM fichefrais WHERE idVisiteur='a131' AND mois='202611'")" "VA 668.40 1 k01 $AUJ" "fiche validée : VA, 668,40 €, 1 justificatif, comptable k01, date du jour"
check "$($DB "SELECT SUM(CASE WHEN f.saisieMontant THEN l.montantDepense ELSE ROUND(l.quantite*f.montant,2) END) FROM lignefraisforfait l JOIN fraisforfait f ON f.id=l.idFraisForfait WHERE l.idVisiteur='a131' AND l.mois='202611'") + $($DB "SELECT COALESCE(SUM(montant),0) FROM lignefraishorsforfait WHERE idVisiteur='a131' AND mois='202611' AND refuse=0")" "668.40 + 0.00" "contre-calcul indépendant en SQL : 668,40 + 0"
post $TMP/r_c.txt -d "$F&nbJustificatifs=5" "$B?uc=validerFrais&action=valider"
check "$($DB "SELECT nbJustificatifs FROM fichefrais WHERE idVisiteur='a131' AND mois='202611'")" "1" "seconde validation : refusée"
P=$(get $TMP/r_v.txt "$B?uc=consulterFrais&mois=202611")
has "$P" "668,40" "côté visiteur : montant validé visible"
has "$P" "Dépassement accepté" "  ... avec la décision sur le dépassement des repas"

section "R10 Passage VA puis RB avec mise à jour de la date"
$DB "UPDATE fichefrais SET dateModif='2000-01-01' WHERE idVisiteur='a131' AND mois='202611'"   # pour voir la date changer
P=$(get $TMP/r_c.txt "$B?uc=suivrePaiement"); has "$P" "Villechalane Louis" "fiche listée dans « Mises en paiement »"
post $TMP/r_c.txt -d "csrf=$TC&visiteur=a131&mois=202611" "$B?uc=suivrePaiement&action=rembourser"
check "$($DB "SELECT CONCAT(idEtat,' ',dateModif) FROM fichefrais WHERE idVisiteur='a131' AND mois='202611'")" "RB $AUJ" "VA -> RB, date du jour"
has "$(get $TMP/r_c.txt "$B?uc=suivrePaiement")" "marquée comme remboursée le $AUJ_FR" "message de confirmation"
post $TMP/r_c.txt -d "csrf=$TC&visiteur=a131&mois=$MC" "$B?uc=suivrePaiement&action=rembourser"
check "$($DB "SELECT idEtat FROM fichefrais WHERE idVisiteur='a131' AND mois='$MC'")" "CR" "rembourser une fiche CR : refusé (pas de saut d'état)"
has "$(get $TMP/r_v.txt "$B?uc=consulterFrais&mois=202611")" "Remboursée" "côté visiteur : fiche remboursée"

section "R12 Mots de passe hachés en base, requêtes préparées, sorties échappées"
check "$($DB "SELECT COUNT(*) FROM utilisateur WHERE mdp NOT LIKE '\$2y\$%' OR CHAR_LENGTH(mdp) <> 60")" "0" "tous les mots de passe sont des hachages bcrypt (\$2y\$, 60 caractères)"
check "$($DB "SELECT COUNT(*) FROM utilisateur WHERE mdp IN ('jux7g','compta26')")" "0" "aucun mot de passe en clair"
NQ=$(grep -rnE -- '->(query|exec)\(' app scripts | grep -E '\$_(GET|POST|REQUEST)|\. *\$|"\s*\.\s*\$|\{\$' | wc -l)
check "$NQ" "0" "aucune requête construite avec une variable (query/exec sans paramètre)"
NI=$(grep -rnE -- 'prepare\([^)]*(\$_(GET|POST)|\. *\$[a-z])' app scripts | wc -l)
check "$NI" "0" "aucun prepare() concaténant une donnée"
post $TMP/r_v.txt -d "csrf=$TV&date=$AUJ&libelle=<script>alert(1)</script>&montant=1" "$B?uc=saisirFrais&action=ajouterHorsForfait"
P=$(get $TMP/r_v.txt "$B?uc=saisirFrais")
has "$P" "&lt;script&gt;alert(1)&lt;/script&gt;" "libellé <script> affiché échappé"
hasnt "$P" "<script>alert(1)</script>" "  ... jamais interprété"
P=$(get $TMP/r_c.txt "$B?uc=validerFrais&visiteur=a131&mois=$MC"); hasnt "$P" "<script>alert(1)</script>" "  ... échappé aussi côté comptable"
has "$P" "Repas avec 3 praticiens &lt;b&gt;Cahors&lt;/b&gt;" "commentaire du visiteur échappé côté comptable"
check "$(code $TMP/r_v.txt -d "date=$AUJ&libelle=x&montant=1" "$B?uc=saisirFrais&action=ajouterHorsForfait")" "403" "formulaire sans jeton CSRF : 403"
check "$(code $TMP/r_c.txt "$B?uc=validerFrais&visiteur=a131%27%20OR%20%271%27=%271&mois=202611")" "200" "injection dans l'URL : page normale, paramètre ignoré"

echo; echo "TOTAL : $ok OK, $ko KO"
rm -rf "$TMP"
[ $ko -eq 0 ]
