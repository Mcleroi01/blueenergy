<?php

/**
 * Les listes envoient leurs filtres sous la forme colonne='valeur' et ces textes
 * sont collés dans les requêtes. Seule cette forme exacte est acceptée ici ;
 * tout le reste est écarté.
 */
class FiltreSql
{
	const CONDITION = "[A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)?='[\p{L}\p{N} _.-]*'";

	/** @return string[] les seuls filtres valides */
	public static function nettoyer($filtres)
	{
		if (!is_array($filtres)) {
			$filtres = explode(',', (string)$filtres);
		}
		$valides = [];
		foreach ($filtres as $f) {
			if (!is_string($f)) continue;
			$f = trim($f);
			// TATAPPROVE, TATDRAFT… : mots-clés traduits en SQL par le contrôleur
			if (preg_match('/^TAT[A-Z]+$/D', $f) || preg_match('/^' . self::CONDITION . '$/uD', $f)) {
				$valides[] = $f;
			}
		}
		return $valides;
	}

	/** Filtre déjà assemblé par une page : « and (a='1' Or a='2') and (b='3') ». */
	public static function estAssembleValide($filtre)
	{
		$filtre = (string)$filtre;
		if (trim($filtre) === '') return true;
		$c = '\(?' . self::CONDITION . '\)?';
		return preg_match('/^(?:\s*and\s*\(\s*' . $c . '(?:\s+(?:or|and)\s+' . $c . ')*\s*\))+\s*$/iuD', $filtre) === 1;
	}
}
