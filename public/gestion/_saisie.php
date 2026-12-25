<?php
/** Lecture et vérification du formulaire d'événement, import de l'affiche. */

declare(strict_types=1);

const IMAGE_POIDS_MAX = 8 * 1024 * 1024;
const IMAGE_PIXELS_MAX = 24_000_000;
const IMAGE_COTE = 1200;

function saisie_texte(string $nom): string
{
    $v = $_POST[$nom] ?? '';
    if (!is_string($v)) return '';
    return trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\P{C}\n\t]/u', '', $v) ?? '') ?? '');
}

/** @return array{0: array, 1: array<string,string>} événement et erreurs par champ */
function saisie_evenement(): array
{
    $err = [];
    $e = [];
    foreach (['titre_fr' => [120, 'le titre'], 'texte_fr' => [400, 'la présentation'], 'organisateur' => [120, "l'organisateur"],
        'titre_en' => [120, null], 'texte_en' => [400, null], 'alt_fr' => [200, null], 'alt_en' => [200, null]] as $c => [$max, $requis]) {
        $e[$c] = saisie_texte($c);
        if ($requis && $e[$c] === '') $err[$c] = "Indiquez $requis.";
        elseif (mb_strlen($e[$c]) > $max) $err[$c] = "$max caractères au maximum.";
    }
    foreach (['lien' => true, 'lien_info' => false] as $c => $requis) {
        $e[$c] = saisie_texte($c);
        if ($e[$c] === '' && !$requis) continue;
        // http ou https uniquement : un lien « javascript: » s'exécuterait chez le visiteur.
        if (!filter_var($e[$c], FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $e[$c]) || strlen($e[$c]) > 500) {
            $err[$c] = 'Indiquez une adresse complète, qui commence par https://';
        }
    }
    foreach (['debut', 'fin', 'limite', 'visible_du', 'visible_au', 'popup_du', 'popup_au'] as $c) {
        $v = saisie_texte($c);
        $e[$c] = $v === '' ? null : $v;
        if ($v === '') continue;
        $d = DateTime::createFromFormat('!Y-m-d', $v);
        if (!$d || $d->format('Y-m-d') !== $v) { $err[$c] = 'Date invalide.'; $e[$c] = null; }
    }
    if ($e['debut'] === null) $err['debut'] ??= 'Indiquez la date de début.';
    foreach ([['debut', 'fin'], ['visible_du', 'visible_au'], ['popup_du', 'popup_au']] as [$a, $b]) {
        if ($e[$a] !== null && $e[$b] !== null && $e[$b] < $e[$a]) $err[$b] ??= 'Cette date doit venir après la première.';
    }
    $e['type'] = isset(EV_TYPES[saisie_texte('type')]) ? saisie_texte('type') : 'evenement';
    $e['bouton'] = isset(EV_BOUTONS[saisie_texte('bouton')]) ? saisie_texte('bouton') : 'decouvrir';
    $e['formule'] = ($_POST['formule'] ?? '') === 'payant' ? 'payant' : 'gratuit';
    foreach (['en_cartes', 'en_popup', 'phare', 'actif'] as $c) $e[$c] = isset($_POST[$c]) ? 1 : 0;
    if ($e['phare']) $e['en_popup'] = 1; // le phare est l'événement du popup
    if (!$e['en_cartes'] && !$e['en_popup']) $err['en_cartes'] = 'Choisissez au moins un emplacement.';
    return [$e, $err];
}

/**
 * Vérifie puis recopie l'affiche en WebP de 1200 px au plus. La recopie élimine tout contenu caché dans le fichier.
 * @return array{image:string,image_largeur:int,image_hauteur:int}|string|null  null : aucun fichier ; texte : erreur
 */
function saisie_image(): array|string|null
{
    $f = $_FILES['affiche'] ?? null;
    if (!$f || !is_int($f['error'] ?? null) || $f['error'] === UPLOAD_ERR_NO_FILE) return null;
    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $f['size'] > IMAGE_POIDS_MAX) return 'Image trop lourde (8 Mo au maximum).';
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) return "L'image n'est pas arrivée. Réessayez.";
    $infos = @getimagesize($f['tmp_name']);
    $lire = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_WEBP => 'imagecreatefromwebp'][$infos[2] ?? 0] ?? null;
    if (!$lire) return 'Choisissez une image JPG, PNG ou WebP.';
    [$l, $h] = $infos;
    if ($l < 300 || $h < 200) return 'Image trop petite (300 × 200 pixels au minimum).';
    if ($l * $h > IMAGE_PIXELS_MAX) return 'Image trop grande. Réduisez-la avant de l\'importer.';
    if (!function_exists($lire) || !function_exists('imagewebp')) return "Le serveur ne sait pas traiter ce format d'image (extension GD de PHP).";
    @ini_set('memory_limit', '256M');
    $src = @$lire($f['tmp_name']);
    if (!$src) return "Cette image n'a pas pu être lue.";
    if ($infos[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $angle = [3 => 180, 6 => -90, 8 => 90][@exif_read_data($f['tmp_name'])['Orientation'] ?? 0] ?? 0;
        if ($angle) { $src = imagerotate($src, $angle, 0); $l = imagesx($src); $h = imagesy($src); }
    }
    $ratio = min(1, IMAGE_COTE / max($l, $h));
    $nl = max(1, (int)round($l * $ratio));
    $nh = max(1, (int)round($h * $ratio));
    $dst = imagecreatetruecolor($nl, $nh);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255)); // fond blanc sous les PNG transparents
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nl, $nh, $l, $h);
    if (!is_dir(EV_DOSSIER_IMAGES)) @mkdir(EV_DOSSIER_IMAGES, 0755, true);
    $nom = 'ev-' . bin2hex(random_bytes(8)) . '.webp';
    if (!@imagewebp($dst, EV_DOSSIER_IMAGES . '/' . $nom, 80)) return "L'image n'a pas pu être enregistrée sur le serveur.";
    @chmod(EV_DOSSIER_IMAGES . '/' . $nom, 0644);
    return ['image' => $nom, 'image_largeur' => $nl, 'image_hauteur' => $nh];
}

/** Efface une affiche importée. Celles livrées avec le site (autre forme de nom) restent en place. */
function saisie_effacer_image(string $nom): void
{
    if (preg_match('/^ev-[0-9a-f]{16}\.webp$/', $nom)) @unlink(EV_DOSSIER_IMAGES . '/' . $nom);
}
