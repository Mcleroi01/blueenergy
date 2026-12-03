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
