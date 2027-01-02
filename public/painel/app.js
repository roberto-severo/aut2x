/* Aut2x · painel administrativo. Consome a API em ../v1/ com a sessão do navegador. */
(function () {
'use strict';
const $ = s => document.querySelector(s);
const esc = v => String(v == null ? '' : v).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
// window.AUT2X_API só é definido pela prévia (prototype/), que simula a API no navegador.
const API = window.AUT2X_API || new URL('../v1/', location.href).href;
const nf = n => Number(n || 0).toLocaleString('pt-BR');
const f2 = n => String(n).padStart(2, '0');
const fD = iso => { if (!iso) return '—'; const d = new Date(iso); return f2(d.getDate()) + '/' + f2(d.getMonth() + 1) + '/' + d.getFullYear(); };
const fDT = iso => { if (!iso) return '—'; const d = new Date(iso); return fD(iso) + ' ' + f2(d.getHours()) + ':' + f2(d.getMinutes()); };
const fDTs = iso => fDT(iso) + ':' + f2(new Date(iso).getSeconds());
const CORES = ['#0f766e', '#7c3aed', '#c2410c', '#2563eb', '#be185d', '#4d7c0f', '#475569'];
const ORIGEM = { teste: 'teste no painel', admin: 'API de admin', painel: 'login do painel' };

let csrf = '', admin = null, apps = [];

/* rótulos das células nas tabelas empilhadas do celular */
new MutationObserver(() => { for (const c of document.querySelectorAll('.stack td:not([data-l])')) { let i = 0, p = c; while ((p = p.previousElementSibling)) i += p.colSpan; const h = c.closest('table').rows[0].cells[i]; c.dataset.l = h ? h.textContent : ''; } }).observe(document.body, { childList: true, subtree: true });

/* ---------- comunicação ---------- */
async function api(metodo, caminho, corpo) {
	const op = { method: metodo, credentials: 'same-origin', headers: { Accept: 'application/json' } };
	if (metodo !== 'GET') op.headers['X-CSRF-Token'] = csrf;
	if (corpo !== undefined) { op.headers['Content-Type'] = 'application/json'; op.body = JSON.stringify(corpo); }
	let r, d;
	try { r = await fetch(API + caminho, op); } catch (e) { throw new Error('Sem conexão com o servidor.'); }
	try { d = await r.json(); } catch (e) { d = {}; }
	if (r.status === 401 && caminho.indexOf('painel/') !== 0) { admin = null; route(); throw new Error('Sessão encerrada. Entre novamente.'); }
	if (!r.ok) { const e = new Error(d.mensagem || ('Erro ' + r.status)); e.status = r.status; e.codigo = d.erro; throw e; }
	return d;
}

/* ---------- toast, copiar, modal ---------- */
const toast = m => { const t = $('#toast'); t.textContent = m; t.classList.add('on'); clearTimeout(t._h); t._h = setTimeout(() => t.classList.remove('on'), 2200); };
const copy = txt => { (navigator.clipboard && window.isSecureContext ? navigator.clipboard.writeText(txt) : Promise.reject()).then(() => toast('Copiado'), () => toast('Selecione o texto e copie')); };
const ov = $('#ov'), mb = $('#mb');
const openM = (html, mount) => { mb.innerHTML = html; ov.classList.add('on'); mount && mount(); const f = mb.querySelector('input,select,button'); f && f.focus(); };
const closeM = () => { ov.classList.remove('on'); mb.innerHTML = ''; };
ov.addEventListener('click', e => { if (e.target === ov || e.target.closest('[data-x]')) closeM(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape' && ov.classList.contains('on')) closeM(); });
const falha = e => toast(e.message || 'Algo deu errado.');
// Só fecha se o modal ainda for o de confirmação: a ação pode ter aberto outro (ex.: a chave gerada).
const confirmar = (titulo, texto, botao, perigo, acao) => openM(`<h2>${esc(titulo)}</h2><p class="hint">${texto}</p><div class="acts"><button class="btn" data-x>Cancelar</button><button class="btn ${perigo ? 'dark' : 'pri'}" id="mok">${esc(botao)}</button></div>`,
	() => { const ok = $('#mok'); ok.addEventListener('click', async () => { ok.disabled = true; try { await acao(); if (mb.contains(ok)) closeM(); } catch (e) { ok.disabled = false; falha(e); } }); });
const mostrarChave = (titulo, texto, chave) => openM(`<h2>${esc(titulo)}</h2><p class="hint">${texto}</p><div class="newkey"><code id="nk">${esc(chave)}</code><button class="btn sm" id="cpk">Copiar</button></div><p class="hint">Esta é a única vez que a chave aparece. O Aut2x guarda apenas o hash dela.</p><div class="acts"><button class="btn pri" data-x>Já guardei a chave</button></div>`,
	() => $('#cpk').addEventListener('click', () => copy(chave)));
const gerarSenha = () => { const abc = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789', a = new Uint32Array(14); crypto.getRandomValues(a); return Array.from(a, x => abc[x % abc.length]).join(''); };
const appb = (nome, cor) => nome ? `<span class="appb"><i style="background:${esc(cor)}"></i>${esc(nome)}</span>` : '<span class="hint">—</span>';
const tag = (ok, s, n) => ok ? `<span class="tag ok">${s || 'Sucesso'}</span>` : `<span class="tag no">${n || 'Falha'}</span>`;
const ini = n => { const p = n.trim().split(/\s+/); return ((p[0] || '')[0] + (p[1] ? p[1][0] : (p[0] || '')[1] || '')).toUpperCase(); };

/* ---------- rotas ---------- */
const views = ['painel', 'aplicacoes', 'usuarios', 'cadastros', 'permissoes', 'logs', 'testar', 'config'];
const show = id => {
	document.querySelectorAll('.view').forEach(v => v.classList.toggle('on', v.id === 'v-' + id));
	document.querySelectorAll('#nav a').forEach(a => a.classList.toggle('on', a.getAttribute('href') === '#' + id));
};
async function route() {
	if (!admin) {
		$('#app').style.display = 'none';
		show('login');
		return;
	}
	$('#app').style.display = '';
	$('#quem').textContent = admin.usuario;
	const h = (location.hash || '#painel').slice(1).split('?')[0];
	const v = views.includes(h) ? h : 'painel';
	show(v);
	window.scrollTo(0, 0);
	try {
		apps = (await api('GET', 'admin/aplicacoes')).aplicacoes;
		contarCads();
		({ painel: rPainel, aplicacoes: rApps, usuarios: rUsers, cadastros: rCads, permissoes: rPerms, logs: rLogs, testar: rTest, config: rConfig })[v]();
	} catch (e) { falha(e); }
}
window.addEventListener('hashchange', route);

/* ---------- login e instalação ---------- */
async function iniciar() {
	try {
		const e = await api('GET', 'painel/estado');
		csrf = e.csrf; admin = e.admin;
		$('#flogin').hidden = !e.instalado; $('#finst').hidden = e.instalado;
	} catch (e) { $('#lerr').textContent = e.message; }
	route();
}
$('#flogin').addEventListener('submit', async e => {
	e.preventDefault(); $('#lerr').textContent = '';
	try { const r = await api('POST', 'painel/entrar', { usuario: $('#lu').value, senha: $('#lp').value }); csrf = r.csrf; admin = r.admin; $('#lp').value = ''; route(); }
	catch (err) { $('#lerr').textContent = err.message; }
});
$('#finst').addEventListener('submit', async e => {
	e.preventDefault(); $('#ierr').textContent = '';
	try { const r = await api('POST', 'painel/instalar', { codigo: $('#ic').value, usuario: $('#iu').value, senha: $('#ip').value }); csrf = r.csrf; admin = r.admin; location.hash = '#aplicacoes'; route(); toast('Administrador criado'); }
	catch (err) { $('#ierr').textContent = err.message; }
});
$('#sair').addEventListener('click', async () => { try { const r = await api('POST', 'painel/sair'); csrf = r.csrf; } catch (e) { /* segue */ } admin = null; $('#flogin').hidden = false; $('#finst').hidden = true; route(); });

/* ---------- painel ---------- */
async function rPainel() {
	const r = await api('GET', 'admin/resumo?dias=7');
	const t = r.totais, t1 = r.totais_24h, tot = t.sucesso + t.falha;
	const ativas = r.aplicacoes.filter(a => a.ativa).length, uat = r.aplicacoes.reduce((s, a) => s + a.usuarios_ativos, 0);
	const kpi = (n, l, d) => `<div class="card kpi"><div class="n">${n}</div><div class="l">${l}</div><div class="d hint">${d}</div></div>`;
	$('#kpis').innerHTML = kpi(nf(t1.sucesso + t1.falha), 'Tentativas nas últimas 24 h', nf(t1.falha) + ' falhas')
		+ kpi((tot ? (100 * t.sucesso / tot).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) : '0') + '%', 'Taxa de sucesso em 7 dias', nf(tot) + ' tentativas')
		+ `<button class="card kpi lk" data-entraram><span class="n">${nf(t.usuarios)}</span><span class="l">Usuários que entraram em 7 dias</span><span class="d hint">${nf(uat)} ativos no total · <u>ver logins</u></span></button>`
		+ kpi(nf(ativas), 'Aplicações ativas', nf(r.aplicacoes.length) + ' cadastradas');
	const s = r.serie_14_dias, max = Math.max(1, ...s.map(d => d.ok + d.falha));
	const rot = d => d.dia.slice(8, 10) + '/' + d.dia.slice(5, 7);
	$('#chart').innerHTML = s.map(d => `<div class="col" data-t="${rot(d)}: ${d.ok} ok, ${d.falha} falhas"><i class="s" style="height:${100 * d.ok / max}%"></i><i class="f" style="height:${100 * d.falha / max}%"></i></div>`).join('');
	$('#xl').innerHTML = s.map((d, i) => `<span>${i % 2 === 0 || i === s.length - 1 ? rot(d) : ''}</span>`).join('');
	$('#byapp').innerHTML = r.aplicacoes.length ? r.aplicacoes.map(a => { const n = a.sucesso + a.falha, p = n ? Math.round(100 * a.sucesso / n) : 0; return `<div><div class="row"><a href="#logs?app=${esc(a.aplicacao)}" data-logapp="${esc(a.aplicacao)}">${appb(a.nome, a.cor)}</a><span class="hint">${nf(n)} tentativas · ${p}% ok</span></div><div class="bar"><i style="width:${p}%"></i></div></div>`; }).join('')
		: '<p class="empty">Nenhuma aplicação ainda. <a href="#aplicacoes">Cadastre a primeira</a>.</p>';
	rt = t; await rRecentes();
}
/* Logins recentes (7 dias): 8 linhas; "Mostrar todos" expande no próprio quadro até o máximo da API */
const REC_MIN = 8, REC_MAX = 500, rc = { res: '', aberto: false };
let rt = { sucesso: 0, falha: 0 }, rseq = 0;
async function rRecentes() {
	const n = ++rseq, q = new URLSearchParams({ dias: 7, por_pagina: rc.aberto ? REC_MAX : REC_MIN });
	if (rc.res) q.set('resultado', rc.res);
	$('#rchips').innerHTML = [['', 'Todos', rt.sucesso + rt.falha], ['1', 'Com sucesso', rt.sucesso], ['0', 'Falhas', rt.falha]]
		.map(([v, l, c]) => `<button class="chip${rc.res === v ? ' on' : ''}" data-rres="${v}" aria-pressed="${rc.res === v}">${l} (${nf(c)})</button>`).join('');
	const r = await api('GET', 'admin/logs?' + q);
	if (n !== rseq) return; // chegou depois de um filtro mais novo
	$('#rlog').innerHTML = r.logs.length ? r.logs.map(l => `<tr><td class="nw">${fDT(l.em)}</td><td>${appb(l.app_nome, l.app_cor)}</td><td class="mono">${esc(l.usuario)}</td><td>${tag(l.sucesso)}</td><td>${esc(l.motivo || (l.origem === 'api' ? '—' : ''))}${l.origem !== 'api' ? ` <span class="tag mu">${esc(ORIGEM[l.origem] || l.origem)}</span>` : ''}</td><td class="mono nw">${esc(l.ip)}</td></tr>`).join('')
		: `<tr><td colspan="6" class="empty">${rc.res === '1' ? 'Nenhum login com sucesso' : rc.res === '0' ? 'Nenhuma falha' : 'Nenhuma tentativa'} nos últimos 7 dias.</td></tr>`;
	$('#rtw').classList.toggle('aberto', rc.aberto);
	if (!rc.aberto) $('#rtw').scrollTop = 0;
	$('#rinfo').textContent = r.total ? `Mostrando ${nf(r.logs.length)} de ${nf(r.total)} nos últimos 7 dias${rc.aberto && r.total > REC_MAX ? '. Os mais antigos estão em Logs' : ''}` : '';
	const b = $('#rmais'); b.hidden = r.total <= REC_MIN; b.textContent = rc.aberto ? 'Mostrar menos' : 'Mostrar todos'; b.setAttribute('aria-expanded', rc.aberto);
}
$('#rmais').addEventListener('click', () => { rc.aberto = !rc.aberto; rRecentes().catch(falha); });
$('#rchips').addEventListener('click', e => { const b = e.target.closest('[data-rres]'); if (b) { rc.res = b.dataset.rres; rRecentes().then(() => { const f = $('#rchips .on'); f && f.focus({ preventScroll: true }); }, falha); } });
document.addEventListener('click', e => {
	const k = e.target.closest('[data-entraram]'); if (k) { rc.res = '1'; rc.aberto = true; rRecentes().then(() => $('#rec').scrollIntoView({ block: 'start' }), falha); }
	const a = e.target.closest('[data-logapp]'); if (a) { e.preventDefault(); lf.app = a.dataset.logapp; lf.pag = 1; location.hash = '#logs'; }
	const f = e.target.closest('[data-verlogs]'); if (f) { e.preventDefault(); Object.assign(lf, { app: '', res: rc.res, dias: '7', busca: '', pag: 1 }); location.hash = '#logs'; }
});

/* ---------- aplicações ---------- */
function rApps() {
	$('#apps').innerHTML = apps.length ? apps.map(a => `<div class="card app${a.ativa ? '' : ' off'}">
	<h2><span class="ini" style="background:${esc(a.cor)}">${esc(ini(a.nome))}</span><span>${esc(a.nome)}<small>${esc(a.slug)}</small></span></h2>
	<p class="hint" style="margin:8px 0 0">${esc(a.descricao || 'Sem descrição')}</p>
	<div class="key"><code>${a.tem_chave ? 'a2x_••••••••••••' + esc(a.chave_fim) : 'Sem chave: chamadas recusadas'}</code>${!a.ativa ? '<span class="tag mu">Desativada</span>' : a.tem_chave ? '<span class="tag ok">Ativa</span>' : '<span class="tag no">Revogada</span>'}</div>
	<p class="hint" style="margin:0">${a.tem_chave ? 'Chave gerada em ' + fD(a.chave_criada_em) : 'Gere uma chave para voltar a aceitar logins.'}</p>
	<div class="stats"><div><b>${nf(a.usuarios_ativos)}</b><span>usuários ativos</span></div><div><b>${nf(a.sucesso_7d)}</b><span>logins em 7 dias</span></div><div><b>${nf(a.falha_7d)}</b><span>falhas em 7 dias</span></div></div>
	<div class="acts"><button class="btn sm" data-a="key" data-id="${a.id}">${a.tem_chave ? 'Gerar nova chave' : 'Gerar chave'}</button>${a.tem_chave ? `<button class="btn sm dan" data-a="rev" data-id="${a.id}">Revogar</button>` : ''}<button class="btn sm" data-a="edit" data-id="${a.id}">Editar</button><button class="btn sm" data-a="users" data-id="${a.id}">Usuários</button><button class="btn sm" data-a="perms" data-id="${a.id}">Permissões</button><button class="btn sm" data-a="logs" data-id="${a.id}">Logs</button></div>
	</div>`).join('') : '<div class="card empty">Nenhuma aplicação cadastrada ainda. Clique em <b>Nova aplicação</b>.</div>';
}
const coresHtml = sel => `<div class="colors">${CORES.map(c => `<label><input type="radio" name="cor" value="${c}" ${c === sel ? 'checked' : ''}><span style="background:${c}" title="${c}"></span></label>`).join('')}</div>`;
$('#novaApp').addEventListener('click', () => openM(`<h2>Nova aplicação</h2><p class="hint">A chave de API é gerada na hora e aparece uma única vez.</p>
	<form id="fna" novalidate><div class="field"><label for="na">Nome</label><input id="na" required maxlength="100" placeholder="ex.: Interpres"></div>
	<div class="field"><label for="ns">Identificador (opcional)</label><input id="ns" maxlength="60" placeholder="gerado a partir do nome" class="mono"><span class="hint">Letras minúsculas, números e hífens. Não muda depois.</span></div>
	<div class="field"><label for="nd">Descrição</label><input id="nd" maxlength="255"></div>
	<div class="field"><label>Cor</label>${coresHtml(CORES[apps.length % CORES.length])}</div>
	<label class="chk"><input type="checkbox" id="nem"><span>Devolver o e-mail do usuário no login<small class="ctt">Marque se a aplicação vai usar o e-mail da pessoa, por exemplo para enviar mensagens.</small></span></label>
	<div class="errtxt" id="nerr"></div><div class="acts"><button type="button" class="btn" data-x>Cancelar</button><button class="btn pri">Criar e gerar chave</button></div></form>`,
	() => $('#fna').addEventListener('submit', async e => {
		e.preventDefault();
		try {
			const r = await api('POST', 'admin/aplicacoes', { nome: $('#na').value, slug: $('#ns').value, descricao: $('#nd').value, login_email: $('#nem').checked, cor: (mb.querySelector('[name=cor]:checked') || {}).value });
			await route(); mostrarChave('Aplicação ' + r.aplicacao.nome + ' criada', 'Copie a chave de API e guarde na configuração do servidor da aplicação.', r.chave);
		} catch (err) { $('#nerr').textContent = err.message; }
	})));
$('#apps').addEventListener('click', e => {
	const b = e.target.closest('[data-a]'); if (!b) return;
	const a = apps.find(x => x.id === +b.dataset.id); if (!a) return;
	if (b.dataset.a === 'users') { uf.app = a.slug; uf.pag = 1; location.hash = '#usuarios'; }
	if (b.dataset.a === 'perms') abrirPerms(a.slug);
	if (b.dataset.a === 'logs') { lf.app = a.slug; lf.pag = 1; location.hash = '#logs'; }
	if (b.dataset.a === 'key') confirmar(a.tem_chave ? 'Gerar nova chave?' : 'Gerar chave?', a.tem_chave ? `A chave atual de <b>${esc(a.nome)}</b> deixa de funcionar na hora. Atualize a configuração da aplicação logo em seguida.` : `Gera uma chave de API para <b>${esc(a.nome)}</b>.`, 'Gerar chave', false,
		async () => { const r = await api('POST', 'admin/aplicacoes/' + a.id + '/chave'); await route(); mostrarChave('Nova chave de ' + a.nome, 'A anterior já não funciona. Copie esta e atualize a aplicação.', r.chave); });
	if (b.dataset.a === 'rev') confirmar('Revogar a chave?', `Todas as chamadas de <b>${esc(a.nome)}</b> passam a ser recusadas com erro 403 até que uma nova chave seja gerada.`, 'Revogar', true,
		async () => { await api('DELETE', 'admin/aplicacoes/' + a.id + '/chave'); toast('Chave revogada'); route(); });
	if (b.dataset.a === 'edit') openM(`<h2>Editar ${esc(a.nome)}</h2><form id="fea" novalidate>
		<div class="field"><label for="ea">Nome</label><input id="ea" maxlength="100" value="${esc(a.nome)}"></div>
		<div class="field"><label for="ed">Descrição</label><input id="ed" maxlength="255" value="${esc(a.descricao)}"></div>
		<div class="field"><label>Cor</label>${coresHtml(a.cor)}</div>
		<label class="chk"><input type="checkbox" id="eat" ${a.ativa ? 'checked' : ''}> Aplicação ativa (desmarque para recusar todos os logins dela)</label>
		<label class="chk"><input type="checkbox" id="eem" ${a.login_email ? 'checked' : ''}><span>Devolver o e-mail do usuário no login<small class="ctt">A resposta do login ganha o campo <code>email</code>. Deixe desmarcado se a aplicação não precisa dele.</small></span></label>
		<div class="errtxt" id="eerr"></div><div class="acts"><button type="button" class="btn" data-x>Cancelar</button><button class="btn pri">Salvar</button></div></form>`,
		() => $('#fea').addEventListener('submit', async e => {
			e.preventDefault();
			const corp = { nome: $('#ea').value, descricao: $('#ed').value, login_email: $('#eem').checked, ativa: $('#eat').checked }, c = mb.querySelector('[name=cor]:checked'); if (c) corp.cor = c.value;
			try { await api('PATCH', 'admin/aplicacoes/' + a.id, corp); closeM(); toast('Aplicação atualizada'); route(); } catch (err) { $('#eerr').textContent = err.message; }
		}));
});

/* ---------- usuários ---------- */
const uf = { app: '', busca: '', ativo: '', pag: 1 };
let ulist = [];
const chips = (el, atual, todos, on) => {
	el.innerHTML = (todos ? `<button class="chip ${atual === '' ? 'on' : ''}" data-c="">${todos}</button>` : '') + apps.map(a => `<button class="chip ${atual === a.slug ? 'on' : ''}" data-c="${esc(a.slug)}">${esc(a.nome)}</button>`).join('');
	el.onclick = e => { const b = e.target.closest('[data-c]'); if (b) on(b.dataset.c); };
};
/* uma caixa por permissão da aplicação */
const appDe = slug => apps.find(a => a.slug === slug) || {};
const permsHtml = (a, marcadas) => (a.permissoes || []).length ? `<fieldset class="perms"><legend>Permissões</legend>${a.permissoes.map(p => `<label class="chk"><input type="checkbox" name="perm" value="${esc(p.codigo)}" ${marcadas.includes(p.codigo) ? 'checked' : ''}><span>${esc(p.nome || p.codigo)}${p.nome ? `<small>${esc(p.codigo)}</small>` : ''}</span></label>`).join('')}</fieldset>`
	: `<p class="hint">${esc(a.nome || 'Esta aplicação')} não usa autorização. <a href="#permissoes" data-perms="${esc(a.slug)}">Definir permissões</a></p>`;
const permsMarcadas = () => [...mb.querySelectorAll('[name=perm]:checked')].map(c => c.value);
const permsResumo = u => { const n = (u.permissoes || []).length, t = (appDe(u.aplicacao).permissoes || []).length; return n ? `<span class="tag am" title="${esc(u.permissoes.join(', '))}">${nf(n)} de ${nf(t)}</span>` : `<span class="hint">${t ? 'Nenhuma' : 'Não usa'}</span>`; };
document.addEventListener('click', e => { const a = e.target.closest('[data-perms]'); if (a) { e.preventDefault(); closeM(); abrirPerms(a.dataset.perms); } });
const fCel = c => { const m = /^\+55(\d\d)(\d{5})(\d{4})$/.exec(c || ''); return m ? `(${m[1]}) ${m[2]}-${m[3]}` : c || ''; };
const contato = u => u.email || u.celular ? `<small class="ctt">${[u.email, fCel(u.celular)].filter(Boolean).map(esc).join('<br>')}</small>` : '';
const contatoHtml = u => `<div class="field"><label for="cte">E-mail (opcional)</label><input id="cte" type="email" maxlength="190" autocomplete="off" value="${esc(u.email)}"></div>
	<div class="field"><label for="ctc">Celular com DDD (opcional)</label><input id="ctc" type="tel" maxlength="20" autocomplete="off" placeholder="(11) 99999-8888" value="${esc(fCel(u.celular))}"></div>`;
async function rUsers() {
	chips($('#uchips'), uf.app, 'Todas as aplicações', c => { uf.app = c; uf.pag = 1; rUsers(); });
	$('#ubusca').value = uf.busca; $('#ust').value = uf.ativo;
	const q = new URLSearchParams({ pagina: uf.pag, por_pagina: 50 });
	if (uf.app) q.set('aplicacao', uf.app); if (uf.busca) q.set('busca', uf.busca); if (uf.ativo) q.set('ativo', uf.ativo);
	try {
		const r = await api('GET', 'admin/usuarios?' + q);
		ulist = r.usuarios;
		$('#utb').innerHTML = ulist.length ? ulist.map(u => `<tr><td><div><b class="mono">${esc(u.usuario)}</b>${contato(u)}</div></td><td>${appb(u.app_nome, u.app_cor)}</td><td>${permsResumo(u)}</td><td>${tag(u.ativo, 'Ativo', 'Inativo')}</td><td class="nw">${fD(u.criado_em)}</td><td class="nw">${fDT(u.ultimo_acesso)}</td><td><div class="acts"><button class="btn sm" data-u="ed" data-id="${u.id}">Editar</button><button class="btn sm" data-u="tg" data-id="${u.id}">${u.ativo ? 'Desativar' : 'Ativar'}</button><button class="btn sm dan" data-u="del" data-id="${u.id}">Excluir</button></div></td></tr>`).join('')
			: `<tr><td colspan="7" class="empty">${apps.length ? 'Nenhum usuário encontrado.' : 'Cadastre uma <a href="#aplicacoes">aplicação</a> antes de criar usuários.'}</td></tr>`;
		const ini = r.total ? (r.pagina - 1) * r.por_pagina + 1 : 0;
		$('#upinfo').textContent = `${nf(ini)}–${nf(Math.min(r.total, r.pagina * r.por_pagina))} de ${nf(r.total)}`;
		$('#uprev').disabled = r.pagina <= 1; $('#unext').disabled = r.pagina * r.por_pagina >= r.total;
	} catch (e) { falha(e); }
}
let ut; $('#ubusca').addEventListener('input', () => { clearTimeout(ut); ut = setTimeout(() => { uf.busca = $('#ubusca').value.trim(); uf.pag = 1; rUsers(); }, 300); });
$('#ust').addEventListener('change', () => { uf.ativo = $('#ust').value; uf.pag = 1; rUsers(); });
$('#uprev').addEventListener('click', () => { uf.pag--; rUsers(); });
$('#unext').addEventListener('click', () => { uf.pag++; rUsers(); });
$('#novoUser').addEventListener('click', () => {
	if (!apps.length) { toast('Cadastre uma aplicação primeiro'); return; }
	openM(`<h2>Novo usuário</h2><form id="fnu" novalidate>
	<div class="field"><label for="nua">Aplicação</label><select id="nua">${apps.map(a => `<option value="${esc(a.slug)}" ${a.slug === uf.app ? 'selected' : ''}>${esc(a.nome)}${a.ativa ? '' : ' (desativada)'}</option>`).join('')}</select></div>
	<div class="field"><label for="nun">Nome de usuário</label><input id="nun" maxlength="60" autocomplete="off" placeholder="ex.: maria.souza" class="mono"><span class="hint">Sem acentos nem espaços. Gravado em minúsculas.</span></div>
	<div class="field"><label for="nup">Senha inicial</label><div class="pw"><input id="nup" autocomplete="new-password" minlength="8"><button type="button" class="btn sm" id="gen">Gerar</button></div><span class="hint">Mínimo de 8 caracteres. Repasse ao usuário por um canal seguro.</span></div>
	${contatoHtml({})}
	<div id="nuperms"></div>
	<label class="chk"><input type="checkbox" id="nuat" checked> Ativo</label>
	<div class="errtxt" id="nuerr"></div><div class="acts"><button type="button" class="btn" data-x>Cancelar</button><button class="btn pri">Criar usuário</button></div></form>`, () => {
		$('#gen').addEventListener('click', () => { $('#nup').value = gerarSenha(); });
		const caixas = () => { const a = appDe($('#nua').value); $('#nuperms').innerHTML = permsHtml(a, []); };
		$('#nua').addEventListener('change', caixas); caixas();
		$('#fnu').addEventListener('submit', async e => {
			e.preventDefault();
			try { const r = await api('POST', 'admin/usuarios', { aplicacao: $('#nua').value, usuario: $('#nun').value, senha: $('#nup').value, ativo: $('#nuat').checked, email: $('#cte').value, celular: $('#ctc').value, permissoes: permsMarcadas() }); closeM(); toast('Usuário ' + r.usuario.usuario + ' criado'); uf.app = r.usuario.aplicacao; rUsers(); }
			catch (err) { $('#nuerr').textContent = err.message; }
		});
	});
});
$('#utb').addEventListener('click', e => {
	const b = e.target.closest('[data-u]'); if (!b) return;
	const u = ulist.find(x => x.id === +b.dataset.id); if (!u) return;
	if (b.dataset.u === 'tg') api('PATCH', 'admin/usuarios/' + u.id, { ativo: !u.ativo }).then(() => { toast(u.usuario + (u.ativo ? ' desativado' : ' ativado')); rUsers(); }, falha);
	if (b.dataset.u === 'del') confirmar('Excluir ' + u.usuario + '?', `O usuário sai de <b>${esc(u.app_nome)}</b> e isso não pode ser desfeito. Para só bloquear o acesso, use Desativar.`, 'Excluir', true,
		async () => { await api('DELETE', 'admin/usuarios/' + u.id); toast('Usuário excluído'); rUsers(); });
	if (b.dataset.u === 'ed') editarUsuario(u);
});
function editarUsuario(u) {
	const a = appDe(u.aplicacao), tem = (a.permissoes || []).length;
	openM(`<h2>Editar ${esc(u.usuario)}</h2><p class="hint">${esc(u.app_nome)}. A mudança vale a partir do próximo login.</p><form id="feu" novalidate>
	<div class="field"><label for="eun">Nome de usuário</label><input id="eun" maxlength="60" autocomplete="off" autocapitalize="none" spellcheck="false" class="mono" value="${esc(u.usuario)}"><span class="hint">Sem acentos nem espaços. Pode ser um e-mail.</span></div>
	<p class="nota" id="eunota" hidden>A pessoa passa a entrar com o nome novo. Se a aplicação usa o nome de usuário para achar os dados dela ou para enviar e-mail, isso pode parar de funcionar. Na dúvida, mantenha o nome atual.</p>
	${contatoHtml(u)}
	<div class="field"><label for="eup">Nova senha (opcional)</label><div class="pw"><input id="eup" autocomplete="new-password" minlength="8" placeholder="em branco, mantém a atual"><button type="button" class="btn sm" id="gen">Gerar</button></div></div>
	${permsHtml(a, u.permissoes || [])}
	<label class="chk"><input type="checkbox" id="euat" ${u.ativo ? 'checked' : ''}> Ativo (desmarque para bloquear o acesso)</label>
	<div class="errtxt" id="euerr" role="alert"></div><div class="acts"><button type="button" class="btn" data-x>Cancelar</button><button class="btn pri">Salvar</button></div></form>`, () => {
		const nome = () => $('#eun').value.trim().toLowerCase();
		$('#eun').addEventListener('input', () => { $('#eunota').hidden = nome() === u.usuario; });
		$('#gen').addEventListener('click', () => { $('#eup').value = gerarSenha(); });
		$('#feu').addEventListener('submit', async ev => {
			ev.preventDefault(); $('#euerr').textContent = '';
			// Só vai o que mudou: não desfaz uma alteração feita em outra aba.
			const c = {}, perms = permsMarcadas(), email = $('#cte').value.trim(), cel = $('#ctc').value.trim();
			if (nome() !== u.usuario) c.usuario = nome();
			if (email !== (u.email || '')) c.email = email;
			if (cel !== fCel(u.celular)) c.celular = cel;
			if ($('#eup').value) c.senha = $('#eup').value;
			if ($('#euat').checked !== u.ativo) c.ativo = $('#euat').checked;
			if (tem && perms.join() !== (u.permissoes || []).join()) c.permissoes = perms;
			if (!Object.keys(c).length) { closeM(); return; }
			try { await api('PATCH', 'admin/usuarios/' + u.id, c); closeM(); toast('Usuário atualizado'); rUsers(); } catch (err) { $('#euerr').textContent = err.message; }
		});
	});
}

/* ---------- cadastros feitos pelo próprio usuário ---------- */
let clist = [], mail = {};
// window.AUT2X_LINK_CADASTRO só existe na prévia.
const linkCad = slug => window.AUT2X_LINK_CADASTRO ? window.AUT2X_LINK_CADASTRO(slug) : new URL('../cadastro/' + slug, API).href;
function badge() { const b = $('#cbdg'); b.textContent = clist.length; b.hidden = !clist.length; }
async function contarCads() { try { clist = (await api('GET', 'admin/cadastros')).cadastros; badge(); } catch (e) { /* o aviso aparece na própria tela */ } }
async function rCads() {
	try {
		const [r, c] = await Promise.all([api('GET', 'admin/cadastros'), api('GET', 'admin/config')]);
		clist = r.cadastros; mail = c.email; badge();
	} catch (e) { falha(e); return; }
	$('#cadl').innerHTML = clist.length ? `<div class="tw"><table class="stack"><thead><tr><th>Usuário</th><th>Aplicação</th><th>E-mail</th><th>Celular</th><th>Pedido em</th><th></th></tr></thead><tbody>${clist.map(c => `<tr><td><b class="mono">${esc(c.usuario)}</b></td><td>${appb(c.app_nome, c.app_cor)}</td><td class="qb">${esc(c.email)}</td><td><div class="nw">${esc(fCel(c.celular))}${c.mesmo_celular ? `<small class="alerta">Mesmo celular de ${esc(c.mesmo_celular)}</small>` : ''}${c.mesma_conexao > 1 ? `<small class="alerta">${nf(c.mesma_conexao)} pedidos da mesma conexão</small>` : ''}</div></td><td class="nw">${fDT(c.criado_em)}</td><td><div class="acts"><button class="btn sm pri" data-k="ok" data-id="${c.id}">Aprovar</button><button class="btn sm dan" data-k="no" data-id="${c.id}">Recusar</button></div></td></tr>`).join('')}</tbody></table></div>`
		: '<div class="card empty">Nenhum cadastro esperando aprovação.</div>';
	$('#cada').innerHTML = apps.map(a => { const k = a.cadastro; return `<tr><td>${appb(a.nome, a.cor)}</td><td>${k.aberto ? tag(true, 'Aberto') : '<span class="tag mu">Fechado</span>'}</td><td>${k.aberto ? ((k.aprovacao ? 'Espera você' : 'Entra direto') + (k.confirma_email ? '<small class="ctt">Confirma o e-mail</small>' : '')) : '<span class="hint">—</span>'}</td><td>${k.aberto ? `<div class="lnk"><a class="mono" href="${esc(linkCad(a.slug))}" target="_blank" rel="noopener">${esc(linkCad(a.slug))}</a></div>` : '<span class="hint">—</span>'}</td><td><div class="acts">${k.aberto ? `<button class="btn sm" data-k="cp" data-id="${a.id}">Copiar link</button>` : ''}<button class="btn sm" data-k="cf" data-id="${a.id}">Configurar</button></div></td></tr>`; }).join('') || '<tr><td colspan="5" class="empty">Nenhuma aplicação cadastrada.</td></tr>';
}
$('#v-cadastros').addEventListener('click', e => {
	const b = e.target.closest('[data-k]'); if (!b) return;
	const k = b.dataset.k, id = +b.dataset.id;
	if (k === 'cp' || k === 'cf') {
		const a = apps.find(x => x.id === id); if (!a) return;
		if (k === 'cp') { copy(linkCad(a.slug)); return; }
		const ini = (a.permissoes || []).filter(p => p.inicial).map(p => p.codigo), tem = (a.permissoes || []).length;
		openM(`<h2>Cadastro em ${esc(a.nome)}</h2><form id="fcc" novalidate>
		<label class="chk"><input type="checkbox" id="kab" ${a.cadastro.aberto ? 'checked' : ''}> Deixar o usuário criar a própria conta</label>
		<label class="chk"><input type="checkbox" id="kap" ${a.cadastro.aprovacao ? 'checked' : ''}> Esperar a minha aprovação antes de liberar o acesso</label>
		${mail.configurado || a.cadastro.confirma_email ? `<label class="chk"><input type="checkbox" id="kce" ${a.cadastro.confirma_email ? 'checked' : ''}> Exigir a confirmação do e-mail por link</label>` : ''}
		${tem ? `<p class="hint" style="margin:0 0 6px">Permissões que já vêm marcadas em quem se cadastra. Na aprovação você ainda pode mudar.</p>${permsHtml(a, ini)}` : ''}
		<div class="errtxt" id="kerr"></div><div class="acts"><button type="button" class="btn" data-x>Cancelar</button><button class="btn pri">Salvar</button></div></form>`,
		() => $('#fcc').addEventListener('submit', async ev => {
			ev.preventDefault();
			try {
				const r = await api('PUT', 'admin/aplicacoes/' + a.id + '/cadastro', { aberto: $('#kab').checked, aprovacao: $('#kap').checked, ...($('#kce') ? { confirma_email: $('#kce').checked } : {}), ...(tem ? { iniciais: permsMarcadas() } : {}) });
				Object.assign(a, r.aplicacao); closeM(); toast('Cadastro atualizado'); rCads();
			} catch (err) { $('#kerr').textContent = err.message; }
		}));
		return;
	}
	const c = clist.find(x => x.id === id); if (!c) return;
	if (k === 'no') confirmar('Recusar ' + c.usuario + '?', `O pedido de conta em <b>${esc(c.app_nome)}</b> e os dados dele são apagados. A pessoa não recebe aviso.`, 'Recusar', true,
		async () => { await api('DELETE', 'admin/cadastros/' + id); toast('Pedido recusado'); rCads(); });
	if (k === 'ok') {
		const a = appDe(c.aplicacao), ps = a.permissoes || [];
		openM(`<h2>Aprovar ${esc(c.usuario)}</h2><p class="hint">${esc(c.app_nome)} · ${esc(c.email)}</p><form id="fok" novalidate>${ps.length ? permsHtml(a, ps.filter(p => p.inicial).map(p => p.codigo)) : ''}<p class="hint">${mail.configurado ? 'A pessoa recebe um e-mail avisando que já pode entrar.' : 'Ela não recebe aviso automático: avise pelo e-mail ou pelo celular ' + esc(fCel(c.celular)) + '.'}</p><div class="errtxt" id="okerr"></div><div class="acts"><button type="button" class="btn" data-x>Cancelar</button><button class="btn pri">Aprovar cadastro</button></div></form>`,
		() => $('#fok').addEventListener('submit', async ev => {
			ev.preventDefault(); const bt = ev.target.querySelector('.pri'); bt.disabled = true;
			try { const r = await api('POST', 'admin/cadastros/' + id + '/aprovar', { permissoes: permsMarcadas() }); closeM(); toast(r.avisado === false ? 'Aprovado, mas o e-mail de aviso não saiu' : 'Cadastro aprovado'); rCads(); }
			catch (err) { bt.disabled = false; $('#okerr').textContent = err.message; }
		}));
	}
});

/* ---------- permissões ---------- */
// Rascunho em edição: sobrevive à troca de tela até salvar ou descartar.
const pd = { app: '', linhas: [], ids: [], sujo: false };
function carregarPerms(slug) {
	const a = appDe(slug), ps = a.permissoes || [];
	pd.app = slug; pd.sujo = false; pd.ids = ps.map(p => p.id);
	pd.linhas = ps.map(p => ({ id: p.id, codigo: p.codigo, nome: p.nome }));
}
function trocarPerms(slug, depois) {
	const ir = () => { carregarPerms(slug); depois(); };
	if (pd.sujo && slug !== pd.app) confirmar('Descartar as alterações?', `As permissões de <b>${esc(appDe(pd.app).nome)}</b> foram alteradas e ainda não foram salvas.`, 'Descartar', true, async () => ir());
	else if (!pd.sujo) ir(); else depois();
}
const abrirPerms = slug => trocarPerms(slug, () => { if (location.hash === '#permissoes') rPerms(); else location.hash = '#permissoes'; });
function rPerms() {
	if (!apps.length) { $('#pchips').innerHTML = ''; $('#pbox').innerHTML = '<div class="card empty">Cadastre uma <a href="#aplicacoes">aplicação</a> antes de definir permissões.</div>'; return; }
	if (!pd.sujo || !apps.some(a => a.slug === pd.app)) carregarPerms(apps.some(a => a.slug === pd.app) ? pd.app : apps[0].slug);
	chips($('#pchips'), pd.app, null, c => trocarPerms(c, rPerms));
	desenharPerms();
}
function desenharPerms() {
	const a = appDe(pd.app);
	if (!pd.linhas.length && !pd.sujo) {
		$('#pbox').innerHTML = `<div class="card empty"><h2>${esc(a.nome)} não usa autorização</h2><p>O login dela só confere usuário e senha, e a resposta não traz lista de permissões. Se quiser usar, comece pela lista genérica ou monte a sua. A chave da aplicação não muda.</p><div class="acts" style="justify-content:center"><button class="btn pri" data-p="modelo">Usar a lista genérica</button><button class="btn" data-p="linha">Começar do zero</button></div></div>`;
		return;
	}
	$('#pbox').innerHTML = `<div class="tw"><table class="pm"><thead><tr><th>Código</th><th>Nome no painel</th><th></th></tr></thead><tbody>${pd.linhas.map((l, i) => `<tr><td><input class="mono" value="${esc(l.codigo)}" maxlength="60" data-l="${i}" data-k="codigo" aria-label="Código da permissão ${i + 1}" placeholder="recurso.acao" spellcheck="false" autocapitalize="none"></td><td><input value="${esc(l.nome)}" maxlength="100" data-l="${i}" data-k="nome" aria-label="Nome da permissão ${i + 1}" placeholder="ex.: Ver agenda"></td><td class="c"><button class="x" data-p="tira" data-i="${i}" aria-label="Remover a permissão ${esc(l.codigo)}" title="Remover permissão">×</button></td></tr>`).join('')}</tbody></table></div>
	<div class="acts" style="margin-top:12px"><button class="btn sm" data-p="linha">Adicionar permissão</button></div>
	<p class="hint">O código é o que a aplicação recebe no login: use o formato <code>recurso.acao</code>, em minúsculas e sem acento. Para criar uma permissão própria desta aplicação, clique em <b>Adicionar permissão</b>.</p>
	<div class="errtxt" id="perr" role="alert"></div>
	<div class="acts"><button class="btn pri" data-p="salvar">Salvar permissões</button><button class="btn" data-p="descartar">Descartar alterações</button></div>`;
	marcarSujo(pd.sujo);
}
function marcarSujo(v) { pd.sujo = v; $('#pbox').querySelectorAll('[data-p=salvar],[data-p=descartar]').forEach(b => { b.disabled = !v; }); }
async function salvarPerms() {
	const r = await api('PUT', 'admin/aplicacoes/' + pd.app + '/permissoes', {
		permissoes: pd.linhas.map(l => ({ id: l.id, codigo: l.codigo.trim().toLowerCase(), nome: l.nome }))
	});
	Object.assign(appDe(pd.app), r); carregarPerms(pd.app); desenharPerms(); toast('Permissões salvas');
}
$('#pbox').addEventListener('input', e => {
	const t = e.target;
	if (t.dataset.k) pd.linhas[+t.dataset.l][t.dataset.k] = t.value;
	marcarSujo(true);
});
$('#pbox').addEventListener('click', async e => {
	const b = e.target.closest('[data-p]'); if (!b) return;
	const p = b.dataset.p, i = +b.dataset.i;
	if (p === 'salvar') {
		$('#perr').textContent = '';
		const erro = err => { $('#perr').textContent = err.message; };
		const fora = pd.ids.filter(id => !pd.linhas.some(l => l.id === id)).length;
		if (fora) confirmar('Remover ' + (fora === 1 ? '1 permissão?' : fora + ' permissões?'), 'Os usuários que têm o que você removeu deixam de ter no próximo login. Isso não pode ser desfeito.', 'Salvar e remover', true, () => salvarPerms().catch(erro));
		else { b.disabled = true; try { await salvarPerms(); } catch (err) { b.disabled = false; erro(err); } }
		return;
	}
	if (p === 'descartar') { carregarPerms(pd.app); desenharPerms(); return; }
	if (p === 'modelo') { let m; try { m = (await api('GET', 'admin/aplicacoes/' + pd.app + '/permissoes')).modelo; } catch (err) { falha(err); return; } pd.linhas = m.map(l => ({ codigo: l.codigo, nome: l.nome })); }
	if (p === 'linha') pd.linhas.push({ codigo: '', nome: '' });
	if (p === 'tira') pd.linhas.splice(i, 1);
	pd.sujo = true; desenharPerms();
	if (p === 'linha') $('#pbox').querySelector('tbody tr:last-child input').focus();
});

/* ---------- logs ---------- */
const lf = { app: '', res: '', dias: '7', busca: '', pag: 1 };
const lquery = () => { const q = new URLSearchParams({ dias: lf.dias }); if (lf.app) q.set('aplicacao', lf.app); if (lf.res) q.set('resultado', lf.res); if (lf.busca) q.set('busca', lf.busca); return q; };
async function rLogs() {
	chips($('#lchips'), lf.app, 'Geral', c => { lf.app = c; lf.pag = 1; rLogs(); });
	$('#lres').value = lf.res; $('#lper').value = lf.dias; $('#lbusca').value = lf.busca;
	const a = apps.find(x => x.slug === lf.app);
	$('#ltit').textContent = a ? 'Logs de ' + a.nome : 'Logs de autenticação';
	$('#lsub').textContent = a ? 'Tentativas de login recebidas com a chave de ' + a.nome + '.' : 'Visão geral: todas as aplicações, chamadas com chave inválida, API de admin e logins no painel.';
	const q = lquery(); q.set('pagina', lf.pag); q.set('por_pagina', 50);
	try {
		const r = await api('GET', 'admin/logs?' + q), t = r.totais, tot = t.sucesso + t.falha, pct = n => tot ? (100 * n / tot).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + '%' : '';
		const kpi = (n, l, d) => `<div class="card kpi"><div class="n">${n}</div><div class="l">${l}</div><div class="d hint">${d}</div></div>`;
		$('#lkpis').innerHTML = kpi(nf(tot), 'Tentativas no período', '') + kpi(nf(t.sucesso), 'Sucessos', pct(t.sucesso)) + kpi(nf(t.falha), 'Falhas', pct(t.falha)) + kpi(nf(t.usuarios), 'Usuários distintos com sucesso', '');
		$('#ltb').innerHTML = r.logs.length ? r.logs.map(l => `<tr><td class="nw">${fDTs(l.em)}</td><td>${appb(l.app_nome, l.app_cor)}</td><td class="mono">${esc(l.usuario)}</td><td>${tag(l.sucesso)}</td><td>${esc(l.motivo || '—')}${l.origem !== 'api' ? ` <span class="tag mu">${esc(ORIGEM[l.origem] || l.origem)}</span>` : ''}</td><td class="mono nw">${esc(l.ip)}</td></tr>`).join('')
			: '<tr><td colspan="6" class="empty">Nenhum registro no período.</td></tr>';
		const ini = r.total ? (r.pagina - 1) * r.por_pagina + 1 : 0;
		$('#lpinfo').textContent = `${nf(ini)}–${nf(Math.min(r.total, r.pagina * r.por_pagina))} de ${nf(r.total)}`;
		$('#lprev').disabled = r.pagina <= 1; $('#lnext').disabled = r.pagina * r.por_pagina >= r.total;
	} catch (e) { falha(e); }
}
$('#lres').addEventListener('change', () => { lf.res = $('#lres').value; lf.pag = 1; rLogs(); });
$('#lper').addEventListener('change', () => { lf.dias = $('#lper').value; lf.pag = 1; rLogs(); });
let lt; $('#lbusca').addEventListener('input', () => { clearTimeout(lt); lt = setTimeout(() => { lf.busca = $('#lbusca').value.trim(); lf.pag = 1; rLogs(); }, 300); });
$('#lprev').addEventListener('click', () => { lf.pag--; rLogs(); });
$('#lnext').addEventListener('click', () => { lf.pag++; rLogs(); });
$('#csv').addEventListener('click', () => { const u = API + 'admin/logs.csv?' + lquery(); window.AUT2X_BAIXAR ? window.AUT2X_BAIXAR(u) : (location.href = u); });

/* ---------- testar ---------- */
const LOGIN_URL = API + 'login';
let lang = 'php';
const SNIP = {
	php: () => `<?php\n// config.php fora da pasta pública: define('AUT2X_KEY', 'a2x_...');\n$ch = curl_init('${LOGIN_URL}');\ncurl_setopt_array($ch, [\n  CURLOPT_POST => true,\n  CURLOPT_RETURNTRANSFER => true,\n  CURLOPT_TIMEOUT => 10,\n  CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Aut2x-Key: ' . AUT2X_KEY],\n  CURLOPT_POSTFIELDS => json_encode(['usuario' => $usuario, 'senha' => $senha]),\n]);\n$resp = json_decode(curl_exec($ch), true);\nif (!empty($resp['ok'])) {\n  // login aprovado\n  $permissoes = $resp['permissoes'] ?? [];\n  if (in_array('registros.editar', $permissoes, true)) {\n    // pode editar\n  }\n}`,
	js: () => `// Node 18+ (no servidor). A chave vem de process.env.AUT2X_KEY\nconst r = await fetch('${LOGIN_URL}', {\n  method: 'POST',\n  headers: { 'Content-Type': 'application/json', 'X-Aut2x-Key': process.env.AUT2X_KEY },\n  body: JSON.stringify({ usuario, senha }),\n});\nconst { ok, permissoes = [] } = await r.json();\nif (ok) {\n  // login aprovado\n  const podeEditar = permissoes.includes('registros.editar');\n}`,
	py: () => `# pip install requests · a chave vem de os.environ["AUT2X_KEY"]\nimport os, requests\nr = requests.post(\n    "${LOGIN_URL}",\n    json={"usuario": usuario, "senha": senha},\n    headers={"X-Aut2x-Key": os.environ["AUT2X_KEY"]},\n    timeout=10,\n)\ndados = r.json()\nif dados.get("ok"):  # login aprovado\n    pode_editar = "registros.editar" in dados.get("permissoes", [])`,
	sh: () => `curl -X POST '${LOGIN_URL}' \\\n  -H 'Content-Type: application/json' \\\n  -H 'X-Aut2x-Key: a2x_...' \\\n  -d '{"usuario":"maria.souza","senha":"..."}'`
};
function rTest() {
	const cur = $('#tapp').value;
	$('#tapp').innerHTML = apps.map(a => `<option value="${esc(a.slug)}" ${a.slug === cur ? 'selected' : ''}>${esc(a.nome)}${!a.ativa ? ' (desativada)' : !a.tem_chave ? ' (chave revogada)' : ''}</option>`).join('');
	$('#snip').textContent = SNIP[lang]();
}
$('#stabs').addEventListener('click', e => { const b = e.target.closest('button'); if (!b) return; lang = b.dataset.l; document.querySelectorAll('#stabs button').forEach(x => x.classList.toggle('on', x === b)); $('#snip').textContent = SNIP[lang](); });
$('#cpsn').addEventListener('click', () => copy($('#snip').textContent));
$('#ftest').addEventListener('submit', async e => {
	e.preventDefault();
	if (!$('#tapp').value) { toast('Cadastre uma aplicação primeiro'); return; }
	try {
		const t0 = performance.now(), r = await api('POST', 'admin/testar', { aplicacao: $('#tapp').value, usuario: $('#tuser').value, senha: $('#tpass').value }), ms = Math.round(performance.now() - t0);
		$('#tres').innerHTML = `<div class="resp">${r.status === 200 ? '<span class="tag ok">' : '<span class="tag no">'}HTTP ${r.status}</span><span class="hint">${ms} ms</span>${r.motivo_no_log ? `<span class="hint">Motivo registrado no log: <b>${esc(r.motivo_no_log)}</b></span>` : ''}</div><pre>${esc(JSON.stringify(r.resposta, null, 2))}</pre><p class="hint">A aplicação recebe só o corpo acima. O motivo real da falha fica apenas no log.</p>`;
	} catch (err) { falha(err); }
});

/* ---------- configurações ---------- */
async function rConfig() {
	$('#cbase').textContent = API + 'admin/…';
	try {
		const [k, c] = await Promise.all([api('GET', 'admin/chave-admin'), api('GET', 'admin/config')]);
		akRender(k);
		$('#clim').value = c.limite_tentativas; $('#cret').value = c.retencao_dias; $('#cip').value = c.cabecalho_ip; $('#cpriv').value = c.contato_privacidade;
		$('#mbox').innerHTML = c.email.configurado ? `<div class="key"><code>${esc(c.email.remetente)}</code><span class="tag ok">Configurado</span></div><p class="hint">${c.email.avisar ? 'Cada pedido novo gera um aviso para <b>' + esc(c.email.avisar) + '</b>.' : 'Nenhum e-mail definido para avisar você dos pedidos novos (campo <code>avisar</code>).'} O Aut2x envia no máximo ${nf(c.email.limite_dia)} mensagens por dia.</p>` : '<div class="key"><code>Sem caixa de envio</code><span class="tag mu">Desligado</span></div><p class="hint">Preencha <code>url</code> e <code>email</code> no <code>config.php</code> do servidor. A senha da caixa fica só lá e nunca aparece no painel.</p>';
		$('#fmail').hidden = !c.email.configurado;
	} catch (e) { falha(e); }
}
function akRender(k) {
	$('#akbox').innerHTML = `<div class="key"><code>${k.ativa ? 'a2xadm_••••••••••••' + esc(k.fim) : 'Nenhuma chave: API de admin desligada'}</code>${k.ativa ? '<span class="tag ok">Ativa</span>' : '<span class="tag mu">Desligada</span>'}</div>${k.ativa ? `<p class="hint" style="margin:0 0 12px">Gerada em ${fDT(k.criada_em)}.</p>` : ''}<div class="acts"><button class="btn pri" id="akn">${k.ativa ? 'Gerar nova chave' : 'Gerar chave de admin'}</button>${k.ativa ? '<button class="btn dan" id="akr">Revogar</button>' : ''}</div>`;
	$('#akn').addEventListener('click', () => {
		const gera = async () => { const r = await api('POST', 'admin/chave-admin'); akRender(r); mostrarChave('Chave de admin gerada', 'Guarde como uma senha. Para o Claude gerir usuários pelo chat, salve-a como segredo AUT2X_ADMIN_KEY no ambiente dele.', r.chave); };
		k.ativa ? confirmar('Gerar nova chave de admin?', 'A chave atual deixa de funcionar na hora.', 'Gerar nova chave', false, gera) : gera().catch(falha);
	});
	if (k.ativa) $('#akr').addEventListener('click', () => confirmar('Revogar a chave de admin?', 'A API de administração fica desligada até que uma nova chave seja gerada. O painel continua funcionando.', 'Revogar', true, async () => { akRender(await api('DELETE', 'admin/chave-admin')); toast('Chave revogada'); }));
}
$('#fcfg').addEventListener('submit', async e => {
	e.preventDefault();
	try { await api('POST', 'admin/config', { limite_tentativas: +$('#clim').value, retencao_dias: +$('#cret').value, cabecalho_ip: $('#cip').value, contato_privacidade: $('#cpriv').value }); toast('Configurações salvas'); } catch (err) { falha(err); }
});
$('#fmail').addEventListener('submit', async e => {
	e.preventDefault(); const b = e.target.querySelector('button'); $('#merr').textContent = ''; b.disabled = true;
	try { await api('POST', 'admin/email-teste', { para: $('#mpara').value }); toast('Teste enviado. Confira a caixa de entrada'); } catch (err) { $('#merr').textContent = err.message; }
	b.disabled = false;
});
$('#fsenha').addEventListener('submit', async e => {
	e.preventDefault(); $('#serr').textContent = '';
	try { await api('POST', 'painel/senha', { atual: $('#sa').value, nova: $('#sn').value }); $('#sa').value = $('#sn').value = ''; toast('Senha alterada'); } catch (err) { $('#serr').textContent = err.message; }
});

iniciar();
})();
