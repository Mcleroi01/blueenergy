<?php
// session_start();
$mnu_title = "Compteurs";
$page_title = "Liste des Compteurs";
$home_page = "index.php";
$page_root = "compteurs.php";
$active = "compteurs";
$parambase = " active";

require_once 'vendor/autoload.php';
require_once 'loader/init.php';
Autoloader::Load('classes');
include_once 'core.php';
$database = new Database();
$db = $database->getConnection();
$item = new Compteurs($db);

$marquecompteur = new MarqueCompteur($db);
$site_classe = new Site($db);
$site = new Site($db);
$utilisateur = new Utilisateur($db);
if ($utilisateur->is_logged_in() == false) {
	$utilisateur->redirect("login.php");
}
$utilisateur->readOne();
$peutVoir = $utilisateur->HasDroits("10_523");

$marques = array_column($marquecompteur->read()->fetchAll(PDO::FETCH_ASSOC), 'libelle', 'code');
$sites = array_column($site->read()->fetchAll(PDO::FETCH_ASSOC), 'intitule_site', 'code_site');
$magasin = new MagasinCompteurs($db);
$filtres = MagasinCompteurs::filtres($_GET);
$etat = isset($_GET['etat'], MagasinCompteurs::ETATS[$_GET['etat']]) ? $_GET['etat'] : 'tous';

// Adresse de la page avec les filtres en cours, en changeant seulement $change
$lien = function (array $change = []) use ($filtres, $etat) {
	$p = array_merge(['etat' => $etat === 'tous' ? '' : $etat, 's' => $filtres['q']], array_diff_key($filtres, ['q' => 1]), $change);
	return 'compteurs.php?' . http_build_query(array_filter($p, fn($v) => $v !== ''));
};

if ($peutVoir && isset($_GET['export'])) {
	set_time_limit(300);
	header('Content-Type: text/csv; charset=UTF-8');
	header('Content-Disposition: attachment; filename="compteurs_' . $etat . '_' . date('Ymd_His') . '.csv"');
	$magasin->exporter(fopen('php://output', 'w'), $etat, $filtres, $sites, $marques);
	exit;
}

$records_per_page = 20;
$page = max(1, (int)$page);
$from_record_num = ($records_per_page * $page) - $records_per_page;
$resultat = $peutVoir ? $magasin->chercher($etat, $filtres, $from_record_num, $records_per_page) : null;
$lignes = $peutVoir ? $magasin->details($resultat['cles']) : [];
$total_rows = $resultat['totaux'][$etat]['fiches'] ?? 0;
$page_url = $lien() . (substr($lien(), -1) === '?' ? '' : '&');
$filtre_actif = implode('', $filtres) !== '';
?>
<!doctype html>
<html lang="fr">

<head>
	<style>
		.btn-group-fab {
			position: fixed;
			width: 50px;
			height: auto;
			right: 20px;
			bottom: 50px;
		}

		.btn-group-fab div {
			position: relative;
			width: 100%;
			height: auto;
		}

		.btn-group-fab .btn {
			position: absolute;
			bottom: 0;
			border-radius: 50%;
			display: block;
			margin-bottom: 4px;
			width: 40px;
			height: 40px;
			margin: 4px auto;
		}

		.btn-group-fab .btn-main {
			width: 50px;
			height: 50px;
			right: 50%;
			margin-right: -25px;
			z-index: 9;
		}

		.btn-group-fab .btn-sub {
			bottom: 0;
			z-index: 8;
			right: 50%;
			margin-right: -20px;
			-webkit-transition: all 2s;
			transition: all 0.5s;
		}

		.btn-group-fab.active .btn-sub:nth-child(2) {
			bottom: 60px;
		}

		.btn-group-fab.active .btn-sub:nth-child(3) {
			bottom: 110px;
		}

		.btn-group-fab.active .btn-sub:nth-child(4) {
			bottom: 160px;
		}

		.btn-group-fab .btn-sub:nth-child(5) {
			bottom: 210px;
		}

		.btn-group-fab .btn-sub:nth-child(6) {
			bottom: 260px;
		}

		.pagination {
			float: right;
			margin: 0 30px 5px;
		}

		.pagination li a {
			border: none;
			font-size: 95%;
			width: 50px;
			height: 30px;
			color: #6c757d;
			line-height: 30px;
			border-radius: 30px !important;
			text-align: center;
			padding: 0;
			background-color: #fff;
			border: 2px solid #ddd;
		}
			.pagination li a:hover {
				color: #FFF;
			}

			.pagination li.disabled a {
				background-color: #000;
			}

			.pagination li.disabled i {
				color: #eee;
			}

			.pagination li i {
				font-size: 16px;
			}

			.page-item.disabled .page-link {
				color: #6c757d;
				pointer-events: none;
				cursor: auto;
				background-color: #000;
				border-color: #dee2e6;
			}

			.search {
				cursor: pointer
			}
	</style>
	<link href="assets/css/select2.css" rel="stylesheet">
	<link href="assets/css/parsley.css" rel="stylesheet">
	<?php
	include_once "layout_style.php";
	?>
</head>

<body>
	<div class="dashboard-main-wrapper">
		<?php
		include_once "layout_top_bar.php";
		include_once "layout_side_bar.php";
		?>
		<div class="dashboard-wrapper">
			<div class="container-fluid  dashboard-content">
				<?php
				echo Ui::entete('Compteurs', 'Magasin des compteurs, avec leur état réel sur le terrain',
					$peutVoir ? '<a class="btn btn-outline-primary" href="' . Ui::e($lien(['export' => 1])) . '">' . Ui::icone('file-excel') . ' Exporter en CSV</a>' : '');
				if ($peutVoir) {
				?>
					<nav class="pt-onglets" aria-label="État des compteurs">
						<?php
						foreach (['tous' => 'Tous', 'installe' => 'Installés', 'non_installe' => 'Non installés', 'depose' => 'Déposés'] as $code => $libelle) {
							echo '<a href="' . Ui::e($lien(['etat' => $code === 'tous' ? '' : $code])) . '"' . ($code === $etat ? ' class="actif" aria-current="page"' : '') . '>'
								. $libelle . ' <span>' . Ui::nombre($resultat['totaux'][$code]['fiches']) . '</span></a>';
						}
						?>
					</nav>
					<div class="card">
						<div class="card-body">
							<form method="get" action="compteurs.php" role="search" class="pt-filtres" id="frm_search">
								<?php if ($etat !== 'tous') echo '<input type="hidden" name="etat" value="' . $etat . '">'; ?>
								<div class="form-group est-large">
									<label for="srch-term">Recherche</label>
									<input type="search" id="srch-term" name="s" class="form-control" placeholder="N° compteur, order" value="<?php echo Ui::e($filtres['q']); ?>">
								</div>
								<div class="form-group">
									<label for="f_du"><?php echo $etat === 'non_installe' ? 'Entré du' : 'Installé du'; ?></label>
									<input type="date" id="f_du" name="du" class="form-control" value="<?php echo $filtres['du']; ?>">
								</div>
								<div class="form-group">
									<label for="f_au">Au</label>
									<input type="date" id="f_au" name="au" class="form-control" value="<?php echo $filtres['au']; ?>">
								</div>
								<div class="form-group">
									<label for="f_fabricant">Fabricant</label>
									<select id="f_fabricant" name="fabricant" class="form-control">
										<option value="">Tous</option>
										<?php foreach (MagasinCompteurs::FABRICANTS as $prefixe => $nom) {
											echo '<option value="' . $prefixe . '"' . ((string)$prefixe === $filtres['fabricant'] ? ' selected' : '') . '>' . $nom . ' (' . $prefixe . ')</option>';
										} ?>
									</select>
								</div>
								<div class="form-group">
									<label for="f_site">Site</label>
									<select id="f_site" name="site" class="form-control">
										<option value="">Tous</option>
										<?php foreach ($sites as $code => $nom) {
											echo '<option value="' . Ui::e($code) . '"' . ((string)$code === $filtres['site'] ? ' selected' : '') . '>' . Ui::e($nom) . '</option>';
										} ?>
									</select>
								</div>
								<button type="submit" id="search-btn" class="btn btn-primary"><?php echo Ui::icone('search'); ?> Filtrer</button>
								<?php if ($filtre_actif) echo '<a class="btn btn-outline-secondary" href="' . Ui::e('compteurs.php' . ($etat === 'tous' ? '' : '?etat=' . $etat)) . '">Effacer</a>'; ?>
							</form>
							<p class="pt-note">
								<?php
								echo Ui::nombre($total_rows) . ' fiche' . ($total_rows > 1 ? 's' : '') . ' pour ' . Ui::nombre($resultat['totaux'][$etat]['numeros']) . ' numéros différents.';
								if ($filtres['du'] . $filtres['au'] !== '' && $etat === 'tous') {
									echo ' La période porte sur la date d’installation ou, pour un compteur non installé, sur son entrée au magasin.';
								}
								if ($filtres['du'] . $filtres['au'] !== '' && $etat === 'non_installe') {
									echo ' Les compteurs sans date d’entrée ne sont pas listés.';
								}
								?>
							</p>
							<?php if (!$lignes) {
								echo Ui::vide('Aucun compteur trouvé', 'Élargissez la période ou effacez les filtres.');
							} else { ?>
								<div class="table-responsive">
									<table class="table table-hover">
										<thead>
											<tr>
												<th>#</th>
												<th>N° compteur</th>
												<th>État</th>
												<?php if ($etat !== 'non_installe') echo '<th>Installé le</th><th>Client</th>'; ?>
												<th>Fabricant</th>
												<th>Site</th>
												<th>Entré le</th>
												<th><span class="sr-only">Actions</span></th>
											</tr>
										</thead>
										<tbody>
											<?php foreach ($lignes as $k => $l) {
												$infos = MagasinCompteurs::ETATS[$l['etat']];
												$lieu = implode(' · ', array_filter([$l['p_a'] ? 'PA ' . $l['p_a'] : '', $l['commune']]));
												$modele = $marques[$l['manufacturer_ref']] ?? MagasinCompteurs::fabricant($l['numero']);
											?>
												<tr>
													<td><?php echo $from_record_num + $k + 1; ?></td>
													<td><strong><?php echo Ui::e($l['numero']); ?></strong><?php if ($l['order_number'] != '') echo '<small class="d-block text-muted">Order ' . Ui::e($l['order_number']) . '</small>'; ?></td>
													<td><?php echo Ui::badge($infos[0], $infos[2]); ?></td>
													<?php if ($etat !== 'non_installe') { ?>
														<td><?php echo MagasinCompteurs::jour($l['date_installation']) ?: '—'; ?></td>
														<td><?php echo $l['client'] !== '' ? Ui::e($l['client']) : '—';
															if ($lieu !== '') echo '<small class="d-block text-muted">' . Ui::e($lieu) . '</small>'; ?></td>
													<?php } ?>
													<td><?php echo $modele !== '' ? Ui::e($modele) : '—'; ?></td>
													<td><?php echo Ui::e($sites[$l['site_id_affectation']] ?? '—'); ?></td>
													<td><?php echo MagasinCompteurs::jour($l['datesys']) ?: '—'; ?></td>
													<td>
														<button type="button" data-toggle="dropdown" class="btn btn-secondary btn-sm dropdown-toggle" aria-expanded="false" aria-label="Actions sur le compteur <?php echo Ui::e($l['numero']); ?>"></button>
														<div class="dropdown-menu dropdown-menu-right">
															<a href="#" class="dropdown-item edit" data-id="<?php echo Ui::e($l['ref_produit_series']); ?>">Modifier</a>
															<a href="#" class="dropdown-item delete" data-name="<?php echo Ui::e($l['serial_number']); ?>" data-id="<?php echo Ui::e($l['ref_produit_series']); ?>">Supprimer</a>
														</div>
													</td>
												</tr>
											<?php } ?>
										</tbody>
									</table>
								</div>
								<div class="clearfix">
									<?php include_once "layout_paging.php"; ?>
								</div>
							<?php } ?>
						</div>
					</div>
				<?php } else {
					echo Ui::vide('Accès non autorisé', 'Votre groupe n’a pas le droit de voir le magasin des compteurs.', 'lock');
				} ?>
			</div>
			<?php
			//include_once "layout_footer.php";
			?>
		</div>
	</div>

	<?php
	//	if($utilisateur->HasDroits("12_38")){ 
	echo  ' <div class="btn-group-fab" role="group" aria-label="FAB Menu">
  <div>
    <button type="button" class="btn btn-main btn-primary has-tooltip" data-placement="left" title="Menu"> <i class="fa fa-bars"></i> </button>
  
    <button type="button" class="btn btn-sub btn-warning has-tooltip import-csv" data-placement="left" title="Importation"> <i class="fa fa-download"></i> </button>
		
    <button  id="btn_new_" type="button" class="btn btn-sub btn-warning has-tooltip" data-placement="left" title="Importation"> <i class="fa fa-plus"></i> </button>
  </div>
</div>';
	//}
	include_once "layout_script.php";
	?>
	<div class="modal fade" id="dlg_main" tabindex="-1" role="dialog" aria-labelledby="edit" aria-hidden="true">
		<div class="modal-dialog">
			<div class="modal-content">
				<div class="modal-header">
					<h5 class="modal-title" id="Heading"></h5>
					<a href="#" class="close" data-dismiss="modal" aria-label="Close">
						<span aria-hidden="true">&times;</span>
					</a>
				</div>
				<div class="modal-body">
					<form id="mainForm" method="post" action="controller.php" enctype="multipart/form-data">
						<input name="ref_produit_series" id="ref_produit_series" type="hidden">
						<input name="view" id="view" type="hidden">
						<div class="form-group">
							<label>N° Série</label>
							<div class="input-group" style="width: 100%;">
								<input type="text" class="form-control pull-right" name="serial_number" id="serial_number">
							</div>
						</div>
						<div class="form-group">
							<label>Fabricant</label>
							<div class="input-group" style="width: 100%;">
								<select class='form-control select2' style='width: 100%;' name='manufacturer_ref' id='manufacturer_ref' required>
									<option selected='selected' disabled> </option>
									<?php
									$stmt_tarif = $marquecompteur->read();
									while ($row_gp = $stmt_tarif->fetch(PDO::FETCH_ASSOC)) {
										echo "<option value='{$row_gp["code"]}'>{$row_gp["libelle"]}</option>";
									}
									?>
								</select>
							</div>
						</div>
						<div class="form-group">
							<label>Site</label>
							<select class='form-control select2' style='width: 100%;' id='site_id_affectation' name='site_id_affectation' required>
								<option selected='selected' disabled>Veuillez préciser le site</option>
								<?php
								$stmt_select_st = $site->read();
								while ($row_gp = $stmt_select_st->fetch(PDO::FETCH_ASSOC)) {
									echo "<option value='{$row_gp["code_site"]}'>{$row_gp["intitule_site"]}</option>";
								}
								?>
							</select>
						</div>
						<div class="form-group">
							<label>Année Fabrication</label>
							<div class="input-group" style="width: 100%;">
								<input type="text" class="form-control pull-right" name="annee_fabrication" id="annee_fabrication">
							</div>
						</div>
						<div class="modal-footer ">
							<button type="button" class="btn btn-primary btn-lg" id="btn_save_"><span class="glyphicon glyphicon-ok-sign"></span> Valider</button>
						</div>
					</form>
				</div>
			</div>
		</div>
	</div>



	<div class="modal fade" id="dlg_import_xlsform" tabindex="-1" role="dialog" aria-labelledby="edit" aria-hidden="true">
		<div class="modal-dialog">
			<form id="frm_import_xlsform" method="post" action="controller.php" enctype="multipart/form-data">
				<div class="modal-content">

					<div class="modal-header">
						<h5 class="modal-title" id="Heading">Importation Liste des Compteurs</h5>
						<a href="#" class="close" data-dismiss="modal" aria-label="Close">
							<span aria-hidden="true">&times;</span>
						</a>
					</div>
					<div class="modal-body">
						<input name="_id" id="_id" type="hidden">
						<input name="view" type="hidden" value="import_csv_compteur">

						<div class="form-group">
							<label>Site Concerné *</label>
							<select class='form-control select2' style='width: 100%;' id='site' name='site' required>
								<option selected='selected' disabled>Veuillez préciser le site</option>
								<?php
								$stmt_select_st = $site->read();
								while ($row_gp = $stmt_select_st->fetch(PDO::FETCH_ASSOC)) {
									echo "<option value='{$row_gp["code_site"]}'>{$row_gp["intitule_site"]}</option>";
								}
								?>
							</select>
						</div>
						<div class="form-group">
							<label>Marque compteur</label>
							<div class="input-group" style="width: 100%;">
								<select class='form-control select2 allow-numeric' style='width: 100%;' name='marque_compteur' id='marque_compteur' required>
									<option selected='selected' disabled> </option>
									<?php
									$stmt_tarif = $marquecompteur->read();
									while ($row_gp = $stmt_tarif->fetch(PDO::FETCH_ASSOC)) {
										echo "<option value='{$row_gp["code"]}'>{$row_gp["libelle"]}</option>";
									}
									?>
								</select>
							</div>
						</div>

						<div class="form-group">
							<label>Fichier xls:</label>
							<div class="input-group" style="width: 100%;">
								<input type="file" class="form-control pull-right" name="frm">
							</div>
						</div>
						<div class="modal-footer ">
							<button type="button" class="btn btn-primary btn-lg" id="btn_import_xlsform"><span class="glyphicon glyphicon-ok-sign"></span> Importer</button>
						</div>
					</div>
				</div>
			</form>
		</div>
	</div>

	<div class="modal" id="_loader" tabindex="-1" role="dialog" aria-hidden="true">
		<div class="modal-dialog modal-sm" role="document">
			<div class="modal-content">
				<div class="modal-body text-center">
					<div class="loader"></div>
					<div clas="loader-txt">
						<p id="loading_msg"></p>
					</div>
				</div>
			</div>
		</div>
	</div>
	<script src="assets/js/select2.min.js"></script>
	<script src="assets/js/parsley.js"></script>
	<script>
		$(function() {

			$('.btn-group-fab').on('click', '.btn', function() {
				$('.btn-group-fab').toggleClass('active');
			});



			$('.import-csv').click(function() {
				//var curr = jQuery(this).attr("project-id");
				//var name_actuel = jQuery(this).attr("data-name");
				//$('#_id').val(curr);
				$('#dlg_import_xlsform').modal('show');
			});

			$('#btn_import_xlsform').click(function() {

				var frm = $("#frm_import_xlsform");
				if (frm.parsley().validate()) {
					// alert("oui");				   
				} else {
					// alert("non");
					return false;
				}

				var form = document.getElementById("frm_import_xlsform");
				var Site = '';
				var selected = $('#site').select2('data');
				if (selected) {
					Site = selected[0].text;
				}
				var formData = new FormData(form);
				$('#dlg_import_xlsform').modal('hide');
				$("#loading_msg").html("Importation Compteurs Pour le Site " + Site + " en cours...");
				$("#_loader").modal({
					backdrop: "static",
					keyboard: false,
					show: true
				});
				$.ajax({
					url: "controller.php",
					method: "POST",
					data: formData,
					contentType: false,
					processData: false,
					cache: false,
					async: true,
					dataType: "json",
					success: function(result, statut) {
						$("#_loader").modal('hide');
						//var result = $.parseJSON(data);
						if (result.error == false) {
							swal({
								title: "Information",
								text: result.message,
								type: "success",
								showCancelButton: false,
								confirmButtonColor: "#00A65A",
								confirmButtonText: "Ok",
								closeOnConfirm: true,
								closeOnCancel: false
							}, function(isConfirm) {
								// ClearForm();
								$('#dlg_import_xlsform').modal('hide');
								window.location.reload();
							});
						} else if (result.error == true) {
							//swal("Information", result.message, "error");
							swal({
								title: "Information",
								text: result.message,
								type: "error",
								showCancelButton: false,
								confirmButtonColor: "#DD6B55",
								confirmButtonText: "Ok",
								closeOnConfirm: true,
								closeOnCancel: false
							}, function(isConfirm) {
								$('#dlg_import_xlsform').modal('show');
							});
						}
					},
					error: function(resultat, statut, erreur) {
						$('#dlg_import_xlsform').modal('show');
						//		$inputs.prop("disabled", false);
						//     $("#_loader").modal('hide');
					},
					complete: function(resultat, statut, erreur) {
						$("#_loader").modal('hide');

					}
				});
			});
			$("#dlg_main .select2").each(function() {
				var $sel = $(this).parent();
				$(this).select2({
					dropdownParent: $sel
				});
			});

			$("#dlg_import_xlsform .select2").each(function() {
				var $sel = $(this).parent();
				$(this).select2({
					dropdownParent: $sel
				});
			});
			<?php  //if($utilisateur->HasDroits("12_40")){  
			?>
			$(".delete").click(function() {
				var name_actuel = jQuery(this).attr("data-name");
				var jeton_actuel = jQuery(this).attr("data-id");
				swal({
					title: "Information",
					text: "Voulez-vous supprimer  (" + name_actuel + ")?",
					type: "warning",
					showCancelButton: true,
					confirmButtonColor: "#00A65A",
					confirmButtonText: "Oui",
					cancelButtonText: "Non",
					closeOnConfirm: false,
					closeOnCancel: true
				}, function(isConfirm) {
					if (isConfirm) {
						var view_mode = "delete_compteurs";
						$.ajax({
							url: "controller.php",
							method: "POST",
							data: {
								view: view_mode,
								ref_produit_series: jeton_actuel
							},
							success: function(data) {
								var result = $.parseJSON(data);
								if (result.error == 0) {
									swal({
										title: "Information",
										text: result.message,
										type: "success",
										showCancelButton: false,
										confirmButtonColor: "#00A65A",
										confirmButtonText: "Ok",
										closeOnConfirm: true,
										closeOnCancel: false
									}, function(isConfirm) {
										window.location.reload();
									});
								} else if (result.error == 1) {
									swal("Information", result.message, "error");
								}
							}
						});
					}
				});
			});
			<?php //} 
			?>
			<?php //if($utilisateur->HasDroits("12_38")){  
			?>
			$("#btn_new_").click(function() {
				ClearForm();
				$("#dlg_main #view").val("create_compteurs");
				$("#dlg_main #Heading").html("CREATION COMPTEUR");
				$("#dlg_main").modal("show");
			});
			<?php //} 
			?>

			function ClearForm() {
				$("#view").val("");
				$("#ref_produit_series").val("");
				$("#serial_number").val("");
				$("#sts_serial_number").val("");
				$("#order_number").val("");
				$("#manufacturer_ref").val("");
				$("#site_id_affectation").val("");
				$("#annee_fabrication").val("");
			}
			$("#btn_save_").click(function() {
				var form = document.getElementById("mainForm");
				var formData = new FormData(form);
				$.ajax({
					url: "controller.php",
					method: "POST",
					dataType: "json",
					data: formData,
					contentType: false,
					processData: false,
					cache: false,
					success: function(result, statut) {
						try {
							if (result.error == 0) {
								swal({
									title: "Information",
									text: result.message,
									type: "success",
									showCancelButton: false,
									confirmButtonColor: "#00A65A",
									confirmButtonText: "Ok",
									closeOnConfirm: true,
									closeOnCancel: false
								}, function(isConfirm) {
									ClearForm();
									$("#dlg_main").modal("hide");
									window.location.reload();
								});
							} else if (result.error == 1) {
								swal({
									title: "Information",
									text: result.message,
									type: "error",
									showCancelButton: false,
									confirmButtonColor: "#DD6B55",
									confirmButtonText: "Ok",
									closeOnConfirm: true,
									closeOnCancel: false
								}, function(isConfirm) {});
							}
						} catch (erreur) {
							swal({
								title: "Information",
								text: "Echec d'execution de la requete",
								type: "error",
								showCancelButton: false,
								confirmButtonColor: "#DD6B55",
								confirmButtonText: "Ok",
								closeOnConfirm: true,
								closeOnCancel: false
							}, function(isConfirm) {});
						}
					},
					error: function(resultat, statut, erreur) {
						swal({
							title: "Information",
							text: "Serveur non disponible",
							type: "error",
							showCancelButton: false,
							confirmButtonColor: "#DD6B55",
							confirmButtonText: "Ok",
							closeOnConfirm: true,
							closeOnCancel: false
						}, function(isConfirm) {});
					}
				});
			});
			<?php //if($utilisateur->HasDroits("12_39")){  
			?>
			$(".edit").click(function() {
				ClearForm();
				var jeton_actuel = jQuery(this).attr("data-id");
				$("#dlg_main #Heading").html("MODIFICATION INFORMATIONS COMPTEURS");
				$.ajax({
					url: "controller.php",
					method: "GET",
					dataType: "json",
					data: {
						view: "detail_compteurs",
						ref_produit_series: jeton_actuel
					},
					success: function(result, statut) {
						$("#dlg_main #view").val("edit_compteurs");
						$("#ref_produit_series").val(result.data.ref_produit_series);
						$("#ref_produit_series").val(result.data.ref_produit_series);
						$("#serial_number").val(result.data.serial_number);
						$("#sts_serial_number").val(result.data.sts_serial_number);
						$("#order_number").val(result.data.order_number);
						$("#manufacturer_ref").val(result.data.manufacturer_ref).change();
						$("#site_id_affectation").val(result.data.site_id_affectation).change();
						$("#annee_fabrication").val(result.data.annee_fabrication);
						$("#dlg_main").modal("show");
					},
					error: function(resultat, statut, erreur) {}
				});
			});
			<?php //}  
			?>
		})
	</script>
</body>

</html>