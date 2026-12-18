-- Motifs « installation en cours ». Sans effet si la table existe déjà.
CREATE TABLE IF NOT EXISTS t_param_motif_en_cours (
  code varchar(255) NOT NULL,
  libelle varchar(255) DEFAULT NULL,
  n_user_create varchar(255) DEFAULT NULL,
  datesys datetime DEFAULT NULL,
  n_user_update varchar(255) DEFAULT NULL,
  date_update datetime DEFAULT NULL,
  annule int DEFAULT '0',
  n_user_annule varchar(255) DEFAULT NULL,
  motif_annulation varchar(255) DEFAULT NULL,
  date_synchro datetime DEFAULT NULL,
  is_sync int DEFAULT '0',
  PRIMARY KEY (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3;
