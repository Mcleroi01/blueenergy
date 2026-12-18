<?php
// ini_set('session.gc_maxlifetime', 3600);
// session_set_cookie_params(3600);
// ini_set('session.use_cookies', true);
// error_reporting(E_ALL ^ E_NOTICE);
session_start();




/*
preg_match_all("/\/([^\/]+)\//i", $_SERVER['REQUEST_URI'], $match);
define('REQUEST_URI', $_SERVER['REQUEST_URI']);
define('BASE_DIR', $match[1][0] . '/');
define ('FS_PATH', str_replace('//', '/', $_SERVER['DOCUMENT_ROOT'] . '/' . BASE_DIR));

include_once 'include/database_pdo.php';
include_once 'classes/class.utilisateur.php';  
include_once 'classes/class.site.php'; */
$APP_NAME = 'Blue-App-Dev';
$USER_SITENAME = 'NON DEFINI';
$MULTI_ACCESS_SITE_CODE = 100;
$MULTI_ACCESS_SITE_LABEL = "TOUS LES SITES";

$database = new Database();
$db = $database->getConnection();
$utilisateur = new Utilisateur($db);
$site_classe = new Site($db);
$utilisateur->is_logged_in();
if ($utilisateur->is_logged_in()) {
    $utilisateur->readOne();
    $site_classe->code_site = $utilisateur->site_id;
    $site_classe->GetDetailIN();

    $USER_SITE_ID = $site_classe->code_site;
    $USER_SITENAME = $site_classe->intitule_site;
    $USER_SITE_PROVINCE = $site_classe->province_id;
    // page given in URL parameter, default page is one
    $page = isset($_GET['page']) ? $_GET['page'] : 1;

    // set number of records per page
    $records_per_page = 10;

    // range of links to show
    $range = 2;
} else if (strncmp(basename($_SERVER['SCRIPT_NAME'] ?? ''), 'controller', 10) !== 0) {
    // Les controller*.php répondent eux-mêmes (JSON « reconnexion »). Partout ailleurs,
    // pages et extractions de reporting/, rien n'est produit sans connexion.
    if (basename(dirname($_SERVER['SCRIPT_NAME'] ?? '')) === 'reporting') {
        http_response_code(403);
        exit("Session expirée : reconnectez-vous puis relancez l'extraction.");
    }
    $utilisateur->redirect('login.php');
}



// Recherches des listes : seulement de la lecture. La session est rendue tout de suite,
// sinon les requêtes d'un même utilisateur s'attendent l'une l'autre.
$lecture_seule = strncmp((string)($_GET['view'] ?? ''), 'search_view_', 12) === 0;
if ($lecture_seule && session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

// Pages et listes compressées (environ 10 fois plus légères). Les exports, images et téléchargements ne sont pas touchés.
if (PHP_SAPI !== 'cli' && !ini_get('zlib.output_compression') && strpos($_SERVER['HTTP_ACCEPT_ENCODING'] ?? '', 'gzip') !== false
    && ($lecture_seule || strncmp(basename($_SERVER['SCRIPT_NAME'] ?? ''), 'controller', 10) !== 0)
    && basename(dirname($_SERVER['SCRIPT_NAME'] ?? '')) !== 'reporting' && !isset($_GET['export'])) {
    ob_start(function ($texte, $phase) {
        $entier = ($phase & PHP_OUTPUT_HANDLER_START) && ($phase & PHP_OUTPUT_HANDLER_FINAL) && !($phase & PHP_OUTPUT_HANDLER_CLEAN);
        if (!$entier || strlen($texte) < 1024 || headers_sent()) {
            return $texte;
        }
        foreach (headers_list() as $h) {
            if (preg_match('~^(Content-(Disposition|Encoding|Length)|Location):|^Content-Type:(?!\s*(text/html|application/json))~i', $h)) {
                return $texte;
            }
        }
        header('Content-Encoding: gzip');
        header('Vary: Accept-Encoding');
        return gzencode($texte, 5);
    });
}

// echo FS_PATH;
// Include visitor log script 
// var_dump(FS_PATH);
// exit;
// include_once FS_PATH.'log.php'; 
