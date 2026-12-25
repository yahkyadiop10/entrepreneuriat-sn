-- Base MySQL des formulaires de entrepreneuriat.sn, chez LWS.
-- Inutile de l'exécuter à la main : public/api/envoyer.php crée la table au premier envoi.
-- Gardée ici pour référence, ou pour la créer depuis phpMyAdmin si besoin.
-- Une ligne par demande ; toutes les réponses sont aussi dans « donnees » (JSON).

create table if not exists demandes (
  id           bigint unsigned not null auto_increment primary key,
  recu_le      timestamp not null default current_timestamp,
  formulaire   varchar(20) not null,          -- contact ou partenariat
  langue       char(2) not null,              -- fr ou en
  nom          varchar(200) not null,
  email        varchar(254) not null,
  organisation varchar(200) null,
  donnees      json not null,
  document     varchar(120) null,             -- nom du fichier conservé sur LWS (api/_stock/documents/)
  traite       tinyint(1) not null default 0, -- à passer à 1 une fois la demande traitée
  key demandes_recu_le (recu_le)
) engine=InnoDB default charset=utf8mb4 collate=utf8mb4_unicode_ci;

-- Durée de conservation annoncée dans la politique de confidentialité (3 ans) : à appliquer régulièrement, par exemple
-- delete from demandes where recu_le < now() - interval 3 year;

-- Événements de l'espace « À ne pas manquer » (docs/evenements.md).
-- Créées automatiquement à la première visite par public/api/_evenements.php ; gardées ici pour référence.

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
) engine=InnoDB default charset=utf8mb4 collate=utf8mb4_unicode_ci;

create table if not exists evenements_reglages (
  cle    varchar(40) not null primary key,
  valeur varchar(200) not null
) engine=InnoDB default charset=utf8mb4 collate=utf8mb4_unicode_ci;
