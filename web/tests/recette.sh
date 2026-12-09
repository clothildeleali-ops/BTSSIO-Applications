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
post $TMP/r_v.txt -d "csrf=$TV&quantites[ETP]=2&quantites[NUI]=1&quantites[REP]=3&quantites[KM]=120" "$B?uc=saisirFrais&action=majForfait"
check "$($DB "SELECT CONCAT(idEtat,' ',dateModif) FROM fichefrais WHERE idVisiteur='a131' AND mois='$MC'")" "CR $AUJ" "fiche $MC créée en CR, datée du jour"
check "$($DB "SELECT COUNT(*) FROM lignefraisforfait WHERE idVisiteur='a131' AND mois='$MC'")" "4" "une ligne par forfait (4)"
check "$($DB "SELECT CONCAT(idEtat,' ',dateModif) FROM fichefrais WHERE idVisiteur='a131' AND mois='202611'")" "CL $AUJ" "fiche 202611 clôturée (RG7), date mise à jour (RG11)"
P=$(get $TMP/r_v.txt "$B?uc=saisirFrais"); has "$P" "Les quantités ont été enregistrées." "message de confirmation"

section "R4 Contrôles de saisie des forfaits et hors forfait avec les messages attendus"
P=$(curl -s -b $TMP/r_v.txt -d "csrf=$TV&quantites[ETP]=abc&quantites[NUI]=-1&quantites[REP]=2.5&quantites[KM]=1" "$B?uc=saisirFrais&action=majForfait")
check "$(echo "$P" | grep -c 'Valeur numérique attendue')" "3" "quantités abc, -1, 2.5 : 3 × « Valeur numérique attendue »"
check "$($DB "SELECT quantite FROM lignefraisforfait WHERE idVisiteur='a131' AND mois='$MC' AND idFraisForfait='ETP'")" "2" "  ... rien enregistré"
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

section "R6 Fiche clôturée non modifiable par le visiteur"
P=$(get $TMP/r_v.txt "$B?uc=consulterFrais&mois=202611")
has "$P" "Saisie clôturée" "fiche de novembre affichée à l'état clôturé"
hasnt "$P" "Modifier</a>" "pas de bouton Modifier sur la fiche clôturée"
# Simulation : la fiche du mois courant passe en CL (comme le ferait le script le mois suivant)
$DB "UPDATE fichefrais SET idEtat='CL' WHERE idVisiteur='a131' AND mois='$MC'"
P=$(get $TMP/r_v.txt "$B?uc=saisirFrais"); has "$P" "disabled" "page de saisie : champs désactivés"
post $TMP/r_v.txt -d "csrf=$TV&quantites[ETP]=9&quantites[NUI]=1&quantites[REP]=3&quantites[KM]=120" "$B?uc=saisirFrais&action=majForfait"
has "$(get $TMP/r_v.txt "$B?uc=saisirFrais")" "Cette fiche est clôturée : elle ne peut plus être modifiée." "envoi forcé du formulaire : refusé avec message"
check "$($DB "SELECT quantite FROM lignefraisforfait WHERE idVisiteur='a131' AND mois='$MC' AND idFraisForfait='ETP'")" "2" "  ... quantité inchangée"
$DB "UPDATE fichefrais SET idEtat='CR' WHERE idVisiteur='a131' AND mois='$MC'"

section "R7 Consultation d'une fiche passée avec état, date et montant"
P=$(get $TMP/r_v.txt "$B?uc=consulterFrais&mois=202610")
has "$P" "Validée et mise en paiement" "état de la fiche d'octobre"
has "$P" "13/11/2026" "date du dernier changement d'état"
has "$P" "988,60" "montant validé 1 988,60 €"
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
post $TMP/r_c.txt -d "$F&quantites[ETP]=10&quantites[NUI]=3&quantites[REP]=8&quantites[KM]=350" "$B?uc=validerFrais&action=majForfait"
check "$($DB "SELECT quantite FROM lignefraisforfait WHERE idVisiteur='a131' AND mois='202611' AND idFraisForfait='ETP'")" "10" "correction ETP 9 -> 10 enregistrée"
SALLE=$($DB "SELECT id FROM lignefraishorsforfait WHERE libelle LIKE 'Location salle%'")
post $TMP/r_c.txt -d "$F&idLigne=$SALLE" "$B?uc=validerFrais&action=refuserHorsForfait"
check "$($DB "SELECT refuse FROM lignefraishorsforfait WHERE id=$SALLE")" "1" "« Location salle » refusée : ligne conservée, marquée refusée (RG4)"
P=$(get $TMP/r_c.txt "$B?uc=validerFrais&visiteur=a131&mois=202611"); has "$P" "badge-refuse" "  ... affichée barrée avec le badge « Refusé »"
# Report sur un mois sans fiche : a17 n'a pas de fiche en décembre
PEAGE=$($DB "SELECT id FROM lignefraishorsforfait WHERE idVisiteur='a17'")
check "$($DB "SELECT COUNT(*) FROM fichefrais WHERE idVisiteur='a17' AND mois='$MC'")" "0" "a17 n'a pas de fiche en décembre"
post $TMP/r_c.txt -d "csrf=$TC&visiteur=a17&mois=202611&idLigne=$PEAGE" "$B?uc=validerFrais&action=reporterHorsForfait"
check "$($DB "SELECT CONCAT(f.idEtat,' ',(SELECT COUNT(*) FROM lignefraisforfait l WHERE l.idVisiteur='a17' AND l.mois='$MC')) FROM fichefrais f WHERE idVisiteur='a17' AND mois='$MC'")" "CR 4" "report : fiche $MC de a17 créée (CR, 4 forfaits)"
check "$($DB "SELECT mois FROM lignefraishorsforfait WHERE id=$PEAGE")" "$MC" "  ... « Péage » rattaché à décembre"
TAXI=$($DB "SELECT id FROM lignefraishorsforfait WHERE libelle LIKE 'Taxi%'")
post $TMP/r_c.txt -d "$F&idLigne=$TAXI" "$B?uc=validerFrais&action=reporterHorsForfait"
check "$($DB "SELECT mois FROM lignefraishorsforfait WHERE id=$TAXI")" "$MC" "report de « Taxi » vers la fiche de décembre existante de a131"

section "R9 Montant validé conforme à RG12"
post $TMP/r_c.txt -d "$F&nbJustificatifs=1" "$B?uc=validerFrais&action=valider"
# 10×110 + 3×80 + 8×25 + 350×0,62 = 1100 + 240 + 200 + 217 = 1757 ; salle refusée, taxi reporté
check "$($DB "SELECT CONCAT(idEtat,' ',montantValide,' ',nbJustificatifs,' ',idComptable,' ',dateModif) FROM fichefrais WHERE idVisiteur='a131' AND mois='202611'")" "VA 1757.00 1 k01 $AUJ" "fiche validée : VA, 1 757,00 €, 1 justificatif, comptable k01, date du jour"
check "$($DB "SELECT ROUND(SUM(l.quantite*f.montant),2) FROM lignefraisforfait l JOIN fraisforfait f ON f.id=l.idFraisForfait WHERE l.idVisiteur='a131' AND l.mois='202611'") + $($DB "SELECT COALESCE(SUM(montant),0) FROM lignefraishorsforfait WHERE idVisiteur='a131' AND mois='202611' AND refuse=0")" "1757.00 + 0.00" "contre-calcul indépendant en SQL : 1757,00 + 0"
post $TMP/r_c.txt -d "$F&nbJustificatifs=5" "$B?uc=validerFrais&action=valider"
check "$($DB "SELECT nbJustificatifs FROM fichefrais WHERE idVisiteur='a131' AND mois='202611'")" "1" "seconde validation : refusée"
has "$(get $TMP/r_v.txt "$B?uc=consulterFrais&mois=202611")" "757,00" "côté visiteur : montant validé visible"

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
check "$(code $TMP/r_v.txt -d "date=$AUJ&libelle=x&montant=1" "$B?uc=saisirFrais&action=ajouterHorsForfait")" "403" "formulaire sans jeton CSRF : 403"
check "$(code $TMP/r_c.txt "$B?uc=validerFrais&visiteur=a131%27%20OR%20%271%27=%271&mois=202611")" "200" "injection dans l'URL : page normale, paramètre ignoré"

echo; echo "TOTAL : $ok OK, $ko KO"
rm -rf "$TMP"
[ $ko -eq 0 ]
