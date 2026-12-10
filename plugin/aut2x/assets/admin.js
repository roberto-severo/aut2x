/* Aut2x · pequenas interações do painel (copiar, confirmar, gerar senha, abas). */
(function () {
	'use strict';

	function aviso(btn, txt) {
		var orig = btn.textContent;
		btn.textContent = txt;
		setTimeout(function () { btn.textContent = orig; }, 1600);
	}

	document.addEventListener('click', function (e) {
		var b = e.target.closest('[data-copiar]');
		if (b) {
			var alvo = document.querySelector(b.getAttribute('data-copiar'));
			if (!alvo) return;
			var txt = alvo.textContent;
			if (navigator.clipboard && window.isSecureContext) {
				navigator.clipboard.writeText(txt).then(function () { aviso(b, 'Copiado'); }, function () { aviso(b, 'Selecione e copie'); });
			} else {
				var r = document.createRange();
				r.selectNodeContents(alvo);
				var s = window.getSelection();
				s.removeAllRanges();
				s.addRange(r);
				try { document.execCommand('copy'); aviso(b, 'Copiado'); } catch (err) { aviso(b, 'Selecione e copie'); }
			}
			return;
		}

		var c = e.target.closest('[data-confirmar]');
		if (c && !window.confirm(c.getAttribute('data-confirmar'))) {
			e.preventDefault();
			return;
		}

		var g = e.target.closest('[data-gerar]');
		if (g) {
			var inp = document.querySelector(g.getAttribute('data-gerar'));
			var abc = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
			var a = new Uint32Array(14);
			window.crypto.getRandomValues(a);
			var out = '';
			for (var i = 0; i < a.length; i++) out += abc[a[i] % abc.length];
			if (inp) { inp.value = out; inp.focus(); inp.select(); }
			return;
		}

		var t = e.target.closest('[data-aba]');
		if (t && t.tagName === 'BUTTON') {
			var id = t.getAttribute('data-aba');
			document.querySelectorAll('.a2x-tabs button').forEach(function (x) { x.classList.toggle('on', x === t); });
			document.querySelectorAll('.a2x-snip').forEach(function (p) { p.hidden = p.getAttribute('data-aba') !== id; });
		}
	});
})();
