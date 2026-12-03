-- =====================================================================
-- DÉPLOIEMENT DU 03/12/2026 — Audit + Compteurs disparus
-- Serveur : MySQL 5.7 ou plus (ou MariaDB). À importer en UNE fois dans
-- phpMyAdmin (onglet « Importer »), sur la base de l'application,
-- APRÈS une sauvegarde complète.
--
-- • Ne modifie AUCUNE table ni donnée existante : crée 5 nouvelles
--   tables et ajoute 2 droits (10_1000 audit, 10_1010 disparus) donnés
--   aux groupes « Administrateur » et « Administrateur Principal ».
-- • Ré-exécutable sans risque (IF NOT EXISTS / NOT EXISTS).
-- • Généré à partir de db/migrations/2026_12_03_*.sql (même contenu).
-- =====================================================================

SET NAMES utf8mb4;


-- ---------------------------------------------------------------------
-- Source : db/migrations/2026_12_03_audit_activite.sql
-- ---------------------------------------------------------------------
-- ============================================================
-- Module Audit — journal d'activité général (lot 2)
-- Couvre les connexions et les actions sensibles de la plateforme.
-- À exécuter une fois (phpMyAdmin) APRÈS une sauvegarde complète.
-- Ne modifie aucune table existante.
-- ============================================================

CREATE TABLE IF NOT EXISTS t_audit_activite (
  id                 BIGINT       NOT NULL AUTO_INCREMENT PRIMARY KEY,
  date_evt           DATETIME     NOT NULL,
  code_utilisateur   VARCHAR(60)  NULL,              -- auteur (NULL si échec de connexion)
  nom_utilisateur    VARCHAR(60)  NULL,              -- login saisi (utile sur un échec)
  nom_complet        VARCHAR(255) NULL,
  categorie          VARCHAR(30)  NOT NULL,          -- CONNEXION, DECONNEXION, ECHEC_CONNEXION, UTILISATEUR, GROUPE, VALIDATION, SUPPRESSION, ASSIGNATION, IMPORT, INSTALLATION, CONTROLE, PARAM, AUTRE
  action             VARCHAR(100) NOT NULL,          -- libellé lisible de l'action
  cible              VARCHAR(255) NULL,              -- identifiant / libellé de l'élément visé
  statut             VARCHAR(20)  NOT NULL DEFAULT 'OK',   -- OK | ECHEC | REFUSE (droit) | INDETERMINE
  ip                 VARCHAR(45)  NULL,
  user_agent         VARCHAR(255) NULL,
  INDEX idx_aa_date (date_evt),
  INDEX idx_aa_user (code_utilisateur),
  INDEX idx_aa_cat (categorie),
  INDEX idx_aa_stat (statut)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;  -- utf8mb4 explicite : ne dépend pas du jeu de caractères de la base

-- ---------------------------------------------------------------------
-- Source : db/migrations/2026_12_03_audit_import.sql
-- ---------------------------------------------------------------------
-- ============================================================
-- Module Audit — journal des imports (lot 1)
-- À exécuter une fois dans phpMyAdmin (base de production)
-- APRÈS une sauvegarde complète. Ne modifie aucune table existante.
-- ============================================================

CREATE TABLE IF NOT EXISTS t_audit_import (
  id_import          VARCHAR(50)  NOT NULL PRIMARY KEY,
  type_import        VARCHAR(50)  NOT NULL,
  nom_fichier        VARCHAR(255) NULL,
  n_user_create      VARCHAR(50)  NULL,
  date_debut         DATETIME     NOT NULL,
  date_fin           DATETIME     NULL,
  nb_lignes          INT          NOT NULL DEFAULT 0,
  nb_succes          INT          NOT NULL DEFAULT 0,
  nb_erreurs         INT          NOT NULL DEFAULT 0,
  nb_avertissements  INT          NOT NULL DEFAULT 0,
  statut             VARCHAR(255) NOT NULL DEFAULT 'EN_COURS',
  INDEX idx_ai_date (date_debut),
  INDEX idx_ai_user (n_user_create)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;  -- utf8mb4 explicite : ne dépend pas du jeu de caractères de la base

CREATE TABLE IF NOT EXISTS t_audit_import_ligne (
  id                 BIGINT       NOT NULL AUTO_INCREMENT PRIMARY KEY,
  id_import          VARCHAR(50)  NOT NULL,
  num_ligne          INT          NOT NULL,
  valeur_fichier     VARCHAR(50)  NULL,
  compteur_normalise VARCHAR(50)  NULL,
  controleur         VARCHAR(200) NULL,
  statut             VARCHAR(20)  NOT NULL,   -- success | warning | error
  code_resultat      VARCHAR(50)  NOT NULL,   -- OK, NON_TROUVE, COMPTEUR_DECLASSE, ...
  message            VARCHAR(500) NULL,
  id_fiche           VARCHAR(50)  NULL,
  id_assign          VARCHAR(50)  NULL,
  INDEX idx_ail_import (id_import),
  INDEX idx_ail_code (code_resultat),
  INDEX idx_ail_compteur (compteur_normalise)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;  -- utf8mb4 explicite : ne dépend pas du jeu de caractères de la base

-- ---------------------------------------------------------------------
-- Source : db/migrations/2026_12_03_droit_audit.sql
-- ---------------------------------------------------------------------
-- ============================================================
-- Module Audit — droit d'accès au journal d'audit
-- Crée le droit 10_1000 « Consulter le journal d'audit » et l'attribue
-- aux groupes d'administration existants (même périmètre qu'avant).
-- Ensuite, l'accès se gère comme tout autre droit, depuis l'écran
-- des privilèges des groupes.
-- À exécuter une fois (phpMyAdmin) APRÈS une sauvegarde complète.
-- Ré-exécutable sans doublon.
-- ============================================================

INSERT INTO ts_droits (id_module, intutile, id_ser, is_main, DateSyS, DateLastUpdate, stateUpdate, souscrit, order_number)
SELECT '10_1000', 'Consulter le journal d''audit', '4', '0', '', '', 'N', 0, 1000
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM ts_droits WHERE id_module = '10_1000');

INSERT INTO ts_assignation_group (id_assign, id_group_, id_droit, datesys, datelastupdate, stateupdate, n_user_create, code_user_create)
SELECT MD5(CONCAT(g.id_group, '10_1000', UUID())), g.id_group, '10_1000',
       DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s'), '', 'N', 'migration_audit', NULL
FROM ts_group_user g
WHERE LOWER(TRIM(g.intitule)) IN ('administrateur', 'administrateur principal')
  AND NOT EXISTS (
      SELECT 1 FROM ts_assignation_group a
      WHERE a.id_group_ = g.id_group AND a.id_droit = '10_1000'
  );

-- ---------------------------------------------------------------------
-- Source : db/migrations/2026_12_03_compteurs_disparus.sql
-- ---------------------------------------------------------------------
-- ============================================================
-- Module « Compteurs disparus » — suivi et récupération
-- À exécuter une fois (phpMyAdmin) APRÈS une sauvegarde complète.
-- Ne modifie aucune table existante. Ré-exécutable sans doublon.
-- ============================================================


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

-- =====================================================================
-- VÉRIFICATION : chaque ligne doit afficher OK
-- =====================================================================
SELECT 'Tables créées (5 attendues)' AS controle,
       IF(COUNT(*) = 5, 'OK', CONCAT('MANQUE : ', 5 - COUNT(*))) AS resultat
FROM information_schema.tables
WHERE table_schema = DATABASE()
  AND table_name IN ('t_audit_activite','t_audit_import','t_audit_import_ligne',
                     't_compteur_disparu','t_compteur_disparu_analyse')
UNION ALL
SELECT 'Droits ajoutés (2 attendus)', IF(COUNT(*) = 2, 'OK', CONCAT('MANQUE : ', 2 - COUNT(*)))
FROM ts_droits WHERE id_module IN ('10_1000', '10_1010')
UNION ALL
SELECT 'Groupes admin ayant les 2 droits', IF(COUNT(DISTINCT id_group_) >= 1 AND COUNT(*) = 2 * COUNT(DISTINCT id_group_), 'OK', 'À VÉRIFIER')
FROM ts_assignation_group WHERE id_droit IN ('10_1000', '10_1010');
