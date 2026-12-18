<?php
/** Blocs de l'accueil, demandés un par un par portail.js. Inclus par accueil.php, qui a vérifié la connexion et les droits. */
if (!isset($dashview, $voir_chiffres) || !$voir_chiffres) {
	http_response_code(404);
	exit;
}

switch ($_GET['bloc']) {
	case 'chiffres':
		// Période précédente, pour l'évolution des cartes : le mois d'avant pour un mois entier, sinon la même durée.
		// Si la période est en cours, on compare le même nombre de jours écoulés.
		$jour = 86400;
		$ecoules = (int)round((strtotime(min($au, max($du, date('Y-m-d')))) - strtotime($du)) / $jour);
		$mois_entier = substr($du, 8, 2) === '01' && substr($au, 0, 10) === date('Y-m-t', strtotime($du));
		$duree = (int)round((strtotime($au) - strtotime($du)) / $jour) + 1;
		$avant_du = date('Y-m-d', strtotime($mois_entier ? '-1 month' : "-$duree days", strtotime($du)));
		$avant_au = $mois_entier && $ecoules + 1 >= $duree
			? date('Y-m-t', strtotime($avant_du))
			: min(date('Y-m-d', strtotime("+$ecoules days", strtotime($avant_du))), date('Y-m-d', strtotime('-1 day', strtotime($du))));
		$evolution = $lire('evolution', [$site, $du, $au, $avant_au], fn() => $dashview->EvolutionParJour($utilisateur, $site_lu, $du, $au, $avant_du, $avant_au)); ?>
	<div class="pt-grille">
		<?php foreach ($modules as $nom => [$icone, , $page]) {
			$serie = $evolution['series'][$nom];
			$pic = $serie ? max($serie) : 0;
			echo Ui::indicateur($nom, $evolution['totaux'][$nom], $icone, $serie, $pic > 0
				? 'Meilleur jour : ' . Ui::nombre($pic) . ' le ' . date('d/m', strtotime($evolution['jours'][array_search($pic, $serie)]))
				: 'Aucune activité', $evolution['avant'][$nom], $permis($page) ? $page : '');
		} ?>
	</div>

	<section class="card">
		<div class="pt-carte-tete">
			<h2>Activité par jour</h2>
			<div class="pt-legende" id="legende" role="group" aria-label="Courbe mise en avant">
				<?php foreach (array_keys($modules) as $i => $nom) { ?>
					<button type="button" data-serie="<?php echo Ui::e($nom); ?>" aria-pressed="<?php echo $i ? 'false' : 'true'; ?>"><?php echo Ui::e($nom); ?></button>
				<?php } ?>
			</div>
		</div>
		<?php if (array_sum(array_map('array_sum', $evolution['series'])) === 0) {
			echo Ui::vide('Aucune activité sur cette période', 'Choisissez d\'autres dates ou un autre site pour voir les chiffres.', 'chart-bar');
		} else { ?>
			<div class="pt-courbe" id="courbe" data-courbe="<?php echo Ui::e(json_encode(['jours' => $evolution['jours'], 'series' => $evolution['series']])); ?>" role="img" aria-label="Nombre d'opérations par jour et par type"></div>
		<?php } ?>
	</section>
	<?php break;

	case 'recents': ?>
	<?php $journaux = array_filter([
		['Identification', 'Identifications', 'id-card', 'lst_identifs.php'],
		['Installation', 'Installations', 'plug', 'lst_install.php'],
		['CLS_Controle', 'Contrôles', 'clipboard-check', 'lst_control.php'],
	], fn($j) => $permis($j[3]));
	if ($journaux) { ?>
		<h2 class="pt-section">Activité récente</h2>
		<div class="pt-recents">
			<?php foreach ($journaux as [$classe, $titre, $icone, $page]) {
				$fiches = $lire('recentes', [$classe], fn() => $dashview->DernieresFiches($classe, $utilisateur)); ?>
				<section>
					<a class="pt-recents__tete" href="<?php echo $page; ?>"><?php echo Ui::icone($icone); ?><span><?php echo $titre; ?></span><?php echo Ui::icone('chevron-right'); ?></a>
					<ul>
						<?php foreach ($fiches as [$nom, $detail, $etat, $ton, $compteur]) { ?>
							<li>
								<span class="pt-initiales" aria-hidden="true"><?php echo Ui::e(Ui::initiales($nom)); ?></span>
								<a href="<?php echo $page, '?q=', rawurlencode($compteur ?: $nom); ?>"><b><?php echo Ui::e($nom); ?></b><small><?php echo Ui::e($detail); ?></small></a>
								<?php echo Ui::badge($etat, $ton); ?>
							</li>
						<?php }
						if (!$fiches) { ?><li class="est-vide">Aucune fiche pour le moment</li><?php } ?>
					</ul>
				</section>
			<?php } ?>
		</div>
	<?php } ?>
	<?php break;

	case 'synthese':
		$synthese = $lire('synthese', [$site, $du, $au], fn() => $dashview->SyntheseCvs($utilisateur, $site_lu, $du, $au));
		// Chaque colonne a sa propre échelle : les contrôles écraseraient les deux autres.
		foreach (['nbre_identification', 'nbre_installation', 'nbre_controle'] as $col) {
			$max_cvs[$col] = max(0, ...array_column($synthese, $col));
		} ?>
	<section class="card">
		<div class="pt-carte-tete">
			<div>
				<h2>Synthèse par CVS</h2>
				<p id="cvsCompte"><?php echo count($synthese); ?> CVS</p>
			</div>
			<input type="search" class="form-control" id="cvsSearchInput" placeholder="Rechercher un CVS" aria-label="Rechercher un CVS">
		</div>
		<div class="card-body">
			<table class="table table-hover" id="cvsTable">
				<thead>
					<tr>
						<th>CVS</th>
						<?php foreach ($modules as $nom => [$icone, $col]) {
							if ($col) { ?>
								<th><?php echo Ui::icone($icone), ' ', Ui::e($nom); ?></th>
						<?php }
						} ?>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($synthese as $c) { ?>
						<tr>
							<td class="font-medium"><?php echo Ui::e($c['CVS']); ?></td>
							<?php foreach ($modules as [, $col]) {
								if ($col) { ?>
									<td><?php echo Ui::mesure($c[$col], $max_cvs[$col]); ?></td>
							<?php }
							} ?>
						</tr>
					<?php } ?>
				</tbody>
			</table>
			<div id="cvsVide" hidden><?php echo Ui::vide('Aucun CVS ne porte ce nom'); ?></div>
		</div>
	</section>
	<?php break;
}
