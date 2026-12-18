<?php
class Dashviewer
{

	// database connection and table name
	private $conn;
	private $Aborted = 1;
	private $Valid = 0;

	public function __construct($db)
	{
		$this->conn = $db;
	}

	function ClientToDbDateFormat($c_date)
	{
		$n_date = str_ireplace('/', '-', $c_date);
		$f_dt = date('Y-m-d', strtotime($n_date));
		return $f_dt;
	}

	function FormatNbre($nbre)
	{
		$f_dt = number_format($nbre, 0, ".", " ");
		return $f_dt;
	}

	/** Contrôles assignés et pas encore réalisés, sur le site de l'utilisateur (même règle que lst_assign_control.php). */
	function ControlesEnAttente($user_context)
	{
		$st = $this->conn->prepare("SELECT COUNT(*) FROM t_main_data INNER JOIN t_param_assignation ON t_main_data.id_ = t_param_assignation.id_fiche_identif
			WHERE t_main_data.ref_site_identif = ? AND t_param_assignation.annule = 0 AND t_param_assignation.is_valid = 1 AND t_param_assignation.statut_ = 0
			AND t_param_assignation.type_assignation = 1" . $user_context->GetUserFilterAssignation());
		$st->execute([$user_context->site_id]);
		return (int)$st->fetchColumn();
	}

	/** Dernières fiches d'un journal (Identification, Installation ou CLS_Controle) : [nom, détail, état, ton, compteur]. */
	function DernieresFiches($classe, $user_context, $nombre = 4)
	{
		$fiches = [];
		foreach ((new $classe($this->conn))->readAll(0, $nombre, $user_context, '')->fetchAll(PDO::FETCH_ASSOC) as $f) {
			$brouillon = ($f['is_draft_install'] ?? $f['is_draft_control'] ?? $f['is_draft']) == '1';
			if ($classe === 'Identification') {
				$fait = $f['est_installer'] == '1';
				$etat = $fait ? 'Installé' : 'Non installé';
			} else {
				$fait = ($f['approbation_installation'] ?? $f['approbation_control'] ?? '') == '1';
				$etat = $fait ? 'Approuvé' : 'Non approuvé';
			}
			if (in_array($f['cas_de_fraude'] ?? '', ['Oui', 'on'], true)) {
				[$etat, $ton] = ['Fraude', 'danger'];
			} elseif ($brouillon) {
				[$etat, $ton] = ['Brouillon', 'secondary'];
			} else {
				$ton = $fait ? 'success' : 'warning';
			}
			$compteur = $f['numero_compteur'] ?? $f['numero_serie_cpteur'] ?? $f['num_compteur_actuel'] ?? '';
			$fiches[] = [trim(preg_replace('/\s+/', ' ', $f['nom_client_blue'])) ?: 'Client sans nom',
				implode(' · ', array_filter([$compteur, $f['libelle']])), $etat, $ton, $compteur];
		}
		return $fiches;
	}

	/** Sites lus par l'accueil : celui demandé, ou (null) tous ceux de l'utilisateur. */
	private function sites($user_context, $site)
	{
		if ($site !== null) {
			return [$site];
		}
		$st = $this->conn->prepare("SELECT s.code_site FROM t_param_site_production s
			INNER JOIN t_utilisateur_site_accessible a ON s.code_site = a.code_site WHERE a.code_user = ?");
		$st->execute([$user_context->code_utilisateur]);
		return $st->fetchAll(PDO::FETCH_COLUMN);
	}

	/** Par CVS : ['CVS' => nom, 'nbre_identification' => n, 'nbre_installation' => n, 'nbre_controle' => n]. Une lecture par table. */
	function SyntheseCvs($user_context, $site, $du, $au)
	{
		$sites = $this->sites($user_context, $site);
		if (!$sites) {
			return [];
		}
		$in = implode(',', array_fill(0, count($sites), '?'));
		$st = $this->conn->prepare("SELECT code, libelle FROM t_param_cvs WHERE id_site IN ($in) ORDER BY FIELD(id_site, $in), libelle");
		$st->execute(array_merge($sites, $sites));
		$cvs = [];
		foreach ($st->fetchAll(PDO::FETCH_KEY_PAIR) as $code => $libelle) {
			$cvs[$code] = ['CVS' => $libelle, 'nbre_identification' => 0, 'nbre_installation' => 0, 'nbre_controle' => 0];
		}
		if (!$cvs) {
			return [];
		}
		$requetes = [
			'nbre_identification' => ["t_main_data", 't_main_data.date_identification',
				"t_main_data.annule = ? AND t_main_data.is_draft = '0'" . $user_context->GetUserFilterIdentification()],
			'nbre_installation' => ["t_log_installation INNER JOIN t_main_data ON t_log_installation.ref_identific = t_main_data.id_", 't_log_installation.date_fin_installation',
				"t_log_installation.annule = ? AND t_log_installation.statut_installation = 1 AND t_log_installation.is_draft_install = 0
				 AND t_log_installation.approbation_installation = 1 AND t_log_installation.type_installation IN ('0','1')" . $user_context->GetUserFilterInstallation()],
			'nbre_controle' => ["t_log_controle INNER JOIN t_main_data ON t_log_controle.ref_fiche_identification = t_main_data.id_", 't_log_controle.date_controle',
				"t_log_controle.annule = ?" . $user_context->GetUserFilterControl()],
		];
		foreach ($requetes as $colonne => [$tables, $date, $conditions]) {
			$st = $this->conn->prepare("SELECT t_main_data.cvs_id, COUNT(*) FROM $tables WHERE $date >= ? AND $date <= ? AND $conditions GROUP BY t_main_data.cvs_id");
			$st->execute([$du, $au . ' 23:59:59', $this->Valid]);
			foreach ($st->fetchAll(PDO::FETCH_KEY_PAIR) as $code => $nbre) {
				if (isset($cvs[$code])) {
					$cvs[$code][$colonne] = (int)$nbre;
				}
			}
		}
		return array_values($cvs);
	}

	/**
	 * Nombre d'identifications, d'installations et de contrôles par jour, avec les
	 * mêmes conditions que les totaux de l'accueil. $site null = tous les sites de l'utilisateur.
	 * Renvoie ['jours' => ['2026-12-01', ...], 'series' => ['Identifications' => [n, ...], ...],
	 * 'totaux' => ['Identifications' => n, ...] de la période, 'avant' => [...] de $avant_du à $avant_au].
	 */
	function EvolutionParJour($user_context, $site, $du, $au, $avant_du = null, $avant_au = null)
	{
		$sites = $this->sites($user_context, $site);
		$jours = [];
		$fin = strtotime($au);
		// 366 jours au plus : au-delà, la courbe montre la dernière année de la période.
		for ($j = max(strtotime($du), strtotime('-365 days', $fin)); $j <= $fin; $j = strtotime('+1 day', $j)) {
			$jours[] = date('Y-m-d', $j);
		}
		$vide = array_fill_keys($jours, 0);
		$totaux = $avant = ['Identifications' => 0, 'Installations' => 0, 'Contrôles' => 0, 'Remplacements' => 0];
		$series = ['Identifications' => $vide, 'Installations' => $vide, 'Contrôles' => $vide, 'Remplacements' => $vide];
		if ($sites && $jours) {
			$in = implode(',', array_fill(0, count($sites), '?'));
			$installation = fn($type) => ['t_log_installation', 'date_fin_installation', 'ref_site_install',
				"AND t_log_installation.statut_installation = 1 AND t_log_installation.is_draft_install = 0
				 AND t_log_installation.approbation_installation = 1 AND t_log_installation.type_installation = '$type'" . $user_context->GetUserFilterInstallation()];
			$requetes = [
				'Identifications' => ['t_main_data', 'date_identification', 'ref_site_identif',
					"AND t_main_data.is_draft = '0'" . $user_context->GetUserFilterIdentification()],
				'Installations' => $installation('0'),
				'Remplacements' => $installation('1'),
				'Contrôles' => ['t_log_controle', 'date_controle', 'ref_site_controle', $user_context->GetUserFilterControl()],
			];
			foreach ($requetes as $nom => [$table, $date, $col_site, $conditions]) {
				$st = $this->conn->prepare("SELECT DATE($table.$date) AS jour, COUNT(*) AS nbre FROM $table
					WHERE $table.$date >= ? AND $table.$date <= ? AND $table.$col_site IN ($in) AND $table.annule = ? $conditions
					GROUP BY DATE($table.$date)");
				$st->execute(array_merge([$avant_du ?? $du, $au . ' 23:59:59'], $sites, [$this->Valid]));
				foreach ($st->fetchAll(PDO::FETCH_KEY_PAIR) as $jour => $nbre) {
					if ($jour >= $du) {
						$totaux[$nom] += $nbre;
						if (isset($series[$nom][$jour])) {
							$series[$nom][$jour] = (int)$nbre;
						}
					} elseif ($jour <= $avant_au) {
						$avant[$nom] += $nbre;
					}
				}
			}
		}
		return ['jours' => $jours, 'series' => array_map('array_values', $series), 'totaux' => $totaux, 'avant' => $avant];
	}

}
?>
