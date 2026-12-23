/* Comportements communs du portail. Chargé par layout_script.php sur toutes les pages. */
jQuery(function ($) {
	'use strict';

	/* Menu latéral sur petit écran */
	var $ouvrir = $('[data-menu="ouvrir"]');
	function menu(ouvert) {
		$('body').toggleClass('menu-ouvert', ouvert);
		$ouvrir.attr('aria-expanded', ouvert);
		(ouvert ? $('.pt-menu__fermer') : $ouvrir).trigger('focus');
	}
	$ouvrir.on('click', function () { menu(true); });
	$('[data-menu="fermer"]').on('click', function () { menu(false); });
	$(document).on('keydown', function (e) {
		if (e.key === 'Escape' && $('body').hasClass('menu-ouvert')) menu(false);
	});

	/* Menu latéral : mode complet ou icônes seules sur grand écran */
	var $racine = $('html'), $reduire = $('[data-menu="reduire"]');
	var bureau = window.matchMedia('(min-width: 992px)');
	function detailsCompact(reduit) {
		$('.pt-menu details').each(function () {
			if (reduit) {
				$(this).attr('data-menu-ouvert', this.open ? '1' : '0').prop('open', true);
			} else {
				var ouvert = $(this).attr('data-menu-ouvert');
				if (ouvert !== undefined) {
					this.open = ouvert === '1';
					$(this).removeAttr('data-menu-ouvert');
				}
			}
		});
	}
	function reduireMenu(reduit) {
		$racine.toggleClass('menu-reduit', reduit);
		if (bureau.matches) detailsCompact(reduit);
		$reduire.attr({
			'aria-expanded': !reduit,
			'aria-label': reduit ? 'Développer le menu' : 'Réduire le menu',
			'title': reduit ? 'Développer le menu' : 'Réduire le menu'
		}).find('i').toggleClass('fa-chevron-left', !reduit).toggleClass('fa-chevron-right', reduit);
		try { localStorage.setItem('menu-reduit', reduit ? '1' : '0'); } catch (e) {}
	}
	$reduire.on('click', function () { reduireMenu(!$racine.hasClass('menu-reduit')); });
	reduireMenu($racine.hasClass('menu-reduit'));
	function mediaMenu(e) {
		if (e.matches) detailsCompact($racine.hasClass('menu-reduit'));
		else detailsCompact(false);
	}
	if (bureau.addEventListener) bureau.addEventListener('change', mediaMenu);
	else bureau.addListener(mediaMenu);

	/* L'entrée active reste visible dans un menu long */
	var liste = $('.pt-menu__liste')[0], actif = $('.pt-menu__liste .est-actif')[0];
	if (liste && actif) {
		var ecart = actif.getBoundingClientRect().bottom - liste.getBoundingClientRect().bottom;
		if (ecart > 0) liste.scrollTop += ecart + 80;
	}

	function simple(t) { return t.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); }

	/* Ancien bouton flottant « + » : ramené dans l'en-tête, avec un libellé.
	   Le bloc est déplacé tel quel : ses identifiants et ses actions ne changent pas. */
	var $entete = $('.dashboard-content .page-header').first();
	$('.btn-group-fab').first().each(function () {
		if (!$entete.length) return;
		var $boutons = $(this).find('.btn');
		$boutons.each(function () {
			if ($(this).is('.btn-main') && !this.id && $boutons.length > 1) { this.hidden = true; return; }
			var importer = $(this).is('.import-csv');
			$(this).removeClass('btn-warning btn-primary').addClass(importer ? 'btn-secondary' : 'btn-primary')
				.removeAttr('title').append($('<span>').text(importer ? 'Importer' : 'Nouveau'));
		});
		$entete.append(this);
	});

	/* Icône de la page (celle du menu) dans le titre et dans les fenêtres */
	var icone = ($('.pt-menu .est-actif i').attr('class') || '').replace('fa-home', '');
	function pastille(classe) { return $('<span class="pt-pastille" aria-hidden="true">').append($('<i>').addClass(classe)); }
	if (/fa-/.test(icone)) {
		$entete.not(':has(.pt-pastille)').prepend(pastille(icone));
		$('.modal-header').not(':has(.pt-pastille)').prepend(pastille(icone));
	}

	/* Icônes des fiches et des menus d'actions, choisies d'après le libellé.
	   Les listes arrivent en AJAX : on complète à chaque ajout. Première règle qui convient. */
	var CHAMPS = [
		[/^(n° )?ticket|type de ticket/, 'ticket-alt'], [/^date/, 'calendar-alt'], [/compteur/, 'tachometer-alt'], [/^client|^nom/, 'user'],
		[/telephone|phone/, 'phone'], [/adresse/, 'map-marker-alt'], [/^cvs/, 'building'], [/^(numero )?pa$/, 'map-pin'],
		[/^equipe|organisme|societe/, 'briefcase'], [/installateur|controleur|identificateur|technicien|chef|agent/, 'id-badge'],
		[/appartement/, 'home'], [/statut|etat/, 'info-circle'], [/comment|observation|motif/, 'comment'], [/photo/, 'camera'], [/fraude/, 'exclamation-triangle'], [/type|tarif/, 'tag']
	];
	var ACTIONS = [
		[/supprimer|annuler|retirer/, 'trash-alt'], [/mot de passe/, 'key'], [/modifier|editer|changer|ajouter infos/, 'edit'], [/nouve|ajouter|creer/, 'plus'],
		[/voir|afficher|consulter|fiche/, 'eye'], [/export|telecharger|excel/, 'download'], [/approuver|valider|confirmer/, 'check'], [/site|adresse/, 'map-marker-alt'],
		[/assign|affect|dispatch/, 'share-square'], [/remplac/, 'exchange-alt'], [/droit/, 'lock'], [/imprimer/, 'print'], [/.*/, 'chevron-right']
	];
	function choisir(regles, texte) {
		for (var i = 0; i < regles.length; i++) if (regles[i][0].test(texte)) return 'fas fa-' + regles[i][1];
	}
	/* Accordéon des listes : la fiche fermée tient sur une ligne (compteur, client, CVS, date, état),
	   un clic montre le reste. Le contenu de la fiche n'est pas déplacé : les autres scripts le retrouvent. */
	var numero = 0;
	function plier(fiche) {
		var $f = $(fiche), $t = $f.children('.card-header'), $c = $f.children('.card-body');
		var $coche = $c.children('.custom-checkbox').has('[name="tbl-checkbox[]"]'); // dispatching : reste visible, fiche fermée
		if (!$t.length || !$c.length || $f.closest('.modal').length || $c.find('input, select, textarea').length !== $coche.length) return;
		$t.prepend($coche);
		var champs = [];
		$c.find('.text-dark').each(function () {
			var $v = $(this).next();
			champs.push([simple($(this).clone().children().remove().end().text().trim()), $v.clone().find('.badge').remove().end().text().trim().replace(/\s+/g, ' ')]);
		});
		function champ(regle) {
			for (var i = 0; i < champs.length; i++) if (regle.test(champs[i][0]) && champs[i][1] && champs[i][1] !== '-') return champs[i][1];
			return '';
		}
		function cellule(classe, haut, bas) {
			if (!haut) { haut = bas; bas = ''; }
			return $('<div>').addClass(classe).append($('<b>').text(haut || '—').attr('title', haut), $('<small>').text(bas).attr('title', bas));
		}
		var client = champ(/^client|^nom/), adresse = champ(/adresse/);
		// l'état : d'abord ce qui demande une attention ; sinon, le premier qui dit que tout va bien
		var $b = $f.find('.badge').not('.est-type'), vus = {};
		var $etats = $b.filter('.badge-danger, .badge-warning');
		if (!$etats.length) $etats = $b.filter(function () { return simple($(this).text()).trim() === 'brouillon'; });
		if (!$etats.length) $etats = $b.filter('.badge-success').first();
		var $etat = $('<div class="pt-resume__etat">');
		$etats.not($t.find('h4.badge')).each(function () { // h4.badge : déjà en tête de fiche
			var t = $(this).text().trim();
			if (!vus[t] && $etat.children().length < 2) $etat.append($('<span>').addClass(this.className).attr('data-vu', '').text(t));
			vus[t] = 1;
		});
		var $h = $t.find('h4').first();
		if ($h.length && !$h.clone().children().remove().end().text().trim() && !$h.is('.badge')) $h.addClass('est-vide');
		var id = 'fiche-' + (++numero);
		$c.attr('id', id);
		var $resume = $('<div class="pt-resume">').append(
			client ? cellule('', client, adresse) : cellule('', adresse, champ(/telephone/)),
			cellule('est-second', champ(/^cvs/), champ(/^(numero )?pa$/)),
			cellule('est-second', champ(/^date/).replace(/(\d\d:\d\d):\d\d$/, '$1'), champ(/^(installateur|controleur|identificateur|technicien)/)),
			$etat
		);
		var $menu = $t.children('.dropdown');
		if ($menu.length) $menu.before($resume); else $t.append($resume);
		$t.append($('<button type="button" class="pt-pli__bouton" aria-expanded="false">').attr({ 'aria-controls': id, 'aria-label': 'Voir le détail' }).append('<i class="fas fa-chevron-down" aria-hidden="true"></i>'));
		$f.addClass('pt-pli');
	}
	$(document).on('click', '.pt-pli > .card-header', function (e) {
		if ($(e.target).closest('.dropdown, a, input, label').length || String(window.getSelection())) return;
		var ouvert = $(this).parent().toggleClass('est-ouvert').hasClass('est-ouvert');
		$(this).children('.pt-pli__bouton').attr({ 'aria-expanded': ouvert, 'aria-label': ouvert ? 'Masquer le détail' : 'Voir le détail' });
	});
	function decorer() {
		var nouvelles = [];
		$('.control-row, .client-row').not('[data-icones]').attr('data-icones', '').each(function () {
			var $t = $(this).children('.card-header');
			$t.prepend(pastille(/^\s*client/i.test($t.text()) ? 'fas fa-user' : 'fas fa-tachometer-alt'));
			$(this).children('.card-body').find('.text-dark').each(function () {
				var t = this.firstChild && this.firstChild.nodeType === 3 ? simple(this.firstChild.nodeValue.trim()) : '';
				var c = t && t.length < 40 && choisir(CHAMPS, t);
				if (!c) return;
				this.firstChild.nodeValue = this.firstChild.nodeValue.replace(/^\s+/, '');
				$(this).prepend($('<i class="pt-champ-icone" aria-hidden="true">').addClass(c));
			});
			nouvelles.push(this);
		});
		$('.badge').not('[data-vu]').attr('data-vu', '').each(function () {
			var t = simple($(this).text().trim());
			if (t === 'remplacement' || t === 'installation') $(this).addClass('est-type est-' + t);
			else if (t === 'en cours' || t === 'non controle') $(this).removeClass('badge-danger').addClass('badge-warning est-encours');
		});
		nouvelles.forEach(plier); // après les étiquettes, dont dépend l'état résumé
		$('.dashboard-content .dropdown-item').not(':has(i)').each(function () {
			$(this).prepend($('<i aria-hidden="true">').addClass(choisir(ACTIONS, simple($(this).text()))));
		});
	}
	/* Rubriques des formulaires */
	var RUBRIQUES = [
		[/scelle/, 'lock'], [/compteur/, 'tachometer-alt'], [/raccordement/, 'plug'], [/client/, 'user'], [/localisation|quartier|avenue/, 'map-marker-alt'],
		[/immeuble/, 'building'], [/comment|avis/, 'comment'], [/photo/, 'camera'], [/.+/, 'info-circle']
	];
	$('.modal h5.card-header, .modal h4.card-header').not(':has(i)').each(function () {
		var c = choisir(RUBRIQUES, simple($(this).text().trim()));
		if (c) $(this).prepend($('<i class="pt-champ-icone" aria-hidden="true">').addClass(c));
	});
	decorer();
	var prevu;
	new MutationObserver(function () {
		if (!prevu) prevu = requestAnimationFrame(function () { prevu = 0; decorer(); });
	}).observe(document.body, { childList: true, subtree: true });

	/* Tableaux : défilement horizontal dans le cadre, jamais de toute la page */
	function encadrer() {
		$('.dashboard-content .table').each(function () {
			$(this).removeClass('table-responsive');
			if (!$(this).closest('.table-responsive').length) $(this).wrap('<div class="table-responsive"></div>');
		});
	}
	encadrer();
	$(document).on('bloc:pret', encadrer); // blocs reçus après la page
	$('.table .dropdown-toggle').attr('aria-label', 'Actions');
	$(document).on('shown.bs.dropdown', '.table-responsive', function (e) {
		var m = $(e.target).find('.dropdown-menu')[0];
		if (!m) return;
		var manque = m.getBoundingClientRect().bottom - this.getBoundingClientRect().bottom;
		if (manque > 0) this.style.paddingBottom = (manque + 12) + 'px';
	}).on('hidden.bs.dropdown', '.table-responsive', function () { this.style.paddingBottom = ''; });

	/* Date et heure de la barre */
	function horloge() {
		var d = new Date();
		$('[data-horloge] span').text(d.toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' }) + ' · ' + d.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' }));
	}
	horloge();
	setInterval(horloge, 15000);
	/* La barre bleue prolonge le bandeau de la page ; en défilant, elle devient un bloc à part */
	function defile() { $('.pt-barre').toggleClass('est-detachee', window.pageYOffset > 8); }
	$(window).on('scroll', defile);
	defile();

	var demande = new URLSearchParams(location.search);
	/* Recherche de la barre : liste.php?q=texte. Le premier chargement de la liste devient une recherche. */
	var q = (demande.get('q') || '').trim();
	if (q && $('#srch-term').length) {
		$('#srch-term').val(q);
		var premier = true;
		$.ajaxPrefilter(function (o) {
			if (!premier || !/(^|&)view=search_view_/.test(o.data || '')) return;
			premier = false;
			o.data = o.data.replace(/([?&])s=[^&]*/, '$1s=' + encodeURIComponent(q)).replace('&view_mode=&', '&view_mode=search&');
		});
	}
	/* Actions rapides de l'accueil : liste.php?nouveau=1 ouvre le formulaire */
	if (demande.get('nouveau')) {
		// Retiré de l'adresse : actualiser la page ne doit pas créer une deuxième fiche
		history.replaceState(null, '', location.pathname);
		$(window).on('load', function () { $('#btn_new_').click(); });
	}
	/* Filtre d'une liste dans l'adresse : filtre-search[]=<valeur d'une option> */
	var voulus = demande.getAll('filtre-search[]');
	if (voulus.length) $('#filtre-search').val(voulus).trigger('change');

	/* Recherche du bandeau : fiches trouvées pendant la frappe, pages du menu, listes où chercher plus loin */
	var $r = $('#recherche'), $panneau = $('#recherche-resultats'), reponses = {}, enCours = null, attente;
	function saisie() { return ($r.val() || '').trim().replace(/\s+/g, ' '); }
	function surligner(texte, mots) {
		var $t = $('<span>'), nu = simple(texte), i = 0;
		if (nu.length !== texte.length) return $t.text(texte);
		while (i < texte.length) {
			var debut = -1, lg = 0;
			mots.forEach(function (m) { var p = nu.indexOf(m, i); if (p !== -1 && (debut === -1 || p < debut)) { debut = p; lg = m.length; } });
			if (debut === -1) break;
			$t.append(document.createTextNode(texte.slice(i, debut)), $('<mark>').text(texte.slice(debut, debut + lg)));
			i = debut + lg;
		}
		return $t.append(document.createTextNode(texte.slice(i)));
	}
	function montrer(ouvert) {
		$panneau.prop('hidden', !ouvert);
		$r.attr('aria-expanded', ouvert).removeAttr('aria-activedescendant');
	}
	function resultats(texte, fiches) {
		var mots = simple(texte).split(' '), n = 0;
		function ligne(lien, icone, contenu) {
			return $('<a role="option" aria-selected="false">').attr({ href: lien, id: 'resultat-' + (n++) }).append(icone, contenu)[0];
		}
		function groupe(titre, lignes) { if (lignes.length) $panneau.append($('<p>').text(titre), lignes); }
		$panneau.empty();
		if (fiches === null) {
			$panneau.append('<p>Fiches</p>');
			for (var k = 0; k < 3; k++) $panneau.append('<div class="pt-os-ligne"><span class="pt-os est-carre"></span><div>' + os('50%', 13) + os('75%', 11) + '</div></div>');
		} else {
			groupe('Fiches', fiches.map(function (f) {
				return ligne(f.lien, $('<span class="pt-initiales">').text(f.initiales), [
					$('<span class="pt-resultats__texte">').append($('<b>').append(surligner(f.nom, mots)), $('<small>').append(surligner(f.detail, mots))),
					$('<span data-vu>').addClass('badge badge-' + f.ton).text(f.etat)]);
			}));
		}
		groupe('Pages', $('.pt-menu__liste a').filter(function () {
			var t = simple($(this).text());
			return mots.every(function (m) { return t.indexOf(m) !== -1; });
		}).slice(0, 4).get().map(function (a) {
			return ligne(a.getAttribute('href'), $('<i aria-hidden="true">').addClass($(a).find('i').attr('class')), $('<span class="pt-resultats__texte">').append(surligner($(a).text().trim(), mots)));
		}));
		groupe('Chercher « ' + texte + ' » partout dans', $.map($r.closest('form').data('listes'), function (l, page) {
			return ligne(page + '?q=' + encodeURIComponent(texte), $('<i aria-hidden="true">').addClass('fas fa-' + l[1]), $('<span class="pt-resultats__texte">').text(l[0]));
		}));
		montrer(true);
	}
	function chercher() {
		var t = saisie();
		clearTimeout(attente);
		if (enCours) enCours.abort();
		if (t.length < 2) return montrer(false);
		if (reponses[t]) return resultats(t, reponses[t]);
		resultats(t, null);
		attente = setTimeout(function () {
			enCours = $.ajax({ url: 'recherche.php', data: { q: t }, dataType: 'json', global: false })
				.done(function (f) { reponses[t] = f; })
				.always(function (f, etat) { if (etat !== 'abort' && saisie() === t) resultats(t, reponses[t] || []); });
		}, 160);
	}
	$r.on('input', chercher).on('focus', function () { if ($panneau.prop('hidden') && saisie().length > 1) chercher(); })
		.on('keydown', function (e) {
			var $l = $panneau.find('a'), i = $l.index($l.filter('[aria-selected="true"]'));
			if (e.key === 'Escape') { montrer(false); $('.pt-barre').removeClass('est-cherchant'); return; }
			if (e.key === 'Enter' && i !== -1 && !$panneau.prop('hidden')) { e.preventDefault(); $l[i].click(); return; }
			if ((e.key !== 'ArrowDown' && e.key !== 'ArrowUp') || !$l.length || $panneau.prop('hidden')) return;
			e.preventDefault();
			i = (i + (e.key === 'ArrowDown' ? 1 : i < 0 ? 0 : -1) + $l.length) % $l.length;
			$l.attr('aria-selected', 'false').eq(i).attr('aria-selected', 'true')[0].scrollIntoView({ block: 'nearest' });
			$r.attr('aria-activedescendant', $l[i].id);
		});
	$(document).on('click focusin', function (e) { if (!$(e.target).closest('.pt-barre__recherche, [data-recherche]').length) montrer(false); })
		.on('keydown', function (e) {
			if (e.key === '/' && !e.ctrlKey && !e.metaKey && !e.altKey && $r.is(':visible') && !$(e.target).is('input, textarea, select, [contenteditable]') && !$('.modal:visible').length) {
				e.preventDefault();
				$r.trigger('focus').trigger('select');
			}
		});
	$('[data-recherche]').on('click', function () {
		var ouvrir = $(this).data('recherche') === 'ouvrir';
		$('.pt-barre').toggleClass('est-cherchant', ouvrir);
		if (ouvrir) $r.trigger('focus'); else montrer(false);
	});

	/* Squelettes : la forme de la page reste visible pendant un chargement */
	function os(l, h) { return '<span class="pt-os" style="width:' + l + ';height:' + h + 'px"></span>'; }
	function lignes(n) {
		var une = '<div class="card pt-os-ligne"><span class="pt-os est-carre"></span><div>' + os('40%', 11) + os('65%', 15) + '</div><div>' + os('70%', 15) + os('90%', 11) + '</div><div class="est-second">' + os('60%', 15) + os('45%', 11) + '</div>' + os('96px', 24) + '</div>';
		return '<div class="pt-squelette" aria-hidden="true">' + new Array(n + 1).join(une) + '</div>';
	}
	function echec(refaire) {
		return $('<div class="card pt-vide" role="alert">').append('<i class="fas fa-exclamation-triangle" aria-hidden="true"></i><strong>Le chargement n\'a pas abouti</strong><p>Vérifiez la connexion, puis réessayez.</p>',
			$('<button type="button" class="btn btn-primary">').text('Réessayer').on('click', refaire));
	}
	/* Listes : squelette à la place de l'écran bloqué. Une nouvelle demande annule la précédente. */
	var demandee = null;
	function estListe(o) { return /(^|[&?])view=search_view_/.test((o.data || '') + '&' + o.url) && $('#results').length; }
	$(document).on('ajaxSend', function (e, xhr, o) {
		if (!estListe(o)) return;
		var avant = demandee;
		demandee = xhr;
		if (avant) avant.abort();
		$('#loader').removeClass('is-active'); // posé par la page juste avant
		$('#results').attr('aria-busy', 'true').html(lignes(Math.min(8, Math.max(5, $('#results .control-row').length))));
	}).on('ajaxComplete', function (e, xhr, o) {
		if (!estListe(o) || demandee !== xhr) return;
		demandee = null;
		$('#results').removeAttr('aria-busy');
		if ($('#results > .pt-squelette').length) $('#results').empty().append(echec(function () { $.ajax(o); }));
	});
	/* Blocs chargés après la page : <div data-bloc="nom">squelette</div> */
	function bloc(b) {
		var adresse = new URL(location.href), $b = $(b);
		adresse.hash = '';
		adresse.searchParams.set('bloc', b.dataset.bloc);
		$b.attr('aria-busy', 'true');
		fetch(adresse, { credentials: 'same-origin' }).then(function (rep) {
			if (rep.redirected) { location.reload(); return new Promise(function () {}); } // session finie : connexion
			if (!rep.ok) throw new Error(rep.status);
			return rep.text();
		}).then(function (html) {
			$b.removeAttr('aria-busy').addClass('est-pret').html(html).trigger('bloc:pret');
		}).catch(function () {
			$b.removeAttr('aria-busy');
			if (!('discret' in b.dataset)) $b.empty().append(echec(function () { $b.html(lignes(4)); bloc(b); }));
		});
	}
	$(function () { $('[data-bloc]').each(function () { bloc(this); }); });

	/* Changement de page : le titre de la page demandée et un squelette, sans attendre la réponse du serveur */
	var depart;
	function partir(href) {
		clearTimeout(depart);
		depart = setTimeout(function () { // une page rapide s'ouvre sans clignoter
			var page = href.split('?')[0], $zone = $('.dashboard-content').first();
			var $l = $('.pt-menu__liste a').filter(function () { return this.getAttribute('href') === page; }).first();
			if (!$zone.length) return;
			$('.pt-attente').remove();
			$('body').addClass('est-en-route').removeClass('menu-ouvert');
			window.scrollTo(0, 0);
			$('<div class="pt-attente" role="status">').append(
				$('<div class="page-header">').append(pastille($l.find('i').attr('class') || 'fas fa-hourglass-half'), $('<h1>').text($l.text().trim() || 'Chargement…')),
				'<div class="card pt-os-bloc">' + os('190px', 18) + os('100%', 42) + '</div>', lignes(6)
			).appendTo($zone);
		}, 120);
	}
	$(document).on('click', '.pt-menu a, .pt-resultats a, .pt-action, a.pt-indicateur, .pt-recents a, .pt-rappel, .pt-raccourci, .pagination a', function (e) {
		var href = this.getAttribute('href') || '';
		if (e.isDefaultPrevented() || e.which > 1 || e.ctrlKey || e.metaKey || e.shiftKey || this.target || !/^[\w-]+\.php(\?|$)/.test(href) || /export/i.test(href)) return;
		partir(href);
	}).on('submit', '.pt-barre__recherche, #periode', function (e) {
		if (!e.isDefaultPrevented()) partir(this.getAttribute('action'));
	});
	$(window).on('pageshow', function (e) { // retour en arrière
		if (!e.originalEvent.persisted) return;
		clearTimeout(depart);
		$('body').removeClass('est-en-route');
		$('.pt-attente').remove();
	});
});
