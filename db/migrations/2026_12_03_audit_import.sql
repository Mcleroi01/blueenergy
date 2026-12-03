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
