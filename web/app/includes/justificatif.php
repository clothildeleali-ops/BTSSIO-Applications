<?php
/**
 * Justificatifs de frais (tickets, factures) : contrôle et stockage des fichiers envoyés.
 *
 * Mêmes principes de sécurité que la photo de profil (photo.php) :
 *   1. on vérifie le CONTENU du fichier, pas son extension ni le type annoncé par le navigateur ;
 *   2. une photo de ticket est redessinée avec GD (un code caché ou les données EXIF
 *      comme la position GPS disparaissent) et réduite à 2000 pixels de côté maximum ;
 *      un PDF est gardé tel quel, après vérification de sa signature « %PDF- » ;
 *   3. le fichier est rangé sous un nom choisi par le serveur, dans stockage/justificatifs/,
 *      HORS de public/ : il n'est servi que par le contrôleur c_justificatif.php, qui
 *      vérifie qui le demande.
 */

const JUSTIFICATIF_TAILLE_MAX = 5 * 1024 * 1024;   // 5 Mo par fichier
const JUSTIFICATIF_NB_MAX = 10;                    // fichiers par envoi
const JUSTIFICATIF_COTE_MAX = 2000;                // pixels, pour les photos

/** Dossier de stockage des justificatifs (créé au besoin). */
function dossierJustificatifs(): string
{
    $dossier = __DIR__ . '/../../stockage/justificatifs';
    if (!is_dir($dossier)) {
        mkdir($dossier, 0750, true);
    }
    return $dossier;
}

/**
 * Chemin complet d'un justificatif, ou null si le nom n'a pas la forme attendue
 * (ex : a131_202612_3f9c0b7e21d4a865.jpg). Empêche de lire un autre fichier
 * avec un nom du type "../../config/config.php".
 */
function cheminJustificatif(?string $fichier): ?string
{
    if ($fichier === null || !preg_match('/^[a-z0-9]{1,4}_\d{6}_[0-9a-f]{16}\.(jpg|pdf)$/', $fichier)) {
        return null;
    }
    return dossierJustificatifs() . '/' . $fichier;
}

/** Supprime le fichier d'un justificatif du disque. */
function supprimerFichierJustificatif(?string $fichier): void
{
    $chemin = cheminJustificatif($fichier);
    if ($chemin !== null && is_file($chemin)) {
        unlink($chemin);
    }
}

/**
 * $_FILES['justificatifs'] avec l'attribut "multiple" arrive « à l'envers » :
 * ['name' => [0 => 'a.jpg', 1 => 'b.pdf'], 'tmp_name' => [...], ...].
 * On le remet sous la forme d'une liste de fichiers : [['name' => 'a.jpg', ...], ...].
 */
function listeFichiersEnvoyes(mixed $entree): array
{
    if (!is_array($entree) || !isset($entree['name'])) {
        return [];
    }
    if (!is_array($entree['name'])) {                 // un seul fichier, sans "multiple"
        return [$entree];
    }
    $fichiers = [];
    foreach (array_keys($entree['name']) as $i) {
        if (($entree['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;                                 // champ laissé vide
        }
        $fichier = [];
        foreach (['name', 'type', 'tmp_name', 'error', 'size'] as $cle) {
            $fichier[$cle] = $entree[$cle][$i] ?? null;
        }
        $fichiers[] = $fichier;
    }
    return $fichiers;
}

/** Nom d'origine nettoyé pour l'affichage (sans chemin, 100 caractères max). */
function nomOrigineJustificatif(mixed $nom): string
{
    $nom = basename(str_replace('\\', '/', (string) $nom));
    $nom = preg_replace('/[\x00-\x1F\x7F]/u', '', $nom) ?? '';
    return mb_substr($nom !== '' ? $nom : 'justificatif', 0, 100);
}

/**
 * Contrôle puis enregistre UN justificatif envoyé.
 *
 * @param array  $fichier     un élément de listeFichiersEnvoyes()
 * @param string $idVisiteur  matricule (début du nom de fichier)
 * @param string $mois        AAAAMM
 * @return array  ['fichier' => nom enregistré] ou ['erreur' => message à afficher]
 */
function traiterJustificatif(array $fichier, string $idVisiteur, string $mois): array
{
    $nom = nomOrigineJustificatif($fichier['name'] ?? '');

    // 1. L'envoi s'est-il bien passé ?
    $codeErreur = $fichier['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($codeErreur === UPLOAD_ERR_INI_SIZE || $codeErreur === UPLOAD_ERR_FORM_SIZE
        || ($codeErreur === UPLOAD_ERR_OK && $fichier['size'] > JUSTIFICATIF_TAILLE_MAX)) {
        return ['erreur' => "« $nom » : le fichier ne doit pas dépasser 5 Mo."];
    }
    if ($codeErreur !== UPLOAD_ERR_OK || !is_uploaded_file((string) $fichier['tmp_name'])) {
        return ['erreur' => "« $nom » : l'envoi a échoué. Réessayez."];
    }
    $temporaire = $fichier['tmp_name'];
    $base = $idVisiteur . '_' . $mois . '_' . bin2hex(random_bytes(8));

    // 2a. PDF : on reconnaît sa signature dans les premiers octets
    if (file_get_contents($temporaire, false, null, 0, 5) === '%PDF-') {
        $nomFinal = $base . '.pdf';
        if (!move_uploaded_file($temporaire, dossierJustificatifs() . '/' . $nomFinal)) {
            return ['erreur' => "« $nom » : le fichier n'a pas pu être enregistré sur le serveur."];
        }
        return ['fichier' => $nomFinal];
    }

    // 2b. Sinon, ce doit être une image JPEG, PNG ou WebP
    $infos = @getimagesize($temporaire);
    $formats = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];
    if ($infos === false || !in_array($infos[2], $formats, true)) {
        return ['erreur' => "« $nom » : format non accepté. Envoyez une photo (JPEG, PNG, WebP) ou un PDF."];
    }
    if ($infos[0] * $infos[1] > 40_000_000) {
        return ['erreur' => "« $nom » : l'image est trop grande (40 millions de pixels maximum)."];
    }
    if (!function_exists('imagecreatetruecolor')) {
        return ['erreur' => 'Le serveur ne peut pas traiter les images (extension GD de PHP absente).'];
    }

    $source = match ($infos[2]) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($temporaire),
        IMAGETYPE_PNG  => @imagecreatefrompng($temporaire),
        IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($temporaire) : false,
    };
    if ($source === false) {
        return ['erreur' => "« $nom » : cette image est illisible ou abîmée."];
    }

    // Photo prise au téléphone : on la remet dans le bon sens (données EXIF)
    if ($infos[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $exif = @exif_read_data($temporaire);
        $angle = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 1] ?? 0;
        if ($angle !== 0) {
            $source = imagerotate($source, $angle, 0);
        }
    }

    // 3. Réduction (sans déformer) puis enregistrement en JPEG
    $largeur = imagesx($source);
    $hauteur = imagesy($source);
    $ratio = min(1, JUSTIFICATIF_COTE_MAX / max($largeur, $hauteur));
    $nouvelleLargeur = max(1, (int) round($largeur * $ratio));
    $nouvelleHauteur = max(1, (int) round($hauteur * $ratio));
    $image = imagecreatetruecolor($nouvelleLargeur, $nouvelleHauteur);
    imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));   // fond blanc sous un PNG transparent
    imagecopyresampled($image, $source, 0, 0, 0, 0, $nouvelleLargeur, $nouvelleHauteur, $largeur, $hauteur);

    $nomFinal = $base . '.jpg';
    if (!imagejpeg($image, dossierJustificatifs() . '/' . $nomFinal, 85)) {
        return ['erreur' => "« $nom » : le fichier n'a pas pu être enregistré sur le serveur."];
    }
    return ['fichier' => $nomFinal];
}
