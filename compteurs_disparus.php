<?php
// Module « Compteurs disparus » : détection, récupération et suivi
$mnu_title = "Compteurs disparus";
$page_title = "Compteurs disparus";
$parambase = "";
$active = "compteurs_disparus";
require_once 'vendor/autoload.php';
require_once 'loader/init.php';
Autoloader::Load('classes');
include_once 'core.php';
$database = new Database();
$db = $database->getConnection();
$utilisateur = new Utilisateur($db);
if ($utilisateur->is_logged_in() == false) {
	$utilisateur->redirect('login.php');
}
$utilisateur->readOne();
if (!$utilisateur->peutRecupererDisparus()) {
	http_response_code(403);
	die("Accès refusé : droit « Récupérer les compteurs disparus » requis.");
}
if (session_status() !== PHP_SESSION_ACTIVE) {
	session_start();
}

function h($v)
{
	return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}
function date_fr($d, $heure = true)
{
	if (!$d || strpos((string)$d, '0000') === 0) return '—';
	$t = strtotime($d);
	return $t ? date($heure ? 'd/m/Y H:i' : 'd/m/Y', $t) : h($d);
}

$mod = new CompteursDisparus($db, $utilisateur);
$tables_ok = $mod->tablesPresentes();
$nomsSites = $tables_ok ? $mod->nomsSites() : [];
function nom_site($code)
{
	global $nomsSites;
	$code = (string)$code;
	return $code === '' ? '' : ($nomsSites[$code] ?? $code);
}

if (empty($_SESSION['cd_csrf'])) {
	$_SESSION['cd_csrf'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['cd_csrf'];

// ---------------- Filtres (GET) ----------------
$statut = $_GET['statut'] ?? CompteursDisparus::S_A_TRAITER;
if (!isset(CompteursDisparus::STATUTS[$statut])) {
	$statut = CompteursDisparus::S_A_TRAITER;
}
$filtres = [
	'type'  => $_GET['type'] ?? '',
	'raison' => $_GET['raison'] ?? '',
	'site'  => $_GET['site'] ?? '',
	'q'     => trim($_GET['q'] ?? ''),
	'reassignable' => $_GET['reass'] ?? '',
];
$page = max(1, (int)($_GET['page'] ?? 1));
$parPage = 50;

function url_cd(array $extra = [], array $retirer = [])
{
	$base = array_intersect_key($_GET, array_flip(['statut', 'type', 'raison', 'site', 'q', 'reass', 'page']));
	foreach ($retirer as $k) unset($base[$k]);
	$p = array_filter(array_merge($base, $extra), fn($v) => $v !== '' && $v !== null);
	return 'compteurs_disparus.php' . ($p ? '?' . http_build_query($p) : '');
}

// ---------------- Actions (POST) ----------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tables_ok) {
	$flash = ['type' => 'danger', 'titre' => '', 'details' => []];
	if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
		$flash['titre'] = "Session expirée : rechargez la page et recommencez.";
	} else {
		$ids = array_map('intval', (array)($_POST['ids'] ?? []));
		$action = $_POST['action'] ?? '';
		try {
			switch ($action) {
				case 'analyser':
					$r = $mod->analyser();
					$flash = ['type' => 'success', 'titre' => "Analyse terminée en " . number_format($r['duree_ms'] / 1000, 1, ',', ' ') . " s : "
						. "{$r['detectes']} compteur(s) disparu(s) détecté(s) — {$r['nouveaux']} nouveau(x), {$r['resolus']} résolu(s) ailleurs"
						. ($r['rouverts'] ? ", {$r['rouverts']} réapparu(s)" : ''), 'details' => []];
					break;
				case 'reassigner':
					$ctl = trim((string)($_POST['controleur'] ?? ''));
					if ($ctl === '' || !$ids) {
						$flash['titre'] = "Choisissez au moins un compteur et un contrôleur.";
						break;
					}
					$r = $mod->reassigner($ids, $ctl);
					$flash = [
						'type' => $r['ok'] && !$r['refus'] ? 'success' : ($r['ok'] ? 'warning' : 'danger'),
						'titre' => "{$r['ok']} compteur(s) récupéré(s) et réassigné(s)" . ($r['refus'] ? ", " . count($r['refus']) . " non traité(s)" : ''),
						'details' => $r['refus'],
					];
					break;
				case 'liberer':
					if (!$ids) {
						$flash['titre'] = "Aucun compteur sélectionné.";
						break;
					}
					$r = $mod->liberer($ids, (string)($_POST['motif'] ?? ''));
					$flash = [
						'type' => $r['ok'] && !$r['refus'] ? 'success' : ($r['ok'] ? 'warning' : 'danger'),
						'titre' => "{$r['ok']} compteur(s) libéré(s) : ils peuvent de nouveau être assignés normalement" . ($r['refus'] ? ", " . count($r['refus']) . " non traité(s)" : ''),
						'details' => $r['refus'],
					];
					break;
				case 'ignorer':
					$r = $mod->ignorer($ids, (string)($_POST['motif'] ?? ''));
					$flash = [
						'type' => $r['ok'] && !$r['refus'] ? 'success' : ($r['ok'] ? 'warning' : 'danger'),
						'titre' => "{$r['ok']} compteur(s) classé(s) « Ignoré »",
						'details' => $r['refus'],
					];
					break;
				case 'rouvrir':
					$r = $mod->rouvrir($ids);
					$flash = ['type' => $r['ok'] ? 'success' : 'warning', 'titre' => "{$r['ok']} compteur(s) remis « À traiter »", 'details' => $r['refus']];
					break;
				case 'reverifier':
					$r = $mod->reverifier($ids);
					$flash = [
						'type' => $r['ok'] ? 'success' : 'info',
						'titre' => "{$r['ok']} compteur(s) de nouveau visible(s) (classé(s) « Résolus »), {$r['toujours']} toujours disparu(s)",
						'details' => [],
					];
					break;
				default:
					$flash['titre'] = "Action inconnue.";
			}
		} catch (\Throwable $e) {
			$flash = ['type' => 'danger', 'titre' => "Erreur : " . $e->getMessage(), 'details' => []];
		}
	}
	$_SESSION['cd_flash'] = $flash;
	// Retour sur la même vue (seulement des paramètres connus)
	parse_str((string)($_POST['retour'] ?? ''), $ret);
	$ret = array_intersect_key($ret, array_flip(['statut', 'type', 'raison', 'site', 'q', 'reass', 'page']));
	header('Location: compteurs_disparus.php' . ($ret ? '?' . http_build_query($ret) : ''));
	exit;
}

// ---------------- Export Excel (CSV) ----------------
if ($tables_ok && isset($_GET['export'])) {
	$lignes = $mod->exporter($statut, $filtres);
	$nom = 'compteurs_disparus_' . strtolower($statut) . '_' . date('Ymd_His') . '.csv';
	header('Content-Type: text/csv; charset=UTF-8');
	header('Content-Disposition: attachment; filename="' . $nom . '"');
	$out = fopen('php://output', 'w');
	fwrite($out, "\xEF\xBB\xBF");
	fputcsv($out, ['Compteur', 'Fiche', 'Type', 'Raisons', 'Réassignable', 'Site', 'Contrôleur', 'Assigné le', 'Assigné par', 'Détecté le', 'Statut', 'Traité le', 'Traité par', 'Action', 'Nouvelle assignation'], ';');
	foreach ($lignes as $l) {
		$rs = array_map(fn($c) => CompteursDisparus::RAISONS[$c][0] ?? $c, array_filter(explode(',', (string)$l['raisons'])));
		fputcsv($out, [
			$l['compteur'], $l['id_fiche'],
			$l['type_cas'] === 'INVISIBLE' ? 'Assigné mais invisible' : 'Jamais enregistré',
			implode(' / ', $rs), $l['reassignable'] ? 'Oui' : 'Non', nom_site($l['site_fiche']), $l['controleur_nom'],
			$l['date_assignation'], $l['assigne_par'], $l['date_detection'],
			CompteursDisparus::STATUTS[$l['statut']] ?? $l['statut'], $l['date_traitement'], $l['traite_par_nom'],
			$l['action_detail'], $l['nouvel_id_assign'],
		], ';');
	}
	fclose($out);
	exit;
}

header('Content-type: text/html;charset=utf-8');
$flash = $_SESSION['cd_flash'] ?? null;
unset($_SESSION['cd_flash']);

$erreur_chargement = '';
if ($tables_ok) {
	$ancienMode = $db->getAttribute(PDO::ATTR_ERRMODE);
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	try {
		$compteurs = $mod->compteursParStatut();
		$ind = $mod->indicateurs();
		$liste = $mod->lister($statut, $filtres, $page, $parPage);
		$sites = $mod->sites();
		$controleurs = $mod->controleurs();
		$analyse = $mod->derniereAnalyse();
		$pages = max(1, (int)ceil($liste['total'] / $parPage));
		$recuperes = $compteurs['RECUPERE'] + $compteurs['LIBERE'] + $compteurs['RESOLU'];
		$ctlParSite = [];
		foreach ($controleurs as $c) {
			$ctlParSite[$c['intitule_site'] ?: ($c['site_id'] ?: 'Sans site')][] = $c;
		}
	} catch (\Throwable $e) {
		$tables_ok = false;
		$erreur_chargement = $e->getMessage();
	} finally {
		$db->setAttribute(PDO::ATTR_ERRMODE, $ancienMode);
	}
}
$aTraiter = $statut === CompteursDisparus::S_A_TRAITER;
$ignores = $statut === CompteursDisparus::S_IGNORE;
$selectionnable = $aTraiter || $ignores;
$filtreActif = $filtres['type'] !== '' || $filtres['raison'] !== '' || $filtres['site'] !== '' || $filtres['q'] !== '' || $filtres['reassignable'] !== '';

function badge_raison($code)
{
	$r = CompteursDisparus::RAISONS[$code] ?? [$code, '', false];
	$cls = $r[2] ? 'cd-raison-ok' : 'cd-raison-ko';
	return '<span class="cd-raison ' . $cls . '" data-toggle="tooltip" title="' . h($r[1]) . '">' . h($r[0]) . '</span>';
}
?>
<!doctype html>
<html lang="fr">

<head>
	<?php include_once "layout_style.php"; ?>
	<style>
		.cd { --cd-vert: var(--succes); --cd-orange: var(--alerte); --cd-rouge: var(--danger); --cd-bleu: var(--bleu-600); --cd-gris: var(--encre-3); --cd-bord: var(--filet); --cd-fond: var(--survol); }
		.cd .cd-tete { margin-bottom: 1.25rem; }
		.cd .cd-analyse { margin-top: 12px; }
		.cd .cd-sous { color: var(--cd-gris); margin: 0; max-width: 720px; }
		.cd .cd-analyse { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
		.cd .cd-analyse small { color: var(--cd-gris); }
		.cd .cd-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 16px; margin-bottom: 1.25rem; }
		.cd .cd-kpi { display: grid; grid-template-columns: auto 1fr; gap: 2px 14px; align-content: start; padding: 18px; border: 1px solid var(--filet); border-radius: 18px; background-color: var(--surface); color: var(--encre-2); text-decoration: none; transition: box-shadow .15s; }
		.cd .cd-kpi .pt-pastille { grid-row: 1 / 3; }
		.cd .cd-kpi .d { grid-column: 1 / -1; margin-top: 8px; }
		.cd a.cd-kpi:hover { box-shadow: 0 10px 26px rgba(13, 47, 67, .14); color: var(--encre); }
		.cd .cd-kpi .n { font-size: 1.9rem; font-weight: 700; line-height: 1; color: var(--encre); }
		.cd .cd-kpi .l { font-weight: 600; }
		.cd .cd-kpi .d { font-size: 14px; }
		.cd .cd-onglets { display: flex; flex-wrap: wrap; gap: .25rem; border-bottom: 1px solid var(--cd-bord); margin-bottom: 1rem; }
		.cd .cd-onglets a { padding: .55rem .9rem; color: var(--cd-gris); border-bottom: 3px solid transparent; margin-bottom: -1px; text-decoration: none; font-weight: 500; }
		.cd .cd-onglets a.actif { color: var(--m-encre); border-bottom-color: var(--m); }
		.cd .cd-onglets .cpt { display: inline-block; min-width: 1.6rem; padding: 0 .4rem; margin-left: .3rem; border-radius: 1rem; background: var(--et-neutre-fond); font-size: 13px; text-align: center; color: var(--et-neutre); }
		.cd .cd-onglets a.actif .cpt { background: var(--m-fort); color: #fff; }
		.cd .cd-filtres { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; margin-bottom: .75rem; }
		.cd .cd-filtres .form-control { width: auto; min-width: 150px; }
		.cd .cd-filtres .cd-recherche { flex: 1 1 220px; max-width: 320px; }
		.cd .cd-puces { display: flex; flex-wrap: wrap; gap: .4rem; margin-bottom: 1rem; }
		.cd .cd-puce { border: 1px solid var(--cd-bord); background: var(--surface); border-radius: 1rem; padding: .2rem .7rem; font-size: 14px; color: var(--encre); text-decoration: none; }
		.cd .cd-puce:hover { background: var(--cd-fond); text-decoration: none; }
		.cd .cd-puce.actif { background: var(--bleu-900); border-color: var(--bleu-900); color: #fff; }
		.cd .cd-puce b { margin-left: .25rem; }
		.cd .cd-raison { display: inline-block; font-size: 13px; padding: .15rem .5rem; border-radius: .3rem; margin: 0 .2rem .2rem 0; cursor: help; white-space: nowrap; }
		.cd .cd-raison-ok { background: var(--et-info-fond); color: var(--et-info); }
		.cd .cd-raison-ko { background: var(--et-danger-fond); color: var(--et-danger); }
		.cd .cd-type { font-size: 13px; padding: .15rem .45rem; border-radius: .3rem; white-space: nowrap; }
		.cd .cd-type-inv { background: var(--et-alerte-fond); color: var(--et-alerte); }
		.cd .cd-type-ne { background: var(--et-neutre-fond); color: var(--et-neutre); }
		.cd table.cd-table { background: var(--surface); margin-bottom: 0; }
				.cd .cd-table td { vertical-align: middle; font-size: .9rem; }
		.cd .cd-table tr.sel td { background: var(--survol); }
		.cd .cd-num { font-weight: 700; font-size: 15px; font-variant-numeric: tabular-nums; }
		.cd .cd-fiche { font-size: 13px; color: var(--cd-gris); }
		.cd .cd-actions-l { white-space: nowrap; text-align: right; }
		.cd .cd-actions-l .btn { padding: .2rem .5rem; font-size: 14px; }
		.cd .cd-barre { position: sticky; bottom: 0; z-index: 20; display: none; align-items: center; flex-wrap: wrap; gap: .5rem; background: var(--bleu-900); color: #fff; padding: .6rem .9rem; border-radius: 12px; margin-top: .75rem; box-shadow: 0 -4px 18px rgba(0, 0, 0, .18); }
		.cd .cd-barre.visible { display: flex; }
		.cd .cd-barre .grow { flex: 1; }
		.cd .cd-vide { text-align: center; padding: 3rem 1rem; background: var(--surface); border: 1px solid var(--cd-bord); border-radius: 16px; }
		.cd .cd-vide i { font-size: 2.5rem; color: var(--cd-vert); margin-bottom: .75rem; }
		.cd .cd-aide { background: var(--surface); border: 1px solid var(--cd-bord); border-radius: 12px; padding: 1rem 1.25rem; margin-bottom: 1.25rem; }
		.cd .cd-aide ol { margin: .5rem 0 0; padding-left: 1.2rem; }
		.cd .cd-aide li { margin-bottom: .3rem; }
		.cd .cd-detail { font-size: .85rem; }
		.cd .cd-flash ul { margin: .5rem 0 0; padding-left: 1.2rem; max-height: 220px; overflow: auto; }
		.cd .cd-pagination { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: .5rem; margin-top: .75rem; color: var(--cd-gris); font-size: .85rem; }
		#cdModalReassigner .cd-ctl-liste { max-height: 320px; overflow: auto; border: 1px solid var(--cd-bord); border-radius: 6px; }
		#cdModalReassigner .cd-ctl-groupe { background: var(--surface-2); font-size: 14px; font-weight: 600; color: var(--encre-3); padding: .35rem .75rem; position: sticky; top: 0; }
		#cdModalReassigner .cd-ctl { display: flex; align-items: center; gap: .5rem; padding: .45rem .75rem; border-top: 1px solid var(--filet); cursor: pointer; margin: 0; font-weight: normal; }
		#cdModalReassigner .cd-ctl:hover { background: var(--survol); }
		#cdModalReassigner .cd-ctl small { color: var(--encre-3); }
		#cdModalReassigner .cd-ctl.incomplet { opacity: .55; }
		#cdModalReassigner .cd-ctl input[type=radio] { position: static !important; opacity: 1 !important; visibility: visible !important; display: inline-block !important; width: 16px; height: 16px; margin: 0; flex: none; accent-color: var(--succes); }
		#cdModalReassigner .cd-ctl.choisi { background: var(--succes-fond); box-shadow: inset 3px 0 0 var(--succes); }
		@media (max-width: 575.98px) {
			.cd .cd-filtres .form-control { min-width: 0; width: 100%; }
			.cd .cd-filtres .cd-recherche { max-width: none; }
		}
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
				<div class="container-fluid dashboard-content cd">

					<div class="cd-tete">
						<div>
							<div class="page-header"><h2>Compteurs disparus</h2></div>
							<p class="cd-sous">Compteurs envoyés en assignation de contrôle qui n'apparaissent dans aucune liste. Récupérez-les en un clic : ils retournent chez un contrôleur, ou redeviennent assignables.</p>
						</div>
						<?php if ($tables_ok) { ?>
							<div class="cd-analyse">
								<small>
									<?php if ($analyse) { ?>
										Dernière analyse : <b><?php echo date_fr($analyse['date_analyse']); ?></b><?php echo $analyse['par_nom'] ? ' par ' . h($analyse['par_nom']) : ''; ?>
									<?php } else { ?>
										Aucune analyse pour l'instant
									<?php } ?>
								</small>
								<button type="button" class="btn btn-primary btn-sm" data-cd-action="analyser"><i class="fas fa-sync-alt"></i> <?php echo $analyse ? "Relancer l'analyse" : "Lancer l'analyse"; ?></button>
								<?php if ($analyse) { ?>
									<a class="btn btn-outline-secondary btn-sm" href="<?php echo h(url_cd(['export' => 1], ['page'])); ?>"><i class="fas fa-file-excel"></i> Exporter</a>
								<?php } ?>
							</div>
						<?php } ?>
					</div>

					<?php if (!$tables_ok && $erreur_chargement !== '') { ?>
						<div class="alert alert-danger">
							<b>Impossible de charger le module.</b> <?php echo h($erreur_chargement); ?><br>
							Vérifier que <code>db/migrations/2026_12_03_compteurs_disparus.sql</code> a bien été exécuté sur cette base.
						</div>
					<?php } elseif (!$tables_ok) { ?>
						<div class="alert alert-warning">
							<b>Module non installé.</b> Exécuter <code>db/migrations/2026_12_03_compteurs_disparus.sql</code> dans phpMyAdmin (après une sauvegarde complète), puis recharger cette page.
						</div>
					<?php } else { ?>

						<?php if ($flash) { ?>
							<div class="alert alert-<?php echo h($flash['type']); ?> alert-dismissible fade show cd-flash" role="alert">
								<b><?php echo h($flash['titre']); ?></b>
								<?php if (!empty($flash['details'])) { ?>
									<ul>
										<?php foreach ($flash['details'] as $d) { ?>
											<li><span class="cd-num"><?php echo h($d['compteur']); ?></span> — <?php echo h($d['message']); ?></li>
										<?php } ?>
									</ul>
								<?php } ?>
								<button type="button" class="close" data-dismiss="alert" aria-label="Fermer"><span aria-hidden="true">&times;</span></button>
							</div>
						<?php } ?>

						<?php if (!$analyse) { ?>
							<div class="cd-vide">
								<i class="fas fa-search text-primary"></i>
								<h4>Première utilisation</h4>
								<p class="text-muted mb-3">L'analyse parcourt toutes les assignations de contrôle et toutes les fiches marquées « déjà assignées », et liste les compteurs disparus.<br>Elle ne modifie aucune donnée.</p>
								<button type="button" class="btn btn-primary" data-cd-action="analyser"><i class="fas fa-play"></i> Lancer la première analyse</button>
							</div>
						<?php } else { ?>

							<div class="cd-kpis">
								<a class="cd-kpi" href="<?php echo h(url_cd(['statut' => 'A_TRAITER'], ['type', 'raison', 'reass', 'page', 'q', 'site'])); ?>">
									<?php echo Ui::pastille('exclamation'); ?>
									<div class="n"><?php echo number_format($ind['total'], 0, ',', ' '); ?></div>
									<div class="l">À traiter</div>
									<div class="d"><?php echo $ind['invisibles']; ?> invisible(s) · <?php echo $ind['non_enregistres']; ?> jamais enregistré(s)</div>
								</a>
								<a class="cd-kpi" href="<?php echo h(url_cd(['statut' => 'A_TRAITER', 'reass' => '1'], ['raison', 'page'])); ?>">
									<?php echo Ui::pastille('check'); ?>
									<div class="n"><?php echo number_format($ind['reassignables'], 0, ',', ' '); ?></div>
									<div class="l">Récupérables en 1 clic</div>
									<div class="d">Il suffit de choisir un contrôleur</div>
								</a>
								<a class="cd-kpi" href="<?php echo h(url_cd(['statut' => 'A_TRAITER', 'reass' => '0'], ['raison', 'page'])); ?>">
									<?php echo Ui::pastille('edit'); ?>
									<div class="n"><?php echo number_format($ind['a_corriger'], 0, ',', ' '); ?></div>
									<div class="l">Fiche à corriger</div>
									<div class="d">Donnée manquante (client, adresse…) : corriger puis « Revérifier », ou libérer</div>
								</a>
								<a class="cd-kpi" href="<?php echo h(url_cd(['statut' => 'RECUPERE'], ['type', 'raison', 'reass', 'page'])); ?>">
									<?php echo Ui::pastille('undo'); ?>
									<div class="n"><?php echo number_format($recuperes, 0, ',', ' '); ?></div>
									<div class="l">Déjà récupérés</div>
									<div class="d"><?php echo $compteurs['RECUPERE']; ?> réassigné(s) · <?php echo $compteurs['LIBERE']; ?> libéré(s) · <?php echo $compteurs['RESOLU']; ?> résolu(s) ailleurs</div>
								</a>
							</div>

							<details class="cd-aide">
								<summary><b>Comment ça marche ?</b></summary>
								<ol>
									<li><b>Analyser</b> : repère les assignations qui existent mais que les listes ne peuvent pas afficher (client, adresse, CVS ou identificateur manquant, contrôleur inexistant, site différent), et les fiches marquées « déjà assignées » sans aucune assignation (enregistrement raté par l'ancien import).</li>
									<li><b>Réassigner</b> <span class="cd-raison cd-raison-ok">bleu</span> : quand seul le contrôleur pose problème, choisissez un contrôleur du site de la fiche ; le compteur réapparaît aussitôt dans sa liste.</li>
									<li><b>Fiche à corriger</b> <span class="cd-raison cd-raison-ko">rouge</span> : corrigez la donnée manquante sur la fiche, puis <b>Revérifier</b> ; ou <b>Libérer</b> le compteur pour qu'il soit réassigné plus tard.</li>
									<li>Chaque cas traité quitte « À traiter » et reste consultable dans les autres onglets (qui, quand, quoi). Les actions sont tracées dans le journal d'audit.</li>
								</ol>
							</details>

							<nav class="cd-onglets">
								<?php foreach (CompteursDisparus::STATUTS as $k => $lib) { ?>
									<a class="<?php echo $statut === $k ? 'actif' : ''; ?>" href="<?php echo h(url_cd(['statut' => $k], ['page', 'reass'])); ?>"><?php echo h($lib); ?><span class="cpt"><?php echo (int)$compteurs[$k]; ?></span></a>
								<?php } ?>
							</nav>

							<form class="cd-filtres" method="get">
								<input type="hidden" name="statut" value="<?php echo h($statut); ?>">
								<input type="search" name="q" class="form-control form-control-sm cd-recherche" placeholder="Compteur, fiche, contrôleur…" value="<?php echo h($filtres['q']); ?>">
								<select name="type" class="form-control form-control-sm">
									<option value="">Tous les cas</option>
									<option value="INVISIBLE" <?php echo $filtres['type'] === 'INVISIBLE' ? 'selected' : ''; ?>>Assignés mais invisibles</option>
									<option value="NON_ENREGISTRE" <?php echo $filtres['type'] === 'NON_ENREGISTRE' ? 'selected' : ''; ?>>Jamais enregistrés</option>
								</select>
								<select name="site" class="form-control form-control-sm">
									<option value="">Tous les sites</option>
									<?php foreach ($sites as $s) { ?>
										<option value="<?php echo h($s); ?>" <?php echo $filtres['site'] === $s && $filtres['site'] !== '' ? 'selected' : ''; ?>><?php echo $s === '' ? '(sans site)' : h(nom_site($s)); ?></option>
									<?php } ?>
								</select>
								<?php if ($aTraiter) { ?>
									<select name="reass" class="form-control form-control-sm">
										<option value="">Tous</option>
										<option value="1" <?php echo $filtres['reassignable'] === '1' ? 'selected' : ''; ?>>Récupérables en 1 clic</option>
										<option value="0" <?php echo $filtres['reassignable'] === '0' ? 'selected' : ''; ?>>Fiche à corriger</option>
									</select>
								<?php } ?>
								<?php if ($filtres['raison'] !== '') { ?><input type="hidden" name="raison" value="<?php echo h($filtres['raison']); ?>"><?php } ?>
								<button class="btn btn-sm btn-secondary"><i class="fas fa-filter"></i> Filtrer</button>
								<?php if ($filtreActif) { ?>
									<a class="btn btn-sm btn-link" href="<?php echo h(url_cd([], ['type', 'raison', 'site', 'q', 'reass', 'page'])); ?>">Effacer les filtres</a>
								<?php } ?>
							</form>

							<?php if ($aTraiter && $ind['raisons']) { ?>
								<div class="cd-puces">
									<a class="cd-puce <?php echo $filtres['raison'] === '' ? 'actif' : ''; ?>" href="<?php echo h(url_cd([], ['raison', 'page'])); ?>">Toutes les raisons</a>
									<?php foreach ($ind['raisons'] as $code => $n) { ?>
										<a class="cd-puce <?php echo $filtres['raison'] === $code ? 'actif' : ''; ?>" href="<?php echo h(url_cd(['raison' => $code], ['page'])); ?>" title="<?php echo h(CompteursDisparus::RAISONS[$code][1] ?? ''); ?>"><?php echo h(CompteursDisparus::RAISONS[$code][0] ?? $code); ?><b><?php echo (int)$n; ?></b></a>
									<?php } ?>
								</div>
							<?php } ?>

							<?php if (!$liste['lignes']) { ?>
								<div class="cd-vide">
									<?php if ($aTraiter && !$filtreActif) { ?>
										<i class="fas fa-check-circle"></i>
										<h4>Aucun compteur disparu</h4>
										<p class="text-muted mb-0">Tout ce qui a été assigné est visible. Relancez l'analyse de temps en temps pour vérifier.</p>
									<?php } else { ?>
										<i class="fas fa-inbox text-muted"></i>
										<h5>Rien à afficher</h5>
										<p class="text-muted mb-0"><?php echo $filtreActif ? 'Aucun résultat pour ces filtres.' : 'Aucun compteur dans cet onglet.'; ?></p>
									<?php } ?>
								</div>
							<?php } else { ?>
								<div class="table-responsive" style="border:1px solid var(--cd-bord);border-radius:10px">
									<table class="table table-hover cd-table" id="cdTable">
										<thead>
											<tr>
												<?php if ($selectionnable) { ?><th style="width:34px"><input type="checkbox" id="cdTout" title="Tout sélectionner sur la page"></th><?php } ?>
												<th>Compteur</th>
												<th>Cas</th>
												<th>Pourquoi il a disparu</th>
												<th>Site</th>
												<th>Contrôleur</th>
												<?php if ($aTraiter || $ignores) { ?>
													<th>Assigné</th>
													<th>Détecté le</th>
												<?php } ?>
												<?php if (!$aTraiter) { ?>
													<th>Traitement</th>
												<?php } ?>
												<?php if ($aTraiter) { ?><th></th><?php } ?>
											</tr>
										</thead>
										<tbody>
											<?php foreach ($liste['lignes'] as $l) {
												$raisons = array_filter(explode(',', (string)$l['raisons']));
												$inv = $l['type_cas'] === 'INVISIBLE'; ?>
												<tr data-id="<?php echo (int)$l['id']; ?>" data-site="<?php echo h($l['site_fiche']); ?>" data-site-nom="<?php echo h(nom_site($l['site_fiche'])); ?>" data-reass="<?php echo (int)$l['reassignable']; ?>" data-compteur="<?php echo h($l['compteur']); ?>">
													<?php if ($selectionnable) { ?><td><input type="checkbox" class="cd-sel" value="<?php echo (int)$l['id']; ?>"></td><?php } ?>
													<td>
														<div class="cd-num"><?php echo h($l['compteur'] ?: '—'); ?></div>
														<div class="cd-fiche" title="Fiche d'identification">Fiche <?php echo h($l['id_fiche']); ?></div>
													</td>
													<td><span class="cd-type <?php echo $inv ? 'cd-type-inv' : 'cd-type-ne'; ?>" data-toggle="tooltip" title="<?php echo $inv ? "L'assignation existe en base mais n'apparaît dans aucune liste" : "Marqué « déjà assigné » mais aucune assignation n'a été enregistrée"; ?>"><?php echo $inv ? 'Invisible' : 'Jamais enregistré'; ?></span></td>
													<td><?php foreach ($raisons as $c) echo badge_raison($c); ?><?php if (!$raisons && !$inv) echo '<span class="text-muted cd-detail">Fiche complète</span>'; ?></td>
													<td><?php echo $l['site_fiche'] !== null && $l['site_fiche'] !== '' ? h(nom_site($l['site_fiche'])) : '<span class="text-danger">sans site</span>'; ?></td>
													<td><?php echo $l['controleur_nom'] ? h($l['controleur_nom']) : ($l['controleur_code'] ? '<span class="text-danger" title="Code inexistant">' . h($l['controleur_code']) . '</span>' : '<span class="text-muted">—</span>'); ?></td>
													<?php if ($aTraiter || $ignores) { ?>
														<td class="cd-detail"><?php echo date_fr($l['date_assignation'], false); ?><?php if ($l['assigne_par']) { ?><br><small class="text-muted">par <?php echo h($l['assigne_par']); ?></small><?php } ?></td>
														<td class="cd-detail"><?php echo date_fr($l['date_detection'], false); ?></td>
													<?php } ?>
													<?php if (!$aTraiter) { ?>
														<td class="cd-detail">
															<?php echo h($l['action_detail']); ?><br>
															<small class="text-muted"><?php echo date_fr($l['date_traitement']); ?><?php echo $l['traite_par_nom'] ? ' · ' . h($l['traite_par_nom']) : ''; ?></small>
														</td>
													<?php } ?>
													<?php if ($aTraiter) { ?>
														<td class="cd-actions-l">
															<?php if ($l['reassignable']) { ?>
																<button type="button" class="btn btn-success" data-cd-ligne="reassigner" title="Réassigner à un contrôleur"><i class="fas fa-user-plus"></i> Récupérer</button>
															<?php } else { ?>
																<button type="button" class="btn btn-outline-primary" data-cd-ligne="reverifier" title="Revérifier après correction de la fiche"><i class="fas fa-redo"></i></button>
															<?php } ?>
															<button type="button" class="btn btn-outline-secondary" data-cd-ligne="liberer" title="Libérer : le compteur redevient assignable"><i class="fas fa-unlock"></i></button>
														</td>
													<?php } ?>
												</tr>
											<?php } ?>
										</tbody>
									</table>
								</div>

								<div class="cd-pagination">
									<span><?php echo number_format($liste['total'], 0, ',', ' '); ?> compteur(s)<?php echo $pages > 1 ? " · page $page / $pages" : ''; ?></span>
									<?php if ($pages > 1) { ?>
										<nav>
											<ul class="pagination pagination-sm mb-0">
												<li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>"><a class="page-link" href="<?php echo h(url_cd(['page' => $page - 1])); ?>">«</a></li>
												<?php for ($p = max(1, $page - 2); $p <= min($pages, $page + 2); $p++) { ?>
													<li class="page-item <?php echo $p === $page ? 'active' : ''; ?>"><a class="page-link" href="<?php echo h(url_cd(['page' => $p])); ?>"><?php echo $p; ?></a></li>
												<?php } ?>
												<li class="page-item <?php echo $page >= $pages ? 'disabled' : ''; ?>"><a class="page-link" href="<?php echo h(url_cd(['page' => $page + 1])); ?>">»</a></li>
											</ul>
										</nav>
									<?php } ?>
								</div>

								<?php if ($selectionnable) { ?>
									<div class="cd-barre" id="cdBarre">
										<span><b id="cdNb">0</b> sélectionné(s)</span>
										<span class="grow"></span>
										<?php if ($aTraiter) { ?>
											<button type="button" class="btn btn-success btn-sm" data-cd-lot="reassigner"><i class="fas fa-user-plus"></i> Réassigner</button>
											<button type="button" class="btn btn-light btn-sm" data-cd-lot="reverifier"><i class="fas fa-redo"></i> Revérifier</button>
											<button type="button" class="btn btn-light btn-sm" data-cd-lot="liberer"><i class="fas fa-unlock"></i> Libérer</button>
											<button type="button" class="btn btn-outline-light btn-sm" data-cd-lot="ignorer"><i class="fas fa-eye-slash"></i> Ignorer</button>
										<?php } else { ?>
											<button type="button" class="btn btn-light btn-sm" data-cd-lot="rouvrir"><i class="fas fa-undo"></i> Remettre à traiter</button>
										<?php } ?>
										<button type="button" class="btn btn-link btn-sm text-white" id="cdAnnulerSel">Annuler</button>
									</div>
								<?php } ?>
							<?php } ?>
						<?php } ?>

						<!-- Formulaire unique des actions -->
						<form id="cdForm" method="post" action="compteurs_disparus.php" style="display:none">
							<input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
							<input type="hidden" name="action" value="">
							<input type="hidden" name="controleur" value="">
							<input type="hidden" name="motif" value="">
							<input type="hidden" name="retour" value="<?php echo h(http_build_query(array_intersect_key($_GET, array_flip(['statut', 'type', 'raison', 'site', 'q', 'reass', 'page'])))); ?>">
							<div id="cdIds"></div>
						</form>

						<!-- Modale : réassigner -->
						<div class="modal fade" id="cdModalReassigner" tabindex="-1" role="dialog" aria-hidden="true">
							<div class="modal-dialog modal-dialog-centered" role="document">
								<div class="modal-content">
									<div class="modal-header">
										<h5 class="modal-title"><i class="fas fa-user-plus text-success"></i> Réassigner <span id="cdReassNb"></span></h5>
										<button type="button" class="close" data-dismiss="modal" aria-label="Fermer"><span aria-hidden="true">&times;</span></button>
									</div>
									<div class="modal-body">
										<p class="text-muted mb-2" id="cdReassInfo"></p>
										<input type="search" class="form-control form-control-sm mb-2" id="cdCtlRecherche" placeholder="Rechercher un contrôleur…">
										<div class="custom-control custom-checkbox mb-2">
											<input type="checkbox" class="custom-control-input" id="cdTousSites">
											<label class="custom-control-label" for="cdTousSites">Afficher les contrôleurs de tous les sites</label>
										</div>
										<div class="cd-ctl-liste" id="cdCtlListe">
											<?php foreach ($ctlParSite as $site => $ctls) { ?>
												<div class="cd-ctl-bloc" data-site="<?php echo h($ctls[0]['site_id']); ?>">
													<div class="cd-ctl-groupe"><?php echo h($site); ?></div>
													<?php foreach ($ctls as $c) {
														$incomplet = trim((string)$c['id_organisme']) === '' || trim((string)$c['chef_equipe_id']) === ''; ?>
														<label class="cd-ctl <?php echo $incomplet ? 'incomplet' : ''; ?>" data-nom="<?php echo h(mb_strtolower($c['nom_complet'] . ' ' . $c['nom_utilisateur'])); ?>">
															<input type="radio" name="cd_ctl" value="<?php echo h($c['code_utilisateur']); ?>">
															<span><?php echo h($c['nom_complet'] ?: $c['nom_utilisateur']); ?> <small><?php echo h($c['nom_utilisateur']); ?></small>
																<?php if ($incomplet) { ?><br><small class="text-danger">Fiche utilisateur incomplète (organisme ou chef d'équipe) : sera refusé</small><?php } ?></span>
														</label>
													<?php } ?>
												</div>
											<?php } ?>
											<?php if (!$controleurs) { ?><div class="p-3 text-muted">Aucun contrôleur actif trouvé.</div><?php } ?>
										</div>
										<small class="text-muted d-block mt-2">Chaque compteur est revérifié avant l'enregistrement. Ceux qui ne peuvent pas être réassignés sont listés avec la raison, sans rien modifier.</small>
									</div>
									<div class="modal-footer">
										<button type="button" class="btn btn-light" data-dismiss="modal">Annuler</button>
										<button type="button" class="btn btn-success" id="cdReassValider" disabled><i class="fas fa-check"></i> Réassigner</button>
									</div>
								</div>
							</div>
						</div>

						<!-- Modale : motif (libérer / ignorer) -->
						<div class="modal fade" id="cdModalMotif" tabindex="-1" role="dialog" aria-hidden="true">
							<div class="modal-dialog modal-dialog-centered" role="document">
								<div class="modal-content">
									<div class="modal-header">
										<h5 class="modal-title" id="cdMotifTitre"></h5>
										<button type="button" class="close" data-dismiss="modal" aria-label="Fermer"><span aria-hidden="true">&times;</span></button>
									</div>
									<div class="modal-body">
										<p id="cdMotifTexte" class="mb-2"></p>
										<label for="cdMotif" id="cdMotifLabel" class="mb-1"></label>
										<textarea class="form-control" id="cdMotif" rows="3" maxlength="200"></textarea>
									</div>
									<div class="modal-footer">
										<button type="button" class="btn btn-light" data-dismiss="modal">Annuler</button>
										<button type="button" class="btn btn-primary" id="cdMotifValider">Confirmer</button>
									</div>
								</div>
							</div>
						</div>
					<?php } ?>
				</div>
			</div>
		</div>
	</div>
	<?php include_once "layout_script.php"; ?>
	<script>
		(function($) {
			var $form = $('#cdForm');
			if (!$form.length) return;

			function envoyer(action, ids, extra) {
				$form.find('[name=action]').val(action);
				$form.find('[name=controleur]').val((extra && extra.controleur) || '');
				$form.find('[name=motif]').val((extra && extra.motif) || '');
				var $ids = $('#cdIds').empty();
				(ids || []).forEach(function(id) {
					$('<input type="hidden" name="ids[]">').val(id).appendTo($ids);
				});
				$('#loader').addClass('is-active');
				$('button').prop('disabled', true);
				$form.trigger('submit');
			}

			// Sélection
			function selection() {
				return $('.cd-sel:checked').map(function() { return this.value; }).get();
			}
			function majBarre() {
				var n = selection().length;
				$('#cdNb').text(n);
				$('#cdBarre').toggleClass('visible', n > 0);
				$('.cd-sel').each(function() { $(this).closest('tr').toggleClass('sel', this.checked); });
				var tous = $('.cd-sel').length;
				$('#cdTout').prop('checked', n > 0 && n === tous).prop('indeterminate', n > 0 && n < tous);
			}
			$(document).on('change', '.cd-sel', majBarre);
			$('#cdTout').on('change', function() { $('.cd-sel').prop('checked', this.checked); majBarre(); });
			$('#cdAnnulerSel').on('click', function() { $('.cd-sel').prop('checked', false); majBarre(); });

			// Analyse
			$('[data-cd-action=analyser]').on('click', function() {
				var $b = $(this);
				$b.html('<i class="fas fa-spinner fa-spin"></i> Analyse en cours…');
				envoyer('analyser', []);
			});

			// --- Réassigner ---
			var reassIds = [];
			function ouvrirReassigner(ids, sites, nomSite) {
				reassIds = ids;
				var uniques = sites.filter(function(s, i) { return sites.indexOf(s) === i; });
				var siteUnique = uniques.length === 1 ? uniques[0] : null;
				$('#cdReassNb').text(ids.length > 1 ? ids.length + ' compteurs' : 'le compteur ' + ($('tr[data-id=' + ids[0] + ']').data('compteur') || ''));
				$('#cdReassInfo').html(siteUnique
					? 'Contrôleurs du site <b>' + $('<i>').text(nomSite || siteUnique).html() + '</b> (site de la fiche).'
					: '<span class="text-warning"><i class="fas fa-exclamation-triangle"></i> La sélection couvre plusieurs sites : seuls les compteurs du même site que le contrôleur choisi seront réassignés.</span>');
				$('#cdTousSites').prop('checked', !siteUnique).data('site', siteUnique || '');
				$('#cdCtlRecherche').val('');
				$('input[name=cd_ctl]').prop('checked', false);
				$('.cd-ctl').removeClass('choisi');
				$('#cdReassValider').prop('disabled', true);
				filtrerCtl();
				$('#cdModalReassigner').modal('show');
			}
			function filtrerCtl() {
				var tous = $('#cdTousSites').is(':checked');
				var site = String($('#cdTousSites').data('site') || '');
				var q = $('#cdCtlRecherche').val().toLowerCase().trim();
				$('.cd-ctl-bloc').each(function() {
					var $b = $(this);
					var okSite = tous || !site || String($b.data('site')) === site;
					var visibles = 0;
					$b.find('.cd-ctl').each(function() {
						var ok = okSite && (!q || String($(this).data('nom')).indexOf(q) !== -1);
						$(this).toggle(ok);
						if (ok) visibles++;
					});
					$b.toggle(visibles > 0);
				});
			}
			$('#cdTousSites').on('change', filtrerCtl);
			$('#cdCtlRecherche').on('input', filtrerCtl);
			$(document).on('change', 'input[name=cd_ctl]', function() {
				$('.cd-ctl').removeClass('choisi');
				$(this).closest('.cd-ctl').addClass('choisi');
				$('#cdReassValider').prop('disabled', false);
			});
			$('#cdReassValider').on('click', function() {
				var ctl = $('input[name=cd_ctl]:checked').val();
				if (!ctl) return;
				$('#cdModalReassigner').modal('hide');
				envoyer('reassigner', reassIds, { controleur: ctl });
			});

			// --- Motif (libérer / ignorer) ---
			var motifAction = null, motifIds = [];
			var TEXTES = {
				liberer: {
					titre: '<i class="fas fa-unlock"></i> Libérer',
					texte: "Le compteur redevient assignable normalement (via la liste ou l'import). Pour un compteur « invisible », l'assignation fantôme est <b>annulée</b> (pas supprimée).",
					label: 'Motif (facultatif)', requis: false, bouton: 'Libérer'
				},
				ignorer: {
					titre: '<i class="fas fa-eye-slash"></i> Ignorer',
					texte: "Le compteur sort de « À traiter » sans rien modifier en base. Vous pourrez le remettre à traiter depuis l'onglet « Ignorés ».",
					label: 'Motif (obligatoire)', requis: true, bouton: 'Ignorer'
				}
			};
			function ouvrirMotif(action, ids) {
				var t = TEXTES[action];
				motifAction = action; motifIds = ids;
				$('#cdMotifTitre').html(t.titre + ' ' + (ids.length > 1 ? ids.length + ' compteurs' : 'le compteur ' + ($('tr[data-id=' + ids[0] + ']').data('compteur') || '')));
				$('#cdMotifTexte').html(t.texte);
				$('#cdMotifLabel').text(t.label);
				$('#cdMotif').val('').removeClass('is-invalid');
				$('#cdMotifValider').text(t.bouton);
				$('#cdModalMotif').modal('show');
				setTimeout(function() { $('#cdMotif').trigger('focus'); }, 300);
			}
			$('#cdMotifValider').on('click', function() {
				var m = $('#cdMotif').val().trim();
				if (TEXTES[motifAction].requis && !m) { $('#cdMotif').addClass('is-invalid'); return; }
				$('#cdModalMotif').modal('hide');
				envoyer(motifAction, motifIds, { motif: m });
			});

			// Actions sur une ligne
			$(document).on('click', '[data-cd-ligne]', function() {
				var $tr = $(this).closest('tr');
				var id = String($tr.data('id'));
				var a = $(this).data('cd-ligne');
				if (a === 'reassigner') ouvrirReassigner([id], [String($tr.data('site') || '')], String($tr.data('site-nom') || ''));
				else if (a === 'reverifier') envoyer('reverifier', [id]);
				else ouvrirMotif(a, [id]);
			});

			// Actions groupées
			$(document).on('click', '[data-cd-lot]', function() {
				var ids = selection();
				if (!ids.length) return;
				var a = $(this).data('cd-lot');
				if (a === 'reassigner') {
					var $rows = $('.cd-sel:checked').closest('tr');
					var nonReass = $rows.filter('[data-reass=0]').length;
					var sites = $rows.map(function() { return String($(this).data('site') || ''); }).get();
					ouvrirReassigner(ids, sites, String($rows.first().data('site-nom') || ''));
					if (nonReass) {
						$('#cdReassInfo').append('<br><span class="text-danger"><i class="fas fa-info-circle"></i> ' + nonReass + ' compteur(s) ont une fiche à corriger : ils seront refusés.</span>');
					}
				} else if (a === 'liberer' || a === 'ignorer') {
					ouvrirMotif(a, ids);
				} else {
					envoyer(a, ids);
				}
			});

			$('[data-toggle=tooltip]').tooltip({ container: 'body' });
		})(jQuery);
	</script>
</body>

</html>
