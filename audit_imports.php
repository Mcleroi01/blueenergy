<?php
// Module Audit — Journal des imports (assignation en masse)
$mnu_title = "Audit — Journal des imports";
$page_title = "Audit — Journal des imports";
$parambase = "";
$active = "audit_imports";
require_once 'vendor/autoload.php';
require_once 'loader/init.php';
Autoloader::Load('classes');
include_once 'core.php';
header('Content-type: text/html;charset=utf-8');
$database = new Database();
$db = $database->getConnection();
$utilisateur = new Utilisateur($db);
if ($utilisateur->is_logged_in() == false) {
	$utilisateur->redirect('login.php');
}
$utilisateur->readOne();
// Réservé aux rôles d'administration (Service administratif)
if (!$utilisateur->estAdministration()) {
	http_response_code(403);
	die("Accès réservé à l'administration.");
}

function h($v)
{
	return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

$libelles = [
	'OK' => 'Assigné',
	'NON_TROUVE' => 'Compteur introuvable',
	'EN_STOCK_NON_INSTALLE' => 'En stock, jamais installé',
	'FICHE_NON_INSTALLEE' => 'Non installé / installation annulée',
	'FICHE_ANNULEE' => 'Fiche annulée',
	'COMPTEUR_DECLASSE' => 'Compteur déclassé (remplacé)',
	'DOUBLON_ZERO_SANS_ZERO' => 'Doublon avec / sans zéro',
	'FICHE_INCOMPLETE' => 'Fiche incomplète',
	'SITE_DIFFERENT' => 'Site différent',
	'ECHEC_ECRITURE' => "Échec d'enregistrement",
	'DEJA_ASSIGNE' => 'Déjà assigné',
	'DOUBLON_FICHIER' => 'Doublon dans le fichier',
	'CONTROLEUR_INCONNU' => 'Contrôleur inconnu',
	'CONTROLEUR_AMBIGU' => 'Contrôleur ambigu',
	'CONTROLEUR_MANQUANT' => 'Contrôleur manquant',
	'FORMAT_INVALIDE' => 'Numéro invalide',
	'INSTALLATION_REPRISE' => 'Installation reprise',
	'IDENTIFICATION_REPRISE' => 'Identification reprise',
	'DEJA_ENREGISTREE' => 'Déjà enregistrée',
	'SANS_COMPTEUR_IGNOREE' => 'Sans compteur, non importée',
	'A_CORRIGER' => 'À corriger',
];

$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$tables_ok = true;
$imports = $lignes = $parCode = [];
$import = null;
$id_import = $_GET['id'] ?? '';
$code = $_GET['code'] ?? '';
$du = $_GET['du'] ?? date('Y-m-d', strtotime('-30 days'));
$au = $_GET['au'] ?? date('Y-m-d');
try {
	if ($id_import !== '') {
		$st = $db->prepare("SELECT a.* FROM t_audit_import a WHERE a.id_import = ?");
		$st->execute([$id_import]);
		$import = $st->fetch(PDO::FETCH_ASSOC);
		$st = $db->prepare("SELECT code_resultat, COUNT(*) n FROM t_audit_import_ligne WHERE id_import = ? GROUP BY code_resultat ORDER BY n DESC");
		$st->execute([$id_import]);
		$parCode = $st->fetchAll(PDO::FETCH_ASSOC);
		$sql = "SELECT * FROM t_audit_import_ligne WHERE id_import = ?";
		$p = [$id_import];
		if ($code !== '') {
			$sql .= " AND code_resultat = ?";
			$p[] = $code;
		}
		$st = $db->prepare($sql . " ORDER BY num_ligne");
		$st->execute($p);
		$lignes = $st->fetchAll(PDO::FETCH_ASSOC);
	} else {
		$st = $db->prepare("SELECT a.* FROM t_audit_import a
			WHERE a.date_debut >= ? AND a.date_debut < DATE_ADD(?, INTERVAL 1 DAY) ORDER BY a.date_debut DESC LIMIT 500");
		$st->execute([$du, $au]);
		$imports = $st->fetchAll(PDO::FETCH_ASSOC);
		// Santé : motifs de rejet sur la période
		$st = $db->prepare("SELECT l.code_resultat, COUNT(*) n FROM t_audit_import_ligne l JOIN t_audit_import a ON a.id_import = l.id_import
			WHERE a.date_debut >= ? AND a.date_debut < DATE_ADD(?, INTERVAL 1 DAY) GROUP BY l.code_resultat ORDER BY n DESC");
		$st->execute([$du, $au]);
		$parCode = $st->fetchAll(PDO::FETCH_ASSOC);
	}
	// Noms des utilisateurs (requête séparée : pas de JOIN entre collations différentes)
	$codes = array_unique(array_filter(array_merge(array_column($imports, 'n_user_create'), $import ? [$import['n_user_create']] : [])));
	$noms = [];
	if ($codes) {
		$st = $db->prepare("SELECT code_utilisateur, nom_complet FROM t_utilisateurs WHERE code_utilisateur IN (" . implode(',', array_fill(0, count($codes), '?')) . ")");
		$st->execute(array_values($codes));
		$noms = $st->fetchAll(PDO::FETCH_KEY_PAIR);
	}
	foreach ($imports as &$i) {
		$i['nom_complet'] = $noms[$i['n_user_create']] ?? '';
	}
	unset($i);
	if ($import) {
		$import['nom_complet'] = $noms[$import['n_user_create']] ?? '';
	}
} catch (PDOException $e) {
	$tables_ok = false;
}
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_WARNING);
?>
<!doctype html>
<html lang="fr">

<head>
	<?php include_once "layout_style.php"; ?>
	<style>
		.audit-page h2 { word-break: break-word; }
		.audit-file-title { word-break: break-all; font-size: 1.05rem; margin-bottom: .35rem; }
		.audit-chips { display: flex; flex-wrap: wrap; gap: .4rem; align-items: center; }
		.audit-chips .badge { font-size: .8rem; padding: .45em .6em; }
		.audit-summary { display: flex; flex-wrap: wrap; gap: .4rem; }
		.audit-summary .badge { font-size: .82rem; padding: .5em .75em; }
		.audit-motifs { display: flex; flex-wrap: wrap; gap: .4rem; }
		.audit-motifs .badge { font-size: .8rem; padding: .5em .65em; font-weight: 500; }
		.audit-filters { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
		.audit-filters label { margin: 0; }
		.audit-filters .form-control { width: auto; }
		table.audit-table { width: 100%; margin-bottom: 0; }
		.audit-table th, .audit-table td { vertical-align: middle; }
		.audit-file { display: inline-block; max-width: 260px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; vertical-align: middle; }
		.audit-table .col-num { width: 70px; text-align: center; white-space: nowrap; }
		.audit-table .col-date { width: 140px; white-space: nowrap; }
		.audit-table .col-act { width: 92px; white-space: nowrap; text-align: right; }
		.audit-counts { white-space: nowrap; }
		.audit-counts .badge { min-width: 30px; font-weight: 600; }
		.audit-msg { white-space: normal; word-break: break-word; min-width: 220px; }
		.audit-ctrl { word-break: break-word; }
		.audit-meter { font-variant-numeric: tabular-nums; white-space: nowrap; }
		@media (max-width: 575.98px) { .audit-file { max-width: 150px; } }
	</style>
</head>

<body>
	<div id="loader" class="loader loader-default"></div>
	<div class="dashboard-main-wrapper">
		<?php
		include_once "layout_top_bar.php";
		include_once "layout_side_bar.php";
		?>
		<div class="dashboard-wrapper" id="dashboard">
			<div class="dashboard-ecommerce">
				<div class="container-fluid dashboard-content audit-page">
					<div class="page-header">
						<h2><?php echo h($mnu_title); ?></h2>
					</div>

					<ul class="nav nav-tabs" style="margin-bottom:1rem">
						<li class="nav-item"><a class="nav-link" href="audit_activites.php?tab=activite">Activité</a></li>
						<li class="nav-item"><a class="nav-link" href="audit_activites.php?tab=connexions">Connexions</a></li>
						<li class="nav-item"><a class="nav-link active" href="audit_imports.php">Imports</a></li>
					</ul>

					<?php if (!$tables_ok) { ?>
						<div class="alert alert-warning">Les tables d'audit n'existent pas encore. Exécuter <code>db/migrations/2026_12_03_audit_import.sql</code> dans phpMyAdmin (après une sauvegarde).</div>
					<?php } elseif ($id_import !== '' && $import) { ?>
						<p><a href="audit_imports.php" class="btn btn-sm btn-outline-secondary">&larr; Tous les imports</a></p>
						<div class="card">
							<div class="card-body">
								<h5 class="audit-file-title"><?php echo h($import['nom_fichier']); ?></h5>
								<p class="mb-2 text-muted">Par <strong><?php echo h($import['nom_complet'] ?: $import['n_user_create']); ?></strong>, le <?php echo h(date('d/m/Y H:i', strtotime($import['date_debut']))); ?> — statut : <?php echo h($import['statut']); ?></p>
								<div class="audit-summary">
									<span class="badge badge-secondary"><?php echo (int)$import['nb_lignes']; ?> lignes</span>
									<span class="badge badge-success"><?php echo (int)$import['nb_succes']; ?> enregistrés</span>
									<span class="badge badge-warning"><?php echo (int)$import['nb_avertissements']; ?> avertissements</span>
									<span class="badge badge-danger"><?php echo (int)$import['nb_erreurs']; ?> erreurs</span>
								</div>
							</div>
						</div>
						<div class="mt-3 mb-2 audit-chips">
							<span class="text-muted mr-1">Filtrer :</span>
							<a href="?id=<?php echo h(urlencode($id_import)); ?>" class="badge badge-<?php echo $code === '' ? 'primary' : 'light'; ?>">Tout</a>
							<?php foreach ($parCode as $c) { ?>
								<a href="?id=<?php echo h(urlencode($id_import)); ?>&code=<?php echo h(urlencode($c['code_resultat'])); ?>" class="badge badge-<?php echo $code === $c['code_resultat'] ? 'primary' : 'light'; ?>"><?php echo h($libelles[$c['code_resultat']] ?? $c['code_resultat']); ?> (<?php echo (int)$c['n']; ?>)</a>
							<?php } ?>
						</div>
						<div class="table-responsive">
							<table class="table table-sm table-striped audit-table">
								<thead>
									<tr>
										<th class="col-num">Ligne</th>
										<th>Valeur fichier</th>
										<th>Compteur</th>
										<th>Contrôleur</th>
										<th>Résultat</th>
										<th>Message</th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ($lignes as $l) {
										$cls = $l['statut'] === 'success' ? 'success' : ($l['statut'] === 'warning' ? 'warning' : 'danger'); ?>
										<tr>
											<td class="col-num"><?php echo (int)$l['num_ligne']; ?></td>
											<td class="audit-meter"><?php echo h($l['valeur_fichier']); ?></td>
											<td class="audit-meter"><?php echo h($l['compteur_normalise']); ?></td>
											<td class="audit-ctrl"><?php echo h($l['controleur']); ?></td>
											<td><span class="badge badge-<?php echo $cls; ?>"><?php echo h($libelles[$l['code_resultat']] ?? $l['code_resultat']); ?></span></td>
											<td class="audit-msg"><?php echo h($l['message']); ?></td>
										</tr>
									<?php } ?>
								</tbody>
							</table>
						</div>
					<?php } else { ?>
						<form class="form-inline mb-3 audit-filters" method="get">
							<label>Du</label><input type="date" name="du" class="form-control form-control-sm" value="<?php echo h($du); ?>">
							<label>au</label><input type="date" name="au" class="form-control form-control-sm" value="<?php echo h($au); ?>">
							<button class="btn btn-sm btn-primary">Afficher</button>
						</form>
						<?php if ($parCode) { ?>
							<div class="card mb-3">
								<div class="card-body">
									<h6 class="mb-2">Motifs sur la période</h6>
									<div class="audit-motifs">
										<?php foreach ($parCode as $c) { ?>
											<span class="badge badge-<?php echo $c['code_resultat'] === 'OK' ? 'success' : 'light'; ?>"><?php echo h($libelles[$c['code_resultat']] ?? $c['code_resultat']); ?> : <?php echo (int)$c['n']; ?></span>
										<?php } ?>
									</div>
								</div>
							</div>
						<?php } ?>
						<div class="table-responsive">
							<table class="table table-sm table-hover audit-table">
								<thead>
									<tr>
										<th class="col-date">Date</th>
										<th>Utilisateur</th>
										<th>Fichier</th>
										<th class="col-num">Lignes</th>
										<th>Résultat <small class="text-muted">(enregistrés / avert. / erreurs)</small></th>
										<th>Statut</th>
										<th class="col-act"></th>
									</tr>
								</thead>
								<tbody>
									<?php if (!$imports) { ?>
										<tr>
											<td colspan="7" class="text-center text-muted">Aucun import sur la période</td>
										</tr>
									<?php } ?>
									<?php foreach ($imports as $i) {
										$incoherent = ((int)$i['nb_succes'] + (int)$i['nb_erreurs'] + (int)$i['nb_avertissements']) !== (int)$i['nb_lignes']; ?>
										<tr<?php echo $incoherent ? ' class="table-danger"' : ''; ?>>
											<td class="col-date"><?php echo h(date('d/m/Y H:i', strtotime($i['date_debut']))); ?></td>
											<td><?php echo h($i['nom_complet'] ?: $i['n_user_create']); ?></td>
											<td><span class="audit-file" title="<?php echo h($i['nom_fichier']); ?>"><?php echo h($i['nom_fichier']); ?></span></td>
											<td class="col-num"><?php echo (int)$i['nb_lignes']; ?></td>
											<td class="audit-counts">
												<span class="badge badge-success" title="Enregistrés"><?php echo (int)$i['nb_succes']; ?></span>
												<span class="badge badge-warning" title="Avertissements"><?php echo (int)$i['nb_avertissements']; ?></span>
												<span class="badge badge-danger" title="Erreurs"><?php echo (int)$i['nb_erreurs']; ?></span>
											</td>
											<td><?php echo h($i['statut']); ?></td>
											<td class="col-act"><a href="?id=<?php echo h(urlencode($i['id_import'])); ?>" class="btn btn-sm btn-outline-primary">Détail</a></td>
										</tr>
									<?php } ?>
								</tbody>
							</table>
						</div>
					<?php } ?>
				</div>
			</div>
		</div>
	</div>
	<?php include_once "layout_script.php"; ?>
</body>

</html>
