/* Courbes par jour. Courbe(element, {jours: ['2026-12-01', …], series: {Nom: [n, …]}}, legende)
   legende : boutons [data-serie] ; la courbe du bouton enfoncé est en bleu, les autres restent en gris. */
function Courbe(bloc, d, legende) {
	'use strict';
	var noms = Object.keys(d.series), choisie = legende.querySelector('[aria-pressed="true"]').dataset.serie, n = d.jours.length, H = 240, g = { h: 10, b: 26, d: 10 };
	var haut, pas, gauche;
	function echelle() {
		var max = Math.max.apply(null, noms.map(function (k) { return Math.max.apply(null, d.series[k]); }));
		// pas « rond » : 1, 2 ou 5 x 10^k, quatre graduations environ
		var p = Math.pow(10, Math.floor(Math.log(Math.max(max, 1) / 4) / Math.LN10));
		[1, 2, 5, 10].some(function (m) { pas = Math.max(1, m * p); return pas * 4 >= max; });
		haut = Math.max(1, Math.ceil(max / pas)) * pas;
		gauche = 14 + fmt(haut).length * 8;
	}
	var fmt = function (v) { return v.toLocaleString('fr-FR'); };
	var jour = function (s, o) { return new Date(s + 'T12:00:00').toLocaleDateString('fr-FR', o); };
	var bulle = document.createElement('div');
	bulle.className = 'pt-bulle';
	bulle.hidden = true;

	function dessiner() {
		echelle();
		var cs = getComputedStyle(bloc), L = bloc.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight);
		var x = function (i) { return n === 1 ? (gauche + L - g.d) / 2 : gauche + i * (L - gauche - g.d) / (n - 1); };
		var y = function (v) { return g.h + (1 - v / haut) * (H - g.h - g.b); };
		var s = '<svg viewBox="0 0 ' + L + ' ' + H + '" aria-hidden="true">';
		for (var v = 0; v <= haut; v += pas) {
			s += '<line class="' + (v ? 'grille' : 'base') + '" x1="' + gauche + '" x2="' + L + '" y1="' + y(v) + '" y2="' + y(v) + '"/>'
				+ '<text x="' + (gauche - 10) + '" y="' + (y(v) + 4) + '" text-anchor="end">' + fmt(v) + '</text>';
		}
		var saut = Math.max(1, Math.ceil(n / Math.max(2, Math.floor((L - gauche) / 80))));
		for (var i = 0; i < n; i += saut) {
			s += '<text x="' + x(i) + '" y="' + (H - 4) + '" text-anchor="' + (i ? 'middle' : 'start') + '">' + jour(d.jours[i], { day: 'numeric', month: 'short' }) + '</text>';
		}
		s += '<line class="repere" y1="' + g.h + '" y2="' + (H - g.b) + '" visibility="hidden"/>';
		// la courbe choisie est tracée en dernier, donc au-dessus des autres
		noms.filter(function (k) { return k !== choisie; }).concat(choisie).forEach(function (k) {
			var trace = d.series[k].map(function (v, i) { return (i ? 'L' : 'M') + x(i).toFixed(1) + ' ' + y(v).toFixed(1); }).join('');
			if (k === choisie) s += '<path class="aire" d="' + trace + 'L' + x(n - 1).toFixed(1) + ' ' + y(0) + 'L' + x(0).toFixed(1) + ' ' + y(0) + 'Z"/>';
			s += '<path' + (k === choisie ? ' class="choisie"' : '') + ' d="' + trace + '"/>';
		});
		s += '<circle r="4.5"' + (n === 1 ? ' cx="' + x(0) + '" cy="' + y(d.series[choisie][0]) + '"' : ' visibility="hidden"') + '/>';
		bloc.innerHTML = s + '</svg>';
		bloc.appendChild(bulle);

		var svg = bloc.firstChild, repere = svg.querySelector('.repere'), point = svg.querySelector('circle');
		svg.onpointermove = svg.onpointerdown = function (e) {
			var px = e.clientX - svg.getBoundingClientRect().left;
			var i = n === 1 ? 0 : Math.max(0, Math.min(n - 1, Math.round((px - gauche) / (L - gauche - g.d) * (n - 1))));
			repere.setAttribute('x1', x(i)); repere.setAttribute('x2', x(i)); repere.setAttribute('visibility', 'visible');
			bulle.innerHTML = '<strong>' + jour(d.jours[i], { weekday: 'long', day: 'numeric', month: 'long' }) + '</strong>'
				+ noms.map(function (k) { return '<div' + (k === choisie ? ' class="choisie"' : '') + '>' + k + '<b>' + fmt(d.series[k][i]) + '</b></div>'; }).join('');
			point.setAttribute('cx', x(i)); point.setAttribute('cy', y(d.series[choisie][i])); point.setAttribute('visibility', 'visible');
			bulle.hidden = false;
			var lb = bulle.offsetWidth, g0 = parseFloat(cs.paddingLeft) + x(i);
			bulle.style.left = Math.max(0, g0 + 14 + lb > bloc.clientWidth ? g0 - lb - 14 : g0 + 14) + 'px';
		};
		svg.onpointerleave = function () {
			bulle.hidden = true;
			repere.setAttribute('visibility', 'hidden');
			if (n > 1) point.setAttribute('visibility', 'hidden');
		};
	}
	dessiner();
	legende.addEventListener('click', function (e) {
		var b = e.target.closest('[data-serie]');
		if (!b) return;
		legende.querySelectorAll('[data-serie]').forEach(function (x) { x.setAttribute('aria-pressed', x === b); });
		choisie = b.dataset.serie;
		bulle.hidden = true;
		dessiner();
	});
	var attente;
	window.addEventListener('resize', function () { clearTimeout(attente); attente = setTimeout(dessiner, 120); });
}
