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
