-- ============================================================
-- Module « Compteurs disparus » — suivi et récupération
-- À exécuter une fois (phpMyAdmin) APRÈS une sauvegarde complète.
-- Ne modifie aucune table existante. Ré-exécutable sans doublon.
-- ============================================================

SET NAMES utf8mb4;

-- 1) Un compteur disparu détecté, et ce qu'on en a fait
CREATE TABLE IF NOT EXISTS t_compteur_disparu (
  id                 BIGINT       NOT NULL AUTO_INCREMENT PRIMARY KEY,
  cle                VARCHAR(150) NOT NULL,             -- INV:<id_assign> | NE:<id_fiche>
  type_cas           VARCHAR(20)  NOT NULL,             -- INVISIBLE | NON_ENREGISTRE
  id_assign          VARCHAR(255) NULL,                 -- assignation concernée (INVISIBLE)
  id_fiche           VARCHAR(255) NULL,
  compteur           VARCHAR(60)  NULL,
  site_fiche         VARCHAR(60)  NULL,
  controleur_code    VARCHAR(60)  NULL,
  controleur_nom     VARCHAR(255) NULL,
  assigne_par        VARCHAR(255) NULL,
  date_assignation   VARCHAR(22)  NULL,
  raisons            VARCHAR(255) NULL,                 -- codes séparés par des virgules
  reassignable       TINYINT      NOT NULL DEFAULT 0,   -- 1 = un simple changement de contrôleur suffit
  statut             VARCHAR(20)  NOT NULL DEFAULT 'A_TRAITER',  -- A_TRAITER | RECUPERE | LIBERE | IGNORE | RESOLU
  date_detection     DATETIME     NOT NULL,
  date_verification  DATETIME     NOT NULL,
  date_traitement    DATETIME     NULL,
  traite_par         VARCHAR(60)  NULL,
  traite_par_nom     VARCHAR(255) NULL,
  action_detail      VARCHAR(500) NULL,
  nouvel_id_assign   VARCHAR(255) NULL,
  UNIQUE KEY uq_cd_cle (cle),
  INDEX idx_cd_statut (statut),
  INDEX idx_cd_type (type_cas),
  INDEX idx_cd_site (site_fiche),
  INDEX idx_cd_compteur (compteur)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;  -- utf8mb4 explicite : les textes contiennent « » — ≠

-- 2) Historique des analyses
CREATE TABLE IF NOT EXISTS t_compteur_disparu_analyse (
  id              BIGINT       NOT NULL AUTO_INCREMENT PRIMARY KEY,
  date_analyse    DATETIME     NOT NULL,
  par_code        VARCHAR(60)  NULL,
  par_nom         VARCHAR(255) NULL,
  nb_detectes     INT          NOT NULL DEFAULT 0,
  nb_nouveaux     INT          NOT NULL DEFAULT 0,
  nb_resolus      INT          NOT NULL DEFAULT 0,
  nb_rouverts     INT          NOT NULL DEFAULT 0,
  duree_ms        INT          NOT NULL DEFAULT 0,
  INDEX idx_cda_date (date_analyse)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;  -- utf8mb4 explicite : les textes contiennent « » — ≠

-- 3) Droit d'accès 10_1010 « Récupérer les compteurs disparus »
--    (rubrique des assignations pour contrôle), donné aux groupes d'administration.
INSERT INTO ts_droits (id_module, intutile, id_ser, is_main, DateSyS, DateLastUpdate, stateUpdate, souscrit, order_number)
SELECT '10_1010', 'Récupérer les compteurs disparus', '11', '0', '', '', 'N', 0, 1010
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM ts_droits WHERE id_module = '10_1010');

INSERT INTO ts_assignation_group (id_assign, id_group_, id_droit, datesys, datelastupdate, stateupdate, n_user_create, code_user_create)
SELECT MD5(CONCAT(g.id_group, '10_1010', UUID())), g.id_group, '10_1010',
       DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s'), '', 'N', 'migration_disparus', NULL
FROM ts_group_user g
WHERE LOWER(TRIM(g.intitule)) IN ('administrateur', 'administrateur principal')
  AND NOT EXISTS (
      SELECT 1 FROM ts_assignation_group a
      WHERE a.id_group_ = g.id_group AND a.id_droit = '10_1010'
  );
