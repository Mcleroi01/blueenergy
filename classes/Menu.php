<?php

/**
 * Menu du portail : une seule liste décrit toutes les entrées.
 * Pour ajouter une page : une ligne [droit, actif, lien, icône, libellé] dans le bon groupe.
 *  - droit : code de ts_droits, plusieurs codes (tous exigés), ou un booléen calculé ;
 *  - actif : valeur de $active dans la page (ou liste de valeurs).
 */
class Menu
{
	private $droits = [];
	private $utilisateur;

	public function __construct($db, $utilisateur)
	{
		$this->utilisateur = $utilisateur;
		// Tous les droits du groupe en une requête (au lieu d'une par entrée).
		$st = $db->prepare("SELECT id_droit FROM ts_assignation_group WHERE id_group_ = ?");
		$st->execute([$utilisateur->id_group]);
		$this->droits = array_flip(array_map('trim', $st->fetchAll(PDO::FETCH_COLUMN)));
	}

	private function autorise($droit)
	{
		if (is_bool($droit)) {
			return $droit;
		}
		foreach ((array)$droit as $code) {
			if (!isset($this->droits[$code])) {
				return false;
			}
		}
		return true;
	}

	private function definition()
	{
		$u = $this->utilisateur;
		return [
			['titre' => 'Terrain', 'ouvert' => true, 'entrees' => [
				['10_40', 'abonnes', 'lst_identifs.php', 'id-card', 'Identifications'],
				['10_90', 'lst_install', 'lst_install.php', 'plug', 'Installations'],
				['10_140', 'lst_control', 'lst_control.php', 'clipboard-check', 'Contrôles'],
				['10_970', 'log_visit_pa', 'log_visit_pa.php', 'map-signs', 'Journal des visites'],
				[$u->peutRecupererDisparus(), 'compteurs_disparus', 'compteurs_disparus.php', 'search', 'Compteurs disparus'],
			]],
			['titre' => 'Assignations', 'ouvert' => true, 'entrees' => [
				['10_480', 'lst_assign_control', 'lst_assign_control.php', 'calendar-check', 'Pour contrôle'],
				['10_500', 'lst_assign_install', 'lst_assign_install.php', 'calendar-plus', 'Pour installation'],
				['10_529', 'lst_assign_replace', 'lst_assign_replace.php', 'exchange-alt', 'Pour remplacement'],
				['10_980', 'assignation_control_masse', 'assignation_control_masse.php', 'bolt', 'Directe pour contrôle'],
				['10_620', 'dispatch_install', 'dispatch_install.php', 'share-square', 'Dispatching installations'],
				['10_610', 'dispatch_control', 'dispatch_control.php', 'share-square', 'Dispatching contrôles'],
			]],
			['titre' => 'Demandes', 'ouvert' => true, 'entrees' => [
				['10_526', 'demande_legal', 'demande_legal.php', 'gavel', 'Ré-légalisation'],
				['10_527', 'demande_replace', 'demande_replace.php', 'exchange-alt', 'Remplacement'],
				['10_528', 'demande_ticket', 'demande_ticket.php', 'ticket-alt', 'Ticket'],
			]],
			['titre' => 'Rapports', 'ouvert' => false, 'entrees' => [
				[['10_330', '10_350'], 'rpt_install', 'rapport_installation.php', 'file-alt', 'Compteurs installés'],
				[['10_330', '10_350'], 'rpt_enCours', 'rapport_enCours.php', 'hourglass-half', 'Compteurs en cours'],
				[['10_330', '10_350'], 'rpt_assignations', 'rapport_assignations.php', 'list-alt', 'Rapport des assignations'],
				[['10_330', '10_350'], 'rpt_identifications', 'rapport_identifications.php', 'id-card', 'Rapport des identifications'],
				[['10_330', '10_360'], 'rpt_control', 'rapport_compteur_control.php', 'clipboard-check', 'Compteurs contrôlés'],
				[['10_330', '10_360'], 'rpt_control_maps', 'rapport_compteur_maps.php', 'map', 'Carte des contrôles'],
				[['10_330', '10_370'], 'rpt_compteur_fraude', 'rapport_compteur_fraude.php', 'exclamation-triangle', 'Compteurs en fraude'],
				[['10_330', '10_341'], 'rpt_compteur_sceller', 'rapport_compteur_scelle.php', 'lock', 'Compteurs scellés'],
				['10_950', 'rpt_suppl', 'rapport_supplementaires.php', 'chart-bar', 'Rapports supplémentaires'],
			]],
			['titre' => 'Administration', 'ouvert' => false, 'entrees' => [
				['10_160', 'users', 'users.php', 'user', 'Utilisateurs'],
				['10_210', 'user_group', 'user_group.php', 'users', 'Groupes utilisateurs'],
				[$u->estAdministration(), ['audit_activites', 'audit_imports'], 'audit_activites.php', 'history', "Journal d'audit"],
				[$u->estAdministration(), 'migration', 'migration.php', 'cloud-upload-alt', 'Importer les fiches papier'],
			]],
			['titre' => 'Paramètres de base', 'ouvert' => false, 'droit' => '10_460', 'entrees' => [
				['10_516', 'province', 'province.php', 'globe', 'Provinces'],
				['10_517', 'siteproduction', 'siteproduction.php', 'industry', 'Sites'],
				['10_518', 'organisme', 'organisme.php', 'briefcase', 'Organismes'],
				['10_519', 'cvs', 'cvs.php', 'building', 'CVS'],
				['10_605', 'ville', 'ville.php', 'map', 'Villes'],
				['10_520', 'commune', 'commune.php', 'map-signs', 'Communes'],
				['10_540', 'quartier', 'quartier.php', 'map-marker-alt', 'Quartiers'],
				['10_575', 'avenue', 'avenue.php', 'road', 'Avenues'],
				['10_580', 'type_client', 'type_client.php', 'users', 'Types de client'],
				['10_585', 'type_fraude', 'type_fraude.php', 'exclamation-triangle', 'Types de fraude'],
				['10_590', 'type_usage', 'type_usage.php', 'tags', "Types d'usage"],
				['10_600', 'type_defaut', 'type_defaut.php', 'bug', 'Types de défaut'],
				['10_990', 'type_diagnostic', 'type_diagnostic.php', 'stethoscope', 'Codes des diagnostics'],
				['10_990', 'type_motif_enCours', 'type_motif_enCours.php', 'pause-circle', 'Motifs en cours'],
				['10_521', 'tarif', 'tarif.php', 'money-bill-alt', 'Tarifs'],
				['10_522', 'unite_de_mesure', 'unite_de_mesure.php', 'balance-scale', 'Unités de mesure'],
				['10_700', 'lst_materiels', 'lst_materiels.php', 'cubes', 'Matériels'],
				['10_700', 'section_cable', 'section_cable.php', 'code-branch', 'Sections de câble'],
				['10_523', 'compteurs', 'compteurs.php', 'tachometer-alt', 'Compteurs'],
				['10_524', 'pa_lst', 'pa_lst.php', 'map-pin', 'PA'],
				['10_525', 'marque_compteur', 'marque_compteur.php', 'copyright', 'Marques de compteur'],
			]],
		];
	}

	/** Groupes et entrées visibles pour l'utilisateur, avec l'entrée active marquée. */
	public function groupes($active = '')
	{
		$groupes = [];
		foreach ($this->definition() as $g) {
			if (isset($g['droit']) && !$this->autorise($g['droit'])) {
				continue;
			}
			$entrees = [];
			$contient_actif = false;
			foreach ($g['entrees'] as $ligne) {
				[$droit, $actif, $lien, $icone, $libelle] = $ligne;
				if (!$this->autorise($droit)) {
					continue;
				}
				$est_actif = in_array($active, (array)$actif, true);
				$contient_actif = $contient_actif || $est_actif;
				$entrees[] = ['lien' => $lien, 'icone' => $icone, 'libelle' => $libelle, 'actif' => $est_actif];
			}
			if ($entrees) {
				$groupes[] = ['titre' => $g['titre'], 'ouvert' => $g['ouvert'] || $contient_actif, 'entrees' => $entrees];
			}
		}
		return $groupes;
	}
}
