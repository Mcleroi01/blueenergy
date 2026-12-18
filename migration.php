<?php
// session_start(); 
$mnu_title = "Migration des données";
$page_title = "Migration des données";
$active = "migration";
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
                                <div class="pt-bloc-titre"><?php echo Ui::pastille('file-excel'); ?>Migrer les données dans l'application</div>
								<form id="frm_main_rep_inpp" class="pt-filtres" method="post" enctype="multipart/form-data">
									<div class="form-group est-large">
										<label for="fichier">Fichier Excel (.xlsx)</label>
										<input class="form-control" id="fichier" type="file" name="file" required />
									</div>
									<button type="button" name="search" id="btn_import_rep_inpp" class="btn btn-primary"><?php echo Ui::icone('cloud-upload-alt'); ?>Importer</button>
								</form>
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
                formData.append("view", "migrate_data");
                ShowLoaderX("Importation des données en cours...");
                $.ajax({
                    url: "<?= $fichier_base ?>",
                    data: formData, // Add as Data the Previously create formData
                    type: "POST",
                    contentType: false,
                    processData: false,
                    cache: false,
                    dataType: "json", // Change this according to your response from the server.
                    error: function(err) {
                        // console.error(err);
                        // JSON.parse(err)
                        swal(err.responseJSON.message, "Module en construction", "warning");
                    },
                    success: function(result) {
                        //console.log(result);
                        try {
                            var str_log = '<div class="container py-5"><h4 class="text-center">Détail de l\'importation</h4> ';

                            if (result.nbre_success > 0) {
                                str_log += '<h6>Compteurs assignées</h6><div class="alert alert-success"><strong>(' + result.nbre_success + ')</strong>  Compteur(s) assigné(s) avec succès</div> ';
                            }
                            if (result.nbre_error > 0) {
                                str_log += '<h6>(' + result.nbre_error + ')Notification(s)</h6>';
                                $.each(result.error_list, function(i, item) {
                                    if (item.error_type == "warning") {
                                        str_log += '<div class="alert alert-warning"><strong>(' + item.compteur + ')</strong> ' + item.error_message + '</div> ';
                                    } else if (item.error_type == "error") {
                                        str_log += '<div class="alert alert-danger"><strong>(' + item.compteur + ')</strong> ' + item.error_message + '</div> ';

                                    }

                                });

                            } else {

                            }
                            str_log += '</div>';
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