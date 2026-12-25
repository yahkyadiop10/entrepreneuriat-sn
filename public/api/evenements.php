<?php
/**
 * Événements visibles aujourd'hui, pour l'accueil : { cartes: [...], popup: {...} | null }.
 * En cas de panne de la base, seul le premier événement (livré avec le site) s'affiche, jusqu'à sa date de fin,
 * et « panne » donne un code court pour le diagnostic.
 */

declare(strict_types=1);

ini_set('display_errors', '0');

require __DIR__ . '/_evenements.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex');

$en = ($_GET['langue'] ?? 'fr') === 'en';

function ev_public(array $e, bool $en): array
{
    $i = $en ? 1 : 0;
    // Pas de traduction : le français s'affiche, et la page l'annonce aux lecteurs d'écran.
    $texte = fn(string $c) => $en && $e[$c . '_en'] !== '' ? $e[$c . '_en'] : $e[$c . '_fr'];
    return [
        'id' => (int)$e['id'],
        'langue' => $en && $e['titre_en'] !== '' && $e['texte_en'] !== '' ? 'en' : 'fr',
        'type' => (EV_TYPES[$e['type']] ?? EV_TYPES['evenement'])[$i],
        'titre' => $texte('titre'),
        'texte' => $texte('texte'),
        'organisateur' => $e['organisateur'],
        'image' => $e['image'] !== '' ? EV_ADRESSE_IMAGES . $e['image'] : null,
        'largeur' => (int)$e['image_largeur'],
        'hauteur' => (int)$e['image_hauteur'],
        'alt' => $texte('alt'),
        'debut' => $e['debut'],
        'fin' => $e['fin'],
        // Sans date de fin, un programme « commence le », alors qu'une conférence a lieu ce jour-là.
        'commence' => $e['fin'] === null && in_array($e['type'], ['programme', 'formation', 'initiative'], true),
        'limite' => $e['limite'],
        'lien' => $e['lien'],
        'bouton' => (EV_BOUTONS[$e['bouton']] ?? EV_BOUTONS['decouvrir'])[$i],
        'lienInfo' => $e['lien_info'] !== '' ? $e['lien_info'] : null,
        'sponsorise' => $e['formule'] === 'payant',
    ];
}

$reponse = ['cartes' => [], 'popup' => null];
try {
    $pdo = ev_base(is_file(__DIR__ . '/_config.php') ? require __DIR__ . '/_config.php' : []);
    $tous = ev_tous($pdo);
    $jour = ev_jour();
    foreach ($tous as $e) {
        if ($e['en_cartes'] && ev_etat($e, $jour) === 'en_ligne') $reponse['cartes'][] = ev_public($e, $en);
    }
    $popup = ev_popup_actif($pdo) ? ev_popup($tous, $jour) : null;
    if ($popup) $reponse['popup'] = ev_public($popup, $en);
    header('Cache-Control: public, max-age=60');
} catch (Throwable $e) {
    error_log('[evenements] ' . $e->getMessage());
    header('Cache-Control: no-store');
    $secours = ['id' => 1] + ev_donnees_premier();
    $visible = ev_etat($secours, ev_jour()) === 'en_ligne' ? ev_public($secours, $en) : null;
    $reponse = ['cartes' => $visible ? [$visible] : [], 'popup' => $visible, 'panne' => ev_code_panne($e)];
}
echo json_encode($reponse, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
