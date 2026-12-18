<?php

/**
 * Magasin des compteurs, avec l'état réel de chaque compteur :
 *
 *   installe      en place chez un client
 *   depose        déjà posé, puis remplacé ou retiré
 *   non_installe  jamais posé
 *
 * L'état est déduit des installations : la colonne deja_affected vaut 2 partout et
 * n'est pas exploitable. Les numéros sont comparés sur 11 chiffres, car un même
 * compteur est écrit tantôt « 4281915217 », tantôt « 04281915217 ».
 */
class MagasinCompteurs
{
	const ETATS = [
		'installe' => ['Installé', 'Installés', 'success'],
		'non_installe' => ['Non installé', 'Non installés', 'warning'],
		'depose' => ['Déposé', 'Déposés', 'secondary'],
	];
	/** Fabricant d'après les deux premiers chiffres (cahier des charges V4.0) */
	const FABRICANTS = ['01' => 'Actaris', '04' => 'Conlog', '86' => 'Donsun', '06' => 'Hexing', '07' => 'Landis+Gyr', '45' => 'Sanxing'];

	private $db;
	private $poses = null;

	public function __construct(PDO $db)
	{
		$this->db = $db;
	}

	/** Numéro sur 11 chiffres, en PHP. */
	public static function numero($n)
	{
		$n = trim((string)$n);
		return mb_strlen($n) === 10 ? '0' . $n : $n;
	}

	/**
	 * Filtres acceptés : q (texte), fabricant (préfixe), site (code), du, au (AAAA-MM-JJ).
	 * La période porte sur la date d'installation ; pour un compteur jamais installé,
	 * sur sa date d'entrée au magasin.
	 */
	public static function filtres(array $get)
	{
		$texte = fn($k) => isset($get[$k]) && is_string($get[$k]) ? trim($get[$k]) : '';
		$jour = function ($k) use ($texte) {
			$d = DateTime::createFromFormat('!Y-m-d', $texte($k));
			return $d && $d->format('Y-m-d') === $texte($k) ? $texte($k) : '';
		};
		$f = ['q' => $texte('s'), 'fabricant' => $texte('fabricant'), 'site' => $texte('site'), 'du' => $jour('du'), 'au' => $jour('au')];
		if (!isset(self::FABRICANTS[$f['fabricant']])) {
			$f['fabricant'] = '';
		}
		if ($f['du'] !== '' && $f['au'] !== '' && $f['du'] > $f['au']) {
			[$f['du'], $f['au']] = [$f['au'], $f['du']];
		}
		return $f;
	}

	/**
	 * Totaux par état et page demandée, en une seule lecture du magasin.
	 * $etat : une clé de ETATS, sinon tous les états. $nombre null : toutes les lignes.
	 * @return array ['totaux' => [etat => ['fiches', 'numeros']], 'cles' => [ref_produit_series => etat]]
	 */
	public function chercher($etat, array $filtres, $debut = 0, $nombre = null)
	{
		$poses = $this->poses();
		$fiches = array_fill_keys(array_keys(self::ETATS), 0);
		$numeros = array_fill_keys(array_keys(self::ETATS), []);
		$un = isset(self::ETATS[$etat]);
		$choix = [];
		$stmt = $this->lireMagasin($filtres);
		while ([$ref, $numero, $entree] = $stmt->fetch(PDO::FETCH_NUM)) {
			$numero = self::numero($numero);
			[$e, $date] = $poses[$numero] ?? ['non_installe', $entree];
			if (($filtres['du'] !== '' && substr((string)$date, 0, 10) < $filtres['du'])
				|| ($filtres['au'] !== '' && (!$date || substr((string)$date, 0, 10) > $filtres['au']))) {
				continue;
			}
			$fiches[$e]++;
			$numeros[$e][$numero] = true;
			if (!$un) {
				$choix[$ref] = $numero;
			} elseif ($e === $etat) {
				$choix[$ref] = $date . ' ' . $numero;
			}
		}
		// Un seul état : les plus récents d'abord. Tous : par numéro.
		$un ? arsort($choix, SORT_STRING) : asort($choix, SORT_STRING);
		$cles = array_map('strval', array_keys($choix));
		$totaux = ['tous' => ['fiches' => array_sum($fiches), 'numeros' => array_sum(array_map('count', $numeros))]];
		foreach ($fiches as $e => $n) {
			$totaux[$e] = ['fiches' => $n, 'numeros' => count($numeros[$e])];
		}
		return ['totaux' => $totaux, 'cles' => $nombre === null ? $cles : array_slice($cles, max(0, (int)$debut), $nombre)];
	}

	/** Détail des compteurs donnés, dans le même ordre, avec le client et le lieu de leur dernière pose. */
	public function details(array $cles)
	{
		if (!$cles) {
			return [];
		}
		$marques = implode(',', array_fill(0, count($cles), '?'));
		$lignes = $this->lire("SELECT ref_produit_series, serial_number, order_number, manufacturer_ref, site_id_affectation, annee_fabrication, datesys
			FROM t_param_liste_compteurs WHERE ref_produit_series IN ($marques)", $cles)->fetchAll(PDO::FETCH_ASSOC);
		$parCle = array_column($lignes, null, 'ref_produit_series');
		$poses = $this->poses();
		$lieux = $this->lieux(array_map(fn($l) => self::numero($l['serial_number']), $lignes));
		$resultat = [];
		foreach ($cles as $cle) {
			if (!isset($parCle[$cle])) continue;
			$l = $parCle[$cle];
			$l['numero'] = self::numero($l['serial_number']);
			[$l['etat'], $l['date_installation']] = $poses[$l['numero']] ?? ['non_installe', null];
			$resultat[] = $l + ($lieux[$l['numero']] ?? ['client' => '', 'p_a' => '', 'commune' => '']);
		}
		return $resultat;
	}

	/** Écrit la liste filtrée en CSV, par paquets pour ne pas saturer la mémoire. */
	public function exporter($sortie, $etat, array $filtres, array $sites, array $marques)
	{
		// Un texte commençant par = + - @ serait exécuté par Excel
		$texte = fn($v) => preg_match('/^[=+\-@\t\r]/', (string)$v) ? "'" . $v : (string)$v;
		fwrite($sortie, "\xEF\xBB\xBF");
		fputcsv($sortie, ['N° compteur (11 chiffres)', 'N° enregistré', 'État', 'Fabricant', 'Modèle', 'Site', "Date d'installation", 'Client', 'PA', 'Commune', 'Order number', 'Année de fabrication', 'Entrée au magasin'], ';', '"', '');
		foreach (array_chunk($this->chercher($etat, $filtres)['cles'], 1000) as $paquet) {
			foreach ($this->details($paquet) as $l) {
				fputcsv($sortie, [
					// Excel supprimerait le zéro de tête d'un simple nombre
					ctype_digit($l['numero']) ? '="' . $l['numero'] . '"' : $texte($l['numero']),
					$texte($l['serial_number']), self::ETATS[$l['etat']][0], self::fabricant($l['numero']), $texte($marques[$l['manufacturer_ref']] ?? ''),
					$texte($sites[$l['site_id_affectation']] ?? ''), self::jour($l['date_installation']), $texte($l['client']), $texte($l['p_a']), $texte($l['commune']),
					$texte($l['order_number']), $texte($l['annee_fabrication']), self::jour($l['datesys']),
				], ';', '"', '');
			}
		}
	}

	public static function fabricant($numero)
	{
		return self::FABRICANTS[substr((string)$numero, 0, 2)] ?? '';
	}

	/** Date affichée, vide si absente. */
	public static function jour($date)
	{
		$t = $date && strpos((string)$date, '0000') !== 0 ? strtotime((string)$date) : false;
		return $t ? date('d/m/Y', $t) : '';
	}

	/**
	 * Compteurs déjà posés : numéro => [état, date de la dernière pose].
	 * Gardé une minute : une pose enregistrée apparaît ici au plus tard 60 secondes après.
	 */
	private function poses()
	{
		return $this->poses ?? ($this->poses = ListeRapide::garder(['magasin-poses'], function () {
			$poses = $derniere = [];
			$stmt = $this->lire("SELECT numero_compteur, date_fin_installation, ref_identific, num_serie_cpteur_replaced FROM t_log_installation
				WHERE annule = 0 AND statut_installation = 1 ORDER BY date_fin_installation, id_install", []);
			while ([$numero, $date, $fiche, $remplace] = $stmt->fetch(PDO::FETCH_NUM)) {
				if (($remplace = self::numero($remplace)) !== '' && !isset($poses[$remplace])) {
					$poses[$remplace] = ['depose', null];
				}
				if (($numero = self::numero($numero)) !== '') {
					$poses[$numero] = ['depose', $date];
					$derniere[$fiche] = $numero;
				}
			}
			// En place : le numéro actuel d'une fiche ; à défaut de numéro, sa dernière pose
			$stmt = $this->lire("SELECT id_, num_compteur_actuel FROM t_main_data WHERE annule = 0", []);
			while ([$fiche, $numero] = $stmt->fetch(PDO::FETCH_NUM)) {
				$numero = self::numero($numero);
				if ($numero === '') {
					$numero = $derniere[$fiche] ?? '';
				}
				if ($numero !== '') {
					$poses[$numero] = ['installe', $poses[$numero][1] ?? null];
				}
			}
			return $poses;
		}));
	}

	private function lireMagasin(array $f)
	{
		$sql = 'SELECT ref_produit_series, serial_number, datesys FROM t_param_liste_compteurs WHERE 1=1';
		$v = [];
		if ($f['q'] !== '') {
			$sql .= " AND (serial_number LIKE :q OR CONCAT('0', serial_number) LIKE :q OR order_number LIKE :q OR annee_fabrication = :annee)";
			$v[':q'] = '%' . addcslashes($f['q'], '%_\\') . '%';
			$v[':annee'] = $f['q'];
		}
		if ($f['fabricant'] !== '') {
			// Le numéro peut être enregistré avec ou sans son zéro de tête
			$sql .= " AND ((CHAR_LENGTH(TRIM(serial_number)) <> 10 AND serial_number LIKE :long)" . ($f['fabricant'][0] === '0' ? ' OR (CHAR_LENGTH(TRIM(serial_number)) = 10 AND serial_number LIKE :court)' : '') . ')';
			$v[':long'] = $f['fabricant'] . '%';
			if ($f['fabricant'][0] === '0') {
				$v[':court'] = $f['fabricant'][1] . '%';
			}
		}
		if ($f['site'] !== '') {
			$sql .= ' AND site_id_affectation = :site';
			$v[':site'] = $f['site'];
		}
		return $this->lire($sql, $v);
	}

	/** Client, PA et commune de la dernière pose : numéro => [...]. */
	private function lieux(array $numeros)
	{
		$poses = $this->poses();
		$ecrits = [];
		foreach ($numeros as $n) {
			if (isset($poses[$n])) {
				$ecrits[] = (string)$n;
				$ecrits[] = preg_replace('/^0(?=.{10}$)/', '', $n);
			}
		}
		if (!$ecrits) {
			return [];
		}
		$ecrits = array_values(array_unique($ecrits));
		$stmt = $this->lire("SELECT l.numero_compteur, COALESCE(m.p_a, l.p_a) AS p_a, e.libelle AS commune,
				TRIM(CONCAT(COALESCE(i.nom,''),' ',COALESCE(i.postnom,''),' ',COALESCE(i.prenom,''))) AS client
			FROM t_log_installation l
			LEFT JOIN t_main_data m ON m.id_ = l.ref_identific
			LEFT JOIN t_param_identite i ON i.id = m.client_id
			LEFT JOIN t_log_adresses a ON a.id = m.adresse_id
			LEFT JOIN t_param_adresse_entity e ON e.code = a.commune_id
			WHERE l.annule = 0 AND l.statut_installation = 1 AND l.numero_compteur IN (" . implode(',', array_fill(0, count($ecrits), '?')) . ")
			ORDER BY l.date_fin_installation, l.id_install", $ecrits);
		$lieux = [];
		foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $p) {
			$lieux[self::numero(array_shift($p))] = $p;
		}
		return $lieux;
	}

	private function lire($sql, array $valeurs)
	{
		$stmt = $this->db->prepare($sql);
		$stmt->execute($valeurs);
		return $stmt;
	}
}
