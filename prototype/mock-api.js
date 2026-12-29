/* Aut2x · API simulada da prévia.
 * A prévia (prototype/) usa os MESMOS arquivos do painel real (public/painel/) e troca só o servidor:
 * as chamadas para window.AUT2X_API são respondidas aqui, no navegador, com dados fictícios.
 * Regras espelham aut2x-privado/src (mensagens, códigos de erro, bloqueio 429, motivos do log).
 * Nada é enviado para fora e tudo volta ao estado inicial quando a página é recarregada. */
(function () {
'use strict';
const BASE = window.AUT2X_API;
const VERSAO = window.AUT2X_VERSAO || '2.1.0';
const DEMO = { admin: 'roberto', senha: 'previa-aut2x', codigo: 'codigo-da-previa', senhaUsuarios: 'aut2x2026' };
const LIMITE_JANELA = 15 * 60e3;

/* gerador pseudoaleatório fixo: a prévia mostra sempre os mesmos dados */
let semente = 20261210;
const rnd = () => { semente = (semente * 1664525 + 1013904223) >>> 0; return semente / 4294967296; };
const pick = a => a[Math.floor(rnd() * a.length)];
const hex = n => Array.from(crypto.getRandomValues(new Uint8Array(n / 2)), b => b.toString(16).padStart(2, '0')).join('');
const agora = () => Date.now();
const iso = t => new Date(t).toISOString().replace(/\.\d+Z$/, 'Z');

class Erro { constructor(status, erro, mensagem) { this.status = status; this.corpo = { ok: false, erro, mensagem }; } }
const falhar = (status, erro, mensagem) => { throw new Erro(status, erro, mensagem); };

/* ---------- estado ---------- */
const st = {
	instalado: !/[?&]instalar\b/.test(location.search),
	admins: [{ usuario: DEMO.admin, senha: DEMO.senha }],
	sessao: null, csrf: hex(32),
	cfg: { limite_tentativas: 10, retencao_dias: 180, cabecalho_ip: '', fuso: 'America/Sao_Paulo' },
	chaveAdmin: { ativa: true, fim: 'c41e', criada_em: iso(agora() - 9 * 864e5) },
	apps: [], usuarios: [], logs: [], seq: { app: 0, usu: 0, log: 0 }
};
if (!st.instalado) st.admins = [];

const APPS = [
	['interpres', 'Interpres', 'Sistema de tradução e interpretação', '#0f766e', true, true],
	['assesspro', 'AssessPro', 'Avaliações e relatórios de desempenho', '#7c3aed', true, true],
	['agenda-clinica', 'Agenda Clínica', 'Agendamento de consultas', '#c2410c', true, true],
	['portal-legado', 'Portal Legado', 'Sistema antigo, em desativação', '#475569', false, false]
];
const NOMES = ['maria.souza', 'joao.pereira', 'ana.lima', 'carlos.melo', 'beatriz.rocha', 'pedro.alves', 'juliana.costa', 'rafael.nunes', 'fernanda.dias', 'lucas.martins', 'camila.ribeiro', 'gustavo.reis', 'patricia.gomes', 'diego.santos', 'larissa.moura', 'thiago.barros', 'aline.freitas', 'bruno.cardoso'];
const IPS = ['177.71.200.14', '189.6.34.102', '200.150.12.9', '191.252.110.40', '186.202.8.77', '143.208.65.3'];
const IP_ADMIN = '187.45.19.230';

for (const [slug, nome, descricao, cor, ativa, tem] of APPS) {
	const t = agora() - (40 + rnd() * 200) * 864e5;
	st.apps.push({ id: ++st.seq.app, slug, nome, descricao, cor, ativa, tem_chave: tem, chave_fim: tem ? hex(4) : '', chave_criada_em: tem ? iso(t + 3 * 864e5) : null, criada_em: iso(t), ip: IPS[st.seq.app] });
}
const qtd = { interpres: 12, assesspro: 8, 'agenda-clinica': 6, 'portal-legado': 3 };
for (const a of st.apps) {
	const nomes = NOMES.slice().sort(() => rnd() - .5).slice(0, qtd[a.slug]);
	for (const [i, u] of nomes.entries()) st.usuarios.push({ id: ++st.seq.usu, app_id: a.id, usuario: u, senha: DEMO.senhaUsuarios, ativo: a.ativa && i !== 3, criado_em: iso(Date.parse(a.criada_em) + (5 + rnd() * 30) * 864e5), ultimo_acesso: null });
}

/* lista genérica (espelha Aut2x_Permissoes::GENERICAS) e um exemplo de lista própria no Interpres */
const PERFIS = [['Administrador', 'A'], ['Gerente', 'G'], ['Editor', 'E'], ['Leitor', 'L'], ['Convidado', 'C']];
const GENERICAS = [['registros.ver', 'Ver registros', 'AGELC'], ['registros.criar', 'Criar registros', 'AGE'], ['registros.editar', 'Editar registros', 'AGE'], ['registros.excluir', 'Excluir registros', 'AG'], ['relatorios.ver', 'Ver relatórios', 'AGL'], ['dados.exportar', 'Exportar dados', 'AG'], ['dados.importar', 'Importar dados', 'AG'], ['financeiro.ver', 'Ver financeiro', 'AG'], ['usuarios.gerir', 'Gerir usuários', 'AG'], ['config.editar', 'Editar configurações', 'A']];
const INTERPRES = [['traduzir', 'Traduzir ao vivo', 'AGELC'], ['audio_mac', 'Usar o áudio do Mac', 'AGE'], ['legendas_plateia', 'Legendas para a plateia', 'AGE'], ['transcricao.salvar', 'Salvar transcrição', 'AGE'], ['config.editar', 'Editar configurações', 'A']];
st.seq.perm = st.seq.perfil = 0;
const montar = linhas => ({ permissoes: linhas.map(([codigo, nome]) => ({ id: ++st.seq.perm, codigo, nome })), perfis: PERFIS.map(([nome, k]) => ({ id: ++st.seq.perfil, nome, permissoes: linhas.filter(l => l[2].includes(k)).map(l => l[0]) })) });
for (const a of st.apps) {
	Object.assign(a, montar(a.slug === 'interpres' ? INTERPRES : GENERICAS));
	st.usuarios.filter(u => u.app_id === a.id).forEach((u, i) => { u.permissoes = i === 5 ? [] : i === 4 ? a.permissoes.slice(1, 3).map(p => p.codigo) : a.perfis[i ? 2 + i % 2 : 0].permissoes.slice(); });
}

const appPorId = id => st.apps.find(a => a.id === id) || null;
const appPorSlug = s => st.apps.find(a => a.slug === s) || null;
function log(t, app, usuario, sucesso, motivo, ip, origem) {
	st.logs.push({ id: ++st.seq.log, t, app_id: app ? app.id : null, usuario, sucesso, motivo, ip, origem: origem || 'api' });
}

/* 30 dias de histórico fictício */
(function historico() {
	const fim = agora(), ini = fim - 30 * 864e5;
	for (let t = ini; t < fim; t += (6 + rnd() * 34) * 60e3) {
		const h = new Date(t).getHours();
		if ((h < 7 || h > 21) && rnd() < .8) continue;
		const a = st.apps[rnd() < .45 ? 0 : rnd() < .6 ? 1 : rnd() < .85 ? 2 : 3];
		const us = st.usuarios.filter(u => u.app_id === a.id), u = pick(us), r = rnd();
		if (!a.ativa) { log(t, a, u.usuario, false, 'Aplicação desativada', a.ip); continue; }
		if (r < .9 && u.ativo) { log(t, a, u.usuario, true, '', a.ip); u.ultimo_acesso = iso(t); }
		else if (!u.ativo) log(t, a, u.usuario, false, 'Usuário inativo', a.ip);
		else if (r < .93) log(t, a, u.usuario, false, 'Senha incorreta', a.ip);
		else if (r < .985) log(t, a, pick(['admin', 'teste', 'root', 'maria.sousa', 'joao']), false, 'Usuário inexistente', a.ip);
		else log(t, null, pick(['admin', 'teste', 'user']), false, 'Chave de API inválida', pick(['45.155.205.233', '103.86.44.12', '91.240.118.7']));
	}
	/* um bloqueio por excesso de tentativas, há 2 dias */
	const ap = st.apps[1], alvo = st.usuarios.find(u => u.app_id === ap.id && u.ativo), t0 = fim - 2 * 864e5 + 3 * 36e5;
	for (let i = 0; i < 10; i++) log(t0 + i * 25e3, ap, alvo.usuario, false, 'Senha incorreta', ap.ip);
	for (let i = 0; i < 3; i++) log(t0 + 260e3 + i * 30e3, ap, alvo.usuario, false, 'Bloqueado: excesso de tentativas', ap.ip);
	/* logins no painel */
	for (let d = 28; d > 0; d -= 3 + Math.floor(rnd() * 3)) log(fim - d * 864e5 + 10 * 36e5, null, DEMO.admin, true, '', IP_ADMIN, 'painel');
	log(fim - 6 * 864e5 + 9 * 36e5, null, DEMO.admin, false, 'Senha incorreta', IP_ADMIN, 'painel');
	st.logs.sort((x, y) => x.t - y.t);
	st.logs.forEach((l, i) => { l.id = i + 1; });
	st.seq.log = st.logs.length;
})();

/* ---------- regras (espelham Core.php) ---------- */
const normalizar = u => String(u == null ? '' : u).trim().toLowerCase();
const USUARIO_OK = /^[a-z0-9._@-]{2,60}$/;
function bloqueado(app, usuario) {
	const lim = st.cfg.limite_tentativas; if (!lim) return false;
	const desde = agora() - LIMITE_JANELA;
	const ultOk = st.logs.reduce((m, l) => l.app_id === app.id && l.usuario === usuario && l.sucesso ? Math.max(m, l.id) : m, 0);
	return st.logs.filter(l => l.app_id === app.id && l.usuario === usuario && !l.sucesso && l.t >= desde && l.id > ultOk && ['Senha incorreta', 'Usuário inexistente', 'Usuário inativo'].includes(l.motivo)).length >= lim;
}
function autenticar(app, usuario, senha, origem) {
	const ip = origem === 'teste' ? IP_ADMIN : app.ip, nome = normalizar(usuario).slice(0, 60), t = agora();
	if (!app.ativa || !app.tem_chave) { const motivo = !app.ativa ? 'Aplicação desativada' : 'Chave de API revogada'; log(t, app, nome, false, motivo, ip, origem); return { status: 403, erro: 'chave_invalida', motivo }; }
	if (!nome || !senha) { log(t, app, nome, false, 'Usuário ou senha em branco', ip, origem); return { status: 401, erro: 'credenciais_invalidas', motivo: 'Usuário ou senha em branco' }; }
	if (bloqueado(app, nome)) { log(t, app, nome, false, 'Bloqueado: excesso de tentativas', ip, origem); return { status: 429, erro: 'muitas_tentativas', motivo: 'Bloqueado: excesso de tentativas' }; }
	const u = st.usuarios.find(x => x.app_id === app.id && x.usuario === nome);
	const motivo = !u ? 'Usuário inexistente' : u.senha !== senha ? 'Senha incorreta' : !u.ativo ? 'Usuário inativo' : '';
	if (motivo) { log(t, app, nome, false, motivo, ip, origem); return { status: 401, erro: 'credenciais_invalidas', motivo }; }
	log(t, app, nome, true, '', ip, origem); u.ultimo_acesso = iso(t);
	return { status: 200, erro: null, motivo: '', usuario: u };
}

/* ---------- formatação ---------- */
function fmtApp(a) {
	const us = st.usuarios.filter(u => u.app_id === a.id), d7 = agora() - 7 * 864e5, ls = st.logs.filter(l => l.app_id === a.id && l.t >= d7 && l.origem === 'api');
	return { id: a.id, slug: a.slug, nome: a.nome, descricao: a.descricao, cor: a.cor, ativa: a.ativa, tem_chave: a.tem_chave, chave_fim: a.chave_fim, chave_criada_em: a.chave_criada_em, criada_em: a.criada_em, permissoes: a.permissoes, perfis: a.perfis,
		usuarios: us.length, usuarios_ativos: us.filter(u => u.ativo).length, sucesso_7d: ls.filter(l => l.sucesso).length, falha_7d: ls.filter(l => !l.sucesso).length };
}
const mesmas = (x, y) => x.length === y.length && x.every(c => y.includes(c));
const perfilDe = (a, ps) => { const f = ps.length && a.perfis.find(x => mesmas(x.permissoes, ps)); return f ? f.nome : null; };
const fmtUsu = u => { const a = appPorId(u.app_id); return { id: u.id, usuario: u.usuario, aplicacao: a.slug, ativo: u.ativo, criado_em: u.criado_em, ultimo_acesso: u.ultimo_acesso, permissoes: u.permissoes, perfil: perfilDe(a, u.permissoes), app_nome: a.nome, app_cor: a.cor }; };
const fmtLog = l => { const a = appPorId(l.app_id); return { id: l.id, em: iso(l.t), aplicacao: a ? a.slug : null, app_nome: a ? a.nome : null, app_cor: a ? a.cor : null, usuario: l.usuario, sucesso: l.sucesso, motivo: l.motivo, ip: l.ip, origem: l.origem }; };
function filtrarLogs(q) {
	const dias = Math.max(1, Math.min(3650, +q.get('dias') || 7)), desde = agora() - dias * 864e5;
	const app = q.get('aplicacao') ? appPorSlug(q.get('aplicacao')) : null, res = q.get('resultado') || '', b = (q.get('busca') || '').trim().toLowerCase();
	return st.logs.filter(l => l.t >= desde && (!q.get('aplicacao') || (app && l.app_id === app.id)) && (res === '' || +l.sucesso === +res) && (!b || l.usuario.includes(b) || l.ip.includes(b))).sort((x, y) => y.t - x.t || y.id - x.id);
}
const totais = ls => ({ sucesso: ls.filter(l => l.sucesso).length, falha: ls.filter(l => !l.sucesso).length, usuarios: new Set(ls.filter(l => l.sucesso).map(l => l.app_id + ':' + l.usuario)).size });
const pagina = (q, lista) => { const pp = Math.max(1, Math.min(200, +q.get('por_pagina') || 50)), pg = Math.max(1, +q.get('pagina') || 1); return { itens: lista.slice((pg - 1) * pp, pg * pp), total: lista.length, pagina: pg, por_pagina: pp }; };
const diaLocal = t => { const d = new Date(t); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); };
const novaChave = (pref) => pref + hex(40);

/* ---------- validações ---------- */
function validarUsuario(nome) { if (!USUARIO_OK.test(nome)) falhar(400, 'usuario_invalido', 'Nome de usuário inválido: de 2 a 60 caracteres, só letras sem acento, números e . _ @ -'); }
function validarSenha(s) { s = String(s || ''); if (s.length < 8 || s.length > 200) falhar(400, 'senha_invalida', 'A senha precisa ter de 8 a 200 caracteres.'); }
function exigirApp(ref) { const a = typeof ref === 'number' ? appPorId(ref) : (appPorSlug(String(ref)) || appPorId(+ref)); if (!a) falhar(404, 'app_nao_encontrada', 'Aplicação não encontrada.'); return a; }
function exigirUsu(id) { const u = st.usuarios.find(x => x.id === id); if (!u) falhar(404, 'usuario_nao_encontrado', 'Usuário não encontrado.'); return u; }
/* "permissoes" (códigos) ou "perfil" (nome) do pedido; null = não mexe */
function permsDoPedido(a, corpo) {
	let cs = corpo.permissoes;
	if (cs === undefined) {
		if (!corpo.perfil) return null;
		const f = a.perfis.find(x => x.nome.toLowerCase() === String(corpo.perfil).toLowerCase());
		if (!f) falhar(400, 'perfil_invalido', 'O perfil "' + corpo.perfil + '" não existe nesta aplicação.');
		cs = f.permissoes;
	}
	if (!Array.isArray(cs)) falhar(400, 'permissao_invalida', 'Envie "permissoes" como uma lista de códigos.');
	for (const c of cs) if (!a.permissoes.some(p => p.codigo === c)) falhar(400, 'permissao_invalida', 'A permissão "' + c + '" não existe nesta aplicação.');
	return a.permissoes.map(p => p.codigo).filter(c => cs.includes(c));
}
function salvarCatalogo(a, corpo) {
	if (!Array.isArray(corpo.permissoes) || !Array.isArray(corpo.perfis)) falhar(400, 'catalogo_invalido', 'Envie "permissoes" e "perfis" como listas.');
	if (corpo.permissoes.length > 100 || corpo.perfis.length > 20) falhar(400, 'catalogo_invalido', 'São no máximo 100 permissões e 20 perfis por aplicação.');
	const novas = [], vistos = new Set();
	for (const p of corpo.permissoes) {
		const codigo = String(p.codigo || '').trim().toLowerCase();
		if (codigo.length > 60 || !/^[a-z0-9][a-z0-9_-]*(\.[a-z0-9_-]+)*$/.test(codigo)) falhar(400, 'codigo_invalido', 'Código de permissão inválido: "' + codigo + '". Use o formato recurso.acao, com letras minúsculas sem acento, números, _ ou -, até 60 caracteres.');
		if (vistos.has(codigo)) falhar(400, 'codigo_repetido', 'O código "' + codigo + '" está repetido.');
		vistos.add(codigo); novas.push({ id: p.id, codigo, nome: String(p.nome || '').trim() });
	}
	const nomes = new Set(), perfis = [];
	for (const f of corpo.perfis) {
		const nome = String(f.nome || '').trim(), k = nome.toLowerCase();
		if (!nome) falhar(400, 'perfil_invalido', 'Informe o nome de todos os perfis.');
		if (nomes.has(k)) falhar(400, 'perfil_repetido', 'O perfil "' + nome + '" está repetido.');
		if ((f.permissoes || []).some(c => !vistos.has(c))) falhar(400, 'permissao_invalida', 'O perfil "' + nome + '" usa uma permissão que não está na lista.');
		nomes.add(k); perfis.push({ id: ++st.seq.perfil, nome, permissoes: novas.map(p => p.codigo).filter(c => (f.permissoes || []).includes(c)) });
	}
	const de = {}; // código antigo -> novo (renomear mantém nos usuários)
	for (const p of novas) { const v = a.permissoes.find(x => x.id === p.id) || a.permissoes.find(x => x.codigo === p.codigo && !novas.some(n => n.id === x.id)); if (v) { de[v.codigo] = p.codigo; p.id = v.id; } else p.id = ++st.seq.perm; }
	for (const u of st.usuarios) if (u.app_id === a.id) { const tem = u.permissoes.map(c => de[c]); u.permissoes = novas.map(p => p.codigo).filter(c => tem.includes(c)); }
	a.permissoes = novas; a.perfis = perfis;
	return { permissoes: a.permissoes, perfis: a.perfis };
}
const slugify = s => String(s).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 60);

/* ---------- rotas ---------- */
function rotear(metodo, caminho, q, corpo, csrf) {
	const r = caminho.replace(/\/+$/, '');
	if (r === 'status' && metodo === 'GET') return [200, { ok: true, servico: 'Aut2x', versao: VERSAO, banco: 'ok', schema: '2' }];
	if (r === 'login') falhar(403, 'chave_invalida', 'Na prévia, use a tela Testar API.');

	if (metodo !== 'GET' && csrf !== st.csrf) falhar(403, 'csrf_invalido', 'Sessão expirada. Recarregue a página.');

	if (r.startsWith('painel/')) {
		const sessao = () => ({ ok: true, admin: { usuario: st.sessao }, csrf: st.csrf });
		if (r === 'painel/estado') return [200, { instalado: st.instalado, admin: st.sessao ? { usuario: st.sessao } : null, csrf: st.csrf, versao: VERSAO }];
		if (r === 'painel/instalar') {
			if (st.instalado) falhar(409, 'ja_instalado', 'O primeiro administrador já foi criado. Entre com ele.');
			if (corpo.codigo !== DEMO.codigo) falhar(403, 'codigo_invalido', 'Código de instalação incorreto.');
			const u = normalizar(corpo.usuario); validarUsuario(u);
			if (String(corpo.senha || '').length < 10) falhar(400, 'senha_invalida', 'A senha do administrador precisa ter de 10 a 200 caracteres.');
			st.admins.push({ usuario: u, senha: corpo.senha }); st.instalado = true; st.sessao = u; st.csrf = hex(32);
			return [201, sessao()];
		}
		if (r === 'painel/entrar') {
			const u = normalizar(corpo.usuario), d = agora() - LIMITE_JANELA;
			if (st.logs.filter(l => l.origem === 'painel' && !l.sucesso && l.t >= d && l.ip === IP_ADMIN).length >= 10) falhar(429, 'muitas_tentativas', 'Muitas tentativas erradas. Aguarde 15 minutos.');
			const a = st.admins.find(x => x.usuario === u && x.senha === corpo.senha);
			log(agora(), null, u, !!a, a ? '' : 'Senha incorreta', IP_ADMIN, 'painel');
			if (!a) falhar(401, 'credenciais_invalidas', 'Usuário ou senha incorretos.');
			st.sessao = a.usuario; st.csrf = hex(32);
			return [200, sessao()];
		}
		if (r === 'painel/sair') { st.sessao = null; st.csrf = hex(32); return [200, { ok: true, csrf: st.csrf }]; }
		if (r === 'painel/senha') {
			if (!st.sessao) falhar(401, 'nao_autenticado', 'Entre no painel para continuar.');
			const a = st.admins.find(x => x.usuario === st.sessao);
			if (a.senha !== corpo.atual) falhar(403, 'senha_atual_incorreta', 'A senha atual não confere.');
			if (String(corpo.nova || '').length < 10) falhar(400, 'senha_invalida', 'A nova senha precisa ter de 10 a 200 caracteres.');
			a.senha = corpo.nova; return [200, { ok: true }];
		}
	}
	if (!r.startsWith('admin/')) falhar(404, 'nao_encontrado', 'Endereço não encontrado.');
	if (!st.sessao) falhar(401, 'nao_autenticado', 'Entre no painel para continuar.');
	const p = r.slice(6).split('/');

	if (p[0] === 'resumo') {
		const dias = Math.max(1, Math.min(365, +q.get('dias') || 7)), d = agora() - dias * 864e5, d1 = agora() - 864e5;
		const per = st.logs.filter(l => l.t >= d);
		const serie = []; for (let i = 13; i >= 0; i--) serie.push({ dia: diaLocal(agora() - i * 864e5), ok: 0, falha: 0 });
		const ix = Object.fromEntries(serie.map(s => [s.dia, s])), d14 = Date.parse(serie[0].dia + 'T00:00:00');
		for (const l of st.logs) if (l.t >= d14) { const s = ix[diaLocal(l.t)]; if (s) l.sucesso ? s.ok++ : s.falha++; }
		return [200, { dias, totais: totais(per), totais_24h: totais(st.logs.filter(l => l.t >= d1)),
			aplicacoes: st.apps.map(a => { const f = fmtApp(a), ls = per.filter(l => l.app_id === a.id); return { aplicacao: a.slug, nome: a.nome, cor: a.cor, ativa: a.ativa, usuarios: f.usuarios, usuarios_ativos: f.usuarios_ativos, sucesso: ls.filter(l => l.sucesso).length, falha: ls.filter(l => !l.sucesso).length }; }),
			serie_14_dias: serie,
			falhas_recentes: st.logs.filter(l => !l.sucesso && l.t >= agora() - 7 * 864e5).sort((x, y) => y.t - x.t).slice(0, 8).map(fmtLog) }];
	}

	if (p[0] === 'aplicacoes') {
		if (p.length === 1 && metodo === 'GET') return [200, { aplicacoes: st.apps.map(fmtApp) }];
		if (p.length === 1 && metodo === 'POST') {
			const nome = String(corpo.nome || '').trim(); if (!nome || nome.length > 100) falhar(400, 'nome_invalido', 'Informe o nome da aplicação (até 100 caracteres).');
			const slug = slugify(corpo.slug || nome); if (!slug) falhar(400, 'slug_invalido', 'Identificador inválido: use letras, números e hífens.');
			if (appPorSlug(slug)) falhar(409, 'app_existente', 'Já existe uma aplicação com o identificador "' + slug + '".');
			const chave = novaChave('a2x_'), t = iso(agora());
			const a = { id: ++st.seq.app, slug, nome, descricao: String(corpo.descricao || ''), cor: corpo.cor || '#0f766e', ativa: true, tem_chave: true, chave_fim: chave.slice(-4), chave_criada_em: t, criada_em: t, ...montar(GENERICAS), ip: '203.0.113.' + (10 + st.seq.app) };
			st.apps.push(a); return [201, { ok: true, aplicacao: fmtApp(a), chave }];
		}
		const a = exigirApp(/^\d+$/.test(p[1]) ? +p[1] : p[1]);
		if (p[2] === 'permissoes' && metodo === 'GET') return [200, { permissoes: a.permissoes, perfis: a.perfis, modelo: montar(GENERICAS) }];
		if (p[2] === 'permissoes' && (metodo === 'PUT' || metodo === 'POST')) return [200, salvarCatalogo(a, corpo)];
		if (p[2] === 'chave' && metodo === 'POST') { const chave = novaChave('a2x_'); a.tem_chave = true; a.chave_fim = chave.slice(-4); a.chave_criada_em = iso(agora()); return [200, { ok: true, aplicacao: fmtApp(a), chave }]; }
		if (p[2] === 'chave' && metodo === 'DELETE') { a.tem_chave = false; a.chave_fim = ''; return [200, { ok: true, aplicacao: fmtApp(a) }]; }
		if (!p[2] && metodo === 'GET') return [200, { aplicacao: fmtApp(a) }];
		if (!p[2] && metodo === 'PATCH') {
			if ('nome' in corpo) { const n = String(corpo.nome || '').trim(); if (!n || n.length > 100) falhar(400, 'nome_invalido', 'Informe o nome da aplicação (até 100 caracteres).'); a.nome = n; }
			if ('descricao' in corpo) a.descricao = String(corpo.descricao || '');
			if ('cor' in corpo) { if (!/^#[0-9a-fA-F]{6}$/.test(corpo.cor)) falhar(400, 'cor_invalida', 'Cor inválida: use o formato #RRGGBB.'); a.cor = corpo.cor; }
			if ('ativa' in corpo) a.ativa = !!corpo.ativa;
			return [200, { ok: true, aplicacao: fmtApp(a) }];
		}
	}

	if (p[0] === 'usuarios') {
		if (p.length === 1 && metodo === 'GET') {
			const app = q.get('aplicacao') ? exigirApp(q.get('aplicacao')) : null, b = normalizar(q.get('busca')), at = q.get('ativo') || '';
			const lista = st.usuarios.filter(u => (!app || u.app_id === app.id) && (!b || u.usuario.includes(b)) && (at === '' || +u.ativo === +at)).sort((x, y) => appPorId(x.app_id).nome.localeCompare(appPorId(y.app_id).nome) || x.usuario.localeCompare(y.usuario));
			const pg = pagina(q, lista); return [200, { usuarios: pg.itens.map(fmtUsu), total: pg.total, pagina: pg.pagina, por_pagina: pg.por_pagina }];
		}
		if (p.length === 1 && metodo === 'POST') {
			const a = exigirApp(corpo.aplicacao || ''), nome = normalizar(corpo.usuario); validarUsuario(nome); validarSenha(corpo.senha);
			if (st.usuarios.some(u => u.app_id === a.id && u.usuario === nome)) falhar(409, 'usuario_existente', 'O usuário "' + nome + '" já existe em ' + a.nome + '.');
			const u = { id: ++st.seq.usu, app_id: a.id, usuario: nome, senha: corpo.senha, ativo: corpo.ativo !== false, criado_em: iso(agora()), ultimo_acesso: null, permissoes: permsDoPedido(a, corpo) || [] };
			st.usuarios.push(u); return [201, { ok: true, usuario: fmtUsu(u) }];
		}
		const u = exigirUsu(+p[1]);
		if (metodo === 'GET') return [200, { usuario: fmtUsu(u) }];
		if (metodo === 'DELETE') { st.usuarios.splice(st.usuarios.indexOf(u), 1); return [200, { ok: true }]; }
		if (metodo === 'PATCH') {
			const ps = permsDoPedido(appPorId(u.app_id), corpo); if (ps) u.permissoes = ps;
			if ('usuario' in corpo) { const n = normalizar(corpo.usuario); validarUsuario(n); if (st.usuarios.some(x => x !== u && x.app_id === u.app_id && x.usuario === n)) falhar(409, 'usuario_existente', 'Já existe um usuário "' + n + '" nesta aplicação.'); u.usuario = n; }
			if ('senha' in corpo) { validarSenha(corpo.senha); u.senha = corpo.senha; }
			if ('ativo' in corpo) u.ativo = !!corpo.ativo;
			return [200, { ok: true, usuario: fmtUsu(u) }];
		}
	}

	if (p[0] === 'logs' && metodo === 'GET') {
		const ls = filtrarLogs(q), pg = pagina(q, ls);
		return [200, { logs: pg.itens.map(fmtLog), total: pg.total, pagina: pg.pagina, por_pagina: pg.por_pagina, totais: totais(ls) }];
	}

	if (p[0] === 'testar' && metodo === 'POST') {
		const a = exigirApp(corpo.aplicacao || ''), x = autenticar(a, corpo.usuario, corpo.senha, 'teste');
		const resposta = x.status === 200 ? { ok: true, usuario: x.usuario.usuario, aplicacao: a.slug, permissoes: x.usuario.permissoes, em: iso(agora()) } : { ok: false, erro: x.erro };
		return [200, { status: x.status, resposta, motivo_no_log: x.motivo }];
	}

	if (p[0] === 'chave-admin') {
		if (metodo === 'GET') return [200, st.chaveAdmin];
		if (metodo === 'POST') { const chave = novaChave('a2xadm_'); st.chaveAdmin = { ativa: true, fim: chave.slice(-4), criada_em: iso(agora()) }; return [200, Object.assign({ chave }, st.chaveAdmin)]; }
		if (metodo === 'DELETE') { st.chaveAdmin = { ativa: false, fim: '', criada_em: null }; return [200, st.chaveAdmin]; }
	}

	if (p[0] === 'config') {
		if (metodo === 'POST') {
			const n = (v, max) => Math.max(0, Math.min(max, parseInt(v, 10) || 0));
			if ('limite_tentativas' in corpo) st.cfg.limite_tentativas = n(corpo.limite_tentativas, 1000);
			if ('retencao_dias' in corpo) st.cfg.retencao_dias = n(corpo.retencao_dias, 3650);
			if ('cabecalho_ip' in corpo) st.cfg.cabecalho_ip = String(corpo.cabecalho_ip || '').trim();
		}
		return [200, Object.assign({ versao: VERSAO }, st.cfg)];
	}
	falhar(404, 'nao_encontrado', 'Endereço não encontrado.');
}

/* ---------- interceptação do fetch ---------- */
const fetchReal = window.fetch.bind(window);
window.fetch = async function (entrada, op) {
	const url = typeof entrada === 'string' ? entrada : entrada.url;
	if (!url.startsWith(BASE)) return fetchReal(entrada, op);
	op = op || {};
	const u = new URL(url), caminho = u.pathname.slice(new URL(BASE).pathname.length), metodo = (op.method || 'GET').toUpperCase();
	const cab = op.headers || {}, csrf = cab['X-CSRF-Token'] || '';
	let corpo = {};
	try { corpo = op.body ? JSON.parse(op.body) : {}; } catch (e) { corpo = {}; }
	await new Promise(r => setTimeout(r, 60 + Math.random() * 120));
	let status, dados;
	try { [status, dados] = rotear(metodo, caminho, u.searchParams, corpo, csrf); }
	catch (e) { if (!(e instanceof Erro)) throw e; status = e.status; dados = e.corpo; }
	return new Response(JSON.stringify(dados), { status, headers: { 'Content-Type': 'application/json; charset=utf-8' } });
};

/* download do CSV de logs, gerado aqui mesmo (mesmas colunas do servidor) */
window.AUT2X_BAIXAR = function (url) {
	const ls = filtrarLogs(new URL(url).searchParams), q = v => /[;"\n]/.test(v) ? '"' + String(v).replace(/"/g, '""') + '"' : String(v);
	const f2 = n => String(n).padStart(2, '0'), dt = t => { const d = new Date(t); return diaLocal(t) + ' ' + f2(d.getHours()) + ':' + f2(d.getMinutes()) + ':' + f2(d.getSeconds()); };
	const linhas = [['data_hora', 'aplicacao', 'usuario', 'resultado', 'motivo', 'ip', 'origem'].join(';')].concat(ls.map(l => { const a = appPorId(l.app_id); return [dt(l.t), a ? a.slug : '', l.usuario, l.sucesso ? 'sucesso' : 'falha', l.motivo, l.ip, l.origem].map(q).join(';'); }));
	const blob = new Blob(['﻿' + linhas.join('\n') + '\n'], { type: 'text/csv;charset=utf-8' });
	const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = 'aut2x-logs.csv'; document.body.appendChild(a); a.click(); a.remove();
	setTimeout(() => URL.revokeObjectURL(a.href), 1000);
};
window.AUT2X_DEMO = DEMO;
})();
