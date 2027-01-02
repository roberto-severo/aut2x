# Aut2x

Serviço de autenticação próprio para as aplicações da Fábrica de Serviços (Interpres, AssessPro e outras). Faz o papel que o Firebase Authentication faria, mas rodando na nossa própria hospedagem.

As aplicações clientes, escritas em qualquer linguagem (PHP, JavaScript, Python etc.), chamam uma API REST e recebem a resposta "ok" ou "não ok". Se o login for aprovado, recebem também a lista do que aquele usuário pode fazer.

**Vitrine e documentação da API:** https://roberto-severo.github.io/aut2x/
**Demonstração do painel (dados fictícios):** https://roberto-severo.github.io/aut2x/prototype/
**Guia de integração para desenvolvedores (passo a passo, PHP, Node.js, Python, Swift/SwiftUI e migração do Firebase):** [`documentacao/`](documentacao/README.md)

## Comece por aqui

| Quero… | Onde |
|---|---|
| Ver o painel funcionando antes de instalar | [Demonstração](https://roberto-severo.github.io/aut2x/prototype/) |
| Instalar no Hostinger | [Passo a passo](#instalação-no-hostinger-passo-a-passo), sem exigir conhecimento técnico |
| Instalar em outra hospedagem ou servidor próprio | [Outra hospedagem](#instalação-em-outra-hospedagem) |
| Usar o painel: usuários, permissões, cadastros, logs, backup | [Manual de operação](documentacao/operacao.md) |
| Colocar o login na minha aplicação | [Guia de integração](documentacao/README.md) |
| Administrar por programas | [API de administração](#api-de-administração) |
| Atualizar | [Como atualizar](#como-atualizar-para-uma-versão-nova) |
| Resolver um erro | [Se algo der errado](#se-algo-der-errado) |

![Painel do Aut2x](docs/img/painel.png)

## Onde cada parte roda

- **Hostinger (hospedagem compartilhada):** a aplicação Aut2x, em PHP puro com MySQL/MariaDB. Sem WordPress e sem frameworks. Fica numa pasta do site (ex.: `seudominio.com.br/aut2x`) ou num subdomínio.
- **GitHub Pages:** apenas a vitrine ([`index.html`](index.html)) e a demonstração ([`prototype/`](prototype/)), arquivos estáticos com dados fictícios.
- **Administração remota:** a API de administração, protegida por chave de admin, para criar, alterar e desativar usuários sem abrir o painel (inclusive pedindo ao Claude pelo chat).

## Conteúdo do repositório

| Pasta | O que é |
|---|---|
| [`aut2x-privado/`](aut2x-privado/) | Código da API, modelo do banco (`schema.sql`) e configuração. Fica **fora** da pasta pública do site. |
| [`public/`](public/) | O que fica na pasta pública: `index.php` (entrada da API), `.htaccess` e o painel (`painel/`, HTML + JS). |
| [`scripts/empacotar.sh`](scripts/empacotar.sh) | Gera `dist/aut2x.zip` com tudo o que vai para o Hostinger. |
| [`.github/workflows/pacote.yml`](.github/workflows/pacote.yml) | A cada mudança na `main`, publica o `aut2x.zip` na página de [Releases](../../releases). |
| [`.github/workflows/deploy.yml`](.github/workflows/deploy.yml) | A cada mudança em `public/` na `main`, atualiza o branch `deploy`, que contém **só** a parte pública, para o Hostinger puxar. |
| [`index.html`](index.html), [`public/sobre.html`](public/sobre.html), [`public/site.css`](public/site.css) | Vitrine (GitHub Pages) e página Sobre nós, que também vai para o Hostinger (`/aut2x/sobre.html`) e é o último item do menu do painel. |
| [`documentacao/`](documentacao/README.md) | Guia passo a passo para integrar o Aut2x numa aplicação, com referência da API, exemplos completos e testados em PHP, Node.js e Python (`documentacao/exemplos/`), uma seção para apps desktop (macOS, Windows, Linux), com o risco da chave embutida e o uso das Chaves (Keychain), um app de exemplo em Swift/SwiftUI e o roteiro para migrar do Firebase Auth. |
| [`prototype/`](prototype/) | Prévia navegável: carrega o painel real de `public/painel/` e troca o servidor por uma API simulada no navegador ([`mock-api.js`](prototype/mock-api.js)), com dados fictícios. Ao mudar a API, atualize também o `mock-api.js`. Para abrir localmente: `python3 -m http.server` na raiz e acesse `http://localhost:8000/prototype/`. |

## Requisitos

- Hospedagem com PHP 7.4 ou mais novo (extensão `pdo_mysql`, padrão no Hostinger) e MySQL 5.7+ ou MariaDB 10.3+.
- Interface somente em português.
- **Autenticação.** A aplicação envia usuário e senha e recebe ok ou não ok.
- **Autorização (desde a v2.1.0).** O administrador marca as permissões de cada usuário e o login aprovado devolve a lista. O que cada permissão significa é a aplicação que decide. Veja [Permissões](#permissões-autorização).
- Cada aplicação cadastrada tem sua própria **chave de API**, enviada no cabeçalho `X-Aut2x-Key`.
- Usuários são identificados por nome de usuário e senha, **únicos por aplicação** (o mesmo nome pode existir em aplicações diferentes, com senhas independentes).
- O administrador cadastra e edita aplicações e usuários, pelo painel ou pela API de administração.
- **Cadastro pelo próprio usuário (desde a v2.2),** desligado por padrão e com aprovação do administrador. Veja [Cadastro pelo próprio usuário](#cadastro-pelo-próprio-usuário).
- **E-mail no login (desde a v2.3),** opção por aplicação, desligada por padrão. Veja [E-mail na resposta do login](#e-mail-na-resposta-do-login).
- **Logs** de tentativas de login, com visualização geral e por aplicação. O Painel traz os **logins recentes**, com sucesso e com falha, num quadro que se expande em **Mostrar todos** (desde a v2.4).
- Sem recuperação de senha e sem verificação em duas etapas nesta versão.

## Modelo do banco

O arquivo [`aut2x-privado/schema.sql`](aut2x-privado/schema.sql) cria nove tabelas (todas com prefixo `a2x_`, datas em UTC):

| Tabela | Conteúdo |
|---|---|
| `a2x_apps` | Aplicações: identificador, nome, cor, hash SHA-256 da chave de API, se está ativa, se o cadastro está aberto se espera aprovação e se o login devolve o e-mail. |
| `a2x_usuarios` | Usuários de cada aplicação: nome (único por aplicação), hash da senha (`password_hash`), e-mail, celular, data do aceite de privacidade, situação, último acesso. |
| `a2x_permissoes` | Catálogo de permissões de cada aplicação: código (ex.: `registros.ver`), nome, ordem e se já vem marcada em quem se cadastra sozinho. |
| `a2x_usuario_permissoes` | Permissões marcadas para cada usuário. É o que o login devolve. |
| `a2x_cadastros` | Contas pedidas pelos próprios usuários, enquanto esperam aprovação. |
| `a2x_cadastro_eventos` | Contagem para os limites do cadastro. Apagada depois de 2 dias. |
| `a2x_logs` | Cada tentativa de login: data, aplicação, usuário, sucesso, motivo real, IP e origem (`api`, `teste`, `admin`, `painel`). |
| `a2x_admins` | Administradores do painel. |
| `a2x_opcoes` | Configurações (limite de tentativas, retenção de logs, hash da chave de admin). |

Não é preciso importar nada: com o banco vazio, o Aut2x cria as tabelas sozinho no primeiro acesso (a `/v1/status` ou ao painel). Se preferir, importe o `schema.sql` pelo phpMyAdmin; ele pode ser importado mais de uma vez sem apagar dados (`CREATE TABLE IF NOT EXISTS`).

## Instalação no Hostinger, passo a passo

Este guia parte do zero e não exige conhecimento técnico. Siga na ordem. Leva uns 20 minutos.

**Nos exemplos:**
- o domínio é `seudominio.com.br`;
- o usuário da conta Hostinger é `u123456789` (o seu aparece no hPanel e no topo do Gerenciador de arquivos);
- o Aut2x vai ficar em `https://seudominio.com.br/aut2x`.

Troque esses valores pelos seus. Se preferir um subdomínio (ex.: `auth.seudominio.com.br`), crie-o em **Domínios › Subdomínios** e use a pasta dele no lugar de `public_html/aut2x`.

### Como o Aut2x fica organizado

O Aut2x tem duas partes, guardadas em lugares diferentes do servidor:

- **Parte privada (`aut2x-privado`):** o código da API e o arquivo `config.php`, que tem a senha do banco. Fica **fora** da `public_html`, num lugar que ninguém consegue abrir pela internet.
- **Parte pública (`public_html/aut2x`):** só a "porta de entrada" (`index.php`, `.htaccess`) e as telas do painel. É o que o navegador acessa.

No fim, as pastas da sua conta devem ficar assim:

```
/home/u123456789/                 ← raiz da sua conta (pasta pessoal)
├── aut2x-privado/                ← parte PRIVADA (fora da public_html)
│   ├── .htaccess                 ← arquivo oculto, bloqueia acesso pela web
│   ├── bootstrap.php
│   ├── config.example.php        ← modelo
│   ├── config.php                ← SEU arquivo, com a senha do banco
│   ├── schema.sql
│   └── src/
│       ├── Api.php
│       ├── Cadastro.php
│       ├── Core.php
│       ├── Db.php
│       ├── Email.php
│       ├── Erro.php
│       ├── Permissoes.php
│       └── Sessao.php
└── domains/
    └── seudominio.com.br/
        └── public_html/
            └── aut2x/            ← parte PÚBLICA
                ├── .htaccess     ← arquivo oculto
                ├── index.php
                ├── cadastro/         ← página de cadastro do usuário
                │   ├── cadastro.css
                │   ├── cadastro.js
                │   └── index.html
                └── painel/
                    ├── app.css
                    ├── app.js
                    ├── index.html
                    └── logo.svg
```

> **Arquivos ocultos.** Os arquivos que começam com ponto (`.htaccess`) ficam escondidos no Gerenciador de arquivos. Para vê-los, abra as configurações do Gerenciador (ícone de engrenagem) e marque **Mostrar arquivos ocultos**. Sem eles o Aut2x não funciona ou fica menos protegido.

### Passo 1. Conferir a hospedagem

1. No hPanel, abra **Avançado › Configuração do PHP** e confira que a versão é **7.4 ou mais nova** (8.2 é a recomendada).
2. Em **Segurança › SSL**, confira que o domínio tem certificado ativo (o endereço abre com `https://`).

### Passo 2. Criar o banco de dados

1. No hPanel, abra **Bancos de dados › Gerenciamento**.
2. Preencha o nome do banco, o nome do usuário e uma senha forte. O Hostinger coloca o prefixo da conta na frente, por exemplo: banco `u123456789_aut2x` e usuário `u123456789_aut2x`.
3. Clique em **Criar** e **anote os três**: nome do banco, usuário e senha. Você vai precisar deles no passo 4.

Não precisa criar tabelas: o Aut2x cria tudo sozinho no primeiro acesso.

### Passo 3. Enviar a parte privada

1. Baixe o arquivo **`aut2x.zip`** da versão mais recente na página de [Releases](../../releases) do repositório.
2. No hPanel, abra **Arquivos › Gerenciador de arquivos**. Ele abre na **raiz da conta** (`/home/u123456789/`), a pasta onde aparecem `domains` e `public_html`. Fique nela.
3. Envie o `aut2x.zip` para essa raiz (botão de upload) e, depois, clique com o botão direito no zip › **Extrair**, extraindo **na própria raiz** (`/`).
4. A extração cria duas pastas na raiz:
   - **`aut2x-privado`**: é a parte privada, já no lugar certo;
   - **`public`**: é a parte pública. Se você for usar o deploy via Git (passo 5), **apague a pasta `public`**. Se for usar a opção pelo zip, guarde-a para o passo 5.
5. Apague o `aut2x.zip`, que não é mais necessário.

> **Atenção: extraia na raiz, não dentro de `aut2x-privado`.** Se você extrair o zip dentro da pasta `aut2x-privado`, os arquivos ficam um nível abaixo do esperado, assim: `aut2x-privado/aut2x-privado/bootstrap.php`. O Aut2x não encontra o código e responde `nao_instalado`.
>
> **Como corrigir:** abra a pasta de dentro (`aut2x-privado/aut2x-privado`), marque **todos** os itens, inclusive o `.htaccess` oculto, e mova para a pasta de fora (`/aut2x-privado`). Depois apague a pasta interna, agora vazia, e a pasta `public` que tenha sido extraída ali dentro.
>
> **Se você já tinha um `config.php`** em `aut2x-privado`, não o sobrescreva: o zip não traz `config.php`, então os arquivos novos nunca apagam o seu.

### Passo 4. Criar o `config.php`

O `config.php` diz ao Aut2x como entrar no banco. Ele nunca vai para o GitHub.

1. Dentro de `aut2x-privado`, clique com o botão direito em `config.example.php` › **Copiar** e dê à cópia o nome **`config.php`**.
2. Abra o `config.php` para editar (duplo clique) e troque os valores de exemplo:

   ```php
   'db' => array(
       'host'    => 'localhost',               // deixe assim
       'porta'   => 3306,                      // deixe assim
       'nome'    => 'u123456789_aut2x',        // nome do banco do passo 2
       'usuario' => 'u123456789_aut2x',        // usuário do banco do passo 2
       'senha'   => 'a-senha-do-banco',        // senha do banco do passo 2
   ),

   'codigo_instalacao' => 'Xk7-pera-azul-93-trovao-Lm2',   // invente um texto longo
   ```

   - Mantenha as aspas simples em volta de cada valor e a vírgula no fim da linha.
   - O **`codigo_instalacao`** é uma senha de uso único: você vai digitá-lo uma vez, no passo 7, para criar o administrador do painel. Use pelo menos 12 caracteres, misturando letras, números e símbolos. **Quando for digitar no painel, use só o texto, sem as aspas.** No exemplo acima, digite `Xk7-pera-azul-93-trovao-Lm2`.
   - Deixe `'fuso' => 'America/Sao_Paulo'` e `'depurar' => false` como estão.
3. Salve.
4. **Permissões** (botão direito › Permissões):
   - `config.php`: **600** é o recomendado (só o dono lê e grava). **644** também funciona e é aceitável aqui, porque a pasta está fora da `public_html`.
   - pasta `aut2x-privado`: **755** (padrão) ou **750**.
   - Se o site der erro 500 depois de mudar permissões, volte para 755 (pasta) e 644 (arquivo).

### Passo 5. Enviar a parte pública

Escolha **uma** das opções.

**Opção A: deploy via Git (recomendada, facilita as atualizações)**

O repositório tem um branch chamado **`deploy`** que contém **só** a parte pública. Ele é atualizado automaticamente pelo GitHub a cada mudança no projeto, e nunca contém código privado nem senhas.

1. No hPanel, abra **Avançado › Git**.
2. Em **Criar um novo repositório**, preencha:
   - **Endereço do repositório:** `https://github.com/roberto-severo/aut2x.git`
   - **Branch:** `deploy`
   - **Diretório:** `aut2x` (a pasta `public_html/aut2x` precisa estar vazia ou ainda não existir)
3. Clique em **Criar** e depois em **Implantar** (Deploy).
4. Confira no Gerenciador de arquivos que `public_html/aut2x` tem `index.php`, `.htaccess` e a pasta `painel`. Também aparece uma pasta oculta `.git`: é normal, e o `.htaccess` já bloqueia o acesso a ela.

**Opção B: pelo zip**

1. No Gerenciador de arquivos, crie a pasta `public_html/aut2x` (dentro de `domains/seudominio.com.br/public_html`).
2. Abra a pasta `public` extraída no passo 3, marque **todos** os itens (inclusive o `.htaccess` oculto) e mova para `public_html/aut2x`.
3. Apague a pasta `public`, agora vazia.

### Passo 6. Testar

Abra no navegador:

```
https://seudominio.com.br/aut2x/v1/status
```

Deve aparecer uma linha assim:

```json
{"ok":true,"servico":"Aut2x","versao":"2.4.0","banco":"ok","schema":"4"}
```

- `"banco":"ok"` quer dizer que o Aut2x conseguiu entrar no banco;
- `"schema":"4"` quer dizer que as tabelas foram criadas (isso acontece sozinho nesse primeiro acesso).

Se aparecer outra coisa, veja [Se algo der errado](#se-algo-der-errado).

### Passo 7. Criar o administrador do painel

1. Abra `https://seudominio.com.br/aut2x/`. Na primeira vez aparece a tela **Criar o administrador**.
2. Preencha:
   - **Código de instalação:** o valor do `codigo_instalacao` do seu `config.php`, **sem as aspas**;
   - **Usuário do administrador:** por exemplo, `admin` ou o seu nome (sem espaços nem acentos);
   - **Senha:** pelo menos 10 caracteres. Guarde num gerenciador de senhas.
3. Clique em **Criar e entrar**. A partir daí, essa tela não aparece mais e o painel sempre pede usuário e senha.
4. **Recomendado:** volte ao `config.php` e troque o `codigo_instalacao` por outro texto qualquer (ou apague o valor, deixando `''`). Ele não serve para mais nada depois que o administrador existe, e assim não fica uma senha esquecida no servidor.

### Passo 8. Cadastrar a primeira aplicação

1. No painel, abra **Aplicações › Nova aplicação**.
2. Informe o nome (ex.: `Interpres`) e, se quiser, uma descrição. Clique em **Criar e gerar chave**.
3. Aparece a **chave de API** da aplicação, algo como `a2x_3f9c…` (44 caracteres). **Ela só aparece agora.** Clique em **Copiar** e guarde na configuração do servidor dessa aplicação (veja [API de login](#api-de-login-usada-pelas-aplicações)). Se perder, gere outra no botão **Gerar nova chave**.
4. Abra **Usuários › Novo usuário**, escolha a aplicação, crie um usuário e uma senha.
5. Abra **Testar API**, escolha a aplicação, digite o usuário e a senha e clique em **Enviar requisição**. A resposta deve ser `HTTP 200` com `"ok": true`.

Pronto: o Aut2x está funcionando. Para o dia a dia, siga o [manual de operação](documentacao/operacao.md), e faça o primeiro [backup](documentacao/operacao.md#backup-e-restauração). Opcional: em **Configurações**, gere a **chave de admin** para usar a API de administração (ou para gerir usuários pelo chat com o Claude).

### Se algo der errado

| O que aparece em `/v1/status` | O que fazer |
|---|---|
| `"erro":"nao_instalado"` | O Aut2x não achou a parte privada. Confira se a pasta se chama exatamente `aut2x-privado`, se está na raiz da conta (fora da `public_html`) e se o `bootstrap.php` está direto nela, e não numa subpasta (veja a atenção do passo 3). |
| `"erro":"nao_configurado"` | Falta o `config.php` dentro de `aut2x-privado` (passo 4). |
| `"erro":"erro_interno"` | Quase sempre é nome do banco, usuário ou senha errados no `config.php`. Para ver o detalhe, troque `'depurar' => false` por `true`, recarregue a página, corrija e **volte para `false`**. |
| Página "404 Not Found" | Falta o `.htaccess` em `public_html/aut2x` (arquivo oculto, passo 5), ou o servidor o ignora (veja [outra hospedagem](#instalação-em-outra-hospedagem)). |
| "500 Internal Server Error" | Permissões restritivas demais: use 755 na pasta e 644 no `config.php`. Também pode ser um erro de digitação no `config.php` (aspa ou vírgula faltando). |

No painel, se o código de instalação for recusado, confira se você digitou o valor **sem as aspas** e exatamente igual ao `config.php` (maiúsculas e minúsculas contam).

### Instalação em outra hospedagem

O Aut2x não depende do Hostinger. O servidor precisa ter:

| Item | Exigência |
|---|---|
| PHP | 7.4 ou mais novo, com as extensões `pdo_mysql` e `mbstring` |
| Banco | MySQL ou MariaDB, com um banco vazio e um usuário com todas as permissões nele |
| Servidor web | Apache ou LiteSpeed com `mod_rewrite` e `.htaccess` liberado, ou nginx com a configuração abaixo |
| HTTPS | Obrigatório em uso real: senhas e chaves passam por essa conexão |

**Hospedagem com cPanel ou parecida:** siga os mesmos passos do Hostinger. Mudam só os nomes dos menus. A pasta `aut2x-privado` fica na pasta pessoal da conta, ao lado da `public_html`, e o conteúdo de `public` vai para `public_html/aut2x`.

**Servidor próprio com Apache:** além dos passos acima, a pasta do site precisa de `AllowOverride All`, senão o `.htaccess` é ignorado e `/v1/status` dá 404.

**Servidor próprio com nginx:** o nginx não lê `.htaccess`. Coloque no `server` do site, ajustando o `fastcgi_pass` para o seu PHP-FPM:

```nginx
location ~ /\. { return 404; }

location /aut2x/ {
    index index.php index.html;
    try_files $uri $uri/ /aut2x/index.php?$query_string;
}

location ~ ^/aut2x/index\.php$ {
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    fastcgi_pass unix:/run/php/php8.3-fpm.sock;
}
```

> A primeira regra bloqueia todo endereço com pasta ou arquivo começado por ponto. Se o seu certificado é renovado por `/.well-known/`, coloque antes dela uma `location ^~ /.well-known/ { }`.

O Aut2x procura a `aut2x-privado` até 5 pastas acima da pasta pública e na pasta pessoal da conta. Se ela estiver em outro lugar, informe o caminho na variável de ambiente `AUT2X_DIR` do PHP. Nunca a deixe dentro da pasta pública.

### Como atualizar para uma versão nova

Faça um [backup](documentacao/operacao.md#backup-e-restauração) antes. Atualize primeiro a parte privada e depois a pública, porque o painel novo depende da API nova.

- **Parte pública:** com a opção A, abra **Avançado › Git** no hPanel e clique em **Implantar**. Com a opção B, envie de novo o conteúdo da pasta `public` do zip novo para `public_html/aut2x`.
- **Parte privada:** baixe o zip novo, extraia na raiz da conta (como no passo 3) e confirme a substituição dos arquivos. O seu `config.php` não é afetado, porque o zip não traz esse arquivo. Apague a pasta `public` extraída se usa a opção A.
- **Banco de dados:** não precisa fazer nada. No primeiro acesso depois da atualização, o Aut2x cria sozinho as tabelas e colunas que faltam, sem mexer nos dados.
- **Da v2.2 para a v2.3 (e-mail no login):** a opção entra desligada em todas as aplicações, e a resposta de login delas não muda.
- **Da v2.1 para a v2.2 (cadastro pelo próprio usuário):** nada muda até você ligar o cadastro em alguma aplicação. O `config.php` não precisa de alteração. Os usuários atuais ficam sem e-mail e celular, que podem ser preenchidos no painel.
- **Da v2.0 para a v2.1 (permissões):** as aplicações que já existem ficam **sem autorização**. Mantêm a mesma chave, os mesmos usuários e a mesma resposta de login, sem o campo `permissoes`, e não precisam mudar nada. Para usar autorização em uma delas, abra **Permissões** no painel, clique em **Usar a lista genérica** e salve.

## API de login (usada pelas aplicações)

> Para integrar uma aplicação do zero, siga o [guia de integração passo a passo](documentacao/README.md). Abaixo, o resumo.

```
POST https://seudominio.com.br/aut2x/v1/login
X-Aut2x-Key: <chave da aplicação>
Content-Type: application/json

{ "usuario": "maria.souza", "senha": "..." }
```

O corpo também pode ir como formulário (`usuario=...&senha=...`). O nome de usuário não diferencia maiúsculas de minúsculas.

| Situação | Status | Corpo |
|---|---|---|
| Credenciais corretas | 200 | `{"ok":true,"usuario":"maria.souza","aplicacao":"interpres","permissoes":["registros.ver","relatorios.ver"],"em":"2026-12-10T20:47:49Z"}` |
| Chave ausente, inválida ou revogada, ou aplicação desativada | 403 | `{"ok":false,"erro":"chave_invalida"}` |
| Usuário ou senha incorretos, usuário inativo, campo em branco | 401 | `{"ok":false,"erro":"credenciais_invalidas"}` |
| Muitas falhas seguidas do mesmo usuário na mesma aplicação | 429 | `{"ok":false,"erro":"muitas_tentativas"}` |

A resposta 401 é sempre genérica. O motivo real (senha incorreta, usuário inexistente, usuário inativo) fica só no log.

Exemplo em PHP (a tela **Testar API** do painel mostra também JavaScript, Python e curl, já com o endereço certo):

```php
// config.php fora da pasta pública: define('AUT2X_KEY', 'a2x_...');
$ch = curl_init('https://seudominio.com.br/aut2x/v1/login');
curl_setopt_array($ch, [
  CURLOPT_POST => true,
  CURLOPT_RETURNTRANSFER => true,
  CURLOPT_TIMEOUT => 10,
  CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Aut2x-Key: ' . AUT2X_KEY],
  CURLOPT_POSTFIELDS => json_encode(['usuario' => $usuario, 'senha' => $senha]),
]);
$resp = json_decode(curl_exec($ch), true);
if (!empty($resp['ok'])) {
  // login aprovado
  $permissoes = $resp['permissoes'] ?? [];
  if (in_array('registros.editar', $permissoes, true)) {
    // pode editar
  }
}
```

A chave da aplicação deve ficar **no servidor** (arquivo de configuração fora da pasta pública ou variável de ambiente). Em aplicações só de navegador, o JavaScript chama o back-end da própria aplicação, que chama o Aut2x. Em apps desktop (ex.: macOS), a chave vai junto com o app e pode ser extraída: veja quando isso é aceitável e como integrar na seção [Apps desktop](documentacao/README.md#apps-desktop-macos-windows-e-linux) do guia.

## Permissões (autorização)

1. O administrador marca, com caixas de seleção, o que cada usuário pode fazer (**Usuários › Novo usuário**, ou o botão **Editar** na linha do usuário).
2. A aplicação chama o login. Se usuário e senha estiverem corretos, a resposta traz o array `permissoes`. Se o login falhar, não traz permissão nenhuma.
3. A aplicação confere se o código está no array antes de executar cada ação. O Aut2x não sabe nem impõe o que cada código significa.

A autorização é opcional por aplicação. Se a lista de permissões da aplicação estiver vazia, o login dela só confere usuário e senha, e a resposta não traz o campo `permissoes`. É o caso das aplicações cadastradas antes da v2.1.

Toda aplicação nova começa com esta lista genérica:

| Código | Nome no painel |
|---|---|
| `registros.ver` | Ver registros |
| `registros.criar` | Criar registros |
| `registros.editar` | Editar registros |
| `registros.excluir` | Excluir registros |
| `relatorios.ver` | Ver relatórios |
| `dados.exportar` | Exportar dados |
| `dados.importar` | Importar dados |
| `financeiro.ver` | Ver financeiro |
| `usuarios.gerir` | Gerir usuários |
| `config.editar` | Editar configurações |

As caixas ficam em **Usuários › Editar** ([imagem](#editar-um-usuário)).

Na tela **Permissões** do painel dá para mudar a lista de cada aplicação, sem afetar as outras, inclusive criar permissões próprias (ex.: `agenda.editar`), que aparecem como mais uma caixa no cadastro dos usuários dela.

![Tela Permissões](docs/img/permissoes.png)

Alguns detalhes:

- Usuário novo começa sem nenhuma permissão.
- Mudanças valem a partir do **próximo login** do usuário.
- Renomear um código mantém a permissão nos usuários, mas a aplicação passa a receber o nome novo. Remover um código tira a permissão de todos.
- `usuarios.gerir` e as demais são só códigos para a sua aplicação. Nenhuma dá acesso ao painel do Aut2x.

## Editar um usuário

Em **Usuários**, o botão **Editar** abre o cadastro completo: nome de usuário, e-mail, celular, senha, permissões e situação. Mude só o que quiser e salve.

![Editar usuário](docs/img/usuario-editar.png)

- **Nome de usuário:** é o que a pessoa digita para entrar, e pode ser um nome simples ou um e-mail. Ao trocar, ela passa a entrar com o novo, e o antigo para de funcionar na hora. Os logs antigos continuam com o nome antigo.
- **Antes de trocar o nome,** confira se a aplicação usa esse nome para achar os dados da pessoa ou como endereço de e-mail. Se usa, a troca pode separar a pessoa dos dados dela. O painel avisa sobre isso na hora da troca.
- **Senha:** em branco, a atual é mantida. O Aut2x nunca mostra a senha atual.
- **E-mail:** cada um vale para um só usuário em cada aplicação.

## E-mail na resposta do login

Uma aplicação pode receber o e-mail da pessoa quando o login é aprovado. Assim o nome de usuário pode ser simples (`maria.souza`), e a aplicação ainda tem o e-mail quando precisar.

1. Em **Aplicações**, clique em **Editar** na aplicação, ou em **Nova aplicação**.
2. Marque **Devolver o e-mail do usuário no login** e salve. Vem desmarcado.
3. A resposta do login ganha o campo `email`, que é `null` se o usuário não tiver e-mail cadastrado:

```json
{"ok":true,"usuario":"maria.souza","aplicacao":"interpres","permissoes":["registros.ver"],"email":"maria@exemplo.com.br","em":"2026-12-30T22:10:00Z"}
```

![Opção no cadastro da aplicação](docs/img/aplicacao-editar.png)

Aplicações que já usam o e-mail como nome de usuário podem continuar assim: não marque nada, e nada muda. O código para ler o campo está no [guia de integração](documentacao/README.md#passo-8c-receber-o-e-mail-do-usuário).

## Cadastro pelo próprio usuário

Desde a v2.2, a pessoa pode criar a própria conta numa página do Aut2x, sem o administrador digitar nada. Vem **desligado em todas as aplicações**: ligue só onde quiser. Chaves, usuários e login das aplicações continuam iguais.

![Página de cadastro](docs/img/cadastro.png)

### Como funciona, do começo ao fim

1. A pessoa abre o link de cadastro da aplicação, por exemplo `https://seudominio.com.br/aut2x/cadastro/interpres`.
2. Preenche nome de usuário, e-mail, celular com DDD, senha e a repetição da senha, resolve o CAPTCHA (uma soma) e aceita o aviso de privacidade.
3. O pedido aparece no painel, na tela **Cadastros**, com um número no menu. Até ser aprovado, o login dela é recusado como o de qualquer usuário inexistente.
4. O administrador confere, ajusta as permissões e clica em **Aprovar**. A partir daí ela entra com o usuário e a senha que escolheu. Em **Recusar**, o pedido e os dados são apagados.

![Tela Cadastros](docs/img/cadastros.png)

### Como ligar numa aplicação

1. No painel, abra **Configurações** e preencha **Contato do aviso de privacidade**: um e-mail ou telefone para onde a pessoa pode pedir correção ou exclusão dos dados. Ele fica visível na página. Se ficar vazio, a página manda falar com o administrador da aplicação.
2. Abra **Cadastros**. Na lista **Cadastro aberto por aplicação**, clique em **Configurar** na aplicação.
3. Marque **Deixar o usuário criar a própria conta**.
4. Deixe marcado **Esperar a minha aprovação antes de liberar o acesso**. É o padrão. Se desmarcar, a conta já nasce valendo.
5. Se a aplicação usa permissões, marque as que devem vir por padrão em quem se cadastra. Sem nenhuma marcada, a conta nova não pode fazer nada além de entrar.
6. Salve e clique em **Copiar link**. Divulgue o link ou coloque na tela de login da aplicação ([como fazer](documentacao/README.md#passo-8b-deixar-o-usuário-criar-a-própria-conta)).

![Configurar o cadastro de uma aplicação](docs/img/cadastro-configurar.png)

Para desligar, desmarque a mesma caixa. O link passa a dizer que o cadastro não está aberto. Quem já tem conta não é afetado, e os pedidos em espera continuam na lista.

### Como aprovar ou recusar

- Na tela **Cadastros**, confira nome, e-mail e celular. O Aut2x destaca dois sinais de conta repetida: **o mesmo celular** de um usuário que já existe e **vários pedidos da mesma conexão**.
- **Aprovar** abre as permissões, já com as iniciais marcadas. Mude o que quiser antes de confirmar.
- Sem envio de e-mail configurado, a pessoa **não recebe aviso**: avise pelo e-mail ou celular que ela informou.
- **Recusar** apaga o pedido. A pessoa também não é avisada e pode tentar de novo.

### O que impede robôs e contas em excesso

| Proteção | Regra |
|---|---|
| CAPTCHA | Uma soma, com um dos números por extenso. Cada pergunta vale uma vez e por até 1 hora. Resposta em menos de 3 segundos é recusada. |
| Campo armadilha | Um campo invisível para pessoas. Se vier preenchido, o pedido é descartado, e o robô recebe uma resposta de sucesso. |
| Limite por conexão | 3 cadastros por hora e 20 envios do formulário por hora, contando os errados. |
| Limite por aplicação | 30 cadastros por dia. |
| Uma conta por e-mail | Em cada aplicação. `ana+1@…` conta como `ana@…` e, no Gmail, os pontos são ignorados. |
| Aprovação do administrador | Nada entra sem ela, enquanto estiver ligada. |

O CAPTCHA simples barra robôs comuns, mas um feito sob medida para o Aut2x consegue resolver a soma. Quem segura esse caso são os limites e a aprovação. Sem confirmação por e-mail, o Aut2x também não tem como saber se o e-mail informado é mesmo da pessoa. Leve isso em conta antes de tirar a aprovação.

Os limites são constantes no começo de [`Cadastro.php`](aut2x-privado/src/Cadastro.php). Se o site estiver atrás do Cloudflare, preencha o cabeçalho com o IP real em **Configurações**; sem isso, todos os visitantes contam como uma conexão só.

### Senha e dados pessoais (LGPD)

- **Senha:** é guardada com `password_hash` (bcrypt), uma criptografia que não tem volta. Nem o administrador, nem quem abrir o banco consegue ler a senha. O administrador só consegue **trocar** por outra. A página avisa isso à pessoa.
- **O que é guardado:** nome de usuário, e-mail, celular e a data do aceite. O endereço IP fica no pedido só enquanto ele espera aprovação, e por até 2 dias na contagem dos limites. Os logins vão para os logs, com IP, pelo prazo definido em **Configurações**.
- **Aceite:** sem marcar o aviso de privacidade, o cadastro não é enviado. A data fica em `a2x_usuarios.consentimento_em`.
- **Exclusão:** excluir o usuário no painel apaga o e-mail, o celular e o aceite. Os logs de login ficam até o fim do prazo de retenção.
- O texto do aviso está em [`public/cadastro/index.html`](public/cadastro/index.html). É um texto padrão: vale pedir a revisão de quem cuida da parte jurídica.

### E-mail e celular no cadastro feito pelo administrador

Em **Usuários › Novo usuário** há os campos **E-mail** e **Celular com DDD**, opcionais. Nos usuários que já existem, use o botão **Editar**. A busca da tela também procura por e-mail e celular. O celular nunca vai na resposta do login. O e-mail só vai nas aplicações com essa [opção ligada](#e-mail-na-resposta-do-login).

![Novo usuário](docs/img/usuario-novo.png)

O celular é guardado no formato internacional (`+5511999998888`). Números de fora do Brasil precisam começar com `+`.

### Confirmação por e-mail (opcional, desligada)

O Aut2x também sabe exigir que a pessoa confirme o e-mail por um link antes de o pedido chegar a você. Está desligado, e o cadastro funciona sem isso. Para ligar no futuro:

1. No hPanel, em **E-mails**, crie uma caixa só para isso, como `cadastro@seudominio.com.br`. As caixas gratuitas do Hostinger enviam até 100 mensagens por dia, e o Aut2x para em 90.
2. No `config.php` do servidor, copie do [`config.example.php`](aut2x-privado/config.example.php) os itens `url` e `email` e preencha com o endereço do Aut2x, a caixa e a senha dela. A senha fica só nesse arquivo: nunca no painel, no GitHub ou no chat.
3. Se quiser receber um e-mail a cada pedido novo, preencha `avisar` com o seu endereço.
4. No painel, em **Configurações › Envio de e-mail**, mande um teste.
5. Em **Cadastros › Configurar**, marque **Exigir a confirmação do e-mail por link**. Essa caixa só aparece com o envio configurado.

O link vale 24 horas. Pedidos não confirmados são apagados na limpeza diária. Com o envio configurado, a pessoa também recebe um e-mail quando a conta é aprovada.

### Endereços da API usados pela página

A página já cuida de tudo. Estes endereços são públicos, não usam chave e só respondem nas aplicações com o cadastro ligado:

| Método e caminho | O que faz | Resposta |
|---|---|---|
| `GET /v1/cadastro/{app}` | Dados da página e uma pergunta nova | 200 com `aplicacao`, `aprovacao`, `confirma_email`, `contato`, `captcha` (`token`, `pergunta`) |
| `POST /v1/cadastro/{app}` | Envia o cadastro: `usuario`, `email`, `celular`, `senha`, `aceite` (true), `captcha`, `captcha_token` | 201 com `estado`: `aprovacao`, `pronto` ou `email` |
| `POST /v1/confirmacao/ver` | Mostra o pedido do link de confirmação (`token`) | 200 com `estado`, `usuario`, `aplicacao` |
| `POST /v1/confirmacao` | Confirma o e-mail (`token`) | 200 com `estado` |

Erros: 404 `cadastro_fechado` ou `link_invalido`; 400 `captcha_incorreto`, `captcha_expirado`, `usuario_invalido`, `email_invalido`, `celular_invalido`, `senha_invalida`, `aceite_obrigatorio`; 409 `usuario_existente`, `email_existente`; 429 `limite_cadastros`, `muitas_tentativas`; 503 `email_indisponivel`.

## API de administração

Serve para gerir aplicações e usuários sem abrir o painel, inclusive pedindo ao Claude pelo chat. Fica desligada até você gerar a chave em **Configurações › Gerar chave de admin** no painel. A chave (`a2xadm_` + 40 hexadecimais) aparece uma vez; o servidor guarda só o hash. Quem tem essa chave controla todos os usuários: trate-a como uma senha.

Todas as chamadas levam o cabeçalho `X-Aut2x-Admin-Key`. Base: `https://seudominio.com.br/aut2x/v1/admin`. Onde se pede `{app}`, use o identificador (`interpres`) ou o id numérico. Para alterar, aceita `PATCH`, `PUT` ou `POST`.

| Método e caminho | O que faz | Corpo / parâmetros |
|---|---|---|
| `GET /aplicacoes` | Lista as aplicações, com totais de 7 dias | |
| `POST /aplicacoes` | Cria uma aplicação e devolve a chave (201) | `nome`, opcionais `slug`, `descricao`, `cor` (`#RRGGBB`), `login_email` (true/false) |
| `GET /aplicacoes/{app}` | Mostra uma aplicação | |
| `PATCH /aplicacoes/{app}` | Altera ou desativa | `nome`, `descricao`, `cor`, `ativa`, `login_email` (true/false) |
| `POST /aplicacoes/{app}/chave` | Gera nova chave (a antiga para na hora) | |
| `DELETE /aplicacoes/{app}/chave` | Revoga a chave (logins passam a receber 403) | |
| `GET /aplicacoes/{app}/permissoes` | Mostra as permissões da aplicação e a lista genérica em `modelo` | |
| `PUT /aplicacoes/{app}/permissoes` | Substitui a lista inteira. O que ficar de fora é removido, inclusive dos usuários | `permissoes` (`[{"id", "codigo", "nome"}]`; mande o `id` para renomear) |
| `GET /usuarios` | Lista usuários | `aplicacao`, `busca`, `ativo` (1/0), `pagina`, `por_pagina` (até 500) |
| `POST /usuarios` | Cria usuário (201) | `aplicacao`, `usuario`, `senha`, opcionais `ativo`, `email`, `celular`, `permissoes` (lista de códigos) |
| `GET /usuarios/{id}` | Mostra um usuário | |
| `PATCH /usuarios/{id}` | Troca senha, nome, contato, situação ou permissões | `senha`, `usuario`, `email`, `celular` (vazio apaga), `ativo`, `permissoes` (substitui a lista) |
| `DELETE /usuarios/{id}` | Exclui o usuário | |
| `PUT /aplicacoes/{app}/cadastro` | Liga e configura o cadastro pelo próprio usuário | `aberto`, `aprovacao`, `confirma_email` (true/false), `iniciais` (lista de códigos) |
| `GET /cadastros` | Lista os pedidos esperando aprovação | `aplicacao` |
| `POST /cadastros/{id}/aprovar` | Aprova e cria o usuário (201) | opcional `permissoes`; sem ele, valem as iniciais |
| `DELETE /cadastros/{id}` | Recusa e apaga o pedido | |
| `GET /logs` | Consulta os logs | `aplicacao`, `resultado` (1/0), `dias` (padrão 7), `busca` (usuário ou IP), `pagina`, `por_pagina` |
| `GET /logs.csv` | Os mesmos logs em CSV (separador `;`) | mesmos filtros |
| `GET /resumo` | Totais, série diária e falhas recentes | `dias` (padrão 7) |
| `POST /testar` | Testa um login sem a chave da aplicação (aparece no log como teste) | `aplicacao`, `usuario`, `senha` |

Exemplos:

```sh
A=https://seudominio.com.br/aut2x/v1/admin
K="X-Aut2x-Admin-Key: $AUT2X_ADMIN_KEY"

# criar usuário
curl -X POST "$A/usuarios" -H "$K" -H 'Content-Type: application/json' \
  -d '{"aplicacao":"interpres","usuario":"maria.souza","senha":"uma-senha-forte"}'

# trocar as permissões do usuário 12
curl -X PATCH "$A/usuarios/12" -H "$K" -H 'Content-Type: application/json' \
  -d '{"permissoes":["registros.ver","relatorios.ver"]}'

# desativar usuário 12
curl -X PATCH "$A/usuarios/12" -H "$K" -H 'Content-Type: application/json' -d '{"ativo":false}'

# falhas da última semana no AssessPro
curl "$A/logs?aplicacao=assesspro&resultado=0&dias=7" -H "$K"
```

Erros vêm assim, com mensagem em português: `{"ok":false,"erro":"usuario_existente","mensagem":"O usuário \"maria.souza\" já existe em Interpres."}`. Status usados: 400 (dado inválido), 401, 403 (`chave_admin_invalida`), 404, 405, 409 (já existe) e 429.

A gestão da própria chave de admin e das configurações (`/v1/admin/chave-admin`, `/v1/admin/config`) só funciona logado no painel, nunca com a chave de admin.

### Gerir usuários pelo chat com o Claude

1. Gere a chave de admin no painel.
2. Guarde-a como segredo no ambiente do Claude Code (variável `AUT2X_ADMIN_KEY`), junto com o endereço (`AUT2X_URL`, ex.: `https://seudominio.com.br/aut2x`). Nunca cole a chave em arquivos do repositório, que é público.
3. Peça pelo chat, por exemplo: "crie o usuário joao.lima no Interpres", "libere só os relatórios para a ana.lima" ou "desative a maria.souza no AssessPro". O Claude usa a API acima.

Se a chave vazar, gere uma nova em **Configurações**: a anterior para de funcionar na hora.

## Segurança

- A pasta `aut2x-privado` (código e `config.php`) fica fora da pasta pública e ainda traz um `.htaccess` que nega qualquer acesso pela web.
- Senhas de usuários e administradores: `password_hash` do PHP (bcrypt), regravadas automaticamente se o algoritmo padrão mudar.
- Chaves de aplicação e de admin: geradas com `random_bytes`, exibidas uma vez, guardadas só como hash SHA-256.
- Todas as consultas ao banco usam PDO com parâmetros (sem SQL montado com dados do usuário).
- Painel: sessão PHP com cookie `HttpOnly`, `SameSite=Strict` e `Secure` no HTTPS, token CSRF em toda alteração, expiração após 12 horas sem uso. O primeiro administrador só pode ser criado com o código de instalação do `config.php`.
- Bloqueio contra força bruta: depois de 10 falhas seguidas do mesmo usuário na mesma aplicação em 15 minutos (configurável), as tentativas recebem 429. O bloqueio é por usuário, e não por IP, porque as chamadas chegam todas do servidor da aplicação. Chaves erradas repetidas do mesmo IP (30 para a de aplicação, 10 para a de admin) e 10 logins errados no painel também recebem 429.
- Tempo de resposta igual para usuário inexistente e senha errada, para não revelar quais usuários existem.
- Respostas da API marcadas como não armazenáveis em cache (inclusive para o LiteSpeed do Hostinger).
- Logs guardados por 180 dias (configurável) e apagados automaticamente uma vez por dia.
- Se o site estiver atrás do Cloudflare ou de outro proxy, informe em **Configurações** o cabeçalho com o IP real (ex.: `CF-Connecting-IP`).

Este repositório é público. Nunca versione o `config.php`, chaves de API, senhas, arquivos `.env` ou dumps de banco de dados. O `.gitignore` já bloqueia os casos mais comuns.

## Desenvolvimento local

Com Docker, simulando o layout do Hostinger:

```sh
docker network create a2x
docker run -d --name a2xdb --network a2x -e MARIADB_ROOT_PASSWORD=root -e MARIADB_DATABASE=aut2x \
  -e MARIADB_USER=aut2x -e MARIADB_PASSWORD=aut2x mariadb:11

cp aut2x-privado/config.example.php aut2x-privado/config.php   # use host "a2xdb", usuário e senha "aut2x"
docker run -d --name a2xphp --network a2x -p 8080:80 -v "$PWD:/srv/aut2x" php:8.2-apache sh -c \
  "docker-php-ext-install pdo_mysql && a2enmod rewrite headers && \
   sed -i 's#/var/www/html#/srv/aut2x/public#' /etc/apache2/sites-available/000-default.conf && \
   printf '<Directory /srv/aut2x>\n AllowOverride All\n Require all granted\n</Directory>\n' >> /etc/apache2/apache2.conf && \
   apache2-foreground"
```

Abra `http://localhost:8080/painel/` e crie o administrador com o código do seu `config.php`.

## Histórico

A primeira versão (v1.0.0) foi um plugin WordPress. Ela foi substituída por esta aplicação PHP própria, mais leve e sem dependências, mantendo o mesmo contrato de respostas da API. O código do plugin continua no histórico do Git.

## Roadmap

1. **v2 (atual):** autenticação por aplicação, chaves de API, painel administrativo, logs, API de administração e autorização (permissões por usuário devolvidas no login) e cadastro pelo próprio usuário, em PHP puro.
2. **Confirmação por e-mail ligada** no cadastro. O código está pronto, falta a caixa de envio.
3. **Recuperação de senha.**

## Identidade visual

Logo "Monograma": a letra A com o expoente 2x, em quadrado arredondado grafite `#111827`, com destaque âmbar `#F59E0B` e sublinhado âmbar. Fontes: Space Grotesk (títulos), Inter (texto) e JetBrains Mono (código).

![Aplicações e chaves de API](docs/img/aplicacoes.png)
