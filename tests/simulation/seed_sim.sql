-- ============================================================
-- DONNÉES FICTIVES — un cas par anomalie signalée par le client
-- ============================================================
USE blue_sim;

INSERT INTO t_param_cvs VALUES ('C1','CVS Test');
INSERT INTO t_param_adresse_entity VALUES ('V1','Kinshasa'),('CO1','Gombe'),('Q1','Quartier Test'),('AV1','Avenue Test');
INSERT INTO t_log_adresses VALUES ('A1','Q1','CO1','V1','P1','12','AV1');
INSERT INTO t_param_organisme VALUES ('ORG1','Equipe Contrôle 1');
INSERT INTO t_param_identite VALUES ('CL1','Client','Test','Un','0990000000');

-- Utilisateurs
INSERT INTO t_utilisateurs (code_utilisateur,nom_utilisateur,nom_complet,site_id,chef_equipe_id,id_organisme) VALUES
 ('ADMIN','admin','Admin Test','KIN',NULL,'ORG1'),
 ('CHEF1','chef1','Chef Equipe Un','KIN',NULL,'ORG1'),
 ('U1','jmukendi','Jean Mukendi','KIN','CHEF1','ORG1'),
 ('U2','pkasongo','Paul Kasongo','KIN','CHEF1',NULL),   -- pas d'organisme (cas H1)
 ('U3','milunga','Marie Ilunga','KIN','CHEF1','ORG1');

-- Fiches (t_main_data). Colonnes communes : cvs C1, adresse A1, client CL1, site KIN
INSERT INTO t_main_data (id_,num_compteur_actuel,est_installer,annule,cvs_id,adresse_id,client_id,ref_site_identif) VALUES
 ('F01','01234567890',1,0,'C1','A1','CL1','KIN'),  -- Excel numérique 1234567890 -> retrouvé par le "+0"
 ('F02','1234567891', 1,0,'C1','A1','CL1','KIN'),  -- stocké SANS zéro, Excel texte 01234567891
 ('F03','00123456789',1,0,'C1','A1','CL1','KIN'),  -- 2 zéros, Excel numérique 123456789 (9 chiffres)
 ('F04','04444444444',1,0,'C1','A1','CL1','KIN'),  -- doublon : même compteur avec zéro…
 ('F05','4444444444', 1,0,'C1','A1','CL1','KIN'),  -- …et sans zéro (2 fiches)
 ('F06','06666666666',1,0,'C1','A1','CL1','KIN'),  -- déjà une assignation valide
 ('F07','07777777777',1,0,'C1','A1','CL1','KIN'),  -- assignation annulée (annule=1) mais is_valid=1
 ('F08','',           0,0,'C1','A1','CL1','KIN'),  -- installation annulée : compteur vidé
 ('F09','09999999990',1,0,'C1','A1','CL1','KIN'),  -- compteur DÉCLASSÉ 09999999999 remplacé par 09999999990
 ('F10','01010101011',1,0,'C1','A1','CL1','KIN'),  -- DÉCLASSÉ 01010101010 (ancienne installation encore active)
 ('F11','01111111111',1,0,'C1','A1','CLX','KIN'),  -- client supprimé (INNER JOIN t_param_identite)
 ('F12','01212121212',1,0,'C1','A1','CL1','KIN'),  -- contrôleur sans organisme
 ('F13','01313131313',1,0,'C1','A1','CL1','KIN'),  -- nom du contrôleur avec double espace dans Excel
 ('F14','01414141414',1,1,'C1','A1','CL1','KIN'),  -- fiche annulée (rejet normal)
 ('F16','01616161616',1,0,'C1','A1','CL1','LSH'),  -- fiche d'un autre site
 ('F17','41717171717',1,0,'C1','A1','CL1','KIN');  -- cas normal sans zéro initial

-- Assignations existantes
INSERT INTO t_param_assignation (id_assign,id_organe,id_fiche_identif,type_assignation,id_chef_operation,id_technicien,is_valid,annule) VALUES
 ('AS06','ORG1','F06','1','CHEF1','U3',1,0),
 ('AS07','ORG1','F07','1','CHEF1','U3',1,1);

-- Installations
INSERT INTO t_log_installation (id_install,ref_identific,numero_compteur,num_serie_cpteur_replaced,date_installation,annule,is_draft_install,type_installation) VALUES
 ('I08','F08','08888888888',NULL,'2025-01-10',1,0,'1'),            -- installation annulée
 ('I09','F09','09999999990','09999999999','2025-03-01',0,0,'2'),   -- remplacement : ancien compteur sans ligne d'installation
 ('I10a','F10','01010101010',NULL,'2024-06-01',0,0,'1'),           -- ancienne installation jamais clôturée
 ('I10b','F10','01010101011','01010101010','2025-04-01',0,0,'2');  -- remplacement

-- Stock compteurs (log_type 3 = "Accepté" : c'est ce que le code écrit pour un compteur remplacé)
INSERT INTO t_param_liste_compteurs VALUES
 ('09999999999','P1','3'),('01010101010','P1','3'),('09999999990','P1','2'),('01010101011','P1','2');
