<?php
require_once 'vendor/autoload.php';
require_once 'loader/init.php';
Autoloader::Load('classes');
include_once "core.php";

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;

function user_agent_matches_session()
{
	if (!isset($_SESSION['user_agent'])) {
		return false;
	}
	if (!isset($_SERVER['HTTP_USER_AGENT'])) {
		return false;
	}
	return ($_SESSION['user_agent'] === $_SERVER['HTTP_USER_AGENT']);
}

function last_login_is_recent()
{
	$recent_limit = 60 * 60 * 24 * 1; // 1 day
	if (!isset($_SESSION['last_login'])) {
		return false;
	}
	return (($_SESSION['last_login'] + $recent_limit) >= time());
}


function uniqUid($table, $key_fld)
{
	//uniq gives 13 CHARS BUT YOU COULD ADJUST IT TO YOUR NEEDS
	//$bytes = md5(mt_rand());
	$init = true;
	//Phase 2 verification existance avant retour code
	while ($init == true) {
		$bytes =  uniqUidX($table, $key_fld);
		$init =  VerifierExistance($key_fld, $bytes, $table);
	}
	return $bytes;
	//return substr(bin2hex($bytes),0,$len);
}

function uniqUidX($table, $key_fld)
{
	//uniq gives 13 CHARS BUT YOU COULD ADJUST IT TO YOUR NEEDS
	$bytes = md5(mt_rand());
	return $bytes;
	//return substr(bin2hex($bytes),0,$len);
}

function VerifierExistance($pKey, $NoGenerated, $table)
{
	global $db;
	$retour = false;
	$sql = "select $pKey from $table where $pKey='" . $NoGenerated . "'";
	$stmt = $db->prepare($sql);
	//$stmt->bindParam(':$pKey', $genNB, PDO::PARAM_STR);
	//$stmt->bindValue(":pKey", $pKey);			
	// $stmt->bindValue(":NoGenerated", $NoGenerated);
	//$stmt->bindValue(":table", $table);
	$stmt->execute();
	if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
		$retour = true;
	} else {
		$retour = false;
	}
	return $retour;
}

function extractionCompteurControlXLS($user)
{
	global $db;
	$filePath = 'temp_data/';
	if (is_dir($filePath) === false) {
		mkdir($filePath);
	}
	if (!isset($_FILES['file']) || empty($_FILES['file']['name'])) {
		die(json_encode(["error" => 1, "message" => "Aucun fichier reçu"]));
	}
	$ext = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));
	if (!in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
		die(json_encode(["error" => 1, "message" => "Format non accepté (xlsx, xls ou csv)"]));
	}
	$nom_fichier = basename($_FILES['file']['name']);
	$filePath .= $user->code_utilisateur . '_' . md5(uniqid(rand(), true)) . '.' . $ext;
	if (!move_uploaded_file($_FILES['file']['tmp_name'], $filePath)) {
		die(json_encode(["error" => 1, "message" => "Echec d'importation du fichier"]));
	}

	// Logique d'import : classes/ImportAssignationControle.php
	$import = new ImportAssignationControle($db, $user);
	$messages = $import->importer($filePath, $nom_fichier);

	if (file_exists($filePath)) {
		unlink($filePath);
	}
	die(json_encode($messages));
}


/** Fiches papier saisies dans Excel : aperçu (etape=analyser) ou enregistrement (etape=enregistrer) */
function importerFichesPapier($user)
{
	global $db;
	$refuser = function ($message, $code = 400) {
		http_response_code($code);
		die(json_encode(['error' => 1, 'message' => $message], JSON_UNESCAPED_UNICODE));
	};
	header('Content-Type: application/json; charset=utf-8');
	if (!$user->estAdministration()) {
		$refuser("L'import des fiches papier est réservé à l'administration.", 403);
	}
	$recu = $_FILES['file'] ?? null;
	if (!$recu || $recu['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($recu['tmp_name'])) {
		$refuser(in_array($recu['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'Fichier trop lourd : ' . ini_get('upload_max_filesize') . ' au maximum.' : 'Aucun fichier reçu.');
	}
	if (!in_array(strtolower(pathinfo($recu['name'], PATHINFO_EXTENSION)), ['xlsx', 'xls'], true)) {
		$refuser('Format non accepté : choisissez un fichier Excel (.xlsx ou .xls).');
	}
	set_time_limit(600);
	ini_set('memory_limit', '1G');
	session_write_close(); // l'utilisateur peut continuer à naviguer
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	try {
		$import = new ImportInstallations($db, $user);
		$res = ($_POST['etape'] ?? '') === 'enregistrer'
			? $import->enregistrer($recu['tmp_name'], basename($recu['name']), ($_POST['sans_compteur'] ?? '1') === '1')
			: $import->analyser($recu['tmp_name']);
	} catch (InvalidArgumentException $e) {
		$refuser($e->getMessage());
	} catch (Throwable $e) {
		error_log('Import des fiches papier : ' . $e->getMessage());
		$refuser("L'import n'a pas abouti. Rien n'a été enregistré.", 500);
	}
	$res['lignes'] = array_map(function ($f) {
		return ['ligne' => $f['ligne'], 'action' => $f['action'], 'compteur' => $f['compteur'], 'pa' => $f['pa'], 'client' => $f['proprietaire'], 'adresse' => $f['adresse'], 'cvs' => $f['cvs'],
			'date' => $f['date_installation'] ?: $f['date_saisie'], 'erreurs' => $f['erreurs'], 'alertes' => $f['alertes']];
	}, $res['lignes']);
	echo json_encode(['error' => 0] + $res, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
}

/** Fichier Excel vide avec les colonnes attendues */
function modeleFichesPapier($user)
{
	if (!$user->estAdministration()) {
		http_response_code(403);
		die("L'import des fiches papier est réservé à l'administration.");
	}
	$classeur = new Spreadsheet();
	$feuille = $classeur->getActiveSheet()->setTitle('Fiches');
	$titres = array_merge(array_column(ImportInstallations::COLONNES, 0), ['Kit de comptage mono', 'Kit de comptage Tri']);
	$feuille->fromArray($titres, null, 'A1');
	$fin = $feuille->getHighestColumn();
	$feuille->getStyle("A1:{$fin}1")->getFont()->setBold(true);
	$feuille->getStyle("A2:{$fin}2000")->getNumberFormat()->setFormatCode('@'); // garde les zéros devant les numéros
	$feuille->freezePane('A2');
	foreach (range(1, count($titres)) as $c) {
		$feuille->getColumnDimensionByColumn($c)->setWidth(24);
	}
	header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
	header('Content-Disposition: attachment; filename="modele_fiches_papier.xlsx"');
	IOFactory::createWriter($classeur, 'Xlsx')->save('php://output');
}


$view = "";
$result_array = array();
$database = new Database();
$db = $database->getConnection();
$utilisateur = new Utilisateur($db);
$accessibiliy = new Param_Accessibility($db);
$cvs_ = new CVS($db);
if (isset($_REQUEST["view"]))
	$view = $_REQUEST["view"];

if ($view == "reconnect") {
	if (isset($_POST['username']) && isset($_POST['password'])) {
		$email = $_POST['username'];
		$upass = $_POST['password'];
		$response = $utilisateur->login($email, $upass);
		if (isset($response['login']) && $response['login'] == true) {
			$result_array["error"] = 0;
			$result_array["message"] = "Reconnexion effectuée avec succès";
			echo json_encode($result_array);
		} else if (isset($response['login']) && $response['login'] == false) {
			$result_array["error"] = 1;
			$result_array["message"] = $response['message'];
			echo json_encode($result_array);
		}
	} else {
		$result_array["error"] = 1;
		$result_array["message"] = "Veuillez fournir les informations d'accès";
		echo json_encode($result_array);
	}
	exit;
}


if ($utilisateur->is_logged_in() == false) {
	if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
		$result_array["error"] = 1;
		$result_array["reconnect"] = true;
		$result_array["message"] = "Vous devriez vous reconnecter";
		echo json_encode($result_array);
		exit;
	} else {
		$utilisateur->redirect('login.php');
	}
}
$utilisateur->readOne();

$admin_group_id = "3";



switch ($view) {
	case "reconnect":
		if (isset($_POST['username']) && isset($_POST['password'])) {
			$email = $_POST['username'];
			$upass = $_POST['password'];
			$response = $utilisateur->login($email, $upass);
			if (isset($response['login']) && $response['login'] == true) {
				$result_array["error"] = 0;
				$result_array["message"] = "Reconnexion effectuée avec succès";
				echo json_encode($result_array);
			} else {
				$result_array["error"] = 1;
				$result_array["message"] = $response['message'];
				echo json_encode($result_array);
			}
		} else {
			$result_array["error"] = 1;
			$result_array["message"] = "Veuillez fournir les informations d'accès";
			echo json_encode($result_array);
		}
		break;

	case "import-ctr-ctl":
		extractionCompteurControlXLS($utilisateur);
		break;

	case "import-fiches":
		importerFichesPapier($utilisateur);
		break;

	case "modele-fiches":
		modeleFichesPapier($utilisateur);
		break;

	default:
		$result_array["error"] = 1;
		$result_array["message"] = "Requête non prise en charge";
		echo json_encode($result_array);
		break;
}


/**
 * Query the database for a login_id and output JSON for use in JavaScript.
 *
 * @param int $loginID the login_id to look up
 */

// }
$db = null;
