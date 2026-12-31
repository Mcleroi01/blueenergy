<?php

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * Modèle Excel des fiches papier : feuille à remplir, explication de chaque colonne, valeurs acceptées.
 * Les titres viennent d'ImportInstallations : le modèle et l'import ne peuvent pas diverger.
 */
class ModeleFichesPapier
{
	const OBLIGATOIRE = 'Obligatoire';
	const AVEC_COMPTEUR = 'Si compteur posé';
	const SANS_COMPTEUR = 'Si aucun compteur';
	const FACULTATIF = 'Facultatif';

	const LIGNES = 2000;
	const COULEURS = [self::OBLIGATOIRE => '1D4ED8', self::AVEC_COMPTEUR => 'B45309', self::SANS_COMPTEUR => 'B45309', self::FACULTATIF => '64748B'];

	/** champ => [quand le remplir, quoi écrire, exemple] */
	const AIDE = [
		'quartier' => [self::OBLIGATOIRE, "Nom du quartier, comme dans l'application (feuille « Listes »).", 'VILLE HAUTE'],
		'cvs' => [self::OBLIGATOIRE, "Nom du CVS, comme dans l'application (feuille « Listes »). Il donne le site de la fiche.", 'GONDOLA'],
		'adresse' => [self::OBLIGATOIRE, "Avenue puis numéro. Une avenue inconnue est ajoutée : attention à l'orthographe.", 'DE LA POSTE 9 BIS'],
		'proprietaire' => [self::OBLIGATOIRE, "Nom du client sur la facture SNEL. S'il est vide, le nom de l'occupant est repris.", 'KABONGO MBUYI Jean'],
		'occupant' => [self::FACULTATIF, "Personne qui habite les lieux, si ce n'est pas le propriétaire.", 'NSIMBA Marie'],
		'pa' => [self::FACULTATIF, "Numéro du point d'alimentation. Gardez la colonne même si une case est vide.", '1234567'],
		'tarif' => [self::OBLIGATOIRE, 'Numéro du tarif seulement (feuille « Listes »).', '34'],
		'statut_occupant' => [self::FACULTATIF, 'Propriétaire, Gérant ou Locataire.', 'Locataire'],
		'fiche' => [self::FACULTATIF, 'Numéro imprimé sur la fiche papier.', '0152'],
		'date_saisie' => [self::SANS_COMPTEUR, "Date de l'identification, au format jour/mois/année.", '10/02/2021'],
		'telephone' => [self::FACULTATIF, 'Téléphone du client.', '0810000000'],
		'precurseur' => [self::FACULTATIF, "Agent passé avant l'installation.", 'MAVUNGU'],
		'refus' => [self::FACULTATIF, "« Refus » ou « Incapacité technique » si le compteur n'a pas été posé.", 'Refus'],
		'marque' => [self::FACULTATIF, 'Marque du compteur posé (feuille « Listes »).', 'Landis+Gyr'],
		'compteur' => [self::AVEC_COMPTEUR, "Les 11 chiffres du compteur posé, une seule fois dans le fichier. Vide : la fiche devient une identification sans installation.", '07100000001'],
		'date_installation' => [self::AVEC_COMPTEUR, 'Date de pose du compteur, au format jour/mois/année.', '11/02/2021'],
		'disjoncteur' => [self::FACULTATIF, 'Ampérage du disjoncteur.', '25'],
		'scelle_compteur' => [self::FACULTATIF, 'Numéro du scellé posé sur le compteur.', '100001'],
		'scelle_coffret' => [self::FACULTATIF, 'Numéro du scellé posé sur le coffret.', '100002'],
		'date_scelle' => [self::FACULTATIF, 'Format jour/mois/année.', '11/02/2021'],
		'ancienne_marque' => [self::FACULTATIF, 'Marque du compteur mécanique retiré.', 'Actaris'],
		'ancien_numero' => [self::FACULTATIF, 'Numéro de série du compteur mécanique retiré.', '556677'],
		'ancien_index' => [self::FACULTATIF, 'Index du compteur mécanique au retrait.', '12450'],
		'date_retrait' => [self::FACULTATIF, 'Format jour/mois/année.', '11/02/2021'],
		'autocollant' => [self::FACULTATIF, "1 si l'autocollant est posé, sinon laisser vide.", '1'],
		'installateur' => [self::FACULTATIF, "Nom de l'installateur.", 'MATONDO'],
		'societe' => [self::FACULTATIF, "Société de l'installateur (feuille « Listes »). Vide : BLUE-ENERGY.", 'BLUE-ENERGY'],
		'prepaye_remplace' => [self::FACULTATIF, "Seulement si un compteur prépayé a été remplacé : les 11 chiffres de l'ancien.", '07100000002'],
		'prepaye_marque' => [self::FACULTATIF, 'Marque du compteur prépayé remplacé.', 'Conlog'],
		'prepaye_index' => [self::FACULTATIF, 'Crédit restant sur le compteur prépayé remplacé.', '35'],
		'defaut' => [self::FACULTATIF, 'Panne du compteur prépayé remplacé.', 'Écran éteint'],
		'remarque' => [self::FACULTATIF, 'Toute autre information utile.', ''],
	];

	const MATERIELS = [
		'Kit de comptage mono', 'Kit de comptage Tri',
		'Kit de jonction 6-16', 'Kit de jonction 6-25', 'Kit de jonction 6-35',
		'Manchon Alu-Cu 16', 'Manchon Alu-Cu 25', 'Manchon Alu-Cu 35',
		'Câble armé Cu 2x4mm²', 'Câble armé Cu 2x6mm²', 'Câble armé Cu 2x10mm²', 'Câble armé Cu 2x16mm²',
		'Câble armé Cu 4x4mm²', 'Câble armé Cu 4x6mm²', 'Câble armé Cu 4x10mm²', 'Câble armé Cu 4x16mm²',
		'Câble armé Cu 4x25mm²', 'Câble armé Cu 4x35mm²', 'Câble armé Cu 4x50mm²',
		'Câble armé Al 2x16mm²', 'Câble armé Al 4x16mm²',
		'Piquet de terre', 'Rouleau fil VOB', 'Touret de fil', 'Goulotte 16x16', 'Goulotte 40x25',
		'Tube flexible 3/4', 'Tube flexible 5/8', 'Gaine rigide', 'Scotch 23', 'Souliers de câble',
	];

	/** @return array une entrée par colonne : titre, quand, aide, exemple */
	public static function colonnes(): array
	{
		$colonnes = [];
		foreach (ImportInstallations::COLONNES as $champ => $def) {
			$colonnes[$champ] = ['titre' => $def[0], 'quand' => self::AIDE[$champ][0], 'aide' => self::AIDE[$champ][1], 'exemple' => self::AIDE[$champ][2]];
		}
		foreach (self::MATERIELS as $titre) {
			$kit = strpos($titre, 'Kit de comptage') === 0;
			$colonnes[$titre] = ['titre' => $titre, 'quand' => self::FACULTATIF, 'aide' => $kit ? 'Quantité (1). Indique si le compteur est monophasé ou triphasé.' : 'Quantité utilisée, en chiffres.', 'exemple' => $titre === 'Kit de comptage mono' ? '1' : ''];
		}
		return $colonnes;
	}

	public static function classeur(PDO $db, $user): Spreadsheet
	{
		$classeur = new Spreadsheet();
		$colonnes = self::colonnes();

		$fiches = $classeur->getActiveSheet()->setTitle('Fiches'); // l'import lit la première feuille
		$lettres = [];
		$c = 0;
		foreach ($colonnes as $champ => $col) {
			$lettre = $lettres[$champ] = Coordinate::stringFromColumnIndex(++$c);
			$fiches->setCellValue($lettre . '1', $col['titre']);
			self::entete($fiches, $lettre . '1', self::COULEURS[$col['quand']]);
			$fiches->getColumnDimension($lettre)->setWidth(isset(ImportInstallations::COLONNES[$champ]) ? 22 : 14);
		}
		$fiches->getRowDimension(1)->setRowHeight(48);
		// Format texte sur les colonnes entières : garde les zéros devant les numéros, sans créer de cellules vides
		$fiches->getStyle('A:' . $lettre)->getNumberFormat()->setFormatCode('@');
		$fiches->freezePane('A2');

		$aide = $classeur->createSheet()->setTitle('Explications');
		$aide->fromArray(['Colonne', 'À remplir', 'Quoi écrire', 'Exemple'], null, 'A1');
		self::entete($aide, 'A1:D1', '1E293B');
		$l = 1;
		foreach ($colonnes as $col) {
			$l++;
			foreach (['titre', 'quand', 'aide', 'exemple'] as $i => $k) {
				$aide->setCellValueExplicit([$i + 1, $l], $col[$k], 's');
			}
			$aide->getStyle('B' . $l)->getFont()->setBold($col['quand'] !== self::FACULTATIF)->getColor()->setRGB(self::COULEURS[$col['quand']]);
		}
		foreach (['A' => 44, 'B' => 20, 'C' => 80, 'D' => 24] as $lettre => $largeur) {
			$aide->getColumnDimension($lettre)->setWidth($largeur);
		}
		$aide->getStyle('A2:D' . $l)->getAlignment()->setWrapText(true)->setVertical('top');
		$aide->freezePane('A2');

		$listes = $classeur->createSheet()->setTitle('Listes');
		$c = 0;
		foreach (self::listes($db, $user) as $champ => list($titre, $valeurs, $precision, $precisions)) {
			$lettre = Coordinate::stringFromColumnIndex(++$c);
			self::colonne($listes, $lettre, $titre, $valeurs);
			if ($valeurs) {
				$choix = new DataValidation();
				$choix->setType(DataValidation::TYPE_LIST)->setAllowBlank(true)->setShowDropDown(true)->setShowErrorMessage(false)
					->setFormula1('Listes!$' . $lettre . '$2:$' . $lettre . '$' . (count($valeurs) + 1));
				$fiches->setDataValidation($lettres[$champ] . '2:' . $lettres[$champ] . self::LIGNES, $choix);
			}
			if ($precision !== '') {
				self::colonne($listes, Coordinate::stringFromColumnIndex(++$c), $precision, $precisions);
			}
		}
		$listes->freezePane('A2');
		$classeur->setActiveSheetIndex(0);
		return $classeur;
	}

	/** Valeurs acceptées par l'import, limitées au site de l'utilisateur s'il n'a pas l'accès global. Matadi d'abord : l'import est fait pour lui. */
	private static function listes(PDO $db, $user): array
	{
		$filtre = $user->HasGlobalAccess() ? '' : ' AND s.code_site = ' . $db->quote((string)$user->site_id);
		$lire = function ($sql) use ($db) {
			$lignes = $db->query($sql)->fetchAll(PDO::FETCH_NUM);
			return [array_map('trim', array_column($lignes, 0)), array_map('trim', array_column($lignes, 1))];
		};
		list($cvs, $cvs_sites) = $lire("SELECT c.libelle, s.intitule_site FROM t_param_cvs c JOIN t_param_site_production s ON s.code_site = c.id_site WHERE COALESCE(c.annule,0) = 0$filtre ORDER BY s.intitule_site DESC, c.libelle");
		list($quartiers, $q_sites) = $lire("SELECT DISTINCT q.libelle, s.intitule_site FROM t_param_site_production s
			JOIN t_param_adresse_entity v ON v.parent_id = s.province_id
			JOIN t_param_adresse_entity c ON c.parent_id = v.code
			JOIN t_param_adresse_entity q ON q.parent_id = c.code
			WHERE q.libelle <> ''$filtre ORDER BY s.intitule_site DESC, q.libelle");
		$tarifs = [];
		foreach ($db->query('SELECT code, libelle FROM t_param_tarif WHERE COALESCE(annule,0) = 0 ORDER BY code')->fetchAll(PDO::FETCH_NUM) as $t) {
			$n = substr($t[0], 1, 2); // même lecture que l'import
			$tarifs[$n] = trim(preg_replace('/\s*(-\s*(mono|tri)\s*)?\(\d+\)\s*$/i', '', $t[1]));
		}
		list($marques) = $lire('SELECT DISTINCT libelle, code FROM t_param_marque_compteur WHERE COALESCE(annule,0) = 0 ORDER BY libelle');
		list($societes) = $lire('SELECT denomination, ref_organisme FROM t_param_organisme ORDER BY denomination');
		return [
			'cvs' => ['CVS', $cvs, 'Site du CVS', $cvs_sites],
			'quartier' => ['Quartier', $quartiers, 'Site du quartier', $q_sites],
			'tarif' => ['Tarif', array_map('strval', array_keys($tarifs)), 'Nom du tarif', array_values($tarifs)],
			'statut_occupant' => ["Statut de l'occupant", ['Propriétaire', 'Gérant', 'Locataire'], '', []],
			'refus' => ['Refus', ['Refus', 'Incapacité technique'], '', []],
			'marque' => ['Marque', $marques, '', []],
			'societe' => ['Société', $societes, '', []],
		];
	}

	private static function colonne($feuille, $lettre, $titre, array $valeurs): void
	{
		$feuille->setCellValue($lettre . '1', $titre);
		self::entete($feuille, $lettre . '1', '1E293B');
		foreach ($valeurs as $i => $v) {
			$feuille->setCellValueExplicit($lettre . ($i + 2), $v, 's');
		}
		$feuille->getColumnDimension($lettre)->setWidth(28);
	}

	private static function entete($feuille, $cellules, $couleur): void
	{
		$style = $feuille->getStyle($cellules);
		$style->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
		$style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($couleur);
		$style->getAlignment()->setWrapText(true)->setVertical('center');
	}
}
