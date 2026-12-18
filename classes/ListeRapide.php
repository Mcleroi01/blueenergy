<?php

use Symfony\Component\Cache\Adapter\FilesystemAdapter;

/**
 * Pagination des grands journaux (identifications, installations, contrôles).
 *
 * 1. on cherche seulement les numéros des fiches de la page ;
 * 2. on va lire le détail de ces seules fiches.
 *
 * Une recherche n'est exécutée qu'une fois : elle donne la page et le total.
 *
 * Description attendue ($liste) :
 *   table   table parcourue
 *   cle     clé primaire, avec sa table
 *   liens   jointures sans lesquelles une fiche n'est pas affichable
 *   details jointures d'affichage ou de filtre (LEFT JOIN), alias => jointure,
 *           une jointure étant placée après celles dont elle dépend
 *   champs  colonnes affichées
 *   ordre   tri, sans « ORDER BY »
 */
class ListeRapide
{
	/** Durée de vie des totaux, et des résultats de recherche pour les pages 2 et suivantes */
	const DUREE = 60;
	/** Nombre de résultats d'une recherche gardés d'une page à l'autre */
	const MAX_GARDES = 500;

	private static $memoire = [];
	private static $cache = null;

	/** Page d'un journal sans texte cherché. @return PDOStatement */
	public static function page(PDO $db, array $liste, $ou, array $valeurs, $debut, $nombre)
	{
		$sql = self::selection($liste, $ou) . ' ORDER BY ' . $liste['ordre'] . ' LIMIT ' . max(0, (int)$debut) . ', ' . max(1, (int)$nombre);
		return self::details($db, $liste, self::lire($db, $sql, $valeurs)->fetchAll(PDO::FETCH_COLUMN));
	}

	/** Nombre de fiches d'un journal sans texte cherché. */
	public static function total(PDO $db, array $liste, $ou, array $valeurs)
	{
		$sql = self::selection($liste, $ou, 'COUNT(*)');
		return (int)self::garder([$sql, $valeurs], function () use ($db, $sql, $valeurs) {
			return (int)self::lire($db, $sql, $valeurs)->fetchColumn();
		});
	}

	/** Page d'une recherche. @return PDOStatement */
	public static function pageRecherche(PDO $db, array $liste, $ou, array $valeurs, $debut, $nombre)
	{
		$debut = max(0, (int)$debut);
		$nombre = max(1, (int)$nombre);
		$trouves = self::chercher($db, $liste, $ou, $valeurs, $debut > 0);
		if ($debut + $nombre > count($trouves['cles']) && count($trouves['cles']) < $trouves['total']) {
			$trouves = self::chercher($db, $liste, $ou, $valeurs, false);
		}
		return self::details($db, $liste, array_slice($trouves['cles'], $debut, $nombre));
	}

	/** Total d'une recherche : réutilise le résultat de pageRecherche(). */
	public static function totalRecherche(PDO $db, array $liste, $ou, array $valeurs)
	{
		return self::chercher($db, $liste, $ou, $valeurs, true)['total'];
	}

	/** Condition « la date est entre ces deux jours inclus », qui laisse MySQL utiliser l'index. */
	public static function entreDates($colonne)
	{
		return "($colonne >= :du AND $colonne < DATE_ADD(:au, INTERVAL 1 DAY))";
	}

	/**
	 * Condition de recherche sur plusieurs champs.
	 * $champs    expressions comparées directement
	 * $libelles  colonne de code => [table, code, libellé] : le texte est cherché une
	 *            seule fois dans la petite table, pas à chaque fiche
	 * $dates     expression => format ; ignorées si le texte ne peut pas être une date
	 */
	public static function contient($texte, array $champs, array $libelles, array $dates)
	{
		$ou = [];
		foreach ($champs as $c) {
			$ou[] = "$c LIKE :search_term";
		}
		foreach ($libelles as $colonne => [$table, $code, $libelle]) {
			$ou[] = "$colonne IN (SELECT $code FROM $table WHERE $libelle LIKE :search_term)";
		}
		if (preg_match('~^[0-9/: %_]*$~', (string)$texte)) {
			foreach ($dates as $colonne => $format) {
				$ou[] = "DATE_FORMAT($colonne,'$format') LIKE :search_term";
			}
		}
		return '(' . implode(' OR ', $ou) . ')';
	}

	private static function chercher(PDO $db, array $liste, $ou, array $valeurs, $accepteCache)
	{
		$sql = self::selection($liste, $ou) . ' ORDER BY ' . $liste['ordre'];
		$id = self::empreinte([$sql, $valeurs]);
		if (isset(self::$memoire[$id]) && ($accepteCache || self::$memoire[$id]['complet'])) {
			return self::$memoire[$id];
		}
		if ($accepteCache) {
			$garde = self::cache()->getItem($id);
			if ($garde->isHit()) {
				return self::$memoire[$id] = $garde->get();
			}
		}
		$cles = self::lire($db, $sql, $valeurs)->fetchAll(PDO::FETCH_COLUMN);
		$total = count($cles);
		$item = self::cache()->getItem($id);
		$item->set(['cles' => array_slice($cles, 0, self::MAX_GARDES), 'total' => $total, 'complet' => $total <= self::MAX_GARDES]);
		self::cache()->save($item->expiresAfter(self::DUREE));
		return self::$memoire[$id] = ['cles' => $cles, 'total' => $total, 'complet' => true];
	}

	private static function selection(array $liste, $ou, $quoi = null)
	{
		// Les libellés ne sont joints que si un filtre porte dessus. On remonte la liste :
		// une jointure peut en demander une autre, placée avant elle (commune → adresse).
		$details = '';
		foreach (array_reverse($liste['details']) as $alias => $jointure) {
			if (preg_match('/\b' . preg_quote($alias, '/') . '\./', $ou . $details)) {
				$details = ' ' . $jointure . $details;
			}
		}
		return 'SELECT STRAIGHT_JOIN ' . ($quoi ?? $liste['cle']) . ' FROM ' . $liste['table'] . ' ' . $liste['liens'] . $details . ' WHERE ' . $ou;
	}

	private static function details(PDO $db, array $liste, array $cles)
	{
		if (!$cles) {
			return $db->query('SELECT 1 FROM DUAL WHERE 1=0');
		}
		$marques = implode(',', array_fill(0, count($cles), '?'));
		$sql = 'SELECT STRAIGHT_JOIN ' . $liste['champs'] . ' FROM ' . $liste['table'] . ' ' . $liste['liens'] . ' ' . implode(' ', $liste['details'])
			. " WHERE {$liste['cle']} IN ($marques) ORDER BY FIELD({$liste['cle']}, $marques)";
		return self::lire($db, $sql, array_merge($cles, $cles));
	}

	private static function lire(PDO $db, $sql, array $valeurs)
	{
		$stmt = $db->prepare($sql);
		$stmt->execute($valeurs);
		return $stmt;
	}

	/** Garde un résultat DUREE secondes. La clé contient la requête entière, donc aussi la restriction propre à l'utilisateur. */
	public static function garder(array $de, callable $calcul)
	{
		return self::cache()->get(self::empreinte($de), function ($item) use ($calcul) {
			$item->expiresAfter(self::DUREE);
			return $calcul();
		});
	}

	private static function empreinte(array $de)
	{
		return hash('sha256', serialize([$_ENV['DATABASE_NAME'] ?? '', $de]));
	}

	private static function cache()
	{
		return self::$cache ?? (self::$cache = new FilesystemAdapter('listes', self::DUREE));
	}
}
