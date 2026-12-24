<?php
// session_start(); 
$mnu_title = "Importer les fiches papier";
$page_title = "Importer les fiches papier";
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
if (!$utilisateur->estAdministration()) {
    http_response_code(403);
    die("Accès réservé à l'administration.");
}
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



                    <div class="card">
                        <div class="card-body">
                            <div class="pt-bloc-titre"><?php echo Ui::pastille('file-excel'); ?>Fichier des installations</div>
                            <p class="pt-import__aide">Pour les fiches remplies sur papier puis saisies dans Excel, sans photo ni position GPS. Rien n'est enregistré avant votre confirmation.</p>
                            <form id="import" class="pt-filtres">
                                <div class="form-group est-large">
                                    <label for="fichier">Fichier Excel (.xlsx ou .xls)</label>
                                    <input class="form-control" id="fichier" type="file" name="file" accept=".xlsx,.xls" required>
                                </div>
                                <button type="submit" class="btn btn-primary"><?php echo Ui::icone('search'); ?>Vérifier le fichier</button>
                                <a class="btn btn-secondary" href="<?php echo $fichier_base; ?>?view=modele-fiches"><?php echo Ui::icone('download'); ?>Modèle Excel</a>
                            </form>
                        </div>
                    </div>
                    <div id="apercu" aria-live="polite"></div>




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
    <?php
    include_once "layout_script.php";
    ?>
    <script src="assets/js/import-fiches.js?v=<?php echo filemtime('assets/js/import-fiches.js'); ?>"></script>
</body>

</html>