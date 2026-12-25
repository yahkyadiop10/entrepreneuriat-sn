<?php
/**
 * Accès à la page de gestion : session privée, mot de passe, jeton de formulaire, blocage des essais répétés.
 * Le mot de passe est saisi par le propriétaire dans le secret GitHub GESTION_MOT_DE_PASSE ;
 * seule son empreinte (PBKDF2) arrive sur le serveur, dans api/_config.php.
 */

declare(strict_types=1);

const ACCES_INACTIVITE = 2 * 3600;
const ACCES_DUREE_MAX = 12 * 3600;
const ACCES_ESSAIS = 5;
const ACCES_BLOCAGE = 15 * 60;

function h(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Dossier privé api/_stock (déjà utilisé par les formulaires, bloqué depuis le web). */
function acces_stock(string $sous = ''): string
{
    $stock = __DIR__ . '/../api/_stock';
    if (!is_dir($stock)) @mkdir($stock, 0750, true);
    if (!is_file($stock . '/.htaccess')) @file_put_contents($stock . '/.htaccess', "Require all denied\n");
    if ($sous === '') return $stock;
    if (!is_dir("$stock/$sous")) @mkdir("$stock/$sous", 0700, true);
    return "$stock/$sous";
}

/**
 * Un visiteur non connecté n'a pas de session (sinon un robot remplirait le disque de petits fichiers) :
 * son jeton de formulaire est dans un cookie, comparé au champ envoyé.
 */
function acces_ouvrir(): void
{
    if (isset($_COOKIE['es_gestion'])) acces_session();
    if (isset($_SESSION['acces'])) return;
    $jeton = $_COOKIE['es_entree'] ?? '';
    if (!is_string($jeton) || !preg_match('/^[0-9a-f]{64}$/', $jeton)) {
        $jeton = bin2hex(random_bytes(32));
        setcookie('es_entree', $jeton, ['path' => '/gestion/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
    }
    $_SESSION['jeton'] = $jeton;
}

function acces_session(): void
{
    // Sessions rangées dans notre dossier privé, pas dans le dossier commun de l'hébergement mutualisé.
    session_save_path(acces_stock('sessions'));
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string)ACCES_DUREE_MAX);
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '20');
    session_name('es_gestion');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/gestion/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
    session_start();
}

function acces_connecte(string $empreinte): bool
{
    $s = $_SESSION['acces'] ?? null;
    $ok = $s && $empreinte !== '' && hash_equals(hash('sha256', $empreinte), $s['cle'])   // mot de passe changé : tout le monde dehors
        && time() - $s['vu'] < ACCES_INACTIVITE && time() - $s['debut'] < ACCES_DUREE_MAX;
    if ($ok) $_SESSION['acces']['vu'] = time();
    else unset($_SESSION['acces']);
    return $ok;
}

function acces_verifier(string $motDePasse, string $empreinte): bool
{
    [$algo, $tours, $sel, $attendu] = explode('$', $empreinte) + ['', '0', '', ''];
    if ($algo !== 'pbkdf2' || (int)$tours < 100000 || $attendu === '') return false;
    return hash_equals($attendu, hash_pbkdf2('sha256', $motDePasse, $sel, (int)$tours, 64));
}

/**
 * Essais par adresse IP (empreinte, jamais l'adresse en clair), sous verrou.
 * L'essai est compté AVANT la vérification, pour que des envois simultanés ne passent pas entre les mailles.
 * Renvoie faux si l'adresse est bloquée. $reussi efface le compteur.
 */
function acces_essai(string $sel, bool $reussi = false): bool
{
    $f = @fopen(acces_stock() . '/gestion-essais.json', 'c+');
    if (!$f || !flock($f, LOCK_EX)) return false; // dans le doute, on refuse
    $tous = json_decode((string)stream_get_contents($f), true) ?: [];
    $t = time();
    foreach ($tous as $k => $dates) {
        $tous[$k] = array_values(array_filter($dates, fn($d) => $d > $t - ACCES_BLOCAGE));
        if (!$tous[$k]) unset($tous[$k]);
    }
    $adresse = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $binaire = @inet_pton($adresse);
    if ($binaire !== false && strlen($binaire) === 16) $adresse = bin2hex(substr($binaire, 0, 8)); // IPv6 : un abonné dispose de tout un bloc /64
    $ip = hash('sha256', $adresse . $sel);
    $libre = count($tous[$ip] ?? []) < ACCES_ESSAIS;
    if ($reussi) unset($tous[$ip]);
    elseif ($libre) $tous[$ip][] = $t;
    ftruncate($f, 0);
    rewind($f);
    fwrite($f, json_encode($tous));
    fclose($f);
    return $libre;
}

function acces_jeton_valide(): bool
{
    return is_string($_POST['jeton'] ?? null) && hash_equals($_SESSION['jeton'], $_POST['jeton']);
}
