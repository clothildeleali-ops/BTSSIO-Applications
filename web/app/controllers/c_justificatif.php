<?php
/**
 * Contrôleur "justificatif" — envoie au navigateur un justificatif déposé (photo ou PDF).
 * Accessible aux utilisateurs connectés (vérifié dans public/index.php).
 *
 *   ?uc=justificatif&id=12
 *   - un visiteur ne peut ouvrir que SES justificatifs ;
 *   - le comptable et l'administrateur peuvent ouvrir tous les justificatifs (validation) ;
 *   - tout autre cas : 404 (on ne dit pas si le justificatif existe).
 *
 * Les fichiers sont rangés hors de public/ : c'est ce contrôleur qui les lit et les envoie.
 */

$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT);
$justificatif = $id !== false ? getJustificatif($id) : false;

$autorise = $justificatif !== false
    && ($justificatif['idVisiteur'] === $_SESSION['idUtilisateur'] || aAccesComptabilite());
$chemin = $autorise ? cheminJustificatif($justificatif['fichier']) : null;

if ($chemin === null || !is_file($chemin)) {
    afficherErreur(404, 'Ce justificatif est introuvable.');
}

$estPdf = str_ends_with($justificatif['fichier'], '.pdf');
// Nom proposé à l'enregistrement : celui d'origine, avec la bonne extension
$nomTelechargement = pathinfo($justificatif['nomOrigine'], PATHINFO_FILENAME) . ($estPdf ? '.pdf' : '.jpg');

header('Content-Type: ' . ($estPdf ? 'application/pdf' : 'image/jpeg'));
header('Content-Length: ' . filesize($chemin));
// inline : affiché dans le navigateur ; filename* : nom avec accents encodé (RFC 6266)
header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($nomTelechargement));
header('X-Content-Type-Options: nosniff');               // le navigateur ne devine pas un autre type
header("Content-Security-Policy: sandbox; default-src 'none'; img-src 'self'; style-src 'unsafe-inline'"); // un PDF piégé ne peut exécuter aucun script
header('Cache-Control: private, no-store');              // document personnel : jamais gardé en cache
readfile($chemin);
exit;
