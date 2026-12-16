<?php
/**
 * Hache tous les mots de passe encore en clair. À lancer une fois, APRÈS
 * 2026_12_16_mot_de_passe.sql et la mise en ligne du nouveau code :
 *
 *     php db/migrations/2026_12_16_hacher_mots_de_passe.php
 *
 * Les utilisateurs gardent leur mot de passe. Opération irréversible : sauvegarder
 * la table t_utilisateurs avant. Relancer le script est sans effet.
 */
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}
chdir(dirname(__DIR__, 2));
require 'vendor/autoload.php';
require 'classes/Database.php';
require 'classes/MotDePasse.php';

$db = (new Database())->getConnection();
if (!$db) exit("Connexion à la base impossible.\n");
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
if (!MotDePasse::hachagePossible($db)) {
	exit("Colonne mot_de_passe trop courte : lancer d'abord 2026_12_16_mot_de_passe.sql\n");
}

$maj = $db->prepare("UPDATE t_utilisateurs SET mot_de_passe=:mdp WHERE code_utilisateur=:code AND mot_de_passe=:ancien");
$faits = $deja = $vides = 0;
foreach ($db->query("SELECT code_utilisateur, mot_de_passe FROM t_utilisateurs")->fetchAll(PDO::FETCH_ASSOC) as $u) {
	if ($u['mot_de_passe'] === '') { $vides++; continue; }
	if (MotDePasse::estHache($u['mot_de_passe'])) { $deja++; continue; }
	$maj->execute([
		':mdp' => password_hash($u['mot_de_passe'], PASSWORD_DEFAULT),
		':code' => $u['code_utilisateur'],
		':ancien' => $u['mot_de_passe'],
	]);
	$faits += $maj->rowCount();
}
echo "Hachés : $faits | déjà hachés : $deja | vides (connexion impossible) : $vides\n";
