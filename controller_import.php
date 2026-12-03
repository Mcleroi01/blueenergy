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
		$email = addslashes($_POST['username']);
		$upass = addslashes($_POST['password']);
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
			$email = addslashes($_POST['username']);
			$upass = addslashes($_POST['password']);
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

	case "migrate_data":
		try {
			$result["error"] = 1;
			$result['message'] = "🚧 Ce module est indisponible";
			http_response_code(500);
			die(json_encode($result));

			if (isset($_FILES['file']) && $_FILES['file']['error'] == 0) {
				$filePath = $_FILES['file']['tmp_name'];
				$fileExtension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
				$allowedExtensions = ["xlsx"];

				if (in_array($fileExtension, $allowedExtensions)) {
					$reader = new Xlsx();
					$spreadsheet = $reader->load($filePath);
					$sheet = $spreadsheet->getActiveSheet();

					$highestRow = $sheet->getHighestRow();
					$highestColumn = $sheet->getHighestColumn();
					$highestColumnIndex = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($highestColumn);

					echo "Nombre de lignes: " . $highestRow . "<br>";
					echo "Dernière colonne: " . $highestColumn . "<br>";

					for ($row = 1; $row <= $highestRow; $row++) {
						$rowData = [];
						for ($col = 1; $col <= $highestColumnIndex; $col++) {
							$cellValue = $sheet->getCellByColumnAndRow($col, $row)->getValue();
							$rowData[] = $cellValue;
						}
						echo implode(', ', $rowData) . "\n";
					}
				} else {
					echo "Le format du fichier n'est pas correct ! ";
				}
			}
		} catch (Exception $e) {
			echo 'Erreur lors de la lecture du fichier Excel : ', $e->getMessage(), "\n";
		}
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
