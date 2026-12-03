<?php
/**
 * Robustesse serveur (MySQL / tables MyISAM) sur une base de TEST :
 *  1. deux analyses « Compteurs disparus » simultanées : la seconde est refusée ;
 *  2. panne au milieu d'une réassignation / libération : les écritures MyISAM sont défaites ;
 *  3. panne au milieu d'un import d'assignations : pas d'assignation orpheline ;
 *  4. purge automatique des journaux d'audit (anciens supprimés, récents gardés).
 * Les pannes sont simulées par des triggers qui échouent UNE fois quand @sim_panne = 1
 * (la panne frappe une écriture, le retour arrière qui suit doit réussir).
 *
 * Usage : php tests/simulation/run_robustesse_sim.php [host] [port] [user] [pass] [base]
 * ATTENTION : modifie la base indiquée. Ne jamais pointer sur la production.
 */
$root = dirname(__DIR__, 2);
[$host, $port, $user, $pass, $base] = array_slice($argv, 1) + ['127.0.0.1', '3307', 'root', '', 'blue_disp_test'];
if (!preg_match('/test|sim/i', $base)) {
    fwrite(STDERR, "Refus : le nom de la base doit contenir « test » ou « sim ».\n");
    exit(2);
}
spl_autoload_register(function ($c) use ($root) {
    $f = "$root/classes/$c.php";
    if (is_file($f)) require_once $f;
});
$dsn = "mysql:host=$host;port=$port;dbname=$base;charset=utf8";
$db = new PDO($dsn, $user, $pass);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_WARNING); // comme l'application

$echecs = 0;
function check($ok, $libelle)
{
    global $echecs;
    if (!$ok) $echecs++;
    echo ($ok ? "  PASS " : "  FAIL ") . $libelle . "\n";
}
function q($sql, $p = [])
{
    global $db;
    $st = $db->prepare($sql);
    if (!$st->execute($p)) {
        throw new RuntimeException("SQL : " . implode(' ', $st->errorInfo()) . " — $sql");
    }
    return $st;
}
function panne(bool $on)
{
    q("SET @sim_panne = " . ($on ? 1 : 0));
}

// Triggers de panne (sans effet tant que @sim_panne <> 1)
$triggers = [
    'sim_panne_cd' => "BEFORE UPDATE ON t_compteur_disparu",
    'sim_panne_md' => "BEFORE UPDATE ON t_main_data",
];
foreach ($triggers as $nom => $quand) {
    $db->exec("DROP TRIGGER IF EXISTS $nom");
    q("CREATE TRIGGER $nom $quand FOR EACH ROW
       BEGIN IF @sim_panne = 1 THEN SET @sim_panne = 0; SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Panne simulée'; END IF; END");
}
panne(false);

try {
    // ---------- Préparation ----------
    q("DELETE FROM t_compteur_disparu");
    q("DELETE FROM t_param_assignation WHERE n_user_create IN ('SIM', 'SIM_ADMIN')");
    $fiches = q("SELECT md.id_ FROM t_main_data md
        JOIN t_param_identite ic ON ic.id = md.client_id JOIN t_log_adresses la ON la.id = md.adresse_id
        JOIN t_param_adresse_entity eq ON eq.code = la.quartier_id JOIN t_param_adresse_entity ec ON ec.code = la.commune_id
        JOIN t_param_adresse_entity ea ON ea.code = la.avenue JOIN t_utilisateurs i ON i.code_utilisateur = md.identificateur
        JOIN t_param_cvs c ON c.code = md.cvs_id
        WHERE md.est_installer = 1 AND md.annule = 0 AND md.ref_site_identif = '1' AND md.deja_assigner = 0
          AND COALESCE(md.num_compteur_actuel, '') <> ''
          AND NOT EXISTS (SELECT 1 FROM t_param_assignation a WHERE a.id_fiche_identif = md.id_)
        LIMIT 4")->fetchAll(PDO::FETCH_COLUMN);
    if (count($fiches) < 4) {
        fwrite(STDERR, "Pas assez de fiches complètes pour la simulation\n");
        exit(2);
    }
    [$F1, $F2, $F3, $F4] = $fiches;
    $ctl = '005';
    $ins = "INSERT INTO t_param_assignation (id_assign, id_organe, id_fiche_identif, datesys, n_user_create, type_assignation, id_chef_operation, id_controleur_quality, id_technicien, is_valid, annule)
            VALUES (?, 'ORG', ?, NOW(), 'SIM', 1, 'CHEF', '', ?, 1, 0)";
    q($ins, ['SIM_R1', $F1, 'ZZ_INCONNU']);   // INVISIBLE (contrôleur inconnu)
    q("UPDATE t_main_data SET deja_assigner = 1 WHERE id_ IN (?, ?)", [$F1, $F2]); // F2 : NON_ENREGISTRE

    $admin = (object)['code_utilisateur' => 'SIM_ADMIN', 'nom_utilisateur' => 'sim', 'nom_complet' => 'Testeur Robustesse'];
    $m = new CompteursDisparus($db, $admin);

    // ---------- 1. Verrou d'analyse ----------
    echo "\n=== 1. Deux analyses en même temps ===\n";
    $autre = new PDO($dsn, $user, $pass);
    $autre->query("SELECT GET_LOCK('" . CompteursDisparus::VERROU_ANALYSE . "', 0)");
    $msg = '';
    try {
        $m->analyser();
    } catch (\Throwable $e) {
        $msg = $e->getMessage();
    }
    check(strpos($msg, 'déjà en cours') !== false, "Seconde analyse refusée : « $msg »");
    $autre->query("SELECT RELEASE_LOCK('" . CompteursDisparus::VERROU_ANALYSE . "')");
    $r = $m->analyser();
    check($r['detectes'] >= 2, "Analyse acceptée une fois le verrou libéré ({$r['detectes']} détectés)");
    $libre = q("SELECT IS_FREE_LOCK('" . CompteursDisparus::VERROU_ANALYSE . "')")->fetchColumn();
    check((string)$libre === '1', "Verrou rendu après l'analyse");

    $cas = fn($cle) => q("SELECT * FROM t_compteur_disparu WHERE cle = ?", [$cle])->fetch(PDO::FETCH_ASSOC);
    $c1 = $cas("INV:SIM_R1");
    $c2 = $cas("NE:$F2");
    check($c1 && $c2, "Cas INVISIBLE et NON_ENREGISTRE détectés");

    // ---------- 2. Pannes pendant réassignation / libération ----------
    echo "\n=== 2. Panne pendant une réassignation (INVISIBLE) ===\n";
    panne(true);
    $r = $m->reassigner([(int)$c1['id']], $ctl);
    panne(false);
    $a = q("SELECT id_technicien, id_chef_operation, id_organe FROM t_param_assignation WHERE id_assign = 'SIM_R1'")->fetch(PDO::FETCH_ASSOC);
    check($r['ok'] === 0 && count($r['refus']) === 1, "Échec signalé à l'utilisateur : « " . ($r['refus'][0]['message'] ?? '') . " »");
    check($a['id_technicien'] === 'ZZ_INCONNU' && $a['id_chef_operation'] === 'CHEF' && $a['id_organe'] === 'ORG',
        "Assignation remise exactement comme avant (technicien={$a['id_technicien']})");
    check($cas("INV:SIM_R1")['statut'] === 'A_TRAITER', "Cas toujours « À traiter »");

    echo "\n=== 3. Panne pendant une réassignation (NON_ENREGISTRE) ===\n";
    panne(true);
    $r = $m->reassigner([(int)$c2['id']], $ctl);
    panne(false);
    $nb = q("SELECT COUNT(*) FROM t_param_assignation WHERE id_fiche_identif = ?", [$F2])->fetchColumn();
    $dj = q("SELECT deja_assigner FROM t_main_data WHERE id_ = ?", [$F2])->fetchColumn();
    check($r['ok'] === 0 && strpos($r['refus'][0]['message'] ?? '', 'incomplet') === false, "Échec signalé, retour arrière complet : « " . ($r['refus'][0]['message'] ?? '') . " »");
    check((int)$nb === 0, "Aucune assignation orpheline créée ($nb)");
    check((string)$dj === '1', "Marqueur deja_assigner remis à sa valeur d'origine ($dj)");
    check($cas("NE:$F2")['statut'] === 'A_TRAITER', "Cas toujours « À traiter »");

    echo "\n=== 4. Panne pendant une libération (INVISIBLE) ===\n";
    panne(true);
    $r = $m->liberer([(int)$c1['id']], 'test panne');
    panne(false);
    $a = q("SELECT annule, motif_annule FROM t_param_assignation WHERE id_assign = 'SIM_R1'")->fetch(PDO::FETCH_ASSOC);
    $dj = q("SELECT deja_assigner FROM t_main_data WHERE id_ = ?", [$F1])->fetchColumn();
    check($r['ok'] === 0 && strpos($r['refus'][0]['message'] ?? '', 'incomplet') === false, "Échec signalé, retour arrière complet : « " . ($r['refus'][0]['message'] ?? '') . " »");
    check((int)$a['annule'] === 0, "Assignation non annulée (annule={$a['annule']})");
    check((string)$dj === '1', "Marqueur deja_assigner intact ($dj)");

    echo "\n=== 5. Sans panne, les actions passent toujours ===\n";
    $r = $m->reassigner([(int)$c1['id'], (int)$c2['id']], $ctl);
    check($r['ok'] === 2, "2 compteurs récupérés (" . json_encode($r['refus'], JSON_UNESCAPED_UNICODE) . ")");

    // ---------- 3. Import ----------
    echo "\n=== 6. Panne pendant un import d'assignation ===\n";
    $num = q("SELECT num_compteur_actuel FROM t_main_data WHERE id_ = ?", [$F3])->fetchColumn();
    $nomCtl = q("SELECT COALESCE(NULLIF(nom_complet, ''), nom_utilisateur) FROM t_utilisateurs WHERE code_utilisateur = ?", [$ctl])->fetchColumn();
    $imp = new ImportAssignationControle($db, $admin);
    $rc = new ReflectionClass($imp);
    $charger = $rc->getMethod('chargerUtilisateurs');
    $charger->setAccessible(true);
    $ligne = $rc->getMethod('traiterLigne');
    $ligne->setAccessible(true);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); // comme importer()
    $charger->invoke($imp);
    panne(true);
    $r = $ligne->invoke($imp, $num, $nomCtl, []);
    panne(false);
    $nb = q("SELECT COUNT(*) FROM t_param_assignation WHERE id_fiche_identif = ?", [$F3])->fetchColumn();
    check($r['code'] !== 'OK', "Ligne en erreur : « {$r['message']} »");
    check((int)$nb === 0, "Assignation créée puis supprimée : aucune orpheline ($nb)");
    $r = $ligne->invoke($imp, $num, $nomCtl, []);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_WARNING);
    $nb = q("SELECT COUNT(*) FROM t_param_assignation WHERE id_fiche_identif = ?", [$F3])->fetchColumn();
    check($r['code'] === 'OK' && (int)$nb === 1, "Sans panne, la même ligne s'importe ({$r['message']})");
    q("DELETE FROM t_param_assignation WHERE id_fiche_identif = ?", [$F3]);
    q("UPDATE t_main_data SET deja_assigner = 0 WHERE id_ = ?", [$F3]);

    // ---------- 4. Purge des journaux ----------
    echo "\n=== 7. Purge des journaux d'audit ===\n";
    q("DELETE FROM t_audit_activite WHERE code_utilisateur = 'SIM_PURGE'");
    q("INSERT INTO t_audit_activite (date_evt, code_utilisateur, categorie, action, statut) VALUES
        (DATE_SUB(NOW(), INTERVAL 13 MONTH), 'SIM_PURGE', 'AUTRE', 'vieux', 'OK'),
        (DATE_SUB(NOW(), INTERVAL 11 MONTH), 'SIM_PURGE', 'AUTRE', 'recent', 'OK')");
    q("DELETE FROM t_audit_import_ligne WHERE id_import IN ('SIM_IMP_VIEUX', 'SIM_IMP_RECENT')");
    q("DELETE FROM t_audit_import WHERE id_import IN ('SIM_IMP_VIEUX', 'SIM_IMP_RECENT')");
    q("INSERT INTO t_audit_import (id_import, type_import, nom_fichier, date_debut, statut) VALUES
        ('SIM_IMP_VIEUX', 'SIM', 'v.xlsx', DATE_SUB(NOW(), INTERVAL 25 MONTH), 'TERMINE'),
        ('SIM_IMP_RECENT', 'SIM', 'r.xlsx', DATE_SUB(NOW(), INTERVAL 23 MONTH), 'TERMINE')");
    q("INSERT INTO t_audit_import_ligne (id_import, num_ligne, statut, code_resultat) VALUES ('SIM_IMP_VIEUX', 1, 'OK', 'OK'), ('SIM_IMP_RECENT', 1, 'OK', 'OK')");
    $res = AuditActivite::purger($db);
    $act = q("SELECT GROUP_CONCAT(action ORDER BY action) FROM t_audit_activite WHERE code_utilisateur = 'SIM_PURGE'")->fetchColumn();
    $imps = q("SELECT GROUP_CONCAT(id_import ORDER BY id_import) FROM t_audit_import WHERE id_import LIKE 'SIM_IMP_%'")->fetchColumn();
    $lignes = q("SELECT GROUP_CONCAT(id_import ORDER BY id_import) FROM t_audit_import_ligne WHERE id_import LIKE 'SIM_IMP_%'")->fetchColumn();
    check($act === 'recent', "Activité : > 12 mois supprimée, récente gardée ($act) " . json_encode($res));
    check($imps === 'SIM_IMP_RECENT', "Imports : > 24 mois supprimé, récent gardé ($imps)");
    check($lignes === 'SIM_IMP_RECENT', "Lignes d'import supprimées avec leur import ($lignes)");
    check((string)$db->getAttribute(PDO::ATTR_ERRMODE) === (string)PDO::ERRMODE_WARNING, "Mode d'erreur PDO de l'application restauré");
    $autre->query("SELECT GET_LOCK('audit_purge', 0)");
    q("INSERT INTO t_audit_activite (date_evt, code_utilisateur, categorie, action, statut) VALUES (DATE_SUB(NOW(), INTERVAL 13 MONTH), 'SIM_PURGE', 'AUTRE', 'vieux2', 'OK')");
    $res = AuditActivite::purger($db);
    check($res['activite'] === 0, "Purge déjà en cours ailleurs : ne fait rien");
    $autre->query("SELECT RELEASE_LOCK('audit_purge')");
    AuditActivite::purger($db);
    q("DELETE FROM t_audit_activite WHERE code_utilisateur = 'SIM_PURGE'");
    q("DELETE FROM t_audit_import_ligne WHERE id_import LIKE 'SIM_IMP_%'");
    q("DELETE FROM t_audit_import WHERE id_import LIKE 'SIM_IMP_%'");
} finally {
    panne(false);
    foreach (array_keys($triggers) as $nom) {
        $db->exec("DROP TRIGGER IF EXISTS $nom");
    }
}

echo "\n" . ($echecs ? "RÉSULTAT : $echecs ÉCHEC(S)" : "RÉSULTAT : TOUS LES CAS PASSENT") . "\n";
exit($echecs ? 1 : 0);
