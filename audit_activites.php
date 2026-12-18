<?php
// Module Audit — Journal d'activité (connexions + actions sensibles)
$mnu_title = "Journal d'audit";
$page_title = "Audit — Journal d'activité";
$parambase = "";
$active = "audit_activites";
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

// --- Accès réservé aux rôles d'administration (Service administratif) ---
if (!$utilisateur->estAdministration()) {
	http_response_code(403);
	die("Accès réservé à l'administration.");
}

function h($v)
{
	return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

$cat_labels = [
	'CONNEXION' => 'Connexion',
	'DECONNEXION' => 'Déconnexion',
	'ECHEC_CONNEXION' => 'Échec de connexion',
	'UTILISATEUR' => 'Utilisateur',
	'GROUPE' => 'Groupe / droits',
	'VALIDATION' => 'Validation',
	'SUPPRESSION' => 'Suppression',
	'ASSIGNATION' => 'Assignation',
	'IMPORT' => 'Import',
	'INSTALLATION' => 'Installation',
	'CONTROLE' => 'Contrôle',
	'CLIENT' => 'Client',
	'PARAM' => 'Paramètres',
	'AUTRE' => 'Autre',
];
// Classe de badge par catégorie
function cat_badge($cat)
{
	switch ($cat) {
		case 'CONNEXION': return 'success';
		case 'DECONNEXION': return 'secondary';
		case 'ECHEC_CONNEXION': return 'danger';
		case 'SUPPRESSION': return 'danger';
		case 'VALIDATION': return 'info';
		case 'UTILISATEUR':
		case 'GROUPE': return 'primary';
		case 'ASSIGNATION':
		case 'IMPORT': return 'warning';
		default: return 'light';
	}
}

function statut_badge($st)
{
	switch ($st) {
		case 'OK': return ['success', 'Réussi'];
		case 'ECHEC': return ['danger', 'Échec'];
		case 'REFUSE': return ['dark', 'Refusé (droit)'];
		case 'INDETERMINE': return ['secondary', 'Indéterminé'];
		default: return ['light', $st];
	}
}

$tab = ($_GET['tab'] ?? 'activite') === 'connexions' ? 'connexions' : 'activite';
$du = $_GET['du'] ?? date('Y-m-d', strtotime('-7 days'));
$au = $_GET['au'] ?? date('Y-m-d');
$fcat = $_GET['cat'] ?? '';
$fuser = trim($_GET['user'] ?? '');
$fstat = $_GET['statut'] ?? '';
if (!in_array($fstat, ['', 'OK', 'ECHEC', 'REFUSE', 'INDETERMINE'], true)) {
	$fstat = '';
}

$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$tables_ok = true;
$rows = $parCat = [];
try {
	$where = "date_evt >= ? AND date_evt < DATE_ADD(?, INTERVAL 1 DAY)";
	$params = [$du, $au];
	if ($tab === 'connexions') {
		$where .= " AND categorie IN ('CONNEXION','DECONNEXION','ECHEC_CONNEXION')";
	} else {
		$where .= " AND categorie NOT IN ('CONNEXION','DECONNEXION','ECHEC_CONNEXION')";
		if ($fcat !== '') {
			$where .= " AND categorie = ?";
			$params[] = $fcat;
		}
	}
	if ($fstat !== '') {
		$where .= " AND statut = ?";
		$params[] = $fstat;
	}
	if ($fuser !== '') {
		$where .= " AND (nom_utilisateur LIKE ? OR nom_complet LIKE ?)";
		$params[] = "%$fuser%";
		$params[] = "%$fuser%";
	}
	$st = $db->prepare("SELECT * FROM t_audit_activite WHERE $where ORDER BY date_evt DESC LIMIT 1000");
	$st->execute($params);
	$rows = $st->fetchAll(PDO::FETCH_ASSOC);
	// Répartition par catégorie sur la période (pour l'onglet activité)
	$st = $db->prepare("SELECT categorie, COUNT(*) n FROM t_audit_activite
		WHERE date_evt >= ? AND date_evt < DATE_ADD(?, INTERVAL 1 DAY)
		" . ($tab === 'connexions' ? "AND categorie IN ('CONNEXION','DECONNEXION','ECHEC_CONNEXION')" : "AND categorie NOT IN ('CONNEXION','DECONNEXION','ECHEC_CONNEXION')") . "
		GROUP BY categorie ORDER BY n DESC");
	$st->execute([$du, $au]);
	$parCat = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
	$tables_ok = false;
}
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_WARNING);

function qs($extra = [])
{
	return 'audit_activites.php?' . http_build_query(array_merge($_GET, $extra));
}
?>
<!doctype html>
<html lang="fr">

<head>
	<?php include_once "layout_style.php"; ?>
	<style>
		.audit-page h2 { word-break: break-word; }
		.audit-filters { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; margin-bottom: 1rem; }
		.audit-filters label { margin: 0; }
		.audit-filters .form-control { width: auto; }
		.audit-motifs { display: flex; flex-wrap: wrap; gap: .4rem; }
		.audit-motifs .badge { font-size: .8rem; padding: .5em .65em; font-weight: 500; }
		.audit-tabs { margin-bottom: 1rem; }
		table.audit-table { width: 100%; margin-bottom: 0; }
		.audit-table th, .audit-table td { vertical-align: middle; }
		.audit-table .col-date { width: 150px; white-space: nowrap; }
		.audit-table .col-cat { width: 150px; }
		.audit-table .col-ip { width: 120px; white-space: nowrap; }
		.audit-cible { word-break: break-word; font-family: monospace; font-size: .85rem; color: var(--encre-3); }
		.audit-action { word-break: break-word; }
		.audit-ua { max-width: 220px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; display: inline-block; vertical-align: middle; color: var(--encre-3); font-size: .8rem; }
		@media (max-width: 575.98px) { .audit-ua { max-width: 120px; } }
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

					<ul class="nav nav-tabs audit-tabs">
						<li class="nav-item"><a class="nav-link <?php echo $tab === 'activite' ? 'active' : ''; ?>" href="audit_activites.php?tab=activite">Activité</a></li>
						<li class="nav-item"><a class="nav-link <?php echo $tab === 'connexions' ? 'active' : ''; ?>" href="audit_activites.php?tab=connexions">Connexions</a></li>
						<li class="nav-item"><a class="nav-link" href="audit_imports.php">Imports</a></li>
					</ul>

					<?php if (!$tables_ok) { ?>
						<div class="alert alert-warning">La table d'audit n'existe pas encore. Exécuter <code>db/migrations/2026_12_03_audit_activite.sql</code> dans phpMyAdmin (après une sauvegarde).</div>
					<?php } else { ?>
						<form class="audit-filters" method="get">
							<input type="hidden" name="tab" value="<?php echo h($tab); ?>">
							<label>Du</label><input type="date" name="du" class="form-control form-control-sm" value="<?php echo h($du); ?>">
							<label>au</label><input type="date" name="au" class="form-control form-control-sm" value="<?php echo h($au); ?>">
							<input type="text" name="user" class="form-control form-control-sm" placeholder="Utilisateur" value="<?php echo h($fuser); ?>" style="max-width:180px">
							<?php if ($tab === 'activite') { ?>
								<select name="cat" class="form-control form-control-sm" style="max-width:190px">
									<option value="">Toutes catégories</option>
									<?php foreach ($cat_labels as $k => $lib) {
										if (in_array($k, ['CONNEXION', 'DECONNEXION', 'ECHEC_CONNEXION'])) continue; ?>
										<option value="<?php echo h($k); ?>" <?php echo $fcat === $k ? 'selected' : ''; ?>><?php echo h($lib); ?></option>
									<?php } ?>
								</select>
							<?php } ?>
							<select name="statut" class="form-control form-control-sm" style="max-width:170px">
								<option value="">Tous statuts</option>
								<?php foreach (['OK', 'ECHEC', 'REFUSE', 'INDETERMINE'] as $k) { ?>
									<option value="<?php echo h($k); ?>" <?php echo $fstat === $k ? 'selected' : ''; ?>><?php echo h(statut_badge($k)[1]); ?></option>
								<?php } ?>
							</select>
							<button class="btn btn-sm btn-primary">Afficher</button>
						</form>

						<?php if ($parCat) { ?>
							<div class="card mb-3">
								<div class="card-body">
									<h6 class="mb-2"><?php echo $tab === 'connexions' ? 'Connexions sur la période' : 'Activité sur la période'; ?></h6>
									<div class="audit-motifs">
										<?php foreach ($parCat as $c) { ?>
											<span class="badge badge-<?php echo cat_badge($c['categorie']); ?>"><?php echo h($cat_labels[$c['categorie']] ?? $c['categorie']); ?> : <?php echo (int)$c['n']; ?></span>
										<?php } ?>
									</div>
								</div>
							</div>
						<?php } ?>

						<div class="table-responsive">
							<table class="table table-sm table-hover audit-table">
								<thead>
									<?php if ($tab === 'connexions') { ?>
										<tr>
											<th class="col-date">Date / heure</th>
											<th>Utilisateur</th>
											<th class="col-cat">Type</th>
											<th>Détail</th>
											<th class="col-ip">IP</th>
											<th>Appareil</th>
										</tr>
									<?php } else { ?>
										<tr>
											<th class="col-date">Date / heure</th>
											<th>Utilisateur</th>
											<th class="col-cat">Catégorie</th>
											<th>Action</th>
											<th>Cible</th>
											<th>Statut</th>
											<th class="col-ip">IP</th>
										</tr>
									<?php } ?>
								</thead>
								<tbody>
									<?php if (!$rows) { ?>
										<tr>
											<td colspan="7" class="text-center text-muted">Aucune activité sur la période</td>
										</tr>
									<?php } ?>
									<?php foreach ($rows as $r) {
										$who = $r['nom_complet'] ?: ($r['nom_utilisateur'] ?: $r['code_utilisateur']);
										if ($tab === 'connexions') { ?>
											<tr<?php echo $r['statut'] === 'ECHEC' ? ' class="table-danger"' : ''; ?>>
												<td class="col-date"><?php echo h(date('d/m/Y H:i:s', strtotime($r['date_evt']))); ?></td>
												<td><?php echo h($who); ?></td>
												<td class="col-cat"><span class="badge badge-<?php echo cat_badge($r['categorie']); ?>"><?php echo h($cat_labels[$r['categorie']] ?? $r['categorie']); ?></span></td>
												<td class="audit-action"><?php echo h($r['action']); ?></td>
												<td class="col-ip"><?php echo h($r['ip']); ?></td>
												<td><span class="audit-ua" title="<?php echo h($r['user_agent']); ?>"><?php echo h($r['user_agent']); ?></span></td>
											</tr>
										<?php } else {
											$sb = statut_badge($r['statut']); ?>
											<tr<?php echo in_array($r['statut'], ['ECHEC', 'REFUSE'], true) ? ' class="table-danger"' : ''; ?>>
												<td class="col-date"><?php echo h(date('d/m/Y H:i:s', strtotime($r['date_evt']))); ?></td>
												<td><?php echo h($who); ?></td>
												<td class="col-cat"><span class="badge badge-<?php echo cat_badge($r['categorie']); ?>"><?php echo h($cat_labels[$r['categorie']] ?? $r['categorie']); ?></span></td>
												<td class="audit-action"><?php echo h($r['action']); ?></td>
												<td class="audit-cible"><?php echo h($r['cible']); ?></td>
												<td><span class="badge badge-<?php echo $sb[0]; ?>"><?php echo h($sb[1]); ?></span></td>
												<td class="col-ip"><?php echo h($r['ip']); ?></td>
											</tr>
									<?php }
									} ?>
								</tbody>
							</table>
						</div>
						<?php if (count($rows) >= 1000) { ?>
							<p class="text-muted mt-2"><small>Affichage limité aux 1000 dernières lignes. Affinez la période ou le filtre.</small></p>
						<?php } ?>
					<?php } ?>
				</div>
			</div>
		</div>
	</div>
	<?php include_once "layout_script.php"; ?>
</body>

</html>
