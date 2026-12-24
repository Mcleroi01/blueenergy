/* Import des fiches papier : vérifier le fichier, montrer ce qui sera créé, puis enregistrer. */
(function ($) {
	'use strict';
	var url = 'controller_import.php', envoye = null, donnees = null, filtre = '', visibles = 50;
	var ETATS = {
		installation: ['Installation', 'success'],
		identification: ['Sans compteur', 'info'],
		deja: ['Déjà enregistrée', 'secondary'],
		ignoree: ['Non importée', 'secondary'],
		erreur: ['À corriger', 'danger']
	};

	function e(t) { return $('<i>').text(t == null ? '' : t).html(); }
	function nb(n) { return String(n).replace(/\B(?=(\d{3})+$)/g, '\u202f'); }
	function pluriel(n, un, des) { return nb(n) + ' ' + (n > 1 ? des : un); }
	function jour(d) { return d ? d.split('-').reverse().join('/') : ''; }

	function envoyer(etape, options) {
		var f = new FormData();
		f.append('view', 'import-fiches');
		f.append('etape', etape);
		f.append('file', envoye);
		$.each(options || {}, function (k, v) { f.append(k, v); });
		return $.ajax({ url: url, type: 'POST', data: f, contentType: false, processData: false, dataType: 'json' });
	}

	function echec(xhr) {
		var r = xhr.responseJSON;
		if (r && r.reconnect) { location.href = 'login.php'; return; }
		$('#apercu').html('<div class="alert alert-danger" role="alert">' + e(r && r.message || "Le serveur n'a pas répondu. Vérifiez la connexion, puis réessayez.") + '</div>');
	}

	function attente(texte) {
		$('#apercu').html('<div class="card"><div class="card-body pt-import__attente" role="status"><span class="spinner-border spinner-border-sm"></span>' + e(texte) + '</div></div>');
	}

	function lignes() {
		var liste = donnees.lignes.filter(function (l) {
			return !filtre || (filtre === 'alerte' ? l.alertes.length && l.action !== 'erreur' && l.action !== 'deja' : l.action === filtre);
		});
		var html = liste.slice(0, visibles).map(function (l) {
			var etat = ETATS[l.action];
			return '<tr><td>' + l.ligne + '</td><td><span class="badge badge-' + etat[1] + '">' + etat[0] + '</span></td><td>' + e(l.client) + '</td><td>' + e(l.compteur || '—') + '</td><td>' + e(l.pa) + '</td><td>' + e(l.adresse) + '</td><td>' + jour(l.date) + '</td><td>' + e(l.erreurs.concat(l.action === 'deja' ? [] : l.alertes).join(' ; ')) + '</td></tr>';
		}).join('');
		$('#lignes').html(html || '<tr><td colspan="8">Aucune ligne.</td></tr>');
		$('#suite').toggle(liste.length > visibles).text('Afficher plus (' + nb(liste.length - visibles) + ' lignes)');
	}

	function afficher(d, fini) {
		donnees = d;
		visibles = 50;
		var n = d.nombres, alertes = d.lignes.filter(function (l) { return l.alertes.length && l.action !== 'erreur' && l.action !== 'deja'; }).length;
		filtre = n.erreur ? 'erreur' : '';
		var carte = function (titre, valeur, note) {
			return '<div class="pt-indicateur"><div class="pt-indicateur__tete"><span>' + titre + '</span></div><div class="pt-indicateur__corps"><span class="pt-indicateur__valeur">' + nb(valeur) + '</span></div><div class="pt-indicateur__note"><span>' + note + '</span></div></div>';
		};
		var html = '';
		if (fini) {
			html += '<div class="alert alert-success" role="status">' + (d.faits ? pluriel(d.faits, 'fiche enregistrée', 'fiches enregistrées') + '. ' : 'Aucune nouvelle fiche à enregistrer. ')
				+ '<a href="lst_install.php">Voir les installations</a> · <a href="lst_identifs.php">Voir les identifications</a>'
				+ (d.id_import ? ' · <a href="audit_imports.php?id=' + e(d.id_import) + '">Journal de cet import</a>' : '') + '</div>';
		}
		html += '<div class="pt-import__chiffres">'
			+ carte('Installations', n.installation, fini ? 'créées avec leur compteur' : 'à créer avec leur compteur')
			+ carte('Sans compteur', n.identification, fini ? 'identifications créées' : 'à créer comme identifications')
			+ carte('Déjà enregistrées', n.deja, 'laissées telles quelles')
			+ carte('À corriger', n.erreur, 'non importées') + '</div>';

		if (!fini && d.avenues.length) {
			html += '<details class="card pt-import__avenues"><summary class="card-body">' + pluriel(d.avenues.length, 'avenue sera ajoutée', 'avenues seront ajoutées') + ' aux paramètres' + (d.avenues.some(function (a) { return a.proche; }) ? ' — certaines se ressemblent' : '') + '</summary><div class="card-body"><ul>'
				+ d.avenues.map(function (a) { return '<li><b>' + e(a.nom) + '</b> <span>' + pluriel(a.fiches, 'fiche', 'fiches') + '</span>' + (a.proche ? ' <span class="badge badge-warning">ressemble à ' + e(a.proche) + '</span>' : '') + '</li>'; }).join('') + '</ul></div></details>';
		}
		if (!fini) {
			html += '<div class="card"><div class="card-body pt-import__valider">';
			if (n.installation + n.identification) {
				html += (n.identification ? '<label><input type="checkbox" id="sans_compteur" checked> Importer aussi les ' + nb(n.identification) + ' fiches sans compteur</label>' : '')
					+ '<button type="button" class="btn btn-primary" id="enregistrer"></button>';
			} else {
				html += '<span>Aucune nouvelle fiche à enregistrer dans ce fichier.</span>';
			}
			html += '</div></div>';
		}
		var bouton = function (cle, texte, nombre) {
			return nombre ? '<button type="button" class="btn btn-sm btn-secondary" data-filtre="' + cle + '" aria-pressed="' + (filtre === cle) + '">' + texte + ' (' + nb(nombre) + ')</button>' : '';
		};
		html += '<div class="card"><div class="card-body"><div class="pt-import__filtres">' + bouton('', 'Toutes', d.lignes.length) + bouton('erreur', 'À corriger', n.erreur) + bouton('alerte', 'À vérifier', alertes)
			+ bouton('installation', 'Installations', n.installation) + bouton('identification', 'Sans compteur', n.identification) + bouton('deja', 'Déjà enregistrées', n.deja) + '</div>'
			+ '<div class="table-responsive"><table class="table"><thead><tr><th>Ligne</th><th>Résultat</th><th>Client</th><th>Compteur</th><th>PA</th><th>Adresse</th><th>Date</th><th>Remarque</th></tr></thead><tbody id="lignes"></tbody></table></div>'
			+ '<button type="button" class="btn btn-secondary" id="suite"></button></div></div>';
		$('#apercu').html(html);
		compter();
		lignes();
	}

	function compter() {
		var n = donnees.nombres, total = n.installation + ($('#sans_compteur').is(':checked') ? n.identification : 0);
		$('#enregistrer').text('Enregistrer ' + pluriel(total, 'fiche', 'fiches')).prop('disabled', !total);
	}

	$('#import').on('submit', function (ev) {
		ev.preventDefault();
		envoye = $('#fichier')[0].files[0];
		if (!envoye) { return; }
		var bouton = $(this).find('[type=submit]').prop('disabled', true);
		attente('Lecture du fichier…');
		envoyer('analyser').done(function (d) { afficher(d, false); }).fail(echec).always(function () { bouton.prop('disabled', false); });
	});
	$('#fichier').on('change', function () { $('#apercu').empty(); });

	$('#apercu').on('change', '#sans_compteur', compter)
		.on('click', '#suite', function () { visibles += 200; lignes(); })
		.on('click', '[data-filtre]', function () {
			filtre = $(this).data('filtre');
			visibles = 50;
			$('[data-filtre]').attr('aria-pressed', 'false');
			$(this).attr('aria-pressed', 'true');
			lignes();
		})
		.on('click', '#enregistrer', function () {
			var sans = $('#sans_compteur').is(':checked') ? '1' : '0', bouton = $('#import [type=submit]').prop('disabled', true);
			attente('Enregistrement des fiches… Gardez cette page ouverte.');
			envoyer('enregistrer', { sans_compteur: sans }).done(function (d) { afficher(d, true); }).fail(echec).always(function () { bouton.prop('disabled', false); });
		});
})(jQuery);
