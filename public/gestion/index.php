<?php
/**
 * Page de gestion de l'espace « À ne pas manquer » (https://entrepreneuriat.sn/gestion/).
 * Mode d'emploi : docs/evenements.md.
 */

declare(strict_types=1);

ini_set('display_errors', '0');

require __DIR__ . '/../api/_evenements.php';
require __DIR__ . '/_acces.php';
require __DIR__ . '/_saisie.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; script-src 'self'; img-src 'self' blob:; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
header('X-Frame-Options: DENY');

$CONFIG = is_file(__DIR__ . '/../api/_config.php') ? require __DIR__ . '/../api/_config.php' : [];
$EMPREINTE = (string)($CONFIG['gestion'] ?? '');
acces_ouvrir();

function version(string $f): string
{
    return $f . '?v=' . filemtime(__DIR__ . '/' . $f); // les css et js sont gardés un an par le navigateur
}

function page(string $titre, string $corps, bool $menu = true): never
{
    $flash = $_SESSION['flash'] ?? '';
    unset($_SESSION['flash']);
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex"><title>' . h($titre) . ' · Gestion</title><link rel="icon" href="/favicon.svg" type="image/svg+xml">'
        . '<link rel="stylesheet" href="' . version('gestion.css') . '"><script src="' . version('gestion.js') . '" defer></script></head><body>'
        . '<header class="tete"><a href="/gestion/"><img src="/logos/es-logo-horizontal-couleur.svg" alt="Entrepreneuriat Sénégal" height="40"></a>'
        . ($menu ? '<nav><a href="/">Voir le site</a><form method="post">' . jeton() . '<button class="lien" name="action" value="sortir">Se déconnecter</button></form></nav>' : '')
        . '</header><main>' . ($flash !== '' ? '<p class="note note--ok" role="status">' . h($flash) . '</p>' : '')
        . '<h1>' . h($titre) . '</h1>' . $corps . '</main></body></html>';
    exit;
}

function jeton(): string
{
    return '<input type="hidden" name="jeton" value="' . h($_SESSION['jeton']) . '">';
}

function retour(string $message = ''): never
{
    if ($message !== '') $_SESSION['flash'] = $message;
    header('Location: /gestion/', true, 303);
    exit;
}

function date_fr(?string $d): string
{
    return $d ? (new DateTime($d))->format('d/m/Y') : '';
}

/* ---------- Connexion ---------- */

$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$tropLourd = $post && !$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;

function page_connexion(string $erreur = '', int $statut = 200): never
{
    http_response_code($statut);
    page('Connexion', '<form method="post" class="boite">' . jeton()
        . ($erreur !== '' ? '<p class="note note--erreur" role="alert">' . h($erreur) . '</p>' : '')
        . '<label for="mdp">Mot de passe</label><input id="mdp" type="password" name="mot_de_passe" autocomplete="current-password" required autofocus>'
        . '<button class="bouton" name="action" value="entrer">Entrer</button></form>', false);
}

if ($EMPREINTE === '') {
    http_response_code(503);
    page('Page de gestion', '<p class="note">La page n\'est pas encore ouverte : le mot de passe doit être saisi dans GitHub (secret GESTION_MOT_DE_PASSE, 12 caractères au minimum), puis le site remis en ligne.</p>', false);
}

if (!acces_connecte($EMPREINTE)) {
    if (!$post || ($_POST['action'] ?? '') !== 'entrer') page_connexion($post ? 'Votre session a expiré. Reconnectez-vous.' : '');
    if (!acces_jeton_valide()) page_connexion('La page a expiré. Réessayez.', 403);
    $sel = (string)($CONFIG['sel'] ?? 'es');
    if (!acces_essai($sel)) page_connexion('Trop d\'essais. Réessayez dans 15 minutes.', 429);
    $mdp = $_POST['mot_de_passe'] ?? '';
    if (!is_string($mdp) || strlen($mdp) > 200 || !acces_verifier($mdp, $EMPREINTE)) page_connexion('Mot de passe incorrect.', 401);
    acces_essai($sel, true);
    if (session_status() !== PHP_SESSION_ACTIVE) acces_session();
    session_regenerate_id(true);
    $_SESSION = ['jeton' => bin2hex(random_bytes(32)), 'acces' => ['cle' => hash('sha256', $EMPREINTE), 'debut' => time(), 'vu' => time()]];
    retour();
}

/* ---------- Une fois connecté ---------- */

try {
    $pdo = ev_base($CONFIG);
} catch (Throwable $e) {
    error_log('[gestion] ' . $e->getMessage());
    http_response_code(503);
    page('Base indisponible', '<p class="note note--erreur">La base de données ne répond pas. Réessayez dans quelques minutes. Si cela continue, vérifiez les secrets MYSQL_ dans GitHub. Code : ' . h(ev_code_panne($e)) . '.</p>');
}

function trouver(PDO $pdo, mixed $id): array
{
    $r = $pdo->prepare('select * from evenements where id = ?');
    $r->execute([is_string($id) ? (int)$id : 0]);
    return $r->fetch() ?: retour('Cet événement n\'existe plus.');
}

$erreurs = [];
$e = null;

if ($tropLourd) retour('Envoi trop lourd pour le serveur : rien n\'a été enregistré. Choisissez une image plus légère.');

if ($post) {
    if (!acces_jeton_valide()) retour('La page avait expiré, rien n\'a été modifié. Recommencez.');
    switch ($_POST['action'] ?? '') {
        case 'sortir':
            $_SESSION = [];
            session_destroy();
            setcookie(session_name(), '', ['expires' => 1, 'path' => '/gestion/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
            retour();
        case 'popup':
            $pdo->prepare("replace into evenements_reglages (cle, valeur) values ('popup', ?)")->execute([ev_popup_actif($pdo) ? 'non' : 'oui']);
            retour(ev_popup_actif($pdo) ? 'Le popup est activé.' : 'Le popup est désactivé sur tout le site.');
        case 'actif':
            $x = trouver($pdo, $_POST['id'] ?? '');
            ev_enregistrer($pdo, ['actif' => $x['actif'] ? 0 : 1], (int)$x['id']);
            retour('« ' . $x['titre_fr'] . ' » est ' . ($x['actif'] ? 'désactivé.' : 'activé.'));
        case 'phare':
            $x = trouver($pdo, $_POST['id'] ?? '');
            ev_enregistrer($pdo, ['phare' => 1, 'en_popup' => 1], (int)$x['id']);
            retour('« ' . $x['titre_fr'] . ' » est maintenant l\'événement phare.');
        case 'supprimer':
            $x = trouver($pdo, $_POST['id'] ?? '');
            $pdo->prepare('delete from evenements where id = ?')->execute([$x['id']]);
            saisie_effacer_image($x['image']);
            retour('« ' . $x['titre_fr'] . ' » est supprimé.');
        case 'enregistrer':
            $ancien = ($_POST['id'] ?? '') !== '' ? trouver($pdo, $_POST['id']) : null;
            [$e, $erreurs] = saisie_evenement();
            $image = $erreurs ? null : saisie_image();
            if (is_string($image)) $erreurs['affiche'] = $image;
            elseif ($image === null && !$ancien && !$erreurs) $erreurs['affiche'] = 'Ajoutez une affiche ou une image.';
            if (!$erreurs) {
                try {
                    ev_enregistrer($pdo, $e + (is_array($image) ? $image : []), $ancien ? (int)$ancien['id'] : null);
                } catch (Throwable $x) {
                    if (is_array($image)) saisie_effacer_image($image['image']);
                    error_log('[gestion] ' . $x->getMessage());
                    $erreurs['titre_fr'] = 'L\'enregistrement a échoué. Réessayez.';
                }
                if (!$erreurs) {
                    if ($ancien && is_array($image)) saisie_effacer_image($ancien['image']);
                    retour('« ' . $e['titre_fr'] . ' » est enregistré.');
                }
            }
            http_response_code(422);
            $e += $ancien ?? ['id' => '', 'image' => ''];
            break;
        default:
            retour();
    }
}

if ($e === null && isset($_GET['supprimer'])) {
    $x = trouver($pdo, $_GET['supprimer']);
    page('Supprimer cet événement ?', '<p>« ' . h($x['titre_fr']) . ' » et son affiche seront effacés définitivement. Pour le masquer sans le perdre, désactivez-le plutôt.</p>'
        . '<form method="post" class="actions">' . jeton() . '<input type="hidden" name="id" value="' . (int)$x['id'] . '">'
        . '<button class="bouton bouton--danger" name="action" value="supprimer">Supprimer</button><a class="bouton bouton--clair" href="/gestion/">Annuler</a></form>');
}

/* ---------- Formulaire d'un événement ---------- */

if ($e === null && isset($_GET['modifier'])) $e = trouver($pdo, $_GET['modifier']);
if ($e === null && isset($_GET['nouveau'])) {
    $e = ['id' => '', 'type' => 'evenement', 'bouton' => 'decouvrir', 'formule' => 'gratuit', 'en_cartes' => 1, 'en_popup' => 0, 'phare' => 0, 'actif' => 1, 'image' => ''];
}

if ($e !== null) {
    $champ = function (string $nom, string $label, string $genre = 'text', string $aide = '', int $max = 0, bool $requis = false) use ($e, $erreurs): string {
        $v = h((string)($e[$nom] ?? ''));
        $err = $erreurs[$nom] ?? '';
        $decrit = trim(($aide !== '' ? "$nom-aide " : '') . ($err !== '' ? "$nom-err" : ''));
        $attrs = "id=\"$nom\" name=\"$nom\"" . ($max ? " maxlength=\"$max\"" : '') . ($requis ? ' required' : '')
            . ($decrit !== '' ? " aria-describedby=\"$decrit\"" : '') . ($err !== '' ? ' aria-invalid="true"' : '');
        return "<div class=\"champ\"><label for=\"$nom\">" . h($label) . ($requis ? '' : ' <span class="facultatif">facultatif</span>') . '</label>'
            . ($genre === 'zone' ? "<textarea rows=\"4\" $attrs>$v</textarea>" : "<input type=\"$genre\" value=\"$v\" $attrs>")
            . ($aide !== '' ? "<p class=\"aide\" id=\"$nom-aide\">" . h($aide) . '</p>' : '')
            . ($err !== '' ? "<p class=\"erreur\" id=\"$nom-err\">" . h($err) . '</p>' : '') . '</div>';
    };
    $liste = function (string $nom, string $label, array $choix) use ($e): string {
        $o = '';
        foreach ($choix as $k => $t) $o .= '<option value="' . h($k) . '"' . ($e[$nom] === $k ? ' selected' : '') . '>' . h(is_array($t) ? $t[0] : $t) . '</option>';
        return "<div class=\"champ\"><label for=\"$nom\">" . h($label) . "</label><select id=\"$nom\" name=\"$nom\">$o</select></div>";
    };
    $case = fn(string $nom, string $label, string $aide = '') => "<label class=\"case\"><input type=\"checkbox\" name=\"$nom\" value=\"1\"" . (!empty($e[$nom]) ? ' checked' : '')
        . '><span>' . h($label) . ($aide !== '' ? '<small>' . h($aide) . '</small>' : '') . '</span></label>';
    $bloc = fn(string $titre, string $contenu) => '<fieldset><legend>' . h($titre) . '</legend>' . $contenu . '</fieldset>';

    page($e['id'] ? 'Modifier l\'événement' : 'Ajouter un événement',
        ($erreurs ? '<p class="note note--erreur" role="alert">Rien n\'est encore enregistré. Corrigez les champs signalés' . (!empty($_FILES['affiche']['name']) ? ' et choisissez à nouveau l\'image' : '') . '.</p>' : '')
        . '<form method="post" enctype="multipart/form-data" class="fiche" action="/gestion/">' . jeton() . '<input type="hidden" name="id" value="' . h((string)$e['id']) . '">'
        . $bloc('L\'événement',
            $champ('titre_fr', 'Titre', 'text', '', 120, true)
            . $champ('texte_fr', 'Courte présentation', 'zone', 'Deux ou trois phrases, 400 caractères au maximum.', 400, true)
            . '<div class="deux">' . $champ('organisateur', 'Organisateur', 'text', '', 120, true) . $liste('type', 'Type', EV_TYPES) . '</div>'
            . '<div class="champ"><label for="affiche">Affiche ou image</label>'
            . '<img id="apercu" class="apercu" alt="Aperçu de l\'affiche"' . ($e['image'] !== '' ? ' src="' . h(EV_ADRESSE_IMAGES . $e['image']) . '"' : ' hidden') . '>'
            . '<input id="affiche" name="affiche" type="file" accept="image/jpeg,image/png,image/webp" aria-describedby="affiche-aide">'
            . '<p class="aide" id="affiche-aide">JPG, PNG ou WebP. Elle est allégée automatiquement. Le format paysage rend le mieux.</p>'
            . (isset($erreurs['affiche']) ? '<p class="erreur">' . h($erreurs['affiche']) . '</p>' : '') . '</div>'
            . $champ('alt_fr', 'Ce que montre l\'image', 'text', 'Lu aux personnes qui ne voient pas l\'image.', 200))
        . $bloc('Version anglaise', '<p class="aide">Si ces champs restent vides, la page anglaise affiche le français.</p>'
            . $champ('titre_en', 'Titre en anglais', 'text', '', 120) . $champ('texte_en', 'Présentation en anglais', 'zone', '', 400) . $champ('alt_en', 'Ce que montre l\'image, en anglais', 'text', '', 200))
        . $bloc('Dates de l\'événement', '<div class="deux">' . $champ('debut', 'Début', 'date', '', 0, true) . $champ('fin', 'Fin', 'date') . '</div>' . $champ('limite', 'Date limite d\'inscription', 'date'))
        . $bloc('Liens', $champ('lien', 'Lien du bouton principal', 'url', 'Par exemple la page d\'inscription.', 500, true) . $liste('bouton', 'Texte du bouton', EV_BOUTONS)
            . $champ('lien_info', 'Lien « En savoir plus »', 'url', 'Second lien, affiché à côté du bouton.', 500))
        . $bloc('Où l\'afficher', $case('en_cartes', 'Dans les cartes de l\'accueil') . $case('en_popup', 'Dans le popup') . $case('phare', 'C\'est l\'événement phare', 'Il passe en premier dans le popup et remplace le phare actuel.')
            . (isset($erreurs['en_cartes']) ? '<p class="erreur">' . h($erreurs['en_cartes']) . '</p>' : ''))
        . $bloc('Quand l\'afficher', $case('actif', 'Publication activée')
            . '<div class="deux">' . $champ('visible_du', 'Visible à partir du', 'date', 'Vide : tout de suite.') . $champ('visible_au', 'Visible jusqu\'au', 'date', 'Ce jour compris. Vide : jusqu\'à la fin de l\'événement.') . '</div>'
            . '<div class="deux">' . $champ('popup_du', 'Popup à partir du', 'date', 'Vide : comme ci-dessus.') . $champ('popup_au', 'Popup jusqu\'au', 'date', 'Vide : comme ci-dessus.') . '</div>')
        . $bloc('Mise en avant', $liste('formule', 'Formule', ['gratuit' => 'Gratuite', 'payant' => 'Payante (mention « Sponsorisé » visible)']))
        . '<div class="actions actions--bas"><button class="bouton" name="action" value="enregistrer">Enregistrer</button><a class="bouton bouton--clair" href="/gestion/">Annuler</a></div></form>');
}

/* ---------- Liste ---------- */

$jour = ev_jour();
$tous = ev_tous($pdo);
$popupActif = ev_popup_actif($pdo);
$actuel = ev_popup($tous, $jour);
$etats = ['en_ligne' => 'En ligne', 'programme' => 'Programmé', 'termine' => 'Terminé', 'desactive' => 'Désactivé'];
$bouton = fn(array $x, string $action, string $texte) => '<form method="post">' . jeton() . '<input type="hidden" name="id" value="' . (int)$x['id'] . '"><button class="lien" name="action" value="' . $action . '">' . h($texte)
    . '<span class="cache"> : ' . h($x['titre_fr']) . '</span></button></form>';

$corps = '<div class="barre"><a class="bouton" href="/gestion/?nouveau">Ajouter un événement</a></div>'
    . '<section class="popup"><p><strong>Popup : ' . ($popupActif ? 'activé' : 'désactivé') . '.</strong> '
    . h($popupActif ? ($actuel ? 'Il montre « ' . $actuel['titre_fr'] . ' ».' : 'Aucun événement ne l\'utilise aujourd\'hui, il ne s\'affiche pas.') : 'Il ne s\'affiche pas, quel que soit l\'événement.')
    . '</p><form method="post">' . jeton() . '<button class="bouton bouton--clair" name="action" value="popup">' . ($popupActif ? 'Désactiver le popup' : 'Activer le popup') . '</button></form></section>';
if (!$tous) $corps .= '<p>Aucun événement pour l\'instant. La section est masquée sur le site.</p>';
$ordre = ['en_ligne' => 0, 'programme' => 1, 'desactive' => 2, 'termine' => 3];
usort($tous, fn($a, $b) => [$ordre[ev_etat($a, $jour)], $a['debut']] <=> [$ordre[ev_etat($b, $jour)], $b['debut']]);
$corps .= '<ul class="liste">';
foreach ($tous as $x) {
    $etat = ev_etat($x, $jour);
    $ou = implode(' et ', array_filter([$x['en_cartes'] ? 'cartes' : '', $x['en_popup'] ? 'popup' : '']));
    $corps .= '<li class="ligne ligne--' . $etat . '">'
        . ($x['image'] !== '' ? '<img src="' . h(EV_ADRESSE_IMAGES . $x['image']) . '" alt="" loading="lazy">' : '<span class="vide"></span>')
        . '<div><p class="puces"><span class="puce puce--' . $etat . '">' . $etats[$etat] . '</span>' . ($x['phare'] ? '<span class="puce puce--phare">Phare</span>' : '')
        . ($x['formule'] === 'payant' ? '<span class="puce">Payant</span>' : '') . '</p><h2>' . h($x['titre_fr']) . '</h2><p class="aide">' . h($x['organisateur']) . ' · '
        . ($x['fin'] ? 'du ' . date_fr($x['debut']) . ' au ' . date_fr($x['fin']) : 'le ' . date_fr($x['debut'])) . '<br>Visible '
        . ($x['visible_du'] ? 'du ' . date_fr($x['visible_du']) . ' ' : '') . ($x['visible_du'] ? 'au ' : 'jusqu\'au ') . date_fr(ev_dernier_jour($x)) . ' · ' . h($ou) . '</p>'
        . '<div class="ligne__actions"><a href="/gestion/?modifier=' . (int)$x['id'] . '">Modifier<span class="cache"> : ' . h($x['titre_fr']) . '</span></a>'
        . $bouton($x, 'actif', $x['actif'] ? 'Désactiver' : 'Activer') . ($x['phare'] ? '' : $bouton($x, 'phare', 'Mettre en phare'))
        . '<a class="danger" href="/gestion/?supprimer=' . (int)$x['id'] . '">Supprimer<span class="cache"> : ' . h($x['titre_fr']) . '</span></a></div></div></li>';
}
page('À ne pas manquer', $corps . '</ul>');
