# Guia de integração do Aut2x, passo a passo

Este guia é para quem vai colocar o login do Aut2x dentro de uma aplicação, começando do zero. Ele mostra cada passo com exemplos em **PHP**, **JavaScript (Node.js)** e **Python**, e termina com uma aplicação de exemplo funcionando em cada linguagem.

> Todos os endereços, chaves e usuários deste guia são **fictícios**. Troque `https://seu-dominio.com/aut2x` pelo endereço da sua instalação e `a2x_...` pela chave da sua aplicação.

## Sumário

- [Passo 0. Entender como o Aut2x funciona](#passo-0-entender-como-o-aut2x-funciona)
- [Passo 1. Pegar o endereço do Aut2x](#passo-1-pegar-o-endereço-do-aut2x)
- [Passo 2. Cadastrar a sua aplicação e copiar a chave](#passo-2-cadastrar-a-sua-aplicação-e-copiar-a-chave)
- [Passo 3. Cadastrar um usuário de teste](#passo-3-cadastrar-um-usuário-de-teste)
- [Passo 4. Testar a API com curl, antes de programar](#passo-4-testar-a-api-com-curl-antes-de-programar)
- [Passo 5. Guardar a chave no servidor da sua aplicação](#passo-5-guardar-a-chave-no-servidor-da-sua-aplicação)
- [Passo 6. Escrever a função que chama o Aut2x](#passo-6-escrever-a-função-que-chama-o-aut2x)
- [Passo 7. Criar a tela de login e a sessão](#passo-7-criar-a-tela-de-login-e-a-sessão)
- [Passo 8. Proteger as páginas e criar o "Sair"](#passo-8-proteger-as-páginas-e-criar-o-sair)
- [Passo 9. Testar todos os casos](#passo-9-testar-todos-os-casos)
- [Passo 10. Conferir a segurança antes de publicar](#passo-10-conferir-a-segurança-antes-de-publicar)
- [Apps desktop (macOS, Windows e Linux)](#apps-desktop-macos-windows-e-linux)
- [Referência da API](#referência-da-api)
- [Problemas comuns](#problemas-comuns)
- [Exemplos completos](#exemplos-completos)

---

## Passo 0. Entender como o Aut2x funciona

O Aut2x é um serviço que **confere usuário e senha** e responde "ok" ou "não ok". É parecido com o Firebase Authentication, mas roda na nossa própria hospedagem.

```
 Navegador                Sua aplicação (servidor)                 Aut2x
 ─────────                ────────────────────────                 ─────
 1. usuário digita  ───►  2. recebe usuário e senha
    usuário e senha       3. POST /v1/login  ─────────────────►  4. confere
                             (com a chave X-Aut2x-Key)              a senha
                          6. se ok, cria a SESSÃO   ◄──────────  5. responde
 7. entra logado    ◄───     da sua aplicação                       ok / não ok
```

Cinco ideias para guardar:

1. **Aplicação.** Cada sistema que usa o Aut2x (Interpres, AssessPro, o seu) é uma *aplicação* cadastrada no painel.
2. **Chave de API.** Cada aplicação tem **uma chave secreta própria**, no formato `a2x_` seguido de 40 caracteres. Ela vai em todo pedido de login, no cabeçalho `X-Aut2x-Key`. É ela que diz ao Aut2x "sou a aplicação X".
3. **Usuários por aplicação.** Um usuário pertence a uma única aplicação. A `maria.souza` do Interpres e a `maria.souza` do AssessPro são contas diferentes, com senhas diferentes. A chave define em qual aplicação o login é conferido.
4. **O Aut2x não guarda sessão.** Ele só responde se a senha confere naquele momento. Manter o usuário logado (cookie, sessão, token) é trabalho da **sua** aplicação, e é isso que este guia ensina.
5. **A chave nunca vai para o navegador.** Quem tiver a chave pode testar senhas dos seus usuários. Por isso a chamada ao Aut2x sai sempre do **servidor** da sua aplicação (PHP, Node.js, Python), nunca do JavaScript que roda na página. Apps instalados no computador (desktop) são um caso à parte: veja [Apps desktop](#apps-desktop-macos-windows-e-linux).

O que a versão atual **não** faz: autorização (perfis e permissões), cadastro pelo próprio usuário, recuperação de senha e verificação em duas etapas. Quem cadastra e edita usuários é o administrador, pelo painel.

---

## Passo 1. Pegar o endereço do Aut2x

Pergunte ao administrador o endereço da instalação. Neste guia ele é:

```
https://seu-dominio.com/aut2x
```

Confira se está no ar abrindo no navegador (ou com curl) o endereço de status:

```sh
curl https://seu-dominio.com/aut2x/v1/status
```

Resposta esperada:

```json
{"ok":true,"servico":"Aut2x","versao":"2.0.3","banco":"ok","schema":"1"}
```

Se aparecer isso, o Aut2x está funcionando e o banco de dados está conectado.

---

## Passo 2. Cadastrar a sua aplicação e copiar a chave

Feito no painel do Aut2x (`https://seu-dominio.com/aut2x/painel/`), por quem é administrador:

1. Entre no painel e abra **Aplicações**.
2. Clique em **Nova aplicação**. Preencha o **nome** (ex.: `Minha Loja`) e se quiser, o **identificador** (ex.: `minha-loja`, só letras minúsculas, números e hífen; se deixar em branco, ele é gerado a partir do nome e não muda depois).
3. Ao salvar, aparece a **chave de API**, algo como `a2x_3f9c…` (44 caracteres no total).
4. **Copie agora.** A chave aparece uma única vez. O Aut2x guarda só uma "impressão digital" (hash) dela e não consegue mostrá-la de novo.
5. Se perder a chave, use **Gerar nova chave** na mesma tela. A antiga para de funcionar na hora.

Não mande a chave por e-mail aberto nem cole em chats públicos. Ela vai direto para a configuração do servidor da sua aplicação (Passo 5).

---

## Passo 3. Cadastrar um usuário de teste

Ainda no painel:

1. Abra **Usuários** e clique em **Novo usuário**.
2. Escolha a **sua aplicação**, digite um nome de usuário (ex.: `maria.souza`; de 2 a 60 caracteres, letras sem acento, números e `. _ @ -`) e uma senha de 8 a 200 caracteres.
3. Salve. O nome de usuário é guardado em minúsculas: `Maria.Souza` e `maria.souza` são o mesmo usuário.

Dica: a tela **Testar API** do painel faz um login de teste sem precisar da chave, e mostra exemplos de código já com o endereço certo.

---

## Passo 4. Testar a API com curl, antes de programar

Antes de escrever código, confirme que a chave e o usuário funcionam. No terminal (troque a chave e a senha):

```sh
curl -X POST https://seu-dominio.com/aut2x/v1/login \
  -H 'Content-Type: application/json' \
  -H 'X-Aut2x-Key: a2x_...' \
  -d '{"usuario":"maria.souza","senha":"a-senha-cadastrada"}'
```

Resposta quando tudo está certo (**HTTP 200**):

```json
{"ok":true,"usuario":"maria.souza","aplicacao":"minha-loja","em":"2026-12-11T10:15:00Z"}
```

Agora erre a senha de propósito e veja a resposta (**HTTP 401**):

```json
{"ok":false,"erro":"credenciais_invalidas"}
```

E erre a chave (**HTTP 403**):

```json
{"ok":false,"erro":"chave_invalida"}
```

Se os três casos se comportaram assim, a parte do Aut2x está pronta. Agora é programar.

---

## Passo 5. Guardar a chave no servidor da sua aplicação

A sua aplicação precisa de duas configurações:

| Nome | Exemplo | O que é |
|---|---|---|
| `AUT2X_URL` | `https://seu-dominio.com/aut2x` | Endereço da instalação, sem barra no fim |
| `AUT2X_KEY` | `a2x_...` | Chave da sua aplicação |

Regra de ouro: **a chave nunca fica no código-fonte**, nunca vai para o Git e nunca chega ao navegador. Guarde em variável de ambiente ou num arquivo de configuração fora da pasta pública.

### PHP

Em hospedagem compartilhada (como o Hostinger), o mais simples é um arquivo **fora** da `public_html`:

```php
<?php
// /home/sua-conta/minha-app-privado/aut2x-config.php  (FORA da public_html)
putenv('AUT2X_URL=https://seu-dominio.com/aut2x');
putenv('AUT2X_KEY=a2x_...');
```

E no início da sua aplicação:

```php
require '/home/sua-conta/minha-app-privado/aut2x-config.php';
```

Em servidor próprio ou contêiner, defina as variáveis de ambiente no Apache/Nginx/PHP-FPM ou no `docker-compose.yml` e pule o arquivo.

### Node.js

Defina as variáveis no ambiente do processo (painel do provedor, `systemd`, `pm2`, Docker). Para desenvolvimento local, um arquivo `.env` (que **não** vai para o Git) lido pelo próprio Node 20.6+:

```sh
# .env  (coloque ".env" no .gitignore)
AUT2X_URL=https://seu-dominio.com/aut2x
AUT2X_KEY=a2x_...
SESSION_SECRET=um-texto-longo-e-aleatorio
```

```sh
node --env-file=.env server.js
```

### Python

Também por variável de ambiente. Para desenvolvimento local:

```sh
export AUT2X_URL=https://seu-dominio.com/aut2x
export AUT2X_KEY=a2x_...
export SECRET_KEY=um-texto-longo-e-aleatorio
```

Em produção, use o mecanismo do seu servidor (systemd, Docker, painel do provedor) ou um `.env` lido com `python-dotenv`, sempre fora do Git.

---

## Passo 6. Escrever a função que chama o Aut2x

Agora uma função pequena, que recebe usuário e senha e devolve o resultado. Ela faz quatro coisas:

1. Lê o endereço e a chave das configurações.
2. Envia `POST /v1/login` com o cabeçalho `X-Aut2x-Key` e o JSON `{"usuario": ..., "senha": ...}`.
3. Usa um **tempo limite** (10 segundos), para a sua tela não travar se o Aut2x demorar.
4. Só aprova o login quando o status é **200** **e** o JSON traz `"ok": true`. Qualquer outra coisa é "não ok", inclusive falha de rede. Na dúvida, **não deixa entrar**.

Todas as versões devolvem o mesmo formato:

| Campo | Significado |
|---|---|
| `ok` | `true` se o login foi aprovado |
| `usuario` | nome do usuário normalizado (minúsculas), quando `ok` é `true` |
| `erro` | `credenciais_invalidas`, `muitas_tentativas`, `chave_invalida` ou `indisponivel` |
| `status` | status HTTP recebido (0 se nem conectou) |

### PHP (8.0 ou mais novo, extensão curl)

Arquivo [`exemplos/php/aut2x.php`](exemplos/php/aut2x.php):

```php
<?php
declare(strict_types=1);

function aut2x_login(string $usuario, string $senha): array
{
    $base  = rtrim((string) getenv('AUT2X_URL'), '/');
    $chave = (string) getenv('AUT2X_KEY');
    if ($base === '' || $chave === '') {
        throw new RuntimeException('Configure AUT2X_URL e AUT2X_KEY no servidor.');
    }

    $ch = curl_init($base . '/v1/login');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Accept: application/json',
            'X-Aut2x-Key: ' . $chave,
        ],
        CURLOPT_POSTFIELDS     => json_encode(['usuario' => $usuario, 'senha' => $senha]),
    ]);

    $corpo  = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

    if ($corpo === false) {
        error_log('Aut2x inacessível: ' . curl_error($ch));
        return ['ok' => false, 'erro' => 'indisponivel', 'usuario' => null, 'status' => 0];
    }
    $dados = json_decode((string) $corpo, true);
    if (!is_array($dados)) {
        return ['ok' => false, 'erro' => 'indisponivel', 'usuario' => null, 'status' => $status];
    }

    // Só aprove com as DUAS condições: HTTP 200 e "ok" verdadeiro.
    if ($status === 200 && ($dados['ok'] ?? false) === true) {
        return ['ok' => true, 'erro' => null, 'usuario' => (string) $dados['usuario'], 'status' => 200];
    }

    $erro = is_string($dados['erro'] ?? null) ? $dados['erro'] : 'indisponivel';
    if ($status >= 500) {
        $erro = 'indisponivel';
    }
    return ['ok' => false, 'erro' => $erro, 'usuario' => null, 'status' => $status];
}
```

### JavaScript (Node.js 18 ou mais novo, sem dependências)

Arquivo [`exemplos/node/aut2x.js`](exemplos/node/aut2x.js). Este código roda **no servidor**. No navegador, ele exporia a chave.

```js
export async function aut2xLogin(usuario, senha) {
  const base = (process.env.AUT2X_URL || '').replace(/\/+$/, '');
  const chave = process.env.AUT2X_KEY || '';
  if (!base || !chave) throw new Error('Configure AUT2X_URL e AUT2X_KEY no servidor.');

  let resp;
  try {
    resp = await fetch(`${base}/v1/login`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Aut2x-Key': chave },
      body: JSON.stringify({ usuario: String(usuario ?? ''), senha: String(senha ?? '') }),
      signal: AbortSignal.timeout(10_000),
    });
  } catch (e) {
    return { ok: false, erro: 'indisponivel', usuario: null, status: 0 };
  }

  let dados = null;
  try {
    dados = await resp.json();
  } catch {
    return { ok: false, erro: 'indisponivel', usuario: null, status: resp.status };
  }

  // Só aprove com as DUAS condições: HTTP 200 e "ok" verdadeiro.
  if (resp.status === 200 && dados?.ok === true) {
    return { ok: true, erro: null, usuario: dados.usuario, status: 200 };
  }
  let erro = typeof dados?.erro === 'string' ? dados.erro : 'indisponivel';
  if (resp.status >= 500) erro = 'indisponivel';
  return { ok: false, erro, usuario: null, status: resp.status };
}
```

### Python (3.8 ou mais novo, biblioteca `requests`)

Arquivo [`exemplos/python/aut2x.py`](exemplos/python/aut2x.py). Instale a dependência com `pip install requests`. Serve para Flask, Django, FastAPI ou qualquer script.

```python
import os
import requests

def aut2x_login(usuario: str, senha: str) -> dict:
    base = os.environ.get("AUT2X_URL", "").rstrip("/")
    chave = os.environ.get("AUT2X_KEY", "")
    if not base or not chave:
        raise RuntimeError("Configure AUT2X_URL e AUT2X_KEY no servidor.")

    try:
        resp = requests.post(
            f"{base}/v1/login",
            json={"usuario": usuario, "senha": senha},
            headers={"X-Aut2x-Key": chave, "Accept": "application/json"},
            timeout=(5, 10),
        )
    except requests.RequestException:
        return {"ok": False, "erro": "indisponivel", "usuario": None, "status": 0}

    try:
        dados = resp.json()
    except ValueError:
        return {"ok": False, "erro": "indisponivel", "usuario": None, "status": resp.status_code}

    # Só aprove com as DUAS condições: HTTP 200 e "ok" verdadeiro.
    if resp.status_code == 200 and isinstance(dados, dict) and dados.get("ok") is True:
        return {"ok": True, "erro": None, "usuario": dados["usuario"], "status": 200}

    erro = dados.get("erro") if isinstance(dados, dict) and isinstance(dados.get("erro"), str) else "indisponivel"
    if resp.status_code >= 500:
        erro = "indisponivel"
    return {"ok": False, "erro": erro, "usuario": None, "status": resp.status_code}
```

Os arquivos completos na pasta [`exemplos/`](exemplos/) também gravam no log do servidor os erros de configuração (`chave_invalida`, `indisponivel`), para você descobrir o problema rápido.

---

## Passo 7. Criar a tela de login e a sessão

Com a função pronta, o login da sua aplicação fica assim:

1. A tela mostra um formulário com **usuário** e **senha**.
2. O formulário é enviado para o **servidor da sua aplicação**.
3. O servidor chama `aut2x_login(usuario, senha)`.
4. Se `ok` for `true`: **gera um novo id de sessão** (evita roubo de sessão), guarda na sessão o `usuario` devolvido pelo Aut2x e redireciona para a página inicial.
5. Se `ok` for `false`: mostra uma mensagem amigável, de acordo com o `erro`:

| `erro` | O que mostrar ao usuário | O que fazer por trás |
|---|---|---|
| `credenciais_invalidas` | "Usuário ou senha incorretos." | Nada. A mensagem é genérica de propósito: não diga se o usuário existe. |
| `muitas_tentativas` | "Muitas tentativas seguidas. Aguarde 15 minutos e tente de novo." | Nada. O Aut2x bloqueia aquele usuário naquela aplicação por um tempo. |
| `chave_invalida` | "Não foi possível entrar agora." | **Erro de configuração seu**: chave errada, revogada ou aplicação desativada. Registre no log e avise o administrador. |
| `indisponivel` | "Não foi possível entrar agora." | Aut2x fora do ar, rede ou tempo esgotado. Registre no log. **Não deixe entrar.** |

Os três trechos abaixo são resumos. Os arquivos completos estão em [Exemplos completos](#exemplos-completos).

### PHP

```php
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
session_start();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // (confira o token CSRF do formulário aqui)
    $r = aut2x_login(trim($_POST['usuario'] ?? ''), (string) ($_POST['senha'] ?? ''));
    if ($r['ok']) {
        session_regenerate_id(true);
        $_SESSION['usuario'] = $r['usuario'];
        header('Location: ./');
        exit;
    }
    $erro = aut2x_mensagem($r['erro']);
}
```

### JavaScript (Node.js + Express)

O navegador envia usuário e senha para **a sua rota** `/api/entrar`. Só o servidor fala com o Aut2x.

```js
app.post('/api/entrar', async (req, res) => {
  const { usuario = '', senha = '' } = req.body || {};
  const r = await aut2xLogin(String(usuario).trim(), String(senha));
  if (!r.ok) {
    const status = r.erro === 'credenciais_invalidas' ? 401 : r.erro === 'muitas_tentativas' ? 429 : 503;
    return res.status(status).json({ ok: false, mensagem: aut2xMensagem(r.erro) });
  }
  req.session.regenerate(() => {
    req.session.usuario = r.usuario;
    res.json({ ok: true, usuario: r.usuario });
  });
});
```

E no navegador (sem chave nenhuma):

```js
const r = await fetch('/api/entrar', {
  method: 'POST',
  headers: { 'Content-Type': 'application/json' },
  body: JSON.stringify({ usuario, senha }),
});
const d = await r.json(); // { ok: true, usuario } ou { ok: false, mensagem }
```

### Python (Flask)

```python
@app.route("/entrar", methods=["GET", "POST"])
def entrar():
    erro = None
    if request.method == "POST":
        conferir_csrf()
        r = aut2x_login(request.form.get("usuario", "").strip(), request.form.get("senha", ""))
        if r["ok"]:
            session.clear()
            session["usuario"] = r["usuario"]
            return redirect(url_for("inicio"))
        erro = aut2x_mensagem(r["erro"])
    return render_template_string(PAGINA, usuario=None, erro=erro, csrf=csrf_token())
```

Em **Django**, chame `aut2x_login` dentro da sua view de login e guarde `request.session["usuario"]` depois de `request.session.cycle_key()`. Em **FastAPI**, chame na rota de login e use o `SessionMiddleware` do Starlette.

### Se a sua aplicação tem tabela própria de usuários

O Aut2x responde **quem** entrou (`usuario`, sempre em minúsculas). Se a sua aplicação guarda dados por usuário (preferências, pedidos etc.), use esse nome como chave para achar ou criar o registro local depois do login. Não guarde a senha na sua aplicação: quem confere a senha é o Aut2x.

---

## Passo 8. Proteger as páginas e criar o "Sair"

**Proteger:** toda página ou rota que exige login confere se existe `usuario` na sessão. Se não existir, manda para a tela de login.

```php
// PHP
if (empty($_SESSION['usuario'])) { header('Location: /entrar.php'); exit; }
```

```js
// Node.js (Express)
function exigirLogin(req, res, next) {
  if (!req.session.usuario) return res.status(401).json({ ok: false, mensagem: 'Entre primeiro.' });
  next();
}
app.get('/api/segredo', exigirLogin, (req, res) => { /* ... */ });
```

```python
# Python (Flask)
def exigir_login(f):
    @wraps(f)
    def interna(*args, **kwargs):
        if "usuario" not in session:
            return redirect(url_for("entrar"))
        return f(*args, **kwargs)
    return interna
```

**Sair:** apague a sessão da sua aplicação. Não é preciso avisar o Aut2x, porque ele não guarda sessão. Use `POST` (com token CSRF) para o botão Sair, não um link `GET`.

Importante: como o Aut2x não guarda sessão, **desativar um usuário no painel não derruba quem já está logado** na sua aplicação. Ele só não consegue entrar de novo. Se isso importa, defina um tempo de sessão curto (ex.: 8 horas) ou peça a senha de novo antes de ações sensíveis.

---

## Passo 9. Testar todos os casos

Antes de publicar, teste cada situação e confira se a sua tela reage como esperado:

| Teste | Como provocar | Resultado esperado na sua aplicação |
|---|---|---|
| Login certo | Usuário e senha corretos | Entra e vê a página protegida |
| Maiúsculas | Digite `Maria.Souza` | Entra normalmente (o nome não diferencia maiúsculas) |
| Senha errada | Qualquer senha errada | "Usuário ou senha incorretos." |
| Usuário que não existe | Nome inventado | A **mesma** mensagem da senha errada |
| Usuário inativo | Desative no painel e tente entrar | A mesma mensagem da senha errada |
| Bloqueio | Erre a senha 11 vezes seguidas | "Muitas tentativas…" (dura 15 minutos) |
| Chave errada | Troque 1 caractere de `AUT2X_KEY` | "Não foi possível entrar agora." e uma linha no log do seu servidor |
| Aut2x fora do ar | Aponte `AUT2X_URL` para um endereço inexistente | "Não foi possível entrar agora." e **ninguém entra** |
| Sair | Clique em Sair e volte à página protegida | Volta para a tela de login |

No painel do Aut2x, a tela **Logs** mostra cada tentativa com o **motivo real** (senha incorreta, usuário inexistente, usuário inativo, chave inválida), filtrando pela sua aplicação. É o melhor lugar para entender por que um login falhou.

---

## Passo 10. Conferir a segurança antes de publicar

- [ ] A chave está em variável de ambiente ou em arquivo **fora** da pasta pública, e **não** está no Git.
- [ ] Nenhum JavaScript de navegador chama o Aut2x diretamente.
- [ ] O Aut2x e a sua aplicação usam **HTTPS** (senha nunca trafega em `http://`).
- [ ] O login só é aprovado com HTTP 200 **e** `"ok": true`. Erro de rede ou tempo esgotado **bloqueia** a entrada.
- [ ] Depois do login aprovado, o id da sessão é regenerado.
- [ ] Cookie de sessão com `HttpOnly`, `SameSite=Lax` (ou `Strict`) e `Secure` em produção.
- [ ] Formulários de login e sair têm proteção CSRF.
- [ ] A senha não é gravada em log, banco ou mensagem de erro da sua aplicação.
- [ ] A mensagem de erro de login é genérica ("usuário ou senha incorretos").
- [ ] A sessão expira depois de um tempo (ex.: 8 horas).
- [ ] Se a chave vazar: gere uma nova no painel (**Aplicações › Gerar nova chave**), troque no servidor e reinicie a aplicação. A antiga para de funcionar na hora, então faça as duas coisas em sequência.

---

## Apps desktop (macOS, Windows e Linux)

Tudo o que vem antes neste guia supõe uma aplicação com **servidor**: a chave fica no servidor e o usuário nunca a vê. Num app instalado no computador da pessoa (um app de macOS, por exemplo), **não existe esse servidor no meio**: o próprio app chama o Aut2x. Esta seção explica o que muda.

### Passo D1. Entender o risco da chave dentro do app

Para o app chamar `POST /v1/login`, ele precisa da chave da aplicação. E tudo o que vai dentro de um app instalado pode ser lido por quem tem o app: a chave pode ser extraída do executável, do pacote `.app`, de um `.asar` do Electron ou de um executável do PyInstaller em poucos minutos. Ofuscar só atrasa.

Quem extrair a chave consegue:

- **Testar senhas** dos usuários **daquela aplicação**, direto na API. O bloqueio do Aut2x limita isso a 10 erros seguidos por usuário a cada 15 minutos, o que torna inviável adivinhar uma senha forte, mas não uma senha fraca como `12345678`.
- **Bloquear de propósito** um usuário por 15 minutos, errando a senha dele 10 vezes.

Quem extrair a chave **não** consegue:

- Descobrir quais usuários existem (a resposta 401 é sempre igual).
- Ler, criar, alterar ou apagar usuários, nem ver logs (isso exige a chave de admin, que **nunca** vai dentro de app nenhum).
- Mexer em outras aplicações: a chave só vale para a aplicação dona dela.

### Passo D2. Decidir se o risco é aceitável

| Situação | Usar a chave no app? |
|---|---|
| App de uso pessoal, ou de poucas pessoas de confiança, distribuído por você mesmo | **Sim**, seguindo os passos abaixo. |
| App distribuído para clientes ou para o público, ou baixável por qualquer pessoa | **Não é recomendado.** Coloque um servidor seu no meio (o app chama o seu servidor, que chama o Aut2x, como nos Passos 5 a 8) ou aguarde um modo de login próprio para apps desktop. |

Se for usar, cadastre **uma aplicação só para o app desktop** no painel (ex.: `interpres-desktop`), separada da versão web, se existir. Assim, se a chave vazar, você gera uma nova só para o desktop, sem afetar a web, e os logs mostram de onde veio cada tentativa.

### Passo D3. Não colocar a chave no código nem no Git

Há dois jeitos, do mais seguro para o mais simples:

1. **A pessoa cola a chave no primeiro uso.** O app abre uma tela de configuração pedindo o endereço do Aut2x e a chave, e grava os dois nas **Chaves (Keychain)** do macOS. A chave nunca vai dentro do app que você distribui. Você manda a chave para cada pessoa por um canal privado. Se uma pessoa sair, você gera uma chave nova e manda só para quem continua.
2. **A chave entra no momento do build.** O script de build lê a chave de uma variável de ambiente da sua máquina e grava num arquivo de configuração dentro do pacote. Ela fica fora do Git, mas **dentro** do app distribuído (vale o risco do Passo D1).

### Passo D4. Guardar a chave nas Chaves (Keychain) do macOS

**Python** (biblioteca [`keyring`](https://pypi.org/project/keyring/), que usa as Chaves no macOS, o Cofre de Credenciais no Windows e o Secret Service no Linux):

```python
# pip install keyring requests
import os
import keyring

SERVICO = "Interpres - Aut2x"   # nome que aparece no app Acesso às Chaves

def configurar(url: str, chave: str) -> None:
    """Chamada pela tela de configuração, no primeiro uso."""
    keyring.set_password(SERVICO, "url", url)
    keyring.set_password(SERVICO, "chave", chave)

def carregar_configuracao() -> bool:
    """Chamada ao abrir o app. Retorna False se ainda não foi configurado."""
    url = keyring.get_password(SERVICO, "url")
    chave = keyring.get_password(SERVICO, "chave")
    if not url or not chave:
        return False
    # A função aut2x_login() do Passo 6 lê estas duas variáveis.
    os.environ["AUT2X_URL"] = url
    os.environ["AUT2X_KEY"] = chave
    return True
```

**JavaScript (Electron)**: chame o Aut2x só no **processo principal** (`main`), nunca na janela (`renderer`). O `safeStorage` do Electron cifra a chave com as Chaves do macOS.

```js
// main.js (processo principal). Use a função aut2xLogin() do Passo 6.
import { app, ipcMain, safeStorage } from 'electron';
import fs from 'node:fs';
import path from 'node:path';
import { aut2xLogin, aut2xMensagem } from './aut2x.js';

const arquivo = () => path.join(app.getPath('userData'), 'aut2x.bin');

function salvarConfiguracao(url, chave) {
  const cifrado = safeStorage.encryptString(JSON.stringify({ url, chave }));
  fs.writeFileSync(arquivo(), cifrado, { mode: 0o600 });
}

function carregarConfiguracao() {
  try {
    const { url, chave } = JSON.parse(safeStorage.decryptString(fs.readFileSync(arquivo())));
    process.env.AUT2X_URL = url;
    process.env.AUT2X_KEY = chave;
    return true;
  } catch {
    return false; // ainda não configurado
  }
}

// A janela pede o login por IPC e recebe só o resultado, nunca a chave.
ipcMain.handle('aut2x:entrar', async (_evento, usuario, senha) => {
  const r = await aut2xLogin(String(usuario).trim(), String(senha));
  return r.ok ? { ok: true, usuario: r.usuario } : { ok: false, mensagem: aut2xMensagem(r.erro) };
});
```

```js
// preload.js: expõe para a janela apenas a função de entrar.
import { contextBridge, ipcRenderer } from 'electron';
contextBridge.exposeInMainWorld('aut2x', {
  entrar: (usuario, senha) => ipcRenderer.invoke('aut2x:entrar', usuario, senha),
});
```

**Swift (app nativo)**: use o *Keychain Services* (`SecItemAdd` e `SecItemCopyMatching`) para guardar a chave e `URLSession` para chamar `POST /v1/login`, com os mesmos cabeçalhos e corpo da [Referência da API](#referência-da-api).

### Passo D5. Cuidar da senha e da sessão dentro do app

- **HTTPS sempre.** O endereço do Aut2x começa com `https://`. No macOS, o próprio sistema (App Transport Security) recusa `http://` por padrão: não desligue essa proteção.
- **Não grave a senha em log**, em arquivo de configuração, em `UserDefaults` ou em relatório de erro. Limpe o campo de senha depois de enviar.
- **Sessão em memória.** Depois do login aprovado, guarde o `usuario` em memória enquanto o app estiver aberto. Ao fechar o app, ou depois de um tempo sem uso, peça o login de novo.
- **"Lembrar de mim"**: hoje o Aut2x não emite token de sessão, então lembrar o login significaria guardar a **senha** do usuário. Se fizer isso, guarde só nas Chaves (Keychain), nunca em arquivo comum. O melhor é pedir a senha a cada abertura.
- **Sem internet, sem login.** Se o Aut2x não responder, o app mostra "Não foi possível entrar agora" e **não** libera o acesso.
- **Senhas fortes.** Como a chave pode ser extraída (Passo D1), a proteção que sobra é a senha. Cadastre senhas longas para os usuários do app desktop.
- **Desativar alguém.** Desative o usuário no painel. Ele não consegue mais entrar, mas uma sessão já aberta no app continua até ele fechar o app.

---

## Referência da API

Endereço base: `https://seu-dominio.com/aut2x`. Todas as respostas são JSON em UTF-8 e nunca ficam em cache.

Se o servidor do Aut2x não tiver reescrita de URL (`mod_rewrite`), o mesmo endereço funciona assim: `https://seu-dominio.com/aut2x/index.php?r=/v1/login`.

### `GET /v1/status`

Confere se o Aut2x está no ar e conectado ao banco. Não precisa de chave. Útil para monitoramento.

```json
{"ok":true,"servico":"Aut2x","versao":"2.0.3","banco":"ok","schema":"1"}
```

### `POST /v1/login`

Confere usuário e senha numa aplicação.

**Cabeçalhos**

| Cabeçalho | Obrigatório | Valor |
|---|---|---|
| `X-Aut2x-Key` | sim | Chave da aplicação (`a2x_` + 40 caracteres hexadecimais) |
| `Content-Type` | sim | `application/json` (recomendado) ou `application/x-www-form-urlencoded` |

**Corpo**

```json
{ "usuario": "maria.souza", "senha": "a-senha" }
```

Também aceita formulário: `usuario=maria.souza&senha=a-senha`. Espaços antes e depois do usuário são ignorados, e maiúsculas viram minúsculas.

**Respostas**

| Situação | Status | Corpo |
|---|---|---|
| Login aprovado | `200` | `{"ok":true,"usuario":"maria.souza","aplicacao":"minha-loja","em":"2026-12-11T10:15:00Z"}` |
| Usuário ou senha incorretos, usuário inexistente ou inativo, campo em branco | `401` | `{"ok":false,"erro":"credenciais_invalidas"}` |
| Chave ausente, errada ou revogada, ou aplicação desativada | `403` | `{"ok":false,"erro":"chave_invalida"}` |
| Muitas falhas seguidas do mesmo usuário na mesma aplicação | `429` | `{"ok":false,"erro":"muitas_tentativas"}` |
| Muitas chaves erradas vindas do mesmo IP | `429` | `{"ok":false,"erro":"muitas_tentativas"}` |
| Corpo JSON malformado | `400` | `{"ok":false,"erro":"json_invalido","mensagem":"..."}` |
| Método diferente de POST | `405` | `{"ok":false,"erro":"metodo_nao_permitido","mensagem":"..."}` |
| Erro interno do Aut2x | `500` | `{"ok":false,"erro":"erro_interno","mensagem":"..."}` |

Campos da resposta de sucesso:

| Campo | Tipo | Descrição |
|---|---|---|
| `ok` | booleano | Sempre `true` |
| `usuario` | texto | Nome do usuário como está cadastrado (minúsculas). Use este, e não o que foi digitado. |
| `aplicacao` | texto | Identificador da aplicação dona da chave |
| `em` | texto | Data e hora do login, em UTC (ISO 8601) |

**Limites contra força bruta**

- 10 falhas seguidas do mesmo usuário na mesma aplicação em 15 minutos bloqueiam aquele usuário por até 15 minutos (o administrador pode mudar o número em **Configurações**). Um login certo zera a contagem.
- O bloqueio é **por usuário**, não por IP, porque todos os logins chegam do servidor da sua aplicação. Ou seja: um atacante errando a senha da `maria.souza` não bloqueia os outros usuários.
- 30 chaves erradas vindas do mesmo IP em 15 minutos bloqueiam aquele IP por até 15 minutos.

### API de administração

Para criar, alterar e desativar usuários por código (sem abrir o painel), existe a API de administração, que usa outra chave (`X-Aut2x-Admin-Key`). Ela é para ferramentas internas do administrador, **não** para a sua aplicação. Veja a [seção no README principal](../README.md#api-de-administração).

---

## Problemas comuns

| Sintoma | Causa provável | Solução |
|---|---|---|
| Sempre `403 chave_invalida` | Chave copiada errada, com espaço no fim, revogada, ou aplicação desativada | Confira a chave; no painel, veja se a aplicação está ativa. Gere nova chave se preciso. |
| Sempre `401` com a senha certa | Usuário cadastrado em **outra** aplicação, ou inativo | Na tela **Logs** do painel, filtre pela aplicação e veja o motivo real. |
| `404 nao_encontrado` | Endereço errado (falta o `/aut2x` ou sobra uma barra) | Teste `GET /v1/status` com o mesmo endereço base. |
| `405 metodo_nao_permitido` | Chamada feita com GET | O login é sempre `POST`. |
| `400 json_invalido` | Corpo montado à mão com erro | Use `json_encode`, `JSON.stringify` ou `json=` do requests. |
| Página HTML em vez de JSON, ou `301` | `http://` em vez de `https://`, ou URL do painel | Use o endereço `https://` exato, terminando em `/v1/login`. |
| Erro de CORS no navegador | O JavaScript da página está chamando o Aut2x direto | **Não faça isso.** Chame o servidor da sua aplicação, que chama o Aut2x. |
| `500 nao_configurado` ou `nao_instalado` | Instalação do Aut2x incompleta | Avise o administrador (veja a instalação no [README](../README.md)). |
| Tempo esgotado | Aut2x lento ou fora do ar, firewall | Teste `GET /v1/status` a partir do servidor da sua aplicação. |

---

## Exemplos completos

A pasta [`exemplos/`](exemplos/) tem uma aplicação mínima, funcionando, em cada linguagem: tela de login, sessão, página protegida e botão Sair. Os três foram testados contra o Aut2x v2.0.3.

### PHP puro ([`exemplos/php/`](exemplos/php/))

| Arquivo | O que faz |
|---|---|
| [`aut2x.php`](exemplos/php/aut2x.php) | Funções `aut2x_login()` e `aut2x_mensagem()` |
| [`index.php`](exemplos/php/index.php) | Tela de login, sessão com CSRF, página protegida e Sair |

```sh
cd documentacao/exemplos/php
AUT2X_URL=https://seu-dominio.com/aut2x AUT2X_KEY=a2x_... php -S localhost:8000
# abra http://localhost:8000
```

### Node.js + Express ([`exemplos/node/`](exemplos/node/))

| Arquivo | O que faz |
|---|---|
| [`aut2x.js`](exemplos/node/aut2x.js) | Funções `aut2xLogin()` e `aut2xMensagem()` (sem dependências) |
| [`server.js`](exemplos/node/server.js) | Servidor Express com `/api/entrar`, `/api/eu`, `/api/sair` e uma rota protegida |
| [`public/index.html`](exemplos/node/public/index.html) | Página do navegador, que só conversa com o próprio servidor |

```sh
cd documentacao/exemplos/node
npm install
AUT2X_URL=https://seu-dominio.com/aut2x AUT2X_KEY=a2x_... SESSION_SECRET=um-texto-longo npm start
# abra http://localhost:3000
```

### Python + Flask ([`exemplos/python/`](exemplos/python/))

| Arquivo | O que faz |
|---|---|
| [`aut2x.py`](exemplos/python/aut2x.py) | Funções `aut2x_login()` e `aut2x_mensagem()` (servem para qualquer framework) |
| [`app.py`](exemplos/python/app.py) | Aplicação Flask com login, sessão, CSRF, página protegida e Sair |

```sh
cd documentacao/exemplos/python
pip install -r requirements.txt
AUT2X_URL=https://seu-dominio.com/aut2x AUT2X_KEY=a2x_... SECRET_KEY=um-texto-longo flask --app app run
# abra http://localhost:5000
```
