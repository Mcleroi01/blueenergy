<?php

/**
 * Composants d'interface du portail (styles : assets/css/portail.css).
 * Chaque méthode renvoie du HTML ; les textes reçus sont échappés ici.
 *
 *   echo Ui::entete('Utilisateurs', '248 comptes');
 *   echo Ui::indicateur('Installations', 1250, 'plug', [3, 8, 5], 'Pic : 8 le 12 mai');
 *   echo Ui::badge('En place', 'success');
 *   echo Ui::vide('Aucun résultat', 'Modifiez la période.');
 */
class Ui
{
	public static function e($texte)
	{
		return htmlspecialchars((string)$texte, ENT_QUOTES, 'UTF-8');
	}

	public static function nombre($n)
	{
		return number_format((float)$n, 0, ',', "\u{202F}");
	}

	public static function icone($nom)
	{
		return '<i class="fas fa-' . self::e($nom) . '" aria-hidden="true"></i>';
	}

	/** Titre de page. $actions : HTML déjà prêt (boutons). */
	public static function entete($titre, $sous_titre = '', $actions = '')
	{
		return '<div class="page-header"><div><h1>' . self::e($titre) . '</h1>'
			. ($sous_titre !== '' ? '<p>' . self::e($sous_titre) . '</p>' : '')
			. '</div>' . $actions . '</div>';
	}

	/** Icône bleue sur fond pâle. */
	public static function pastille($icone)
	{
		return '<span class="pt-pastille">' . self::icone($icone) . '</span>';
	}

	/**
	 * Chiffre clé, avec mini-graphique ($serie : valeurs par jour) et une note facultatifs.
	 * $avant : valeur de la période précédente, pour l'évolution ; $lien : liste à ouvrir.
	 */
	public static function indicateur($libelle, $valeur, $icone, $serie = [], $note = '', $avant = 0, $lien = '')
	{
		$evolution = '';
		if ($avant > 0) {
			$pct = round(100 * ($valeur - $avant) / $avant);
			$evolution = '<span class="pt-evolution ' . ($pct < 0 ? 'est-baisse' : 'est-hausse') . '" title="Période précédente : ' . self::nombre($avant) . '"><b>'
				. ($pct < 0 ? '−' : '+') . self::nombre(abs($pct)) . ' %</b> / période préc.</span>';
		}
		$balise = $lien !== '' ? 'a' : 'div';
		return '<' . $balise . ' class="pt-indicateur"' . ($lien !== '' ? ' href="' . self::e($lien) . '"' : '') . '>'
			. '<div class="pt-indicateur__tete">' . self::pastille($icone) . '<span>' . self::e($libelle) . '</span>' . ($lien !== '' ? self::icone('chevron-right') : '') . '</div>'
			. '<div class="pt-indicateur__corps"><span class="pt-indicateur__valeur">' . self::nombre($valeur) . '</span>' . self::barres($serie) . '</div>'
			. '<div class="pt-indicateur__note"><span>' . self::e($note) . '</span>' . $evolution . '</div></' . $balise . '>';
	}

	/** Bouton rond du bandeau bleu : une action fréquente. */
	public static function action($libelle, $icone, $lien)
	{
		return '<a class="pt-action" href="' . self::e($lien) . '"><span>' . self::icone($icone) . '</span>' . self::e($libelle) . '</a>';
	}

	/** Mini-graphique en barres : la série est regroupée en 16 barres au plus. */
	private static function barres($serie)
	{
		$groupes = $serie ? array_map('array_sum', array_chunk($serie, (int)ceil(count($serie) / 16))) : [];
		$max = $groupes ? max($groupes) : 0;
		if ($max <= 0) {
			return '';
		}
		$html = '';
		foreach ($groupes as $v) {
			$html .= '<i style="height:' . max(6, round(100 * $v / $max)) . '%"></i>';
		}
		return '<span class="pt-barres" aria-hidden="true">' . $html . '</span>';
	}

	/** Nom de personne précédé de ses initiales. */
	public static function personne($nom)
	{
		return '<span class="pt-personne"><span class="pt-initiales" aria-hidden="true">'
			. self::e(self::initiales($nom)) . '</span><span>' . self::e($nom) . '</span></span>';
	}

	/** $ton : danger ou warning (à traiter), success (fait), info ou secondary (simple information, en gris). */
	public static function badge($texte, $ton = 'secondary')
	{
		return '<span class="badge badge-' . self::e($ton) . '">' . self::e($texte) . '</span>';
	}

	/** Nombre suivi d'une barre proportionnelle à $max (cellule de tableau). */
	public static function mesure($valeur, $max)
	{
		$pct = $max > 0 ? round(100 * $valeur / $max, 1) : 0;
		return '<div class="pt-mesure"><span class="pt-mesure__nombre">' . self::nombre($valeur) . '</span>'
			. '<span class="pt-mesure__piste" aria-hidden="true">'
			. ($pct > 0 ? '<span class="pt-mesure__barre" style="width:' . max($pct, 1) . '%"></span>' : '')
			. '</span></div>';
	}

	/** Message affiché quand une liste est vide. */
	public static function vide($titre, $texte = '', $icone = 'search')
	{
		return '<div class="pt-vide">' . self::icone($icone) . '<strong>' . self::e($titre) . '</strong>'
			. ($texte !== '' ? '<p>' . self::e($texte) . '</p>' : '') . '</div>';
	}

	/** Contenu gris animé, montré pendant un chargement : 'cartes', 'courbe', 'recents' ou 'tableau'. */
	public static function squelette($forme)
	{
		$os = fn($l, $h = 14) => '<span class="pt-os" style="width:' . $l . ';height:' . $h . 'px"></span>';
		$ligne = '<div class="pt-os-ligne"><span class="pt-os est-carre"></span><div>' . $os('65%') . $os('40%', 11) . '</div>' . $os('74px', 24) . '</div>';
		$formes = [
			'cartes' => '<div class="pt-grille">' . str_repeat('<div class="pt-indicateur"><div class="pt-os-ligne"><span class="pt-os est-carre"></span><div>' . $os('60%') . '</div></div>' . $os('45%', 34) . $os('80%', 12) . '</div>', 4) . '</div>',
			'courbe' => '<div class="card pt-os-bloc">' . $os('190px', 18) . $os('100%', 220) . '</div>',
			'recents' => '<div class="pt-recents">' . str_repeat('<section><div class="pt-recents__tete">' . $os('45%') . '</div><ul>' . str_repeat("<li>$ligne</li>", 4) . '</ul></section>', 3) . '</div>',
			'tableau' => '<div class="card pt-os-bloc">' . $os('190px', 18) . str_repeat($os('100%', 30), 6) . '</div>',
		];
		return '<div class="pt-squelette" aria-hidden="true">' . $formes[$forme] . '</div>';
	}

	public static function initiales($nom)
	{
		$mots = preg_split('/[\s\-_.]+/u', trim((string)$nom), -1, PREG_SPLIT_NO_EMPTY);
		$i = '';
		foreach (array_slice($mots, 0, 2) as $m) {
			$i .= mb_substr($m, 0, 1);
		}
		return mb_strtoupper($i);
	}
}
