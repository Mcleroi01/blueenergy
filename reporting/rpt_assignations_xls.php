<?php

require_once '../loader/init.php';
require_once '../classes/CLS_Reporting.php';
require_once '../classes/Site.php';
require_once '../classes/Droits.php';
require_once '../classes/Utils.php';
require_once '../classes/Utilisateur.php';
require_once '../classes/Database.php';
require_once '../classes/Cacher.php';
include_once '../core.php';
header('Content-type: text/html;charset=utf-8');

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

$database = new Database();
$db = $database->getConnection();
$utilisateur = new Utilisateur($db);
$cls_report = new CLS_Reporting($db);
$site_classe = new Site($db);

$utilisateur->is_logged_in();
$utilisateur->readOne();

const TYPES_ASSIGNATION = ['1' => 'Contrôle', '2' => 'Installation', '3' => 'Remplacement'];
const SEUIL_TAUX = 70; // en dessous, la ligne passe en rouge

$du_ = isset($_POST['Du']) ? $_POST['Du'] : "";
$au_ = isset($_POST['Au']) ? $_POST['Au'] : "";
$du = Utils::ClientToDbDateFormat($du_);
$au = Utils::ClientToDbDateFormat($au_);
$site = isset($_POST['site']) ? (array)$_POST['site'] : array();
$selected_cvs = isset($_POST['cvs']) ? (array)$_POST['cvs'] : array();

if (!$du || !$au || !$site) {
    exit('Choisissez un site et une période.');
}
if ($du > $au) {
    [$du, $au, $du_, $au_] = [$au, $du, $au_, $du_];
}
$liste_site = in_array($MULTI_ACCESS_SITE_CODE, $site) ? $cls_report->GetAll_AccessibleUSerSite($utilisateur->code_utilisateur) : $site;

/** Écrit une ligne à partir de la colonne A ; $style est appliqué à toute la ligne. */
function ecrireLigne(Worksheet $feuille, $ligne, array $valeurs, array $style = [])
{
    $feuille->fromArray($valeurs, null, 'A' . $ligne, true);
    $feuille->getStyle([1, $ligne, count($valeurs), $ligne])->applyFromArray(array_replace_recursive([
        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'BFBFBF']]],
    ], $style));
}

function fond($couleur, $texte = '000000', $gras = true)
{
    return [
        'font' => ['bold' => $gras, 'color' => ['rgb' => $texte]],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $couleur]],
        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
    ];
}

function titre(Worksheet $feuille, $ligne, $texte, $colonnes, array $style)
{
    $feuille->mergeCells([1, $ligne, $colonnes, $ligne]);
    $feuille->setCellValue('A' . $ligne, $texte);
    $feuille->getStyle([1, $ligne, $colonnes, $ligne])->applyFromArray($style);
}

function entetePage(Worksheet $feuille)
{
    $logo = __DIR__ . '/images/logo2.png';
    if (file_exists($logo)) {
        $drawing = new Drawing();
        $drawing->setName('Logo')->setPath($logo)->setHeight(100)->setCoordinates('A1')->setWorksheet($feuille);
    }
    $feuille->mergeCells('D1:H6');
    $feuille->setCellValue('D1', "Société Anonyme avec Conseil d'Administration\nAdresse : Galerie Gombe River\nAvenue des forces armées n°1022\nCommune de la Gombe\nKinshasa R. D. C");
    $feuille->getStyle('D1:H6')->applyFromArray([
        'font' => ['bold' => true, 'size' => 11],
        'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
    ]);
}

/** Nom de feuille valide pour Excel et unique dans le classeur. */
function nomFeuille(Spreadsheet $classeur, $nom)
{
    $nom = trim(str_replace(['\\', '/', '?', '*', '[', ']', ':', "'"], ' ', (string)$nom)) ?: 'CVS';
    $essai = mb_substr($nom, 0, 31);
    for ($i = 2; $classeur->sheetNameExists($essai); $i++) {
        $essai = mb_substr($nom, 0, 27) . ' ' . $i;
    }
    return $essai;
}

/** Cumule les lignes par clé : ['recues', 'realisees', 'non_conformites']. */
function cumuler(array $lignes, callable $cle)
{
    $r = [];
    foreach ($lignes as $l) {
        $k = $cle($l);
        $r[$k] = $r[$k] ?? ['recues' => 0, 'realisees' => 0, 'non_conformites' => 0];
        foreach ($r[$k] as $champ => $v) {
            $r[$k][$champ] = $v + (int)$l[$champ];
        }
    }
    return $r;
}

/** Reçues, réalisées, en attente, taux. */
function mesures(array $t)
{
    return [$t['recues'], $t['realisees'], $t['recues'] - $t['realisees'], $t['recues'] ? round($t['realisees'] / $t['recues'] * 100, 1) . '%' : '-'];
}

function enRetard(array $t)
{
    return $t['recues'] && $t['realisees'] / $t['recues'] * 100 < SEUIL_TAUX;
}

const ROUGE = ['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FFCCCC']]];
$periode = ' du ' . $du_ . ' au ' . $au_;

$classeur = new Spreadsheet();
$synthese = $classeur->getActiveSheet();
$synthese->setTitle('SYNTHESE');
entetePage($synthese);
$ligne = 8; // les sites se suivent sur la feuille SYNTHESE

foreach ($liste_site as $code_site) {
    $site_classe->code_site = $code_site;
    $site_classe->GetDetailIN();
    $cvs_list = $cls_report->GetAll_Site_CVSList($code_site);
    if ($selected_cvs && !in_array('ALL', $selected_cvs)) {
        $cvs_list = array_filter($cvs_list, fn($c) => in_array($c['code'], $selected_cvs));
    }
    $parCvs = array_fill_keys(array_column($cvs_list, 'code'), []);
    foreach ($cls_report->getAssignations($code_site, $du, $au) as $l) {
        if (isset($parCvs[$l['cvs_id']])) {
            $parCvs[$l['cvs_id']][] = $l;
        }
    }

    // ---- Synthèse du site
    titre($synthese, $ligne, 'RAPPORT DES ASSIGNATIONS - ' . $site_classe->intitule_site . $periode, 8, array_replace_recursive(fond('B6B8B9'), ['font' => ['size' => 14]]));
    $toutes = array_merge([], ...array_values($parCvs));
    $ligne += 2;
    if (!$toutes) {
        $synthese->setCellValue('A' . $ligne, 'Aucune assignation sur cette période.');
        $ligne += 3;
        continue;
    }
    ecrireLigne($synthese, $ligne++, ['CVS', 'Type', 'Assignations reçues', 'Réalisées', 'En attente', 'Taux de réalisation', 'Non-conformités'], fond('D6E4F0'));
    foreach ($cvs_list as $c) {
        $types = cumuler($parCvs[$c['code']], fn($l) => $l['type_assignation']);
        ksort($types);
        foreach ($types as $type => $t) {
            ecrireLigne($synthese, $ligne++, array_merge([trim($c['libelle']), TYPES_ASSIGNATION[$type] ?? $type], mesures($t), [(string)$type === '1' ? $t['non_conformites'] : '-']), enRetard($t) ? ROUGE : []);
        }
    }
    $types = cumuler($toutes, fn($l) => $l['type_assignation']);
    ksort($types);
    foreach ($types as $type => $t) {
        ecrireLigne($synthese, $ligne++, array_merge(['TOTAL', TYPES_ASSIGNATION[$type] ?? $type], mesures($t), [(string)$type === '1' ? $t['non_conformites'] : '-']), fond('E8E8E8'));
    }
    $t = cumuler($toutes, fn($l) => 'total')['total'];
    ecrireLigne($synthese, $ligne++, array_merge(['TOTAL', 'Tous types'], mesures($t), [$t['non_conformites']]), fond('4472C4', 'FFFFFF'));
    $ligne += 2;

    // ---- Une feuille par CVS : détail par jour, puis synthèse par agent
    foreach ($cvs_list as $c) {
        $lignes = $parCvs[$c['code']];
        if (!$lignes) {
            continue;
        }
        $feuille = $classeur->createSheet();
        $feuille->setTitle(nomFeuille($classeur, $c['libelle']));
        entetePage($feuille);
        $n = 8;
        titre($feuille, $n, 'ASSIGNATIONS - CVS ' . trim($c['libelle']) . $periode, 8, array_replace_recursive(fond('4472C4', 'FFFFFF'), ['font' => ['size' => 14]]));
        $n += 2;

        titre($feuille, $n++, 'SYNTHÈSE PAR AGENT', 8, fond('70AD47', 'FFFFFF'));
        ecrireLigne($feuille, $n++, ['', 'Agent', 'Type', 'Assignations reçues', 'Réalisées', 'En attente', 'Taux de réalisation', 'Non-conformités'], fond('D6E4F0'));
        $agents = cumuler($lignes, fn($l) => $l['agent'] . "\n" . $l['type_assignation']);
        ksort($agents);
        foreach ($agents as $cle => $t) {
            [$agent, $type] = explode("\n", $cle);
            ecrireLigne($feuille, $n++, array_merge(['', $agent, TYPES_ASSIGNATION[$type] ?? $type], mesures($t), [$type === '1' ? $t['non_conformites'] : '-']), enRetard($t) ? ROUGE : []);
        }

        $n++;
        titre($feuille, $n++, 'DÉTAIL PAR JOUR', 8, fond('70AD47', 'FFFFFF'));
        ecrireLigne($feuille, $n++, ["Date d'assignation", 'Agent', 'Type', 'Assignations reçues', 'Réalisées', 'En attente', 'Taux de réalisation', 'Non-conformités'], fond('D6E4F0'));
        foreach ($lignes as $l) {
            ecrireLigne($feuille, $n++, array_merge([date('d/m/Y', strtotime($l['jour'])), $l['agent'], TYPES_ASSIGNATION[$l['type_assignation']] ?? $l['type_assignation']],
                mesures(['recues' => (int)$l['recues'], 'realisees' => (int)$l['realisees']]),
                [(string)$l['type_assignation'] === '1' ? (int)$l['non_conformites'] : '-']), enRetard($l) ? ROUGE : []);
        }
    }
}

foreach ($classeur->getAllSheets() as $feuille) {
    foreach (['A' => 24, 'B' => 32, 'C' => 20, 'D' => 20, 'E' => 14, 'F' => 18, 'G' => 18, 'H' => 18] as $col => $largeur) {
        $feuille->getColumnDimension($col)->setWidth($largeur);
    }
}
$classeur->setActiveSheetIndex(0);

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="rapport_assignations_' . $du . '_' . $au . '.xlsx"');
header('Cache-Control: max-age=0');
(new Xlsx($classeur))->save('php://output');
exit();
