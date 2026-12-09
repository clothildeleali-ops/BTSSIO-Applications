<?php
/**
 * Contrôleur "photo" — envoie au navigateur une photo de profil.
 * Accessible à tous les utilisateurs connectés (vérifié dans public/index.php).
 *
 *   ?uc=photo&id=a131&v=...
 *   - chacun peut obtenir SA propre photo ;
 *   - seul l'administrateur peut obtenir celle d'un autre (liste des utilisateurs) ;
 *   - tout autre cas : 403.
 *
 * Les photos sont rangées hors de public/ : c'est ce contrôleur qui les lit et les envoie.
 * Le paramètre v (nom du fichier) ne sert qu'à forcer le navigateur à recharger l'image
 * quand elle change : le fichier envoyé est toujours celui indiqué par la BASE.
 */

$idDemande = $_GET['id'] ?? $_SESSION['idUtilisateur'];
if (!is_string($idDemande)) {
    http_response_code(404);
    exit;
}
if ($idDemande !== $_SESSION['idUtilisateur'] && !estAdmin()) {
    http_response_code(403);
    exit;
}

$chemin = cheminPhoto(getPhotoUtilisateur($idDemande));

if ($chemin === null || !is_file($chemin)) {
    http_response_code(404);
    exit;
}

header('Content-Type: image/jpeg');                // toujours du JPEG : c'est nous qui l'avons créé
header('Content-Length: ' . filesize($chemin));
header('X-Content-Type-Options: nosniff');         // le navigateur ne devine pas un autre type
header('Cache-Control: private, max-age=86400');   // gardé en cache un jour, jamais par un proxy partagé
readfile($chemin);
exit;
