<?php
/** Résultats en direct de la recherche du bandeau (portail.js) : GET q, réponse JSON [{nom, detail, etat, ton, lien}, …]. */
require_once 'vendor/autoload.php';
require_once 'loader/init.php';
Autoloader::Load('classes');
include_once 'core.php'; // renvoie à la connexion si la session est finie
session_write_close(); // ne pas faire attendre les autres requêtes de l'utilisateur

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, max-age=60');
$q = trim(preg_replace('/\s+/u', ' ', is_string($_GET['q'] ?? '') ? $_GET['q'] ?? '' : ''));
$resultats = [];
if (mb_strlen($q) >= 2 && mb_strlen($q) <= 80 && $utilisateur->HasDroits('10_40')) {
	foreach ((new Identification($db))->suggerer($q, $utilisateur) as $f) {
		$nom = trim(preg_replace('/\s+/u', ' ', $f['nom']));
		[$etat, $ton] = $f['is_draft'] == '1' ? ['Brouillon', 'secondary'] : ($f['est_installer'] == '1' ? ['Installé', 'success'] : ['Non installé', 'warning']);
		$resultats[] = [
			'nom' => $nom ?: 'Client sans nom',
			'initiales' => Ui::initiales($nom),
			'detail' => implode(' · ', array_filter([$f['compteur'], $f['pa'], $f['cvs']])),
			'etat' => $etat,
			'ton' => $ton,
			'lien' => 'lst_identifs.php?q=' . rawurlencode($f['compteur'] ?: ($f['pa'] ?: $nom)),
		];
	}
}
echo json_encode($resultats, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
