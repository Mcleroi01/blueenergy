<?php
/**
 * Accélère la base. Aucune donnée n'est modifiée. À lancer une fois :
 *
 *     php db/migrations/2026_12_17_performances.php --essai    (liste ce qui serait fait)
 *     php db/migrations/2026_12_17_performances.php
 *
 * 1. Passe en InnoDB les tables encore en MyISAM, dont t_main_data : MyISAM relit
 *    chaque fiche sur le disque et bloque toute la table pendant un enregistrement.
 * 2. Ajoute les index manquants (ceux qui existent déjà, sous n'importe quel nom,
 *    sont laissés tels quels).
 *
 * Sauvegarder la base avant, et lancer hors des heures de travail : chaque table est
 * bloquée pendant sa conversion. Relancer le script est sans effet.
 */
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}
chdir(dirname(__DIR__, 2));
require 'vendor/autoload.php';
require 'classes/Database.php';

$essai = in_array('--essai', $argv, true);
$db = (new Database())->getConnection();
if (!$db) exit("Connexion à la base impossible.\n");
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$index = [
	// table => [colonnes, ...]
	't_main_data' => [['annule', 'date_identification']],
	't_log_installation' => [['annule', 'date_fin_installation'], ['numero_compteur'], ['code_installateur'], ['chef_equipe']],
	't_log_controle' => [['annule', 'date_controle'], ['chef_equipe_control']],
	't_log_installation_materiels' => [['ref_identification']],
	't_log_identification_materiels' => [['ref_identification']],
	't_log_installation_users' => [['ref_inst_'], ['ref_user']],
	't_log_controle_observations' => [['ref_fiche_control']],
	't_log_controle_fraudes' => [['ref_fiche_control']],
	't_main_data_gallery' => [['ref_fiche']],
	't_log_life_compteur' => [['ref_id_compteur'], ['ref_fiche_ident_actuel']],
	't_param_notification_log' => [['ref_identif'], ['id_site', 'date_creation_ticket']],
	't_param_assignation' => [['id_technicien'], ['id_chef_operation'], ['type_assignation', 'is_valid']],
	't_param_adresse_entity' => [['category_id'], ['parent_id']],
	't_param_liste_compteurs' => [['site_id_affectation']],
	't_utilisateurs' => [['chef_equipe_id'], ['id_group']],
	'ts_assignation_group' => [['id_group_']],
];

$erreurs = 0;
$faire = function ($libelle, $sql) use ($db, $essai, &$erreurs) {
	echo ($essai ? '[essai] ' : '') . $libelle . ' ... ';
	if ($essai) {
		echo "à faire\n";
		return;
	}
	$t = microtime(true);
	try {
		$db->exec($sql);
		printf("fait (%.1f s)\n", microtime(true) - $t);
	} catch (PDOException $e) {
		$erreurs++;
		echo "ÉCHEC : " . $e->getMessage() . "\n";
	}
};

$tables = $db->query("SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' AND engine = 'MyISAM' ORDER BY table_name")->fetchAll(PDO::FETCH_COLUMN);
foreach ($tables as $t) {
	$faire("$t : MyISAM vers InnoDB", "ALTER TABLE `$t` ENGINE=InnoDB");
}

$colonnes = $db->prepare("SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ?");
$existants = $db->prepare("SELECT GROUP_CONCAT(column_name ORDER BY seq_in_index) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? GROUP BY index_name");
foreach ($index as $table => $liste) {
	$colonnes->execute([$table]);
	$cols = $colonnes->fetchAll(PDO::FETCH_COLUMN);
	$existants->execute([$table]);
	$deja = $existants->fetchAll(PDO::FETCH_COLUMN);
	foreach ($liste as $c) {
		$suite = implode(',', $c);
		if (array_diff($c, $cols)) {
			echo "$table ($suite) : colonne absente, ignoré\n";
			continue;
		}
		foreach ($deja as $d) {
			if (strpos("$d,", "$suite,") === 0) continue 2;
		}
		$nom = 'idx_perf_' . substr(implode('_', $c), 0, 50);
		$faire("$table : index sur $suite", "ALTER TABLE `$table` ADD INDEX `$nom` (`" . implode('`,`', $c) . "`)");
	}
}

if (!$essai) {
	foreach (array_unique(array_merge($tables, array_keys($index))) as $t) {
		$db->query("ANALYZE TABLE `$t`")->fetchAll();
	}
}
echo $erreurs ? "Terminé avec $erreurs erreur(s).\n" : "Terminé.\n";
exit($erreurs ? 1 : 0);
