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
