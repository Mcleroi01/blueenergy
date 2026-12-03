<?php
// session_start(); 
$mnu_title = "Assignation Directe pour Contrôle";
$page_title = "Assignation Directe pour Contrôle";
$active = "assignation_control_masse";
$parambase = "";
$fichier_base = "controller_import.php";
require_once 'vendor/autoload.php';
require_once 'loader/init.php';
Autoloader::Load('classes');
include_once 'core.php';
header('Content-type: text/html;charset=utf-8');
$database = new Database();
$db = $database->getConnection();
$utilisateur = new Utilisateur($db);
$province_class = new Province($db);
$site_classe = new Site($db);
// $dashview = new Dashviewer($db); 
if ($utilisateur->is_logged_in() == false) {
	$utilisateur->redirect('login.php');
}
$utilisateur->readOne();
?>
<!doctype html>
<html lang="fr">

<head>
	<?php
	include_once "layout_style.php";
	?>

</head>

<body>

	<div id="loader" class="loader loader-default"></div>
	<!-- main wrapper -->
	<!-- ============================================================== -->
	<div class="dashboard-main-wrapper">
		<!-- ============================================================== -->
		<!-- navbar -->
		<!-- ============================================================== -->
		<?php
		include_once "layout_top_bar.php";
		include_once "layout_side_bar.php";
		?>
		<!-- ============================================================== -->
		<!-- wrapper  -->
		<!-- ============================================================== -->
		<div class="dashboard-wrapper" id="dashboard">
			<div class="dashboard-ecommerce">
				<div class="container-fluid dashboard-content ">
					<!-- ============================================================== -->
					<!-- pageheader  -->
					<!-- ============================================================== -->
					<div class="row">
						<div class="col-xl-12 col-lg-12 col-md-12 col-sm-12 col-12">
							<div class="page-header">
								<h2><?php echo $mnu_title; ?></h2>
								<div class="page-breadcrumb">
									<nav aria-label="breadcrumb">
										<ol class="breadcrumb">
											<li class="breadcrumb-item"><a href="#" class="breadcrumb-link"></a></li>
										</ol>
									</nav>
								</div>
							</div>
						</div>
					</div>
					<!-- ============================================================== -->
					<!-- end pageheader  -->
					<!-- ============================================================== -->



					<!-- Content start  -->
					<?php
					//  if($page->HasDroits("190_10") == true){ 
					?>
					<div class="col-lg-12 pl-0 grid-margin stretch-card">
						<div class="card">
							<div class="card-body">
								<div class="page-header flex-wrap">
									<h4 class="mb-0">Liste des compteurs pour contrôle
										<span class="pl-0 h6 pl-sm-2 text-muted d-inline-block"></span>
									</h4>
								</div>

								<div class="page-header flex-wrap">
									<!--	<form method="post" action="reporting/journal_caisse.php" target="blank">  -->
									<form id="frm_main_rep_inpp" method="post" enctype="multipart/form-data">
										<div class="row">
											<div class="col-xl-9 col-lg-9 col-md-9 col-sm-12 col-12 mb-2 ">
												<label>*.XLSX </label>
												<div class="form-group">
													<input class="form-control" type="file" name="file" required />
												</div>
											</div>

											<div class="col-xl-3 col-lg-3 col-md-3 col-sm-12 col-12 mt-4">
												<button type="button" name="search" id="btn_import_rep_inpp" class="btn btn-primary pr-1 pl-1">
													<i class="fas fa-sync text-white mr-2"></i>Importer</button>
											</div>


										</div>
									</form>
								</div>
							</div>
						</div>
					</div>
					<?php  //} 
					?>
					<!-- Content end  -->

					<!-- Content start  -->
					<?php
					//  if($page->HasDroits("190_10") == true){ 
					?>
					<div id="bloc_log" class="col-lg-12 pl-0 grid-margin stretch-card">
						<div class="card">
							<div class="card-body">
								<div id="box_log_import">
								</div>

							</div>
						</div>
					</div>
					<?php  //} 
					?>
					<!-- Content end  -->



				</div>
			</div>
			<!-- ============================================================== -->
			<!-- footer -->
			<!-- ============================================================== -->
			<?php
			//include_once "layout_footer.php";
			?>
		</div>
		<!-- ============================================================== -->
		<!-- end wrapper  -->
		<!-- ============================================================== -->
	</div>
	<!-- ============================================================== -->
	<!-- end main wrapper  -->
	<!-- ============================================================== -->
	<!-- Optional JavaScript -->
	<!-- Modal -->
	<div class="modal" id="loadMe" tabindex="-1" role="dialog" aria-hidden="true" aria-labelledby="getCroppedCanvasTitle">
		<div class="modal-dialog modal-sm" role="document">
			<div class="modal-content">

				<div class="modal-body text-center">
					<!-- <span class="dashboard-spinner spinner-primary spinner-xxl"></span> -->
					<div class="loader"></div>
					<div class="loader-txt">
						<p id="loading_msg"></p>
					</div>
				</div>
			</div>
		</div>
	</div>
	<?php
	include_once "layout_script.php";
	?>
	<script>
		jQuery(document).ready(function($) {
			'use strict';


			$('#btn_import_rep_inpp').click(function() {
				var frm = $("#frm_main_rep_inpp");
				if (frm.parsley().validate()) {
					// alert("oui");				   
				} else {
					// alert("non");
					return false;
				}
				$('#box_log_import').html("");
				$('#bloc_log').css({
					"display": "none"
				});
				var form = document.getElementById("frm_main_rep_inpp");
				var formData = new FormData(form);
				formData.append("view", "import-ctr-ctl");
				ShowLoaderX("Importation Compteurs pour assingation en cours...");
				$.ajax({
					url: "<?php echo $fichier_base; ?>",
					data: formData, // Add as Data the Previously create formData
					type: "POST",
					contentType: false,
					processData: false,
					cache: false,
					dataType: "json", // Change this according to your response from the server.
					error: function(err) {
						console.error(err);
						swal("Information", "Serveur non disponible", "error");
					},
					success: function(result) {
						//console.log(result);
						try {
							if (result.error == 1 && !result.error_list) {
								swal("Erreur", result.message || "Import impossible", "error");
								return;
							}
							var esc = function(v) {
								return $('<div>').text(v == null ? '' : String(v)).html();
							};
							var assigned = result.assigned_list || [];
							var errors = result.error_list || [];
							var nbErr = (result.nbre_error || 0) - (result.nbre_warning || 0);
							var str_log = '<div class="container py-4"><h4 class="text-center text-uppercase">DETAIL IMPORTATION</h4>';
							if (result.error == 1) {
								str_log += '<div class="alert alert-danger">' + esc(result.message) + '</div>';
							}
							// Bilan : lignes lues = assignés + avertissements + erreurs (aucune ligne ne disparaît)
							str_log += '<div class="row text-center mb-3">' +
								'<div class="col"><div class="alert alert-secondary mb-0"><strong>' + (result.nbre_lignes || 0) + '</strong><br>lignes lues</div></div>' +
								'<div class="col"><div class="alert alert-success mb-0"><strong>' + (result.nbre_success || 0) + '</strong><br>assignés</div></div>' +
								'<div class="col"><div class="alert alert-warning mb-0"><strong>' + (result.nbre_warning || 0) + '</strong><br>avertissements</div></div>' +
								'<div class="col"><div class="alert alert-danger mb-0"><strong>' + nbErr + '</strong><br>erreurs</div></div></div>';
							str_log += '<button type="button" class="btn btn-outline-primary btn-sm mb-3" id="btn_export_rapport_import"><i class="fa fa-download"></i> Télécharger le rapport (CSV)</button>';
							if (result.import_id) {
								str_log += ' <small class="text-muted">Réf. audit : ' + esc(result.import_id) + '</small>';
							}

							if (assigned.length > 0) {
								str_log += '<h6>Compteurs assignés (' + assigned.length + ')</h6><div class="table-responsive" style="max-height:300px;overflow:auto"><table class="table table-sm table-striped"><thead><tr><th>Ligne</th><th>Compteur</th><th>Contrôleur</th></tr></thead><tbody>';
								$.each(assigned, function(i, a) {
									str_log += '<tr><td>' + esc(a.ligne) + '</td><td>' + esc(a.compteur) + '</td><td>' + esc(a.controleur) + '</td></tr>';
								});
								str_log += '</tbody></table></div>';
							}
							if (errors.length > 0) {
								str_log += '<h6 class="mt-3">Lignes non assignées (' + errors.length + ')</h6>';
								$.each(errors, function(i, item) {
									var cls = item.error_type == "warning" ? "alert-warning" : "alert-danger";
									var ligne = item.ligne ? 'Ligne ' + esc(item.ligne) + ' — ' : '';
									str_log += '<div class="alert ' + cls + ' py-1 mb-1">' + ligne + '<strong>(' + esc(item.compteur) + ')</strong> ' + esc(item.error_message) + '</div>';
								});
							}
							str_log += '</div>';

							window.dernierRapportImport = {
								assigned: assigned,
								errors: errors
							};
							// swal("Erreur!", str_log, "error");
							$('#box_log_import').html(str_log);
							$('#bloc_log').css({
								"display": "block"
							});
						} catch (erreur) {
							swal("Erreur!", erreur, "error");
						}
					},
					complete: function() {
						HideLoaderX();
					}
				});



			});

			// Rapport complet de l'import (une ligne par ligne Excel), ouvrable dans Excel
			$(document).on('click', '#btn_export_rapport_import', function() {
				var r = window.dernierRapportImport;
				if (!r) return;
				var q = function(v) {
					return '"' + String(v == null ? '' : v).replace(/"/g, '""') + '"';
				};
				// ="0123" : Excel garde le zéro initial
				var txt = function(v) {
					return '="' + String(v == null ? '' : v) + '"';
				};
				var lignes = [];
				$.each(r.assigned, function(i, a) {
					lignes.push([a.ligne, txt(a.compteur), a.controleur, 'ASSIGNE', 'OK', 'Assigné']);
				});
				$.each(r.errors, function(i, e) {
					lignes.push([e.ligne, txt(e.compteur), e.controleur, e.error_type == 'warning' ? 'AVERTISSEMENT' : 'ERREUR', e.code || '', e.error_message]);
				});
				lignes.sort(function(a, b) {
					return (a[0] || 0) - (b[0] || 0);
				});
				var csv = ['Ligne;Compteur;Contrôleur;Résultat;Code;Message'];
				$.each(lignes, function(i, l) {
					csv.push(l.map(q).join(';'));
				});
				// BOM UTF-8 pour qu'Excel affiche correctement les accents ; compteur en texte (zéros conservés)
				var blob = new Blob(["﻿" + csv.join("\r\n")], {
					type: 'text/csv;charset=utf-8'
				});
				var a = document.createElement('a');
				a.href = URL.createObjectURL(blob);
				a.download = 'rapport_import_assignation_' + new Date().toISOString().slice(0, 10) + '.csv';
				document.body.appendChild(a);
				a.click();
				document.body.removeChild(a);
			});







		});
	</script>
	<!--
        $(document).ready(function () {
            $('#sidebarCollapse').on('click', function () {
                $('#sidebar').toggleClass('sidebar-collapse');
                $('#dashboard').toggleClass('dashboard-collapse');
            });
        });
   -->
</body>

</html>