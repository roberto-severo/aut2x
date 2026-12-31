/* Aut2x · cadastro pelo próprio usuário e confirmação do e-mail. Consome ../v1/cadastro e ../v1/confirmacao */
(function () {
'use strict';
const $ = s => document.querySelector(s);
const esc = v => String(v == null ? '' : v).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
// window.AUT2X_API só é definido pela prévia (prototype/), que simula a API no navegador.
const API = window.AUT2X_API || new URL('../v1/', location.href).href;
const caixa = $('#caixa');
let slug = '', captcha = null;

async function api(metodo, caminho, corpo) {
	const op = { method: metodo, credentials: 'omit', headers: { Accept: 'application/json' } };
	if (corpo) { op.headers['Content-Type'] = 'application/json'; op.body = JSON.stringify(corpo); }
	let r, d;
	try { r = await fetch(API + caminho, op); } catch (e) { throw new Error('Sem conexão com o servidor. Tente de novo.'); }
	try { d = await r.json(); } catch (e) { d = {}; }
	if (!r.ok) { const e = new Error(d.mensagem || 'Algo deu errado. Tente de novo.'); e.codigo = d.erro; throw e; }
	return d;
}
const aviso = (titulo, html) => { caixa.innerHTML = `<h1>${esc(titulo)}</h1>${html}`; window.scrollTo(0, 0); };
const cabecalho = a => {
	const p = a.nome.trim().split(/\s+/), i = $('#cini');
	i.textContent = ((p[0][0] || '') + (p[1] ? p[1][0] : p[0][1] || '')).toUpperCase(); i.style.background = a.cor; i.hidden = false;
	$('#capp').textContent = a.nome; document.title = 'Criar conta · ' + a.nome;
};
const mascara = v => {
	if (v.trim()[0] === '+') return v;
	const n = v.replace(/\D/g, '').slice(0, 11);
	return n.length < 3 ? n : '(' + n.slice(0, 2) + ') ' + (n.length > 7 ? n.slice(2, 7) + '-' + n.slice(7) : n.slice(2));
};
const pergunta = c => { captcha = c; $('#cperg').textContent = c.pergunta; $('#cap').value = ''; };

async function formulario() {
	let d;
	try { d = await api('GET', 'cadastro/' + encodeURIComponent(slug)); }
	catch (e) { aviso('Cadastro indisponível', `<p class="hint">${esc(e.codigo === 'cadastro_fechado' ? 'O cadastro não está aberto para esta aplicação. Fale com o administrador para receber uma conta.' : e.message)}</p>`); return; }
	cabecalho(d.aplicacao);
	caixa.replaceChildren($('#t-form').content.cloneNode(true));
	$('#cintro').textContent = (d.confirma_email ? 'Você vai receber um link para confirmar o e-mail. ' : '') + (d.aprovacao ? 'O administrador precisa aprovar a conta antes do primeiro acesso.' : 'Depois do cadastro, você já pode entrar.');
	$('#cehint').hidden = !d.confirma_email; caixa.querySelector('[data-conf]').hidden = !d.confirma_email;
	caixa.querySelector('[data-app]').textContent = d.aplicacao.nome;
	if (d.contato) $('#ccont').textContent = d.contato;
	pergunta(d.captcha);
	$('#cc').addEventListener('input', e => { const c = e.target; if (c.selectionStart === c.value.length) c.value = mascara(c.value); });
	$('#fcad').addEventListener('submit', enviar);
}

async function enviar(e) {
	e.preventDefault();
	const erro = (m, campo) => { $('#cerr').textContent = m; if (campo) $(campo).focus(); };
	const b = e.target.querySelector('button'), email = $('#ce').value.trim();
	erro('');
	if (!$('#cu').value.trim()) return erro('Escolha um nome de usuário.', '#cu');
	if (!email || !$('#ce').checkValidity()) return erro('Informe um e-mail válido.', '#ce');
	if (!$('#cc').value.trim()) return erro('Informe o seu celular com DDD.', '#cc');
	if ($('#cs').value.length < 8) return erro('A senha precisa ter pelo menos 8 caracteres.', '#cs');
	if ($('#cs').value !== $('#cs2').value) return erro('As duas senhas não são iguais.', '#cs2');
	if (!$('#cap').value.trim()) return erro('Responda à soma para continuar.', '#cap');
	if (!$('#cac').checked) return erro('Para criar a conta, é preciso aceitar o aviso de privacidade.', '#cac');
	b.disabled = true;
	try {
		const r = await api('POST', 'cadastro/' + encodeURIComponent(slug), {
			usuario: $('#cu').value, email, celular: $('#cc').value, senha: $('#cs').value, aceite: true,
			captcha: $('#cap').value, captcha_token: captcha.token, site: $('#csite').value
		});
		const nome = $('#capp').textContent, usu = $('#cu').value.trim().toLowerCase();
		if (r.estado === 'pronto') aviso('Conta criada', `<p>Você já pode entrar em <b>${esc(nome)}</b> com o usuário <b class="mono">${esc(usu)}</b> e a senha que escolheu.</p>`);
		else if (r.estado === 'aprovacao') aviso('Cadastro recebido', `<p>Seu pedido de conta em <b>${esc(nome)}</b>, com o usuário <b class="mono">${esc(usu)}</b>, está esperando a aprovação do administrador.</p><p class="hint">Depois de aprovado, entre com esse usuário e a senha que você escolheu.</p>`);
		else aviso('Confira seu e-mail', `<p>Enviamos uma mensagem para <b>${esc(email)}</b>. Abra o link dela em até 24 horas para confirmar o cadastro.</p><p class="hint">Não chegou? Veja a caixa de spam. Se o endereço estiver errado, recarregue esta página e faça o cadastro de novo.</p>`);
	} catch (err) {
		// A pergunta vale uma vez só: qualquer erro pede outra.
		let msg = err.message;
		try { pergunta((await api('GET', 'cadastro/' + encodeURIComponent(slug))).captcha); } catch (e2) { msg = e2.message; }
		b.disabled = false;
		const foco = { usuario_invalido: '#cu', usuario_existente: '#cu', email_invalido: '#ce', email_existente: '#ce', celular_invalido: '#cc', senha_invalida: '#cs', captcha_incorreto: '#cap', captcha_expirado: '#cap' }[err.codigo];
		erro(msg + (foco && foco !== '#cap' ? ' Depois, responda à nova soma.' : ''), foco);
	}
}

/* O link do e-mail só mostra o pedido. Quem confirma é o clique no botão, porque alguns
   provedores de e-mail abrem os links sozinhos para verificar vírus. */
async function confirmacao(token) {
	const fim = d => d.estado === 'pronto'
		? aviso('Conta criada', `<p>Você já pode entrar em <b>${esc(d.aplicacao.nome)}</b> com o usuário <b class="mono">${esc(d.usuario)}</b>.</p>`)
		: aviso('E-mail confirmado', `<p>Seu pedido de conta em <b>${esc(d.aplicacao.nome)}</b>, com o usuário <b class="mono">${esc(d.usuario)}</b>, está esperando a aprovação do administrador.</p><p class="hint">Você recebe um e-mail quando a conta for aprovada.</p>`);
	const ruim = e => aviso('Não foi possível confirmar', `<p>${esc(e.message)}</p>${e.codigo === 'link_invalido' ? '<p class="hint">Se você já confirmou antes, tente entrar na aplicação. Se não, faça o cadastro de novo.</p>' : ''}`);
	try {
		const d = await api('POST', 'confirmacao/ver', { token });
		cabecalho(d.aplicacao);
		if (d.estado !== 'email') { fim(d); return; }
		aviso('Confirmar cadastro', `<p>Confirme que você pediu uma conta em <b>${esc(d.aplicacao.nome)}</b> com o usuário <b class="mono">${esc(d.usuario)}</b>.</p><p class="hint">Se não foi você, feche esta página: a conta não será criada.</p><div class="acts"><button class="btn pri larg" id="cok">Confirmar meu e-mail</button></div>`);
		$('#cok').addEventListener('click', async ev => { ev.target.disabled = true; try { fim(await api('POST', 'confirmacao', { token })); } catch (e) { ruim(e); } });
	} catch (e) { ruim(e); }
}

function iniciar() {
	const t = (location.hash.match(/^#confirmar=([0-9a-f]+)$/) || [])[1];
	slug = window.AUT2X_CADASTRO || new URLSearchParams(location.search).get('app') || '';
	if (t) confirmacao(t);
	else if (slug) formulario();
	else aviso('Escolha a aplicação', '<p class="hint">Abra o link de cadastro que você recebeu da aplicação.</p>');
}
window.addEventListener('hashchange', iniciar);
iniciar();
})();
