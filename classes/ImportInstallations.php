<?php

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Shared\Date as DateExcel;

/**
 * Reprise des fiches d'installation faites sur papier puis saisies dans Excel (sans photo ni GPS).
 *
 * Chaque ligne donne une fiche d'identification (adresse, client, occupant, PA, tarif) et, si un
 * compteur y figure, une installation déjà terminée et approuvée. Les correspondances suivent la
 * reprise faite pour Kinshasa en 2021 (table t_excel) : agents « non » = fiche reprise.
 *
 * analyser() ne fait que lire. enregistrer() refait l'analyse puis écrit tout ou rien.
 * Le même fichier peut être importé plusieurs fois : ce qui existe déjà est laissé tel quel.
 */
class ImportInstallations
{
	const INSTALLATION = 'installation';
	const IDENTIFICATION = 'identification';
	const DEJA = 'deja';
	const ERREUR = 'erreur';

	const LIGNES_MAX = 20000;
	const AGENT_REPRIS = 'non';

	/** Colonnes reconnues : champ => [titre du modèle, débuts de titre acceptés (minuscules, sans accent ni ponctuation)] */
	const COLONNES = [
		'quartier' => ['Quartier', ['quartier']],
		'cvs' => ['Cvs', ['cvs']],
		'adresse' => ['Adresse (Avenue et N°)', ['adresse']],
		'proprietaire' => ['Noms et Postnoms du propriétaire sur la facture SNEL', ['noms et postnoms du proprietaire']],
		'occupant' => ["Noms et Postnoms de l'occupant", ['noms et postnoms']],
		'pa' => ['PA (POC)', ['pa poc']],
		'tarif' => ['Tarif', ['tarif']],
		'statut_occupant' => ["Statut de l'occupant", ['statut de l occupant']],
		'fiche' => ['N° Fiche', ['n fiche']],
		'date_saisie' => ['Date de saisie', ['date de saisie']],
		'telephone' => ['Téléphone', ['telephone']],
		'precurseur' => ['Nom du Précurseur', ['nom du precurseur']],
		'refus' => ['Refus/ Incapacité Technique', ['refus']],
		'marque' => ['Marque', ['marque']],
		'compteur' => ['Numéro de compteur', ['numero de compteur']],
		'date_installation' => ['Date installation', ['date installation']],
		'disjoncteur' => ['Disjoncteur', ['disj']],
		'scelle_compteur' => ['N° Scellé cpt 1', ['n scelle cpt 1']],
		'scelle_coffret' => ['N° Scellé coffret 2', ['n scelle coffret 2']],
		'date_scelle' => ['Date de pose scellé', ['date de pause scelle', 'date de pose scelle']],
		'ancienne_marque' => ['Marque (compteur retiré)', ['marque']],
		'ancien_numero' => ['Numéro de série', ['numero de serie']],
		'ancien_index' => ['Index', ['index']],
		'date_retrait' => ['Date retrait', ['date retrait']],
		'autocollant' => ['Autocollant placé "Installateur"', ['autocollant place installateur']],
		'installateur' => ['Nom du 1er installateur', ['nom du 1er installateur']],
		'societe' => ['Société Installatrice', ['societe installatrice']],
		'prepaye_remplace' => ['Compteur prépayé remplacé (Maintenance)', ['maintenance', 'compteur prepaye remplace']],
		'prepaye_marque' => ['Marque Autre que LG', ['marque autre que lg']],
		'prepaye_index' => ['Index (Crédit restant)', ['index credit restant']],
		'defaut' => ['Type de defauts', ['type de defaut']],
		'remarque' => ['Remarque', ['remarque']],
	];

	/** Matériels : début du titre => article de t_param_liste_materiels */
	const MATERIELS = [
		'kit de comptage mono' => '37', 'kit de comptage tri' => '39',
		'kit de jonction 6 16' => '42', 'kit de jonction 6 25' => '44', 'kit de jonction 6 35' => '46',
		'manchon alu cu 16' => '55', 'manchon alu cu 25' => '56', 'manchon alu cu 35' => '57',
		'cable arme cu 2x4mm' => '3', 'cable arme cu 2x6mm' => '4', 'cable arme cu 2x10mm' => '5', 'cable arme cu 2x16mm' => '6',
		'cable arme cu 4x4mm' => '7', 'cable arme cu 4x6mm' => '8', 'cable arme cu 4x10mm' => '9', 'cable arme cu 4x16mm' => '10',
		'cable arme cu 4x25mm' => '11', 'cable arme cu 4x35mm' => '12', 'cable arme cu 4x50mm' => '13',
		'cable arme al 2x16mm' => '16', 'cable arme al 4x16mm' => '17',
		'piquet de terre' => '116', 'rouleau fil vob' => '111', 'touret de fil' => '34',
		'goulotte 16x16' => '35', 'goulotte 40x25' => '36',
		'tube fexible 3 4' => '89', 'tube flexible 3 4' => '89', 'tube fexible 5 8' => '90', 'tube flexible 5 8' => '90',
		'gaine rigide' => '112', 'scotch 23' => '68',
	];
	/** Matériels sans article unique dans l'application (diamètre inconnu) : gardés dans le commentaire */
	const MATERIELS_NOTES = ['souliers de cable'];

	private $db;
	private $user;
	private $acces_global;
	private $prepares = [];
	private $longueurs = [];
	private $avenues = [];

	public function __construct(PDO $db, $user)
	{
		$this->db = $db;
		$this->user = $user;
		$this->acces_global = $user->HasGlobalAccess();
	}

	// ------------------------------------------------------------------ Lecture du fichier

	/** Minuscules, sans accent, ponctuation remplacée par une espace */
	public static function cle($texte): string
	{
		$t = mb_strtolower((string)$texte, 'UTF-8');
		$t = strtr($t, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u']);
		return trim(preg_replace('/[^a-z0-9]+/', ' ', $t));
	}

	private static function texte($v): string
	{
		if (is_float($v)) {
			$v = floor($v) == $v ? sprintf('%.0f', $v) : rtrim(rtrim(sprintf('%.4F', $v), '0'), '.');
		}
		return trim(preg_replace('/\s+/u', ' ', str_replace("\xC2\xA0", ' ', (string)$v)));
	}

	/** Date Excel ou texte (« LE 11/02/2021 ») vers Y-m-d ; null si vide, false si illisible */
	public static function date($v)
	{
		$t = self::texte($v);
		if ($t === '') {
			return null;
		}
		if (is_numeric($t)) {
			$d = $t > 30000 && $t < 80000 ? DateExcel::excelToDateTimeObject((float)$t)->format('Y-m-d') : '';
		} elseif (preg_match('~(\d{1,2})\s*[/.-]\s*(\d{1,2})\s*[/.-]\s*(\d{4})~', $t, $m) && checkdate((int)$m[2], (int)$m[1], (int)$m[3])) {
			$d = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
		} elseif (preg_match('~^(\d{4})-(\d{2})-(\d{2})~', $t, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
			$d = $m[1] . '-' . $m[2] . '-' . $m[3];
		} else {
			$d = '';
		}
		return $d >= '2005-01-01' && $d <= date('Y-m-d') ? $d : false;
	}

	/** « DE LA POSTE 9 BIS » => [« DE LA POSTE », « 9 BIS »] */
	public static function adresse($v): array
	{
		$t = self::texte($v);
		if (preg_match('/^(.*?[^\d\s])\s*(\d.*)$/u', $t, $m)) {
			return [trim($m[1], ' ,'), $m[2]];
		}
		return [$t, ''];
	}

	private function charger($fichier, $debut, $fin, $colonnes = null)
	{
		$lecteur = IOFactory::createReaderForFile($fichier);
		$lecteur->setReadDataOnly(true);
		$lecteur->setReadFilter(new class($debut, $fin, $colonnes) implements IReadFilter {
			private $debut;
			private $fin;
			private $colonnes;
			public function __construct($debut, $fin, $colonnes)
			{
				$this->debut = $debut;
				$this->fin = $fin;
				$this->colonnes = $colonnes;
			}
			public function readCell($columnAddress, $row, $worksheetName = ''): bool
			{
				return $row >= $this->debut && $row <= $this->fin && ($this->colonnes === null || isset($this->colonnes[$columnAddress]));
			}
		});
		if (method_exists($lecteur, 'listWorksheetNames')) {
			$lecteur->setLoadSheetsOnly([$lecteur->listWorksheetNames($fichier)[0]]);
		}
		return $lecteur->load($fichier)->getSheet(0);
	}

	/** @return array numéro de ligne => valeurs par champ */
	private function lire($fichier): array
	{
		$feuille = $this->charger($fichier, 1, 20);
		$max = min(300, Coordinate::columnIndexFromString($feuille->getHighestDataColumn()));
		$ligne_titres = 0;
		for ($l = 1; $l <= 20 && !$ligne_titres; $l++) {
			for ($c = 1; $c <= $max; $c++) {
				if (self::cle($feuille->getCell([$c, $l])->getValue()) === 'numero de compteur') {
					$ligne_titres = $l;
					break;
				}
			}
		}
		if (!$ligne_titres) {
			throw new InvalidArgumentException('La ligne des titres est introuvable : il faut une colonne « Numéro de compteur ». Partez du modèle Excel.');
		}

		$champs = $materiels = $notes = [];
		for ($c = 1; $c <= $max; $c++) {
			$titre = self::texte($feuille->getCell([$c, $ligne_titres])->getValue());
			if ($titre === '' && $ligne_titres > 1) {
				$titre = self::texte($feuille->getCell([$c, $ligne_titres - 1])->getValue()); // titres sur deux lignes
			}
			$cle = self::cle($titre);
			if ($cle === '') {
				continue;
			}
			$lettre = Coordinate::stringFromColumnIndex($c);
			foreach (self::MATERIELS as $debut => $article) {
				if (strpos($cle, $debut) === 0) {
					$materiels[$lettre] = $article;
					continue 2;
				}
			}
			foreach (self::MATERIELS_NOTES as $debut) {
				if (strpos($cle, $debut) === 0) {
					$notes[$lettre] = $titre;
					continue 2;
				}
			}
			$choix = '';
			$taille = 0;
			foreach (self::COLONNES as $champ => $def) {
				foreach ($def[1] as $debut) {
					// Le titre le plus précis l'emporte ; à égalité, le premier champ encore libre
					if (!isset($champs[$champ]) && strpos($cle, $debut) === 0 && strlen($debut) > $taille) {
						$choix = $champ;
						$taille = strlen($debut);
					}
				}
			}
			if ($choix !== '') {
				$champs[$choix] = $lettre;
			}
		}
		$manque = array_diff(['quartier', 'cvs', 'adresse', 'proprietaire', 'pa', 'tarif', 'compteur', 'date_installation'], array_keys($champs));
		if ($manque) {
			throw new InvalidArgumentException('Colonnes manquantes : ' . implode(', ', array_map(function ($c) {
				return '« ' . self::COLONNES[$c][0] . ' »';
			}, $manque)) . '.');
		}

		$utiles = array_flip(array_merge(array_values($champs), array_keys($materiels), array_keys($notes)));
		$feuille = $this->charger($fichier, $ligne_titres + 1, $ligne_titres + self::LIGNES_MAX + 1, $utiles);
		$dernier = $feuille->getHighestDataRow();
		if ($dernier > $ligne_titres + self::LIGNES_MAX) {
			throw new InvalidArgumentException('Fichier trop long : ' . Ui::nombre(self::LIGNES_MAX) . ' lignes au maximum.');
		}
		$lignes = [];
		for ($l = $ligne_titres + 1; $l <= $dernier; $l++) {
			$v = [];
			foreach ($champs as $champ => $lettre) {
				$v[$champ] = $feuille->getCell($lettre . $l)->getValue();
			}
			// Lignes préparées à l'avance (formules seules) ou fin de tableau
			if (self::texte($v['proprietaire']) === '' && self::texte($v['compteur']) === '' && self::texte($v['pa']) === '') {
				continue;
			}
			$v['materiels'] = $v['notes'] = [];
			foreach ($materiels as $lettre => $article) {
				$q = str_replace(',', '.', self::texte($feuille->getCell($lettre . $l)->getValue()));
				if (is_numeric($q) && $q > 0) {
					$v['materiels'][$article] = ($v['materiels'][$article] ?? 0) + $q;
				}
			}
			foreach ($notes as $lettre => $titre) {
				$q = self::texte($feuille->getCell($lettre . $l)->getValue());
				if (is_numeric($q) && $q > 0) {
					$v['notes'][] = $titre . ' : ' . $q;
				}
			}
			$lignes[$l] = $v;
		}
		if (!$lignes) {
			throw new InvalidArgumentException('Aucune fiche trouvée sous la ligne des titres.');
		}
		return $lignes;
	}

	// ------------------------------------------------------------------ Analyse

	/** @return array lignes (une par fiche), avenues à créer, compteurs par résultat */
	public function analyser($fichier): array
	{
		$lignes = $this->lire($fichier);
		$cvs = $this->indexer("SELECT code, libelle, id_site FROM t_param_cvs WHERE COALESCE(annule,0) = 0");
		$organismes = $this->indexer("SELECT ref_organisme AS code, denomination AS libelle FROM t_param_organisme");
		$tarifs = [];
		foreach ($this->db->query("SELECT code, libelle FROM t_param_tarif WHERE COALESCE(annule,0) = 0 ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $t) {
			$tarifs[substr($t['code'], 1, 2)][stripos($t['libelle'], 'mono') !== false ? 'mono' : 'tri'] = $t['code'];
		}

		$places = [];
		foreach ($lignes as $l => $v) {
			$n = ltrim(CompteurNumero::nettoyer($v['compteur']), '0');
			if ($n !== '') {
				$places[$n][] = $l;
			}
		}

		$res = ['lignes' => [], 'avenues' => [], 'total' => count($lignes), 'nombres' => [self::INSTALLATION => 0, self::IDENTIFICATION => 0, self::DEJA => 0, self::ERREUR => 0]];
		$rangs = $ids = [];
		foreach ($lignes as $l => $v) {
			$f = $this->fiche($v, $cvs, $organismes, $tarifs);
			$f['ligne'] = $l;
			$n = ltrim($f['compteur'], '0');
			if (!$f['erreurs'] && $n !== '' && count($places[$n]) > 1) {
				$f['erreurs'][] = 'Le compteur ' . $f['compteur'] . ' est aussi à la ligne ' . implode(', ', array_diff($places[$n], [$l])) . ' : garder la bonne fiche';
			}
			if (!$f['erreurs']) {
				$this->situer($f, $rangs, $ids);
			}
			$f['action'] = $f['erreurs'] ? self::ERREUR : $f['action'];
			$res['nombres'][$f['action']]++;
			if (!empty($f['avenue_nouvelle']) && in_array($f['action'], [self::INSTALLATION, self::IDENTIFICATION], true)) {
				$k = $f['quartier_id'] . '|' . self::compact($f['avenue']);
				if (!isset($res['avenues'][$k])) {
					$res['avenues'][$k] = ['nom' => $f['avenue'], 'quartier' => $f['quartier'], 'fiches' => 0, 'proche' => ''];
				}
				$res['avenues'][$k]['fiches']++;
			}
			$res['lignes'][] = $f;
		}
		$this->signalerProches($res['avenues']);
		return $res;
	}

	/** Valeurs d'une ligne, vérifiées et reliées aux listes de l'application */
	private function fiche(array $v, array $cvs, array $organismes, array $tarifs): array
	{
		$t = [];
		foreach (array_keys(self::COLONNES) as $champ) {
			$t[$champ] = self::texte($v[$champ] ?? '');
		}
		$f = $t;
		$f['materiels'] = $v['materiels'];
		$f['notes'] = $v['notes'];
		$f['erreurs'] = $f['alertes'] = [];
		$f['action'] = self::ERREUR;
		$f['compteur'] = CompteurNumero::normaliser($v['compteur']);
		$f['telephone'] = mb_substr($t['telephone'], 0, 34);

		if ($t['proprietaire'] === '') {
			$f['proprietaire'] = $t['occupant'];
			if ($t['occupant'] === '') {
				$f['erreurs'][] = 'Nom du client manquant';
			}
		}
		if ($f['compteur'] !== '' && !preg_match('/^\d{11}$/', $f['compteur'])) {
			$f['erreurs'][] = 'Numéro de compteur invalide : ' . $t['compteur'];
		}

		// Le CVS donne le site de la fiche
		$trouves = $cvs[self::cle($t['cvs'])] ?? [];
		if (count($trouves) !== 1) {
			$f['erreurs'][] = $t['cvs'] === '' ? 'CVS manquant' : 'CVS « ' . $t['cvs'] . ' » ' . ($trouves ? 'présent sur plusieurs sites' : 'inconnu');
		} elseif (!$this->acces_global && (string)$trouves[0]['id_site'] !== (string)$this->user->site_id) {
			$f['erreurs'][] = 'Le CVS « ' . $t['cvs'] . " » n'est pas dans votre site";
		} else {
			$f['cvs_id'] = $trouves[0]['code'];
			$f['site_id'] = $trouves[0]['id_site'];
			$this->situerAdresse($f);
		}

		$tri = isset($f['materiels']['39']) || !isset($f['materiels']['37']);
		$f['type_compteur'] = isset($f['materiels']['39']) ? '1' : (isset($f['materiels']['37']) ? '0' : '');
		$tarif = $tarifs[$t['tarif']] ?? [];
		if (!$tarif) {
			$f['erreurs'][] = $t['tarif'] === '' ? 'Tarif manquant' : 'Tarif « ' . $t['tarif'] . ' » inconnu';
		} else {
			// Kit inconnu et tarif 34 : le code le plus fréquent dans la base est le monophasé
			$sorte = $f['type_compteur'] === '' && isset($tarif['mono']) ? 'mono' : ($tri ? 'tri' : 'mono');
			$f['tarif_code'] = $tarif[$sorte] ?? reset($tarif);
		}

		foreach (['date_saisie' => 'Date de saisie', 'date_installation' => "Date d'installation", 'date_scelle' => 'Date de pose des scellés', 'date_retrait' => 'Date de retrait'] as $champ => $nom) {
			$f[$champ] = self::date($v[$champ] ?? '');
			if ($f[$champ] === false) {
				$f[$champ] = null;
				$f[$champ === 'date_installation' && $f['compteur'] !== '' ? 'erreurs' : 'alertes'][] = $nom . ' illisible : ' . $t[$champ];
			} elseif (preg_match('~/\d{5,}~', $t[$champ])) {
				$f['alertes'][] = $nom . ' mal tapée : ' . $t[$champ] . ', lue ' . date('d/m/Y', strtotime($f[$champ]));
			}
		}
		if ($f['compteur'] !== '' && !$f['date_installation'] && !$f['erreurs']) {
			$f['erreurs'][] = "Date d'installation manquante";
		}
		if ($f['compteur'] === '' && !$f['date_saisie'] && !$f['erreurs']) {
			$f['erreurs'][] = 'Ni compteur, ni date de saisie';
		}

		$f['refuse'] = strpos(self::cle($t['refus']), 'refus') === 0;
		$statuts = ['proprietaire' => '0', 'gerant' => '1', 'locataire' => '2'];
		$f['statut_code'] = $statuts[self::cle($t['statut_occupant'])] ?? null;
		$org = $organismes[self::cle($t['societe'])] ?? [];
		$f['organisme_id'] = $org ? $org[0]['code'] : '1';
		if ($t['societe'] !== '' && !$org) {
			$f['alertes'][] = 'Société « ' . $t['societe'] . ' » inconnue : BLUE-ENERGY retenu';
		}
		$ancien = CompteurNumero::normaliser($v['prepaye_remplace'] ?? '');
		// Le fichier recopie parfois le compteur actuel dans la colonne du compteur remplacé
		$f['prepaye_remplace'] = preg_match('/^\d{11}$/', $ancien) && !CompteurNumero::identiques($ancien, $f['compteur']) ? $ancien : '';
		if ($f['prepaye_remplace'] === '') {
			$f['prepaye_marque'] = $f['prepaye_index'] = $f['defaut'] = '';
		}
		return $f;
	}

	/** Ville, commune, quartier et avenue de la fiche */
	private function situerAdresse(array &$f): void
	{
		$quartiers = $this->quartiers($f['site_id'])[self::compact($f['quartier'])] ?? [];
		if (count($quartiers) !== 1) {
			$f['erreurs'][] = $f['quartier'] === '' ? 'Quartier manquant' : 'Quartier « ' . $f['quartier'] . ' » ' . ($quartiers ? 'présent dans plusieurs communes' : 'inconnu pour ce site');
			return;
		}
		list($f['ville_id'], $f['commune_id'], $f['quartier_id']) = $quartiers[0];
		list($f['avenue'], $f['numero']) = self::adresse($f['adresse']);
		if ($f['avenue'] === '') {
			$f['erreurs'][] = 'Adresse manquante';
			return;
		}
		if ($f['numero'] === '') {
			$f['alertes'][] = 'Adresse sans numéro';
		}
		$f['avenue_id'] = $this->avenue($f['quartier_id'], $f['avenue']);
		$f['avenue_nouvelle'] = $f['avenue_id'] === '';
	}

	private static function compact($texte): string
	{
		return str_replace(' ', '', self::cle($texte));
	}

	/** Quartiers du site : clé => liste de [ville, commune, quartier] */
	private function quartiers($site): array
	{
		static $lus = [];
		if (!isset($lus[$site])) {
			$lus[$site] = [];
			$st = $this->db->prepare("SELECT q.libelle, v.code AS ville, c.code AS commune, q.code AS quartier
				FROM t_param_site_production s
				JOIN t_param_adresse_entity v ON v.parent_id = s.province_id
				JOIN t_param_adresse_entity c ON c.parent_id = v.code
				JOIN t_param_adresse_entity q ON q.parent_id = c.code
				WHERE s.code_site = ?");
			$st->execute([$site]);
			foreach ($st->fetchAll(PDO::FETCH_NUM) as $q) {
				$lus[$site][self::compact($q[0])][] = [$q[1], $q[2], $q[3]];
			}
		}
		return $lus[$site];
	}

	private function avenue($quartier, $nom): string
	{
		if (!isset($this->avenues[$quartier])) {
			$this->avenues[$quartier] = [];
			$st = $this->db->prepare("SELECT code, libelle FROM t_param_adresse_entity WHERE parent_id = ? AND category_id = '13'");
			$st->execute([$quartier]);
			foreach ($st->fetchAll(PDO::FETCH_NUM) as $a) {
				$this->avenues[$quartier][self::compact($a[1])] = $a[0];
			}
		}
		return $this->avenues[$quartier][self::compact($nom)] ?? '';
	}

	/** Fautes de frappe probables entre avenues à créer (« FONTAINE » / « FONTIANE ») */
	private function signalerProches(array &$avenues): void
	{
		uasort($avenues, function ($a, $b) {
			return $b['fiches'] - $a['fiches'];
		});
		$vues = [];
		foreach ($avenues as &$a) {
			$k = self::compact($a['nom']);
			foreach ($vues as $autre => $nom) {
				if (min(strlen($k), strlen($autre)) >= 6 && levenshtein($k, $autre) <= 2) {
					$a['proche'] = $nom;
					break;
				}
			}
			$vues[$k] = $a['nom'];
		}
		unset($a);
		$avenues = array_values($avenues);
	}

	/** La fiche existe-t-elle déjà ? Sinon, quel identifiant lui donner. */
	private function situer(array &$f, array &$rangs, array &$ids): void
	{
		// Identifiant tiré du contenu : le même fichier réimporté retombe sur les mêmes fiches
		$base = implode('|', array_map([self::class, 'compact'], [$f['site_id'], $f['pa'], $f['adresse'], $f['proprietaire'], $f['occupant'], $f['tarif']]));
		$rangs[$base] = ($rangs[$base] ?? 0) + 1;

		if ($f['compteur'] !== '') {
			$variantes = CompteurNumero::variantes($f['compteur']);
			$in = implode(',', array_fill(0, count($variantes), '?'));
			$st = $this->db->prepare("SELECT id_, ref_site_identif FROM t_main_data WHERE num_compteur_actuel IN ($in) AND annule = 0
				UNION SELECT m.id_, m.ref_site_identif FROM t_log_installation i JOIN t_main_data m ON m.id_ = i.ref_identific
				WHERE i.numero_compteur IN ($in) AND i.annule = 0 AND i.compteur_desaffecte = 0 LIMIT 1");
			$st->execute(array_merge($variantes, $variantes));
			if ($deja = $st->fetch(PDO::FETCH_ASSOC)) {
				if ((string)$deja['ref_site_identif'] !== (string)$f['site_id']) {
					$f['erreurs'][] = 'Compteur déjà installé sur un autre site (fiche ' . $deja['id_'] . ')';
				}
				$f['action'] = self::DEJA;
				$f['id'] = $deja['id_'];
				return;
			}
		}

		for ($rang = $rangs[$base];; $rang++) {
			$id = 'P' . $f['site_id'] . '-' . substr(md5($base . '|' . $rang), 0, 12);
			$id = strlen($id) > 40 ? 'P-' . md5($id) : $id;
			if (isset($ids[$id])) {
				continue;
			}
			$st = $this->db->prepare("SELECT est_installer, annule FROM t_main_data WHERE id_ = ?");
			$st->execute([$id]);
			$existe = $st->fetch(PDO::FETCH_ASSOC);
			if (!$existe) {
				$f['action'] = $f['compteur'] !== '' ? self::INSTALLATION : self::IDENTIFICATION;
				break;
			}
			if ($f['compteur'] === '') {
				$f['action'] = self::DEJA;
				break;
			}
			if ((string)$existe['est_installer'] === '0' && (string)$existe['annule'] === '0') {
				$f['action'] = self::INSTALLATION; // identifiée lors d'un import précédent, installée depuis
				$f['completer'] = true;
				break;
			}
		}
		$ids[$id] = true;
		$f['id'] = $id;
	}

	private function indexer($sql): array
	{
		$index = [];
		foreach ($this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $r) {
			$index[self::cle($r['libelle'])][] = $r;
		}
		return $index;
	}

	// ------------------------------------------------------------------ Enregistrement

	/** @return array même forme que analyser(), plus id_import */
	public function enregistrer($fichier, $nom_fichier, $avec_identifications = true): array
	{
		$this->exigerTransactions();
		$res = $this->analyser($fichier);
		$journal = md5(uniqid((string)mt_rand(), true));
		$faits = 0;
		$this->db->beginTransaction();
		try {
			foreach ($res['lignes'] as &$f) {
				if ($f['action'] === self::IDENTIFICATION && !$avec_identifications) {
					$f['action'] = 'ignoree';
					$res['nombres'][self::IDENTIFICATION]--;
					continue;
				}
				if ($f['action'] === self::INSTALLATION || $f['action'] === self::IDENTIFICATION) {
					$this->ecrire($f);
					$faits++;
				}
			}
			unset($f);
			$this->db->commit();
		} catch (Throwable $e) {
			if ($this->db->inTransaction()) {
				$this->db->rollBack();
			}
			throw $e;
		}
		$res['faits'] = $faits;
		$res['id_import'] = $this->journaliser($journal, $nom_fichier, $res);
		return $res;
	}

	/** Sans InnoDB, une erreur au milieu du fichier laisserait des fiches à moitié créées */
	private function exigerTransactions(): void
	{
		$st = $this->db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND engine <> 'InnoDB'
			AND table_name IN ('t_main_data','t_log_installation','t_log_installation_materiels','t_log_adresses','t_param_identite','t_param_adresse_entity','t_param_liste_compteurs','t_log_life_compteur')");
		if ($st->fetchColumn() > 0) {
			throw new InvalidArgumentException("Import impossible pour l'instant : la mise à jour de la base (db/migrations/2026_12_17_performances.php) doit d'abord être faite par l'administrateur.");
		}
	}

	private function ecrire(array $f): void
	{
		$maintenant = date('Y-m-d H:i:s');
		$agent = $this->user->code_utilisateur;

		$avenue = $this->avenue($f['quartier_id'], $f['avenue']);
		if ($avenue === '') {
			$avenue = $this->nouvelId();
			$this->inserer('t_param_adresse_entity', ['code' => $avenue, 'category_id' => '13', 'parent_id' => $f['quartier_id'], 'libelle' => $f['avenue'], 'n_user_create' => $agent, 'datesys' => $maintenant]);
			$this->avenues[$f['quartier_id']][self::compact($f['avenue'])] = $avenue;
		}
		$adresse = $this->trouverOuCreer('t_log_adresses', ['quartier_id' => $f['quartier_id'], 'commune_id' => $f['commune_id'], 'ville_id' => $f['ville_id'], 'numero' => $f['numero'], 'avenue' => $avenue], ['n_user_create' => $agent, 'datesys' => $maintenant]);

		$installee = $f['action'] === self::INSTALLATION;
		$id_install = $f['id'] . '_0';
		$numero = $f['compteur'];
		$fiche = [];
		if ($installee) {
			$stock = $this->stock($f, $agent);
			$numero = $stock['serial_number'];
			$this->installation($f, $id_install, $numero, $stock['manufacturer_ref'], $agent, $maintenant);
			$this->inserer('t_log_life_compteur', [
				'ref_log_compteur_life' => $this->nouvelId(), 'ref_id_compteur' => $stock['ref_produit_series'], 'type_log' => 2, 'ref_adresse' => $adresse, 'status_compteur' => '0',
				'ref_organisme' => $f['organisme_id'], 'datesys' => $f['date_installation'], 'n_user_create' => $agent, 'client' => $f['proprietaire'], 'ref_fiche_ident_actuel' => $f['id'],
			]);
			$fiche = [
				'est_installer' => 1, 'num_compteur_initial' => $f['prepaye_remplace'] ?: $numero, 'num_compteur_actuel' => $numero,
				'date_installation_initial' => $f['date_installation'], 'date_installation_actuel' => $f['date_installation'],
				'ref_installation_actuel' => $id_install, 'ref_dernier_log_install' => $id_install, 'marque_compteur_install' => $stock['manufacturer_ref'], 'type_compteur' => $f['type_compteur'],
				'disjoncteur' => $f['disjoncteur'], 'scelle_actuel_compteur' => $f['scelle_compteur'], 'scelle_actuel_coffret' => $f['scelle_coffret'], 'date_pose_scelle_actuel' => $f['date_scelle'],
				'type_pose_scelle_actuel' => $f['prepaye_remplace'] !== '' ? '3' : '2', 'id_fiche_pose_scelle_actuel' => $id_install,
				'marque_cpteur_mecanique' => $f['ancienne_marque'], 'num_serie_cpteur_mecanique' => $f['ancien_numero'], 'index_cpteur_mecanique' => $f['ancien_index'], 'date_retrait_cpteur_mecanique' => $f['date_retrait'],
			];
		}
		if (!empty($f['completer'])) {
			$fiche += ['n_user_update' => $agent, 'date_update' => $maintenant];
			$this->executer('UPDATE t_main_data SET ' . implode(',', array_map(function ($c) {
				return "`$c` = ?";
			}, array_keys($fiche))) . ' WHERE id_ = ?', array_merge(array_values($this->ajuster('t_main_data', $fiche)), [$f['id']]));
			return;
		}

		$identite = ['postnom' => '', 'prenom' => '', 'user_create' => $agent, 'date_create' => $maintenant, 'annule' => 0, 'site_id' => $f['site_id']];
		$seul = $f['occupant'] === '' || self::compact($f['occupant']) === self::compact($f['proprietaire']);
		$client = $this->trouverOuCreer('t_param_identite', ['id_adress' => $adresse, 'nom' => $f['proprietaire']], $identite + ['phone_number' => $f['telephone'], 'statut_identity' => $seul && $f['statut_code'] !== null ? $f['statut_code'] : '0']);
		$occupant = $seul ? $client : $this->trouverOuCreer('t_param_identite', ['id_adress' => $adresse, 'nom' => $f['occupant']], $identite + ['phone_number' => $f['telephone'], 'statut_identity' => $f['statut_code']]);

		if ($f['telephone'] !== '') {
			// Client déjà créé par une autre fiche de la même adresse, où le téléphone manquait
			$this->executer("UPDATE t_param_identite SET phone_number = ? WHERE id IN (?, ?) AND COALESCE(phone_number, '') = ''", [$f['telephone'], $client, $occupant]);
		}

		$date = $f['date_saisie'] ?: $f['date_installation'];
		$this->inserer('t_main_data', $fiche + [
			'id_' => $f['id'], 'date_identification' => $date, 'date_debut_identification' => $date, 'date_fin_identification' => $date,
			'p_a' => $f['pa'], 'cvs_id' => $f['cvs_id'], 'client_id' => $client, 'occupant_id' => $occupant, 'adresse_id' => $adresse, 'ref_site_identif' => $f['site_id'],
			'tarif_identif' => $f['tarif_code'], 'statut_occupant' => $f['statut_code'], 'accessibility_client' => $f['refuse'] ? '1' : '0', 'refus_incapacite_technique' => $f['refus'],
			'nom_precurseur' => $f['precurseur'], 'infos_supplementaires' => $f['fiche'] !== '' ? 'Fiche papier n° ' . $f['fiche'] : '',
			'identificateur' => self::AGENT_REPRIS, 'chef_equipe' => self::AGENT_REPRIS, 'id_equipe_identification' => '1',
			'nbre_branchement' => '0', 'est_installer' => 0, 'annule' => 0, 'is_draft' => 0, 'deja_assigner' => 0, 'est_desaffecter' => 0, 'is_from_excel' => 1, 'n_user_create' => $agent, 'datesys' => $maintenant,
		]);
	}

	private function installation(array $f, $id, $numero, $marque, $agent, $maintenant): void
	{
		$note = array_filter([$f['fiche'] !== '' ? 'Fiche papier n° ' . $f['fiche'] : '', $f['remarque'], implode(', ', $f['notes'])]);
		$this->inserer('t_log_installation', [
			'id_install' => $id, 'ref_identific' => $f['id'], 'p_a' => $f['pa'], 'code_tarif' => $f['tarif_code'],
			'numero_compteur' => $numero, 'marque_compteur' => $marque, 'type_new_cpteur' => $f['type_compteur'], 'type_cpteur_raccord' => $f['type_compteur'],
			'client_disjonct_amperage' => $f['disjoncteur'], 'scelle_un_cpteur' => $f['scelle_compteur'], 'scelle_deux_coffret' => $f['scelle_coffret'], 'date_pose_scelle' => $f['date_scelle'],
			'post_paie_trouver' => $f['ancien_numero'] !== '' ? 'Oui' : '', 'marque_cpteur_post_paie' => $f['ancienne_marque'], 'num_serie_cpteur_post_paie' => $f['ancien_numero'],
			'index_credit_restant_cpteur_post_paie' => $f['ancien_index'], 'date_retrait_cpteur_post_paie' => $f['date_retrait'],
			'type_installation' => $f['prepaye_remplace'] !== '' ? '1' : '0', 'num_serie_cpteur_replaced' => $f['prepaye_remplace'], 'marque_cpteur_replaced' => $f['prepaye_marque'],
			'index_credit_restant_cpteur_replaced' => $f['prepaye_index'], 'commentaire_installateur' => implode(' — ', $note),
			'date_debut_installation' => $f['date_installation'], 'date_fin_installation' => $f['date_installation'], 'date_installation' => $f['date_installation'],
			'installateur' => $f['installateur'], 'nom_installateur' => $f['installateur'], 'code_installateur' => self::AGENT_REPRIS, 'chef_equipe' => self::AGENT_REPRIS,
			'id_equipe' => $f['organisme_id'], 'nom_equipe' => $f['societe'], 'ref_site_install' => $f['site_id'], 'etat_poc' => '1', 'nbre_alimentation' => '0',
			'is_autocollant_posed' => $f['autocollant'] !== '' && $f['autocollant'] !== '0' ? 'Oui' : 'Non', 'statut_installation' => 1, 'approbation_installation' => 1, 'is_draft_install' => 0,
			'annule' => 0, 'n_user_create' => $agent, 'datesys' => $maintenant,
		]);
		foreach ($f['materiels'] as $article => $quantite) {
			$this->inserer('t_log_installation_materiels', ['id_mat' => $this->nouvelId(), 'ref_article' => $article, 'ref_identification' => $id, 'qte_identification' => $quantite, 'datesys' => $maintenant]);
		}
	}

	/** Compteur de la liste de stock : relié à la fiche, ou ajouté s'il n'y est pas */
	private function stock(array $f, $agent): array
	{
		$variantes = CompteurNumero::variantes($f['compteur']);
		$st = $this->db->prepare('SELECT ref_produit_series, serial_number, manufacturer_ref FROM t_param_liste_compteurs WHERE serial_number IN (' . implode(',', array_fill(0, count($variantes), '?')) . ') ORDER BY annule LIMIT 1');
		$st->execute($variantes);
		$lien = ['site_id_affectation' => $f['site_id'], 'ref_fiche_ident_actuel' => $f['id'], 'date_actuelle_affectation' => $f['date_installation'], 'log_type' => '2'];
		if ($c = $st->fetch(PDO::FETCH_ASSOC)) {
			$this->executer('UPDATE t_param_liste_compteurs SET site_id_affectation = ?, ref_fiche_ident_actuel = ?, date_actuelle_affectation = ?, log_type = ?, n_user_update = ?, date_update = NOW() WHERE ref_produit_series = ?',
				array_merge(array_values($lien), [$agent, $c['ref_produit_series']]));
			return $c;
		}
		// « Landis & Gyr » sans autre précision : triphasé M-Bus avec un kit tri, sinon la marque retenue en 2021
		$c = ['ref_produit_series' => $this->nouvelId(), 'serial_number' => $f['compteur'], 'manufacturer_ref' => $this->marque($f)];
		$this->inserer('t_param_liste_compteurs', $c + $lien + ['deja_affected' => 2, 'statut_compteur' => 1, 'annule' => 0, 'is_from_db_excel' => 1, 'n_user_create' => $agent, 'datesys' => date('Y-m-d H:i:s')]);
		return $c;
	}

	private function marque(array $f): string
	{
		static $marques = null;
		if ($marques === null) {
			$marques = [];
			foreach ($this->db->query('SELECT code, libelle FROM t_param_marque_compteur WHERE COALESCE(annule,0) = 0 ORDER BY libelle, code')->fetchAll(PDO::FETCH_ASSOC) as $m) {
				$marques[$m['code']] = self::compact($m['libelle']);
			}
		}
		$k = self::compact($f['marque']);
		if ($k === '') {
			return '';
		}
		$suffixe = strpos($k, 'landis') === 0 ? ($f['type_compteur'] === '1' ? '3pmbus' : '1pmbus') : '';
		foreach ($marques as $code => $nom) {
			if (strpos($nom, substr($k, 0, 6)) === 0 && ($suffixe === '' || strpos($nom, $suffixe) !== false)) {
				return (string)$code;
			}
		}
		return '';
	}

	// ------------------------------------------------------------------ Outils SQL

	private function nouvelId(): string
	{
		return bin2hex(random_bytes(16));
	}

	private function executer($sql, array $valeurs): PDOStatement
	{
		if (!isset($this->prepares[$sql])) {
			$this->prepares[$sql] = $this->db->prepare($sql);
		}
		$this->prepares[$sql]->execute($valeurs);
		return $this->prepares[$sql];
	}

	private function inserer($table, array $valeurs): void
	{
		$c = array_keys($valeurs);
		$this->executer("INSERT INTO `$table` (`" . implode('`,`', $c) . '`) VALUES (' . implode(',', array_fill(0, count($c), '?')) . ')', array_values($this->ajuster($table, $valeurs)));
	}

	private function trouverOuCreer($table, array $cles, array $autres): string
	{
		$cles = $this->ajuster($table, $cles);
		$st = $this->executer("SELECT id FROM `$table` WHERE " . implode(' AND ', array_map(function ($c) {
			return "`$c` = ?";
		}, array_keys($cles))) . ' LIMIT 1', array_values($cles));
		$id = $st->fetchColumn();
		$st->closeCursor();
		if ($id === false) {
			$id = $this->nouvelId();
			$this->inserer($table, ['id' => $id] + $cles + $autres);
		}
		return $id;
	}

	/** Coupe les textes à la taille des colonnes (le mode strict de MySQL refuserait la ligne) */
	private function ajuster($table, array $valeurs): array
	{
		if (!isset($this->longueurs[$table])) {
			$st = $this->db->prepare('SELECT column_name, character_maximum_length FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND character_maximum_length IS NOT NULL');
			$st->execute([$table]);
			$this->longueurs[$table] = $st->fetchAll(PDO::FETCH_KEY_PAIR);
		}
		foreach ($valeurs as $c => $v) {
			if (is_string($v) && isset($this->longueurs[$table][$c])) {
				$valeurs[$c] = mb_substr($v, 0, (int)$this->longueurs[$table][$c]);
			}
		}
		return $valeurs;
	}

	/** Journal des imports (facultatif : l'import est déjà enregistré) */
	private function journaliser($id, $nom_fichier, array $res): ?string
	{
		$codes = [self::INSTALLATION => ['success', 'INSTALLATION_REPRISE'], self::IDENTIFICATION => ['success', 'IDENTIFICATION_REPRISE'], self::DEJA => ['warning', 'DEJA_ENREGISTREE'], 'ignoree' => ['warning', 'SANS_COMPTEUR_IGNOREE'], self::ERREUR => ['error', 'A_CORRIGER']];
		try {
			$n = ['success' => 0, 'warning' => 0, 'error' => 0];
			$this->db->beginTransaction();
			foreach ($res['lignes'] as $f) {
				list($statut, $code) = $codes[$f['action']];
				$n[$statut]++;
				$this->inserer('t_audit_import_ligne', ['id_import' => $id, 'num_ligne' => $f['ligne'], 'valeur_fichier' => $f['compteur'] ?: $f['pa'], 'compteur_normalise' => $f['compteur'], 'controleur' => '',
					'statut' => $statut, 'code_resultat' => $code, 'message' => implode(' ; ', array_merge([$f['proprietaire']], $f['erreurs'], $f['alertes'])), 'id_fiche' => $f['id'] ?? null]);
			}
			$this->inserer('t_audit_import', ['id_import' => $id, 'type_import' => 'FICHES_PAPIER', 'nom_fichier' => $nom_fichier, 'n_user_create' => $this->user->code_utilisateur,
				'date_debut' => date('Y-m-d H:i:s'), 'date_fin' => date('Y-m-d H:i:s'), 'nb_lignes' => $res['total'], 'nb_succes' => $n['success'], 'nb_erreurs' => $n['error'], 'nb_avertissements' => $n['warning'], 'statut' => 'TERMINE']);
			$this->db->commit();
			return $id;
		} catch (Throwable $e) {
			if ($this->db->inTransaction()) {
				$this->db->rollBack();
			}
			return null;
		}
	}
}
