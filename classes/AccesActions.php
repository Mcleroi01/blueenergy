<?php

/**
 * Droits exigés par controller.php pour les actions sensibles.
 * Ce sont les mêmes droits que ceux qui affichent le bouton ou le menu dans
 * l'application. Un seul des droits listés suffit.
 */
class AccesActions
{
	const DROITS = [
		// Suppressions et annulations
		'delete_install'                     => ['10_80'],
		'desaffect_compteur_in_installation' => ['10_80'],
		'reaffect_compteur_in_installation'  => ['10_80'],
		'delete_control'                     => ['10_130'],
		'delete_customer'                    => ['10_30'],
		'delete_menage'                      => ['10_760'],
		'delete_assign_control'              => ['10_490'],
		'delete_assign_install'              => ['10_510', '10_530'],

		// Validation des installations
		'create_install_approve' => ['10_545'],
		'create_install_cloture' => ['10_555'],

		// Assignations
		'create_control_assign'     => ['10_495'],
		'create_install_assign'     => ['10_515'],
		'create_replace_assign'     => ['10_535', '10_515'],
		'dispatch_install_set_user' => ['10_625', '10_910'],
		'dispatch_control_set_user' => ['10_615', '10_920'],
		'assign_ticket'             => ['10_720'],

		// Utilisateurs
		'get_user_site' => ['10_160'],
		'grant_site'    => ['10_180'],

		// Paramètres de base
		'create_province'         => ['10_516'], 'edit_province'         => ['10_516'], 'delete_province'         => ['10_516'],
		'create_siteproduction'   => ['10_517'], 'edit_siteproduction'   => ['10_517'], 'delete_siteproduction'   => ['10_517'],
		'create_organisme'        => ['10_518'], 'edit_organisme'        => ['10_518'], 'delete_organisme'        => ['10_518'],
		'create_cvs'              => ['10_519'], 'edit_cvs'              => ['10_519'], 'delete_cvs'              => ['10_519'],
		'create_ville'            => ['10_605'], 'edit_ville'            => ['10_605'], 'delete_ville'            => ['10_605'],
		'create_commune'          => ['10_520'], 'edit_commune'          => ['10_520'], 'delete_commune'          => ['10_520'],
		// Les écrans commune, quartier et avenue utilisent la même action
		'create_quartier'         => ['10_520', '10_540', '10_575'],
		'edit_quartier'           => ['10_520', '10_540', '10_575'],
		'delete_quartier'         => ['10_520', '10_540', '10_575'],
		'import_adresse_entity'   => ['10_520', '10_540', '10_575'],
		'create_tarif'            => ['10_521'], 'edit_tarif'            => ['10_521'], 'delete_tarif'            => ['10_521'],
		'create_unite_de_mesure'  => ['10_522'], 'edit_unite_de_mesure'  => ['10_522'], 'delete_unite_de_mesure'  => ['10_522'],
		'create_compteurs'        => ['10_523'], 'edit_compteurs'        => ['10_523'], 'delete_compteurs'        => ['10_523'],
		'import_csv_compteur'     => ['10_523', '10_540'],
		'create_cls_pa'           => ['10_524'], 'edit_cls_pa'           => ['10_524'], 'delete_cls_pa'           => ['10_524'],
		'create_marque_compteur'  => ['10_525'], 'edit_marque_compteur'  => ['10_525'], 'delete_marque_compteur'  => ['10_525'],
		'create_type_client'      => ['10_580'], 'edit_type_client'      => ['10_580'], 'delete_type_client'      => ['10_580'],
		'create_type_fraude'      => ['10_585'], 'edit_type_fraude'      => ['10_585'], 'delete_type_fraude'      => ['10_585'],
		'create_type_usage'       => ['10_590'], 'edit_type_usage'       => ['10_590'], 'delete_type_usage'       => ['10_590'],
		'create_type_defaut'      => ['10_600'], 'edit_type_defaut'      => ['10_600'], 'delete_type_defaut'      => ['10_600'],
		'create_materiel'         => ['10_700'], 'edit_materiel'         => ['10_700'], 'delete_materiel'         => ['10_700'],
		'create_section_cable'    => ['10_700'], 'edit_section_cable'    => ['10_700'], 'delete_section_cable'    => ['10_700'],
	];

	public static function autorise($utilisateur, $view)
	{
		if (!isset(self::DROITS[$view])) return true;
		foreach (self::DROITS[$view] as $droit) {
			if ($utilisateur->HasDroits($droit)) return true;
		}
		return false;
	}
}
