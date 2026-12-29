// Exemplo completo de login com o Aut2x em Node.js + Express.
//
// O navegador (public/index.html) fala SÓ com este servidor.
// Este servidor fala com o Aut2x, usando a chave que fica no ambiente.
//
//   npm install
//   AUT2X_URL=https://seu-dominio.com/aut2x AUT2X_KEY=a2x_... SESSION_SECRET=um-texto-longo npm start
//   e abra http://localhost:3000

import express from 'express';
import session from 'express-session';
import { aut2xLogin, aut2xMensagem } from './aut2x.js';

const app = express();
app.set('trust proxy', 1); // se estiver atrás de proxy/HTTPS do provedor

app.use(express.json({ limit: '10kb' }));
app.use(
  session({
    secret: process.env.SESSION_SECRET || 'troque-isto',
    resave: false,
    saveUninitialized: false,
    cookie: {
      httpOnly: true, // JavaScript da página não lê o cookie
      sameSite: 'lax',
      secure: process.env.NODE_ENV === 'production', // só HTTPS em produção
      maxAge: 8 * 60 * 60 * 1000, // 8 horas
    },
    // Em produção, use um store persistente (Redis, banco etc.) em vez do MemoryStore padrão.
  }),
);

// Proteção simples contra CSRF: as rotas de alteração só aceitam JSON,
// que um formulário de outro site não consegue enviar.
function exigirJson(req, res, next) {
  if (!req.is('application/json')) return res.status(415).json({ ok: false });
  next();
}

// Entrar: o navegador manda usuário e senha para cá, e daqui vão ao Aut2x.
app.post('/api/entrar', exigirJson, async (req, res) => {
  const { usuario = '', senha = '' } = req.body || {};
  const r = await aut2xLogin(String(usuario).trim(), String(senha));
  if (!r.ok) {
    const status = r.erro === 'credenciais_invalidas' ? 401 : r.erro === 'muitas_tentativas' ? 429 : 503;
    return res.status(status).json({ ok: false, mensagem: aut2xMensagem(r.erro) });
  }
  // Novo id de sessão após o login, e o usuário guardado na sessão da SUA aplicação.
  req.session.regenerate((err) => {
    if (err) return res.status(500).json({ ok: false, mensagem: 'Erro ao criar a sessão.' });
    req.session.usuario = r.usuario;
    req.session.permissoes = r.permissoes; // o que ele pode fazer, até o próximo login
    req.session.desde = Date.now();
    res.json({ ok: true, usuario: r.usuario, permissoes: r.permissoes });
  });
});

// Quem está logado?
app.get('/api/eu', (req, res) => {
  if (!req.session.usuario) return res.status(401).json({ ok: false });
  res.json({ ok: true, usuario: req.session.usuario, permissoes: req.session.permissoes, desde: req.session.desde });
});

// Sair: só apaga a sessão local (o Aut2x não guarda sessão).
app.post('/api/sair', exigirJson, (req, res) => {
  req.session.destroy(() => {
    res.clearCookie('connect.sid');
    res.json({ ok: true });
  });
});

// Exemplo de rota protegida.
function exigirLogin(req, res, next) {
  if (!req.session.usuario) return res.status(401).json({ ok: false, mensagem: 'Entre primeiro.' });
  next();
}
app.get('/api/segredo', exigirLogin, (req, res) => {
  res.json({ ok: true, mensagem: `Só ${req.session.usuario} vê isto.` });
});

// Exemplo de rota que exige uma permissão. A conferência é sempre no servidor:
// esconder o botão no navegador é só conforto, não é proteção.
function exigirPermissao(codigo) {
  return (req, res, next) => {
    if (!(req.session.permissoes || []).includes(codigo)) {
      return res.status(403).json({ ok: false, mensagem: 'Você não tem permissão para isto.' });
    }
    next();
  };
}
app.get('/api/relatorios', exigirLogin, exigirPermissao('relatorios.ver'), (req, res) => {
  res.json({ ok: true, mensagem: 'Relatórios liberados.' });
});

app.use(express.static('public'));

const porta = Number(process.env.PORT || 3000);
app.listen(porta, () => console.log(`Exemplo rodando em http://localhost:${porta}`));
