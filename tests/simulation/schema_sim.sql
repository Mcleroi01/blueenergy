-- ============================================================
-- SCHÉMA DE SIMULATION — Blue App (import d'assignation contrôle)
-- ------------------------------------------------------------
-- Reconstruit À PARTIR DU CODE (classes/Identification.php,
-- controller_import.php). Ce n'est PAS le schéma de production :
-- les types et contraintes sont des hypothèses. À remplacer par
-- le dump de production dès qu'il est disponible.
-- Données 100 % fictives.
-- ============================================================
DROP DATABASE IF EXISTS blue_sim;
CREATE DATABASE blue_sim CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE blue_sim;

CREATE TABLE t_utilisateurs (
  mot_de_passe VARCHAR(50) NOT NULL DEFAULT '', code_utilisateur VARCHAR(50) PRIMARY KEY,
  nom_utilisateur  VARCHAR(100),
  nom_complet      VARCHAR(200),
  id_group         VARCHAR(50),
  activated        TINYINT DEFAULT 1,
  site_id          VARCHAR(50),
  phone_user       VARCHAR(50),
  email_user       VARCHAR(100),
  chef_equipe_id   VARCHAR(50) NULL,
  id_organisme     VARCHAR(50) NULL,
  is_chief         TINYINT DEFAULT 0
);

-- Hypothèse H1 : id_organe et id_chef_operation sont NOT NULL en prod.
-- Si un contrôleur n'a pas d'organisme, l'INSERT échoue (mode strict)
-- mais le code compte quand même un succès (PDO en ERRMODE_WARNING).
CREATE TABLE t_param_assignation (
  id_assign             VARCHAR(50) PRIMARY KEY,
  id_organe             VARCHAR(50) NOT NULL,
  id_fiche_identif      VARCHAR(50) NOT NULL,
  datesys               DATETIME,
  n_user_create         VARCHAR(50),
  type_assignation      VARCHAR(5),
  id_chef_operation     VARCHAR(50) NOT NULL,
  id_controleur_quality VARCHAR(50),
  id_technicien         VARCHAR(50),
  is_valid              TINYINT DEFAULT 1,
  annule                TINYINT DEFAULT 0,
  INDEX (id_fiche_identif)
);

CREATE TABLE t_param_cvs (code VARCHAR(50) PRIMARY KEY, libelle VARCHAR(100));
CREATE TABLE t_param_adresse_entity (code VARCHAR(50) PRIMARY KEY, libelle VARCHAR(100));
CREATE TABLE t_param_organisme (ref_organisme VARCHAR(50) PRIMARY KEY, denomination VARCHAR(100));
CREATE TABLE t_param_identite (
  id VARCHAR(50) PRIMARY KEY, nom VARCHAR(100), postnom VARCHAR(100),
  prenom VARCHAR(100), phone_number VARCHAR(50)
);
CREATE TABLE t_log_adresses (
  id VARCHAR(50) PRIMARY KEY, quartier_id VARCHAR(50), commune_id VARCHAR(50),
  ville_id VARCHAR(50), province_id VARCHAR(50), numero VARCHAR(20), avenue VARCHAR(50)
);

CREATE TABLE t_main_data (
  id_                      VARCHAR(50) PRIMARY KEY,
  num_compteur_actuel      VARCHAR(50),
  est_installer            TINYINT DEFAULT 0,
  deja_assigner            TINYINT DEFAULT 0,
  annule                   TINYINT DEFAULT 0,
  is_draft                 TINYINT DEFAULT 0,
  date_dernier_controle    DATETIME NULL,
  gps_longitude            VARCHAR(30),
  gps_latitude             VARCHAR(30),
  p_a                      VARCHAR(50),
  reference_appartement    VARCHAR(50),
  adresse_id               VARCHAR(50),
  cvs_id                   VARCHAR(50),
  etat_compteur            VARCHAR(20),
  identificateur           VARCHAR(50),
  chef_equipe              VARCHAR(50),
  id_equipe_identification VARCHAR(50),
  client_id                VARCHAR(50),
  ref_site_identif         VARCHAR(50),
  INDEX (num_compteur_actuel)
);

CREATE TABLE t_log_installation (
  id_install                 VARCHAR(50) PRIMARY KEY,
  ref_identific              VARCHAR(50),
  numero_compteur            VARCHAR(50),
  num_serie_cpteur_replaced  VARCHAR(50) NULL,
  gps_longitude VARCHAR(30), gps_latitude VARCHAR(30), p_a VARCHAR(50),
  nom_client_install VARCHAR(200), adresse_client_install VARCHAR(255),
  pa_client_install VARCHAR(50), date_installation DATETIME,
  statut_installation VARCHAR(20), approbation_installation VARCHAR(20),
  compteur_desaffecte TINYINT DEFAULT 0, etat_compteur_reaffected VARCHAR(20),
  type_installation VARCHAR(5), commentaire_installateur TEXT,
  commenteur_controle_blue TEXT, installateur VARCHAR(50),
  id_organisme VARCHAR(50), chef_equipe VARCHAR(50), ref_site_install VARCHAR(50),
  annule TINYINT DEFAULT 0, is_draft_install TINYINT DEFAULT 0
);

-- log_type : 1 Non installé, 2 Installé, 3 Accepté, 4 Déclassé (jamais écrit par le code)
CREATE TABLE t_param_liste_compteurs (
  serial_number VARCHAR(50) PRIMARY KEY,
  ref_produit_series VARCHAR(50),
  log_type VARCHAR(5)
);

-- Tables des droits (utilisées par les migrations 2026_12_03_droit_audit / compteurs_disparus)
CREATE TABLE ts_group_user (
  id_group VARCHAR(60) PRIMARY KEY,
  intitule VARCHAR(255),
  id_service VARCHAR(10)
);
CREATE TABLE ts_droits (
  id_module VARCHAR(255) NOT NULL DEFAULT '2',
  intutile VARCHAR(255),
  id_ser VARCHAR(255),
  is_main VARCHAR(255) DEFAULT '0',
  DateSyS VARCHAR(22) DEFAULT '',
  DateLastUpdate VARCHAR(22) DEFAULT '',
  stateUpdate VARCHAR(1) DEFAULT 'N',
  souscrit INT DEFAULT 0,
  order_number INT DEFAULT 0
) CHARSET=latin1;
CREATE TABLE ts_assignation_group (
  id_assign VARCHAR(255) NOT NULL,
  id_group_ VARCHAR(255),
  id_droit VARCHAR(255),
  datesys VARCHAR(22) DEFAULT '',
  datelastupdate VARCHAR(22) DEFAULT '',
  stateupdate VARCHAR(1) DEFAULT 'N',
  n_user_create VARCHAR(255),
  code_user_create VARCHAR(255)
) CHARSET=latin1;
INSERT INTO ts_group_user VALUES ('GRP_ADMIN', 'Administrateur Principal', '3');
