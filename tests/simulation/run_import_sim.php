<?php
/**
 * Simulation de l'import d'assignation CONTRÔLE en masse.
 *
 * Exécute la VRAIE fonction extractionCompteurControlXLS() de
 * controller_import.php (copiée telle quelle à l'exécution, seul
 * die() est remplacé par return) contre la base blue_sim.
 *
 * Usage : php tests/simulation/run_import_sim.php [host] [port] [user] [pass]
 */
namespace Sim;

use PDO;

$root = dirname(__DIR__, 2);
chdir($root);

[$host, $port, $user, $pass] = array_slice($argv, 1) + ['127.0.0.1', '3307', 'root', ''];
$cliDb = getenv('SIM_DB') ?: 'blue_sim';
$controllerFile = getenv('SIM_CONTROLLER') ?: 'controller_import.php';

// Ne pas laisser .env de prod piloter la simulation
$_ENV['ENABLE_CACHE'] = 'false';
$_SERVER['ENABLE_CACHE'] = 'false';

require_once $root . '/vendor/autoload.php';
spl_autoload_register(function ($c) use ($root) {
    $f = $root . '/classes/' . $c . '.php';
    if (is_file($f)) require_once $f;
});

$db = new PDO("mysql:host=$host;port=$port;dbname=$cliDb;charset=utf8", $user, $pass);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_WARNING); // comme classes/Database.php
// Reproduire le sql_mode d'un serveur (ex. MySQL 8 par défaut) : SIM_SQL_MODE=...
if (($mode = getenv('SIM_SQL_MODE')) !== false) {
    $db->exec("SET SESSION sql_mode = " . $db->quote($mode));
}
$GLOBALS['db'] = $db;

// ------------------------------------------------------------
// 1. Fichier Excel de test (types de cellules comme chez le client)
// ------------------------------------------------------------
$rows = [
    // [valeur, 'n' numérique | 's' texte, contrôleur, cas, code attendu]
    ['Numéro compteur', 's', 'Contrôleur', 'entête', '-'],
    [1234567890,     'n', 'Jean Mukendi',  'F01 zéro perdu par Excel (10 chiffres)',  'OK'],
    ['01234567891',  's', 'Jean Mukendi',  'F02 base SANS zéro, fichier AVEC zéro',   'OK'],
    [123456789,      'n', 'Jean Mukendi',  'F03 base 00…, Excel 9 chiffres',          'OK'],
    ['04444444444',  's', 'Jean Mukendi',  'F04 doublon zéro/sans zéro (avec 0)',     'DOUBLON_ZERO_SANS_ZERO'],
    [4444444444,     'n', 'Marie Ilunga',  'F05 doublon zéro/sans zéro (sans 0)',     'DOUBLON_ZERO_SANS_ZERO'],
    ['06666666666',  's', 'Jean Mukendi',  'F06 déjà assigné (valide)',               'DEJA_ASSIGNE'],
    ['07777777777',  's', 'Jean Mukendi',  'F07 assignation précédente ANNULÉE',      'OK'],
    ['08888888888',  's', 'Jean Mukendi',  'F08 installation annulée',                'FICHE_NON_INSTALLEE'],
    ['09999999999',  's', 'Jean Mukendi',  'F09 DÉCLASSÉ (remplacé)',                 'COMPTEUR_DECLASSE'],
    ['01010101010',  's', 'Jean Mukendi',  'F10 DÉCLASSÉ (ancienne install. active)', 'COMPTEUR_DECLASSE'],
    ['01010101011',  's', 'Marie Ilunga',  'F10 compteur actuel',                     'OK'],
    ['01111111111',  's', 'Jean Mukendi',  'F11 client supprimé',                     'FICHE_INCOMPLETE'],
    ['01212121212',  's', 'Paul Kasongo',  'F12 contrôleur sans organisme',           'ECHEC_ECRITURE'],
    ['01313131313',  's', 'Jean  Mukendi', 'F13 double espace dans le nom',           'OK'],
    ['01414141414',  's', 'Jean Mukendi',  'F14 fiche annulée',                       'FICHE_ANNULEE'],
    ['01616161616',  's', 'Jean Mukendi',  'F16 fiche autre site',                    'SITE_DIFFERENT'],
    [41717171717,    'n', 'Jean Mukendi',  'F17 cas normal',                          'OK'],
    [1234567890,     'n', 'Jean Mukendi',  'F01 en double dans le fichier',           'DOUBLON_FICHIER'],
];

$ss = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
$sh = $ss->getActiveSheet();
foreach ($rows as $i => $r) {
    $line = $i + 1;
    if ($r[1] === 'n') {
        $sh->setCellValue("A$line", $r[0]);
    } else {
        $sh->setCellValueExplicit("A$line", (string)$r[0], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
    }
    $sh->setCellValueExplicit("B$line", $r[2], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
}
$tmpX = sys_get_temp_dir() . '/sim_import_' . getmypid() . '.xlsx';
(new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($ss))->save($tmpX);

// ------------------------------------------------------------
// 2. Charger la vraie fonction depuis controller_import.php
// ------------------------------------------------------------
$src = file_get_contents($root . '/' . $controllerFile);
$fns = '';
foreach (['uniqUid', 'uniqUidX', 'VerifierExistance', 'extractionCompteurControlXLS'] as $fn) {
    if (!preg_match('/^function\s+' . $fn . '\s*\(/m', $src, $m, PREG_OFFSET_CAPTURE)) {
        continue; // une version corrigée peut ne plus avoir certaines fonctions
    }
    $start = $m[0][1];
    $depth = 0; $i = strpos($src, '{', $start);
    for ($j = $i; $j < strlen($src); $j++) {
        if ($src[$j] === '{') $depth++;
        if ($src[$j] === '}') { $depth--; if ($depth === 0) break; }
    }
    $fns .= substr($src, $start, $j - $start + 1) . "\n";
}
// die(json_encode(...)) termine le script : on le transforme en return
$fns = preg_replace('/die\(json_encode\((\$\w+)\)\);/', 'return $1;', $fns);
$fns = preg_replace('/die\(json_encode\((\[.*?\])\)\);/', 'return $1;', $fns);
$header = "namespace Sim; use PDO; use Identification; use ImportAssignationControle; use PhpOffice\\PhpSpreadsheet\\IOFactory;\n";
$header .= "function move_uploaded_file(\$a, \$b) { return copy(\$a, \$b); }\n";
eval($header . $fns);

$utilisateur = new \Utilisateur($db);
$GLOBALS['utilisateur'] = $utilisateur;
$admin = (object)['code_utilisateur' => 'ADMIN'];
$_FILES['file'] = ['name' => 'import_test.xlsx', 'tmp_name' => $tmpX];

$before = (int)$db->query("SELECT COUNT(*) FROM t_param_assignation")->fetchColumn();
$t0 = microtime(true);
$res = extractionCompteurControlXLS($admin);
$elapsed = round(microtime(true) - $t0, 2);
$after = (int)$db->query("SELECT COUNT(*) FROM t_param_assignation")->fetchColumn();
@unlink($tmpX);

// ------------------------------------------------------------
// 3. Rapport
// ------------------------------------------------------------
$errByMeter = [];
foreach ($res['error_list'] ?? [] as $e) {
    $errByMeter[$e['compteur']][] = $e['error_type'] . ': ' . $e['error_message'];
}
$assigned = $db->query("SELECT a.id_fiche_identif, m.num_compteur_actuel, a.id_technicien
    FROM t_param_assignation a LEFT JOIN t_main_data m ON m.id_ = a.id_fiche_identif
    WHERE a.n_user_create = 'ADMIN'")->fetchAll(PDO::FETCH_ASSOC);
$assignedFiches = array_column($assigned, 'id_fiche_identif');

echo "\n=== SIMULATION IMPORT CONTRÔLE (" . $controllerFile . ") ===\n";
printf("Lignes fichier (hors entête) : %d | temps : %ss\n", count($rows) - 1, $elapsed);
printf("Écran client -> succès affichés : %s | erreurs/avert. : %s\n", $res['nbre_success'] ?? '?', $res['nbre_error'] ?? '?');
printf("Base réelle  -> assignations créées : %d\n", $after - $before);
if (isset($res['nbre_success']) && $res['nbre_success'] != ($after - $before)) {
    printf("!!! ÉCART : %d succès affichés mais pas en base (\"disparus\")\n", $res['nbre_success'] - ($after - $before));
}
echo "\nDétail des messages renvoyés :\n";
foreach ($errByMeter as $m => $msgs) {
    echo "  - $m : " . implode(' | ', $msgs) . "\n";
}
echo "\nFiches réellement assignées : " . implode(', ', $assignedFiches) . "\n";
if (isset($res['assigned_list'])) {
    echo "Liste des assignés renvoyée à l'écran : " . count($res['assigned_list']) . " ligne(s)\n";
}
if (isset($res['import_id'])) {
    echo "Journal d'audit : import " . $res['import_id'] . "\n";
}
// Vérification ligne par ligne (si le code renvoie les numéros de ligne)
$codeParLigne = [];
foreach ($res['error_list'] ?? [] as $e) {
    if (isset($e['ligne'])) $codeParLigne[$e['ligne']] = $e['code'] ?? $e['error_type'];
}
foreach ($res['assigned_list'] ?? [] as $a) {
    $codeParLigne[$a['ligne']] = 'OK';
}
$echecs = 0;
echo "\n     Cas                                          attendu                  obtenu\n";
foreach ($rows as $i => $r) {
    if ($i === 0) continue;
    $obtenu = $codeParLigne[$i + 1] ?? '(pas de détail par ligne)';
    $ok = $obtenu === $r[4];
    if (!$ok) $echecs++;
    printf("  %s %-44s %-24s %s\n", $ok ? 'PASS' : 'FAIL', $r[3], $r[4], $obtenu);
}
if (($res['nbre_success'] ?? 0) !== ($after - $before)) $echecs++;
echo $echecs === 0 ? "\nRÉSULTAT : TOUS LES CAS PASSENT\n" : "\nRÉSULTAT : $echecs ÉCHEC(S)\n";
exit($echecs === 0 ? 0 : 1);
