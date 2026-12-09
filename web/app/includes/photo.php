<?php
/**
 * Photo de profil : contrôle, recadrage et stockage des images envoyées.
 *
 * Principe de sécurité : un fichier envoyé par un utilisateur n'est JAMAIS gardé tel quel.
 *   1. on vérifie qu'il s'agit vraiment d'une image (getimagesize lit son contenu,
 *      l'extension et le type annoncés par le navigateur ne prouvent rien) ;
 *   2. on la redessine avec GD dans une nouvelle image JPEG 256 × 256 : un code caché
 *      dans le fichier d'origine (ou ses métadonnées EXIF, ex. position GPS) disparaît ;
 *   3. on l'enregistre sous un nom choisi par le serveur, dans stockage/photos/,
 *      HORS de public/ : aucune URL ne mène directement au fichier.
 * Elle est ensuite servie par le contrôleur c_photo.php, réservé aux utilisateurs connectés.
 */

const PHOTO_TAILLE_MAX = 2 * 1024 * 1024;   // 2 Mo
const PHOTO_COTE = 256;                      // photo enregistrée : carré de 256 px

/**
 * Taille maximale d'un envoi acceptée par PHP (post_max_size du php.ini), en octets.
 * '8M' => 8388608. Au-delà, PHP ignore tout le formulaire.
 */
function tailleMaxPost(): int
{
    $valeur = trim((string) ini_get('post_max_size'));
    $nombre = (int) $valeur;
    return match (strtoupper(substr($valeur, -1))) {
        'G'     => $nombre * 1024 ** 3,
        'M'     => $nombre * 1024 ** 2,
        'K'     => $nombre * 1024,
        default => $nombre,
    } ?: PHP_INT_MAX;   // 0 = pas de limite
}

/** Dossier de stockage des photos (créé au besoin). */
function dossierPhotos(): string
{
    $dossier = __DIR__ . '/../../stockage/photos';
    if (!is_dir($dossier)) {
        mkdir($dossier, 0750, true);
    }
    return $dossier;
}

/**
 * Chemin complet d'une photo, ou null si le nom n'a pas la forme attendue.
 * Le nom vient de la base, mais on le vérifie quand même : impossible de lire
 * un autre fichier avec un nom du type "../../config/config.php".
 */
function cheminPhoto(?string $fichier): ?string
{
    if ($fichier === null || !preg_match('/^[a-z0-9]{1,4}_[0-9a-f]{16}\.jpg$/', $fichier)) {
        return null;
    }
    return dossierPhotos() . '/' . $fichier;
}

/**
 * true si la photo peut être affichée : nom valide ET fichier présent sur le disque.
 * (La base peut citer un fichier absent, par exemple après copie de la base sur un autre
 * poste : les photos ne sont pas dans le dépôt Git.) Sinon, on affiche les initiales.
 */
function photoDisponible(?string $fichier): bool
{
    $chemin = cheminPhoto($fichier);
    return $chemin !== null && is_file($chemin);
}

/**
 * HTML de l'avatar d'un utilisateur : sa photo si elle est disponible, sinon ses initiales.
 * Utilisé par le menu, la page « Mon profil » et la liste des utilisateurs (admin).
 *
 * @param string $classe  classes CSS en plus de "avatar" (ex : 'avatar-grand', 'avatar-liste')
 */
function avatar(string $idUtilisateur, string $prenom, string $nom, ?string $photo, string $classe = ''): string
{
    $classes = trim('avatar ' . $classe);
    if (photoDisponible($photo)) {
        // v = nom du fichier : quand la photo change, l'URL change et le navigateur la recharge
        $src = url('photo', '', ['id' => $idUtilisateur, 'v' => $photo]);
        return '<img class="' . e($classes) . '" src="' . e($src) . '" alt="Photo de ' . e($prenom . ' ' . $nom) . '">';
    }
    return '<span class="' . e($classes) . '" aria-hidden="true">'
         . e(mb_strtoupper(mb_substr($prenom, 0, 1) . mb_substr($nom, 0, 1))) . '</span>';
}

/** Supprime le fichier d'une photo (ancienne photo remplacée ou supprimée). */
function supprimerFichierPhoto(?string $fichier): void
{
    $chemin = cheminPhoto($fichier);
    if ($chemin !== null && is_file($chemin)) {
        unlink($chemin);
    }
}

/**
 * Contrôle puis enregistre la photo envoyée par le formulaire.
 *
 * @param array  $fichier        l'entrée $_FILES['photo']
 * @param string $idUtilisateur  matricule, utilisé comme début du nom de fichier
 * @return array  ['fichier' => nom enregistré] ou ['erreur' => message à afficher]
 */
function traiterPhotoProfil(array $fichier, string $idUtilisateur): array
{
    // 1. L'envoi s'est-il bien passé ?
    $codeErreur = $fichier['error'] ?? UPLOAD_ERR_NO_FILE;
    if (is_array($codeErreur)) {                         // plusieurs fichiers envoyés à la main
        return ['erreur' => 'Envoyez une seule photo.'];
    }
    switch ($codeErreur) {
        case UPLOAD_ERR_OK:
            break;
        case UPLOAD_ERR_NO_FILE:
            return ['erreur' => 'Choisissez une photo.'];
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return ['erreur' => 'La photo ne doit pas dépasser 2 Mo.'];
        default:
            return ['erreur' => 'L\'envoi de la photo a échoué. Réessayez.'];
    }
    if ($fichier['size'] > PHOTO_TAILLE_MAX) {
        return ['erreur' => 'La photo ne doit pas dépasser 2 Mo.'];
    }
    // is_uploaded_file : le fichier vient bien de l'envoi du formulaire (pas d'un chemin inventé)
    if (!is_uploaded_file($fichier['tmp_name'])) {
        return ['erreur' => 'L\'envoi de la photo a échoué. Réessayez.'];
    }

    // 2. Est-ce vraiment une image, d'un format accepté ?
    $infos = @getimagesize($fichier['tmp_name']);
    $formats = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];
    if ($infos === false || !in_array($infos[2], $formats, true)) {
        return ['erreur' => 'Format non accepté : choisissez une image JPEG, PNG ou WebP.'];
    }
    [$largeur, $hauteur] = $infos;
    if ($largeur < 64 || $hauteur < 64) {
        return ['erreur' => 'La photo est trop petite (64 × 64 pixels minimum).'];
    }
    // Une image de quelques Ko peut annoncer 50 000 × 50 000 pixels et saturer la mémoire du serveur
    if ($largeur * $hauteur > 40_000_000) {
        return ['erreur' => 'La photo est trop grande (40 millions de pixels maximum).'];
    }

    if (!function_exists('imagecreatetruecolor')) {
        return ['erreur' => 'Le serveur ne peut pas traiter les images (extension GD de PHP absente).'];
    }

    // 3. Lecture de l'image avec GD
    $source = match ($infos[2]) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($fichier['tmp_name']),
        IMAGETYPE_PNG  => @imagecreatefrompng($fichier['tmp_name']),
        IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($fichier['tmp_name']) : false,
    };
    if ($source === false) {
        return ['erreur' => 'Cette image est illisible ou abîmée.'];
    }

    // Photo de téléphone : l'appareil enregistre l'image couchée et indique le sens dans les données EXIF
    if ($infos[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $exif = @exif_read_data($fichier['tmp_name']);
        $angle = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 1] ?? 0;
        if ($angle !== 0) {
            $source = imagerotate($source, $angle, 0);
        }
    }

    // 4. Recadrage carré au centre, puis réduction à 256 × 256
    $largeur = imagesx($source);
    $hauteur = imagesy($source);
    $cote = min($largeur, $hauteur);
    $photo = imagecreatetruecolor(PHOTO_COTE, PHOTO_COTE);
    imagefill($photo, 0, 0, imagecolorallocate($photo, 255, 255, 255));   // fond blanc sous un PNG transparent
    imagecopyresampled(
        $photo, $source,
        0, 0, intdiv($largeur - $cote, 2), intdiv($hauteur - $cote, 2),
        PHOTO_COTE, PHOTO_COTE, $cote, $cote
    );

    // 5. Enregistrement en JPEG, sous un nom imprévisible choisi par le serveur
    $nom = $idUtilisateur . '_' . bin2hex(random_bytes(8)) . '.jpg';
    if (!imagejpeg($photo, dossierPhotos() . '/' . $nom, 85)) {
        return ['erreur' => 'La photo n\'a pas pu être enregistrée sur le serveur.'];
    }
    return ['fichier' => $nom];
}
