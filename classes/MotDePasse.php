<?php

/**
 * Mots de passe : stockage haché et vérification.
 *
 * Les comptes existants peuvent encore avoir un mot de passe en clair : ils restent
 * utilisables et sont hachés à la connexion suivante (ou par le script
 * db/migrations/2026_12_16_hacher_mots_de_passe.php).
 */
class MotDePasse
{
	const PAR_DEFAUT = '12345';
	const LONGUEUR_MIN = 8;

	private static $colonneAssezLarge = null;

	public static function estHache($stocke)
	{
		return password_get_info((string)$stocke)['algo'] !== null;
	}

	public static function verifier($saisi, $stocke)
	{
		$saisi = (string)$saisi;
		$stocke = (string)$stocke;
		if ($saisi === '' || $stocke === '') return false;

		// Les anciens mots de passe étaient enregistrés après strip_tags().
		foreach (array_unique([$saisi, strip_tags((string)$saisi)]) as $essai) {
			if ($essai === '') continue;
			$ok = self::estHache($stocke) ? password_verify($essai, $stocke) : hash_equals($stocke, $essai);
			if ($ok) return true;
		}
		return false;
	}

	/**
	 * Valeur à enregistrer en base. Tant que la colonne n'a pas été élargie
	 * (migration 2026_12_16_mot_de_passe.sql), un hachage serait tronqué et
	 * bloquerait le compte : on garde alors l'ancien format.
	 */
	public static function pourStockage($conn, $clair)
	{
		return self::hachagePossible($conn) ? password_hash((string)$clair, PASSWORD_DEFAULT) : strip_tags((string)$clair);
	}

	public static function hachagePossible($conn)
	{
		if (self::$colonneAssezLarge === null) {
			$stmt = $conn->query("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='t_utilisateurs' AND COLUMN_NAME='mot_de_passe'");
			self::$colonneAssezLarge = $stmt && (int)$stmt->fetchColumn() >= 255;
		}
		return self::$colonneAssezLarge;
	}

	/** Message d'erreur si le nouveau mot de passe est refusé, null s'il est accepté. */
	public static function refus($nouveau)
	{
		if (mb_strlen((string)$nouveau) < self::LONGUEUR_MIN) {
			return 'Le nouveau mot de passe doit contenir au moins ' . self::LONGUEUR_MIN . ' caractères';
		}
		if (strpos((string)$nouveau, self::PAR_DEFAUT) === 0) {
			return 'Ce mot de passe est trop simple : ne commencez pas par ' . self::PAR_DEFAUT;
		}
		return null;
	}
}
