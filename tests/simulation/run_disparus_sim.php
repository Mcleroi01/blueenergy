<?php
/**
 * Simulation du module « Compteurs disparus » sur une base de TEST.
 * Crée des cas cassés de chaque type, puis exerce analyse / réassignation /
 * libération / ignorer / rouvrir / revérifier et contrôle le résultat en base.
 *
 * Usage : php tests/simulation/run_disparus_sim.php [host] [port] [user] [pass] [base]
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
$db = new PDO("mysql:host=$host;port=$port;dbname=$base;charset=utf8", $user, $pass);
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
    $st->execute($p);
    return $st;
}

// ---------- Préparation ----------
q("DELETE FROM t_compteur_disparu");
q("DELETE FROM t_compteur_disparu_analyse");
q("DELETE FROM t_param_assignation WHERE n_user_create = 'SIM'");

$fiches = q("SELECT md.id_ FROM t_main_data md
    JOIN t_param_identite ic ON ic.id = md.client_id JOIN t_log_adresses la ON la.id = md.adresse_id
    JOIN t_param_adresse_entity eq ON eq.code = la.quartier_id JOIN t_param_adresse_entity ec ON ec.code = la.commune_id
    JOIN t_param_adresse_entity ea ON ea.code = la.avenue JOIN t_utilisateurs i ON i.code_utilisateur = md.identificateur
    JOIN t_param_cvs c ON c.code = md.cvs_id
    WHERE md.est_installer = 1 AND md.annule = 0 AND md.ref_site_identif = '1' AND md.deja_assigner = 0
      AND NOT EXISTS (SELECT 1 FROM t_param_assignation a WHERE a.id_fiche_identif = md.id_)
    LIMIT 5")->fetchAll(PDO::FETCH_COLUMN);
if (count($fiches) < 5) {
    fwrite(STDERR, "Pas assez de fiches complètes pour la simulation\n");
    exit(2);
}
[$F1, $F2, $F3, $F4, $F5] = $fiches;
$ctlSite1 = '005';
$autreSite = q("SELECT code_utilisateur FROM t_utilisateurs WHERE site_id <> '1' AND site_id <> '' LIMIT 1")->fetchColumn();
$cvsOrig = q("SELECT cvs_id FROM t_main_data WHERE id_ = ?", [$F5])->fetchColumn();
$cliOrig = q("SELECT client_id FROM t_main_data WHERE id_ = ?", [$F3])->fetchColumn();

$ins = "INSERT INTO t_param_assignation (id_assign, id_organe, id_fiche_identif, datesys, n_user_create, type_assignation, id_chef_operation, id_controleur_quality, id_technicien, is_valid, annule)
        VALUES (?, 'ORG', ?, NOW(), 'SIM', 1, 'CHEF', '', ?, 1, 0)";
q($ins, ['SIM_A1', $F1, 'ZZ_INCONNU']);   // contrôleur inexistant
q($ins, ['SIM_A2', $F2, $autreSite]);     // contrôleur d'un autre site
q($ins, ['SIM_A3', $F3, $ctlSite1]);      // client supprimé
q("UPDATE t_main_data SET client_id = 'CLIENT_INEXISTANT' WHERE id_ = ?", [$F3]);
q("UPDATE t_main_data SET deja_assigner = 1 WHERE id_ IN (?, ?, ?, ?, ?)", [$F1, $F2, $F3, $F4, $F5]);
q("UPDATE t_main_data SET cvs_id = 'CVS_INEXISTANT' WHERE id_ = ?", [$F5]); // F4, F5 : jamais enregistrés

$admin = (object)['code_utilisateur' => 'SIM_ADMIN', 'nom_utilisateur' => 'sim', 'nom_complet' => 'Testeur Simulation'];
$m = new CompteursDisparus($db, $admin);

function cas($cle)
{
    return q("SELECT * FROM t_compteur_disparu WHERE cle = ?", [$cle])->fetch(PDO::FETCH_ASSOC);
}
/** Visible dans la liste « Assignation pour contrôle » du contrôleur (mêmes jointures que PARAM_Assign::readAll). */
function visible($idAssign, $site, $tech)
{
    return (bool)q("SELECT 1 FROM t_main_data
        INNER JOIN t_param_identite AS identite_client ON t_main_data.client_id = identite_client.id
        INNER JOIN t_param_assignation ON t_main_data.id_ = t_param_assignation.id_fiche_identif
        INNER JOIN t_log_adresses ON t_main_data.adresse_id = t_log_adresses.id
        INNER JOIN t_param_adresse_entity AS e_quartier ON t_log_adresses.quartier_id = e_quartier.code
        INNER JOIN t_param_adresse_entity AS e_commune ON t_log_adresses.commune_id = e_commune.code
        INNER JOIN t_param_adresse_entity AS e_avenue ON t_log_adresses.avenue = e_avenue.code
        INNER JOIN t_utilisateurs as t_identificateur ON t_main_data.identificateur = t_identificateur.code_utilisateur
        INNER JOIN t_param_cvs ON t_main_data.cvs_id = t_param_cvs.code
        WHERE t_main_data.ref_site_identif = ? AND t_param_assignation.annule = 0 AND t_param_assignation.is_valid = 1
          AND t_param_assignation.type_assignation = 1 AND t_param_assignation.id_technicien = ?
          AND t_param_assignation.id_assign = ?", [$site, $tech, $idAssign])->fetchColumn();
}

echo "\n=== 1. Analyse ===\n";
$r = $m->analyser();
echo "  détectés={$r['detectes']} nouveaux={$r['nouveaux']} durée={$r['duree_ms']}ms\n";
$c1 = cas('INV:SIM_A1'); $c2 = cas('INV:SIM_A2'); $c3 = cas('INV:SIM_A3'); $c4 = cas("NE:$F4"); $c5 = cas("NE:$F5");
check($c1 && $c1['raisons'] === 'CONTROLEUR' && $c1['reassignable'] == 1, "A1 contrôleur inexistant -> CONTROLEUR, réassignable");
check($c2 && $c2['raisons'] === 'SITE' && $c2['reassignable'] == 1, "A2 contrôleur d'un autre site -> SITE, réassignable");
check($c3 && $c3['raisons'] === 'CLIENT' && $c3['reassignable'] == 0, "A3 client supprimé -> CLIENT, fiche à corriger");
check($c4 && $c4['raisons'] === '' && $c4['reassignable'] == 1, "F4 jamais enregistré, fiche complète -> réassignable");
check($c5 && $c5['raisons'] === 'CVS' && $c5['reassignable'] == 0, "F5 jamais enregistré + CVS manquant -> fiche à corriger");
check(!cas("NE:$F1") && !cas("NE:$F2"), "Fiches avec assignation existante non comptées « jamais enregistré »");
check(!visible('SIM_A1', '1', $ctlSite1), "A1 absent de la liste du contrôleur avant récupération");

echo "\n=== 2. Réassigner A1, A2, A3 à $ctlSite1 (site 1) ===\n";
$r = $m->reassigner([$c1['id'], $c2['id'], $c3['id']], $ctlSite1);
check($r['ok'] === 2, "2 récupérés (A1, A2)");
check(count($r['refus']) === 1 && strpos($r['refus'][0]['message'], 'Client introuvable') !== false, "A3 refusé avec la raison : " . ($r['refus'][0]['message'] ?? ''));
check(visible('SIM_A1', '1', $ctlSite1), "A1 désormais VISIBLE dans la liste du contrôleur");
check(visible('SIM_A2', '1', $ctlSite1), "A2 désormais VISIBLE dans la liste du contrôleur");
check(cas('INV:SIM_A1')['statut'] === 'RECUPERE', "A1 classé « Récupéré »");
check(cas('INV:SIM_A3')['statut'] === 'A_TRAITER', "A3 reste « À traiter »");
$chef = q("SELECT chef_equipe_id FROM t_utilisateurs WHERE code_utilisateur = ?", [$ctlSite1])->fetchColumn();
check(q("SELECT id_chef_operation FROM t_param_assignation WHERE id_assign = 'SIM_A1'")->fetchColumn() === $chef, "Chef d'équipe du nouveau contrôleur reporté sur l'assignation");

echo "\n=== 3. Réassigner F4 (jamais enregistré) ===\n";
$r = $m->reassigner([$c4['id']], $ctlSite1);
$n4 = cas("NE:$F4");
check($r['ok'] === 1 && $n4['statut'] === 'RECUPERE' && $n4['nouvel_id_assign'], "Nouvelle assignation créée");
check(visible($n4['nouvel_id_assign'], '1', $ctlSite1), "F4 VISIBLE dans la liste du contrôleur");
$r = $m->reassigner([$c4['id']], $ctlSite1);
check($r['ok'] === 0 && $r['refus'][0]['message'] === 'Déjà traité', "Double clic : pas de doublon d'assignation");

echo "\n=== 4. Contrôleur incomplet refusé ===\n";
$incomplet = '006';
$orgOrig = q("SELECT id_organisme FROM t_utilisateurs WHERE code_utilisateur = ?", [$incomplet])->fetchColumn();
q("UPDATE t_utilisateurs SET id_organisme = '' WHERE code_utilisateur = ?", [$incomplet]);
$r = $m->reassigner([$c4['id'], $c5['id']], $incomplet);
q("UPDATE t_utilisateurs SET id_organisme = ? WHERE code_utilisateur = ?", [$orgOrig, $incomplet]);
check($r['ok'] === 0 && strpos($r['refus'][0]['message'] ?? '', 'organisme') !== false, "Refus clair : " . ($r['refus'][0]['message'] ?? ''));
check(cas("NE:$F5")['statut'] === 'A_TRAITER', "Rien n'a été modifié pour F5");

echo "\n=== 5. Libérer A3 ===\n";
$r = $m->liberer([$c3['id']], 'test');
check($r['ok'] === 1, "A3 libéré");
check((int)q("SELECT annule FROM t_param_assignation WHERE id_assign = 'SIM_A3'")->fetchColumn() === 1, "Assignation A3 annulée (pas supprimée)");
check((int)q("SELECT deja_assigner FROM t_main_data WHERE id_ = ?", [$F3])->fetchColumn() === 0, "Fiche F3 de nouveau assignable");

echo "\n=== 6. Ignorer / rouvrir F5 ===\n";
$r = $m->ignorer([$c5['id']], '');
check($r['ok'] === 0, "Ignorer sans motif refusé");
$r = $m->ignorer([$c5['id']], 'Doublon connu');
check($r['ok'] === 1 && cas("NE:$F5")['statut'] === 'IGNORE', "F5 ignoré");
$r = $m->rouvrir([$c5['id']]);
check($r['ok'] === 1 && cas("NE:$F5")['statut'] === 'A_TRAITER', "F5 remis à traiter");

echo "\n=== 7. Correction de la fiche F5 puis Revérifier ===\n";
q("UPDATE t_main_data SET cvs_id = ? WHERE id_ = ?", [$cvsOrig, $F5]);
$r = $m->reverifier([$c5['id']]);
$n5 = cas("NE:$F5");
check($r['toujours'] === 1 && $n5['reassignable'] == 1 && $n5['raisons'] === '', "CVS corrigé : devient réassignable");
$r = $m->reassigner([$c5['id']], $ctlSite1);
check($r['ok'] === 1, "F5 récupéré");

echo "\n=== 8. Nouvelle analyse ===\n";
$r = $m->analyser();
check($r['nouveaux'] === 0 && $r['rouverts'] === 0, "Rien de nouveau, rien de rouvert (nouveaux={$r['nouveaux']} rouverts={$r['rouverts']})");
check(cas('INV:SIM_A1')['statut'] === 'RECUPERE', "A1 reste « Récupéré »");

echo "\n=== 9. Un cas récupéré qui redevient invisible est rouvert ===\n";
q("UPDATE t_param_assignation SET id_technicien = 'ZZ_INCONNU' WHERE id_assign = 'SIM_A1'");
$r = $m->analyser();
check($r['rouverts'] === 1 && cas('INV:SIM_A1')['statut'] === 'A_TRAITER', "A1 rouvert « À traiter »");

echo "\n=== 10. Correction faite ailleurs -> Résolu automatiquement ===\n";
q("UPDATE t_param_assignation SET id_technicien = ? WHERE id_assign = 'SIM_A1'", [$ctlSite1]);
$r = $m->analyser();
check($r['resolus'] >= 1 && cas('INV:SIM_A1')['statut'] === 'RESOLU', "A1 classé « Résolu ailleurs »");

echo "\n=== 11. Indicateurs / liste ===\n";
$i = $m->indicateurs();
$l = $m->lister('RECUPERE', ['q' => $F4]);
check($l['total'] === 1, "Recherche par fiche dans « Récupérés »");
check(array_sum($m->compteursParStatut()) === (int)q("SELECT COUNT(*) FROM t_compteur_disparu")->fetchColumn(), "Compteurs d'onglets cohérents");
$aud = (int)q("SELECT COUNT(*) FROM t_audit_activite WHERE code_utilisateur = 'SIM_ADMIN'")->fetchColumn();
check($aud > 0, "Actions tracées dans le journal d'audit ($aud lignes)");

// ---------- Nettoyage des données de test ----------
q("UPDATE t_main_data SET client_id = ? WHERE id_ = ?", [$cliOrig, $F3]);

echo $echecs === 0 ? "\nRÉSULTAT : TOUS LES CAS PASSENT\n" : "\nRÉSULTAT : $echecs ÉCHEC(S)\n";
exit($echecs === 0 ? 0 : 1);
