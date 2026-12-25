<?php
/**
 * Événements de l'espace « À ne pas manquer » : base MySQL, règles de visibilité, premier événement.
 * Fichier inclus par api/evenements.php (lecture publique) et gestion/index.php (administration).
 * Jamais servi directement : bloqué par api/.htaccess.
 */

declare(strict_types=1);

const EV_TYPES = [
    'evenement' => ['Événement', 'Event'],
    'programme' => ['Programme', 'Programme'],
    'formation' => ['Formation', 'Training'],
    'webinaire' => ['Webinaire', 'Webinar'],
    'conference' => ['Conférence', 'Conference'],
    'initiative' => ['Initiative', 'Initiative'],
];
const EV_BOUTONS = [
    'decouvrir' => ['Découvrir', 'Find out more'],
    'inscrire' => ["S'inscrire", 'Sign up'],
    'savoir' => ['En savoir plus', 'Learn more'],
];
const EV_DOSSIER_IMAGES = __DIR__ . '/../medias/evenements';
const EV_ADRESSE_IMAGES = '/medias/evenements/';

const EV_SCHEMA = [
    <<<'SQL'
create table if not exists evenements (
  id            int unsigned not null auto_increment primary key,
  type          varchar(20) not null default 'evenement',
  titre_fr      varchar(120) not null,
  titre_en      varchar(120) not null default '',
  texte_fr      varchar(400) not null,
  texte_en      varchar(400) not null default '',
  organisateur  varchar(120) not null,
  image         varchar(80) not null default '',
  image_largeur smallint unsigned not null default 0,
  image_hauteur smallint unsigned not null default 0,
  alt_fr        varchar(200) not null default '',
  alt_en        varchar(200) not null default '',
  debut         date not null,
  fin           date null,
  limite        date null,
  lien          varchar(500) not null,
  bouton        varchar(20) not null default 'decouvrir',
  lien_info     varchar(500) not null default '',
  en_cartes     tinyint(1) not null default 1,
  en_popup      tinyint(1) not null default 0,
  phare         tinyint(1) not null default 0,
  actif         tinyint(1) not null default 1,
  formule       varchar(10) not null default 'gratuit',
  visible_du    date null,
  visible_au    date null,
  popup_du      date null,
  popup_au      date null,
  modifie_le    timestamp not null default current_timestamp on update current_timestamp
) engine=InnoDB default charset=utf8mb4 collate=utf8mb4_unicode_ci
SQL,
    <<<'SQL'
create table if not exists evenements_reglages (
  cle    varchar(40) not null primary key,
  valeur varchar(200) not null
) engine=InnoDB default charset=utf8mb4 collate=utf8mb4_unicode_ci
SQL,
];

/** Connexion à la base MySQL de LWS (mêmes réglages que les formulaires). Lève une exception si elle échoue. */
function ev_base(array $c): PDO
{
    if (empty($c['mysql_base']) || empty($c['mysql_utilisateur'])) throw new RuntimeException('base MySQL non configurée');
    $pdo = new PDO(
        'mysql:host=' . ($c['mysql_hote'] ?: 'localhost') . ';dbname=' . $c['mysql_base'] . ';charset=utf8mb4',
        (string)$c['mysql_utilisateur'],
        (string)($c['mysql_mdp'] ?? ''),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5, PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    try {
        $pdo->query('select 1 from evenements_reglages limit 1');
    } catch (PDOException $e) {
        if ($e->getCode() !== '42S02') throw $e; // 42S02 : table absente, donc toute première utilisation
        foreach (EV_SCHEMA as $sql) $pdo->exec($sql);
        ev_premier_evenement($pdo);
    }
    return $pdo;
}

/** Green Founders Fellowship 2027, d'après la brochure officielle d'Actions House. */
function ev_donnees_premier(): array
{
    return [
        'type' => 'programme',
        'titre_fr' => 'Green Founders Fellowship 2027',
        'titre_en' => 'Green Founders Fellowship 2027',
        'texte_fr' => "Vous avez entre 16 et 24 ans et une idée pour le climat ? Ce programme gratuit et en ligne vous aide à en faire une entreprise : 20 sessions en direct, des ateliers pratiques et des mentors, pendant deux mois.",
        'texte_en' => 'Aged 16 to 24 with an idea for the climate? This free online programme helps you turn it into a business: 20 live sessions, practical workshops and mentors, over two months.',
        'organisateur' => 'Actions House',
        'image' => 'green-founders-fellowship-2027.webp', 'image_largeur' => 1200, 'image_hauteur' => 594,
        'alt_fr' => 'Groupe de participants réunis lors d’une rencontre Actions House',
        'alt_en' => 'Group of participants at an Actions House gathering',
        'debut' => '2027-01-15', 'fin' => null, 'limite' => null,
        'lien' => 'https://actionshouse.org/join', 'bouton' => 'inscrire',
        'lien_info' => 'https://actionshouse.org/fellowship',
        'en_cartes' => 1, 'en_popup' => 1, 'phare' => 1, 'actif' => 1, 'formule' => 'gratuit',
        'visible_du' => null, 'visible_au' => '2027-01-15', 'popup_du' => null, 'popup_au' => null,
    ];
}

/** Insère le premier événement, une seule fois : supprimé depuis la page de gestion, il ne revient pas. */
function ev_premier_evenement(PDO $pdo): void
{
    $pdo->beginTransaction();
    $r = $pdo->prepare('insert ignore into evenements_reglages (cle, valeur) values (?, ?)');
    $r->execute(['premier_evenement', '1']);
    if ($r->rowCount() === 1) {
        ev_enregistrer($pdo, ev_donnees_premier());
    }
    $pdo->commit();
}

/** Ajoute ($id nul) ou modifie un événement. Les colonnes viennent du code, jamais du visiteur. */
function ev_enregistrer(PDO $pdo, array $e, ?int $id = null): int
{
    $cols = array_keys($e);
    foreach ($cols as $c) if (!preg_match('/^[a-z_]+$/', $c)) throw new LogicException('colonne');
    if ($id === null) {
        $pdo->prepare('insert into evenements (' . implode(', ', $cols) . ') values (' . implode(', ', array_fill(0, count($cols), '?')) . ')')
            ->execute(array_values($e));
        $id = (int)$pdo->lastInsertId();
    } else {
        $pdo->prepare('update evenements set ' . implode(', ', array_map(fn($c) => "$c = ?", $cols)) . ' where id = ?')
            ->execute([...array_values($e), $id]);
    }
    // Un seul événement phare à la fois.
    if (!empty($e['phare'])) $pdo->prepare('update evenements set phare = 0 where id <> ?')->execute([$id]);
    return $id;
}

/** Date du jour à Dakar (AAAA-MM-JJ) : l'heure du serveur, en France, ne compte pas. */
function ev_jour(): string
{
    return (new DateTime('now', new DateTimeZone('Africa/Dakar')))->format('Y-m-d');
}

/** Dernier jour de visibilité : celui choisi, sinon la fin de l'événement, sinon son premier jour. */
function ev_dernier_jour(array $e): string
{
    return $e['visible_au'] ?? $e['fin'] ?? $e['debut'];
}

function ev_etat(array $e, string $jour): string
{
    if (!$e['actif']) return 'desactive';
    if ($jour > ev_dernier_jour($e)) return 'termine';
    if ($e['visible_du'] !== null && $jour < $e['visible_du']) return 'programme';
    return 'en_ligne';
}

/** L'événement du popup : en ligne, prévu pour le popup, dans sa période ; le phare d'abord, sinon le plus proche. */
function ev_popup(array $evenements, string $jour): ?array
{
    $possibles = array_filter($evenements, fn($e) => $e['en_popup'] && ev_etat($e, $jour) === 'en_ligne'
        && ($e['popup_du'] === null || $jour >= $e['popup_du'])
        && ($e['popup_au'] === null || $jour <= $e['popup_au']));
    usort($possibles, fn($a, $b) => [$b['phare'], $a['debut'], $a['id']] <=> [$a['phare'], $b['debut'], $b['id']]);
    return $possibles[0] ?? null;
}

function ev_tous(PDO $pdo): array
{
    return $pdo->query('select * from evenements order by debut, id')->fetchAll();
}

function ev_popup_actif(PDO $pdo): bool
{
    return $pdo->query("select valeur from evenements_reglages where cle = 'popup'")->fetchColumn() !== 'non';
}

/**
 * Code court d'une panne de base (ex. « 1045 » : identifiants refusés, « 2002 » : serveur injoignable, « config » : réglages absents).
 * Jamais le message, qui peut contenir l'utilisateur ou l'hôte.
 */
function ev_code_panne(Throwable $e): string
{
    if (!$e instanceof PDOException) return $e instanceof RuntimeException ? 'config' : 'php';
    return (string)(int)($e->errorInfo[1] ?? $e->getCode());
}
