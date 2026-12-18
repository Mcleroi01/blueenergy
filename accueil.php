<?php
$mnu_title = "";
$page_title = "Accueil";
$active = "dashboard";
$parambase = "";

require_once 'vendor/autoload.php';
require_once 'loader/init.php';
Autoloader::Load('classes');
include_once 'core.php';
header('Content-type: text/html;charset=utf-8');

$utilisateur = new Utilisateur($db);
$site_classe = new Site($db);
$dashview = new Dashviewer($db);

if ($utilisateur->is_logged_in() == false) {
	$utilisateur->redirect('login.php');
}
$utilisateur->readOne();

$voir_chiffres = $utilisateur->HasDroits("12_20");
$code_user = $utilisateur->code_utilisateur;
$menu_portail = (new Menu($db, $utilisateur))->groupes($active);
$pages_permises = array_column(array_merge([], ...array_column($menu_portail, 'entrees')), 'lien');
$permis = fn($page) => in_array($page, $pages_permises, true);
// Gardé une minute, pour cet utilisateur seulement
$lire = fn($nom, array $de, $calcul) => ListeRapide::garder(['accueil', $nom, $code_user, $utilisateur->site_id, $de], $calcul);

if ($voir_chiffres) {
	$demande = $_GET + $_POST;
	$date = function ($nom, $defaut) use ($demande) {
		$v = DateTime::createFromFormat('!d/m/Y', is_string($demande[$nom] ?? null) ? $demande[$nom] : '');
		return $v ? $v->format('Y-m-d') : $defaut;
	};
	$du = $date('Du', date('Y-m-01'));
	$au = max($du, $date('Au', date('Y-m-t')));
	$du_ = date('d/m/Y', strtotime($du));
	$au_ = date('d/m/Y', strtotime($au));

	// Sites proposés : « Tous les sites » si l'utilisateur a l'accès multiple, sinon les siens.
	$choix_sites = $utilisateur->HasDroits("10_470") ? [$MULTI_ACCESS_SITE_CODE => $MULTI_ACCESS_SITE_LABEL] : [$USER_SITE_ID => $USER_SITENAME];
	foreach ($lire('sites', [], fn() => $site_classe->GetAllSiteAccessibleForUser($utilisateur)->fetchAll(PDO::FETCH_ASSOC)) as $s) {
		$choix_sites[$s['code_site']] = $s['intitule_site'];
	}
	$site = isset($demande['site']) && is_scalar($demande['site']) && isset($choix_sites[$demande['site']]) ? $demande['site'] : array_key_first($choix_sites);
	$site_lu = $site == $MULTI_ACCESS_SITE_CODE ? null : $site;

	$modules = [
		'Identifications' => ['id-card', 'nbre_identification', 'lst_identifs.php'],
		'Installations' => ['plug', 'nbre_installation', 'lst_install.php'],
		'Contrôles' => ['clipboard-check', 'nbre_controle', 'lst_control.php'],
		'Remplacements' => ['exchange-alt', null, 'lst_install.php'],
	];
}

// La page s'affiche d'abord vide ; portail.js demande ensuite chaque bloc (accueil.php?bloc=…), tous en même temps.
if (isset($_GET['bloc'])) {
	session_write_close(); // sinon les blocs s'attendent l'un l'autre
	if ($_GET['bloc'] === 'rappel' && $permis('lst_assign_control.php')) {
		if ($n = $lire('en-attente', [], fn() => $dashview->ControlesEnAttente($utilisateur))) { ?>
			<a class="pt-rappel" href="lst_assign_control.php?filtre-search%5B%5D=t_param_assignation.statut_%3D%270%27"><?php echo Ui::icone('bell'); ?><span><b><?php echo Ui::nombre($n); ?> contrôles</b> restent à faire</span></a>
		<?php }
	} elseif ($voir_chiffres) {
		include 'accueil_blocs.php';
	}
	exit;
}
?>
<!doctype html>
<html lang="fr">

<head>
	<?php include_once "layout_style.php"; ?>
</head>

<body>
	<div class="dashboard-main-wrapper">
		<?php
		include_once "layout_top_bar.php";
		include_once "layout_side_bar.php";
		?>
		<main class="dashboard-wrapper" id="dashboard">
			<div class="container-fluid dashboard-content">
				<?php
				$prenom = mb_convert_case($utilisateur->nom_utilisateur, MB_CASE_TITLE, 'UTF-8');
				$actions = [];
				foreach ([
					['10_10', 'lst_identifs.php', 'Identifier', 'id-card'],
					['10_60', 'lst_install.php', 'Installer', 'plug'],
					['10_110', 'lst_control.php', 'Contrôler', 'clipboard-check'],
					['10_495', 'lst_assign_control.php', 'Assigner', 'calendar-check'],
					['10_515', 'lst_assign_install.php', 'Planifier une pose', 'calendar-plus'],
				] as [$droit, $page, $libelle, $icone]) {
					if (count($actions) < 4 && $permis($page) && $utilisateur->HasDroits($droit)) {
						$actions[] = Ui::action($libelle, $icone, $page . '?nouveau=1');
					}
				}
				$actions = $actions ? '<nav class="pt-actions" aria-label="Actions rapides">' . implode('', $actions) . '</nav>' : '';
				$rappel = $permis('lst_assign_control.php') ? '<div data-bloc="rappel" data-discret></div>' : '';
				if (!$voir_chiffres) { ?>
					<header class="pt-banniere">
						<div>
							<h1>Bonjour <?php echo Ui::e($prenom); ?></h1>
							<p>Choisissez une page pour commencer.</p>
							<?php echo $rappel; ?>
						</div>
						<?php echo $actions; ?>
					</header>
					<?php foreach ($menu_portail as $groupe) { ?>
						<h2 class="h5 mt-4 mb-2"><?php echo Ui::e($groupe['titre']); ?></h2>
						<div class="pt-raccourcis">
							<?php foreach ($groupe['entrees'] as $e) { ?>
								<a class="pt-raccourci" href="<?php echo Ui::e($e['lien']); ?>"><?php echo Ui::pastille($e['icone']); ?><span><?php echo Ui::e($e['libelle']); ?></span></a>
							<?php } ?>
						</div>
					<?php }
				} else {
				?>
					<header class="pt-banniere">
						<div>
							<h1>Bonjour <?php echo Ui::e($prenom); ?></h1>
							<p><?php echo Ui::e($choix_sites[$site]); ?></p>
							<?php echo $rappel; ?>
						</div>
						<?php echo $actions; ?>
					</header>

					<div class="pt-periode">
						<h2>Activité du <?php echo Ui::e($du_); ?> au <?php echo Ui::e($au_); ?></h2>
						<form class="pt-filtres" method="get" action="accueil.php" id="periode">
							<div class="form-group est-large">
								<label for="site">Site</label>
								<select class="form-control" id="site" name="site" required>
									<?php foreach ($choix_sites as $code => $nom) { ?>
										<option value="<?php echo Ui::e($code); ?>" <?php echo $site == $code ? 'selected' : ''; ?>><?php echo Ui::e($nom); ?></option>
									<?php } ?>
								</select>
							</div>
							<?php foreach (['Du' => $du_, 'Au' => $au_] as $champ => $valeur) { ?>
								<div class="form-group">
									<label for="<?php echo $champ; ?>"><?php echo $champ; ?></label>
									<div class="input-group date">
										<input type="text" class="form-control datetimepicker-input" name="<?php echo $champ; ?>" id="<?php echo $champ; ?>" autocomplete="off" required value="<?php echo Ui::e($valeur); ?>">
										<div class="input-group-append">
											<div class="input-group-text" id="add_on_<?php echo strtolower($champ); ?>"><i class="far fa-calendar-alt" aria-hidden="true"></i></div>
										</div>
									</div>
								</div>
							<?php } ?>
							<button type="submit" class="btn btn-primary"><?php echo Ui::icone('sync'); ?>Afficher</button>
						</form>
					</div>

					<div data-bloc="chiffres"><?php echo Ui::squelette('cartes'), Ui::squelette('courbe'); ?></div>
					<div data-bloc="recents"><?php echo Ui::squelette('recents'); ?></div>
					<div data-bloc="synthese"><?php echo Ui::squelette('tableau'); ?></div>
				<?php } ?>
			</div>
		</main>
	</div>
	<?php include_once "layout_script.php"; ?>
	<?php if ($voir_chiffres) { ?>
		<script src="assets/js/courbe.js?v=<?php echo filemtime(__DIR__ . '/assets/js/courbe.js'); ?>"></script>
		<script>
			jQuery(function($) {
				$.each(['Du', 'Au'], function(_, id) {
					$('#' + id).datetimepicker({
						format: 'dd/mm/yyyy',
						language: 'fr',
						weekStart: 1,
						todayBtn: 1,
						autoclose: 1,
						minView: 2
					});
					$('#add_on_' + id.toLowerCase()).on('click', function() {
						$('#' + id).datetimepicker('show');
					});
				});

				// Blocs reçus après la page : voir accueil_blocs.php
				$(document).on('input', '#cvsSearchInput', function() {
					var q = this.value.trim().toLowerCase(), n = 0;
					$('#cvsTable tbody tr').each(function() {
						var ok = $(this.cells[0]).text().toLowerCase().indexOf(q) !== -1;
						this.hidden = !ok;
						n += ok;
					});
					$('#cvsCompte').text(n + ' CVS');
					$('#cvsTable').prop('hidden', n === 0);
					$('#cvsVide').prop('hidden', n > 0);
				}).on('bloc:pret', function() {
					var bloc = document.getElementById('courbe');
					if (bloc && !bloc.firstChild) Courbe(bloc, JSON.parse(bloc.dataset.courbe), document.getElementById('legende'));
				});
			});
		</script>
	<?php } ?>
</body>

</html>
<?php $db = null; ?>
