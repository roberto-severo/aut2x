# Aut2x

Serviço de autenticação próprio para as aplicações da Fábrica de Serviços (Interpres, AssessPro e outras). Faz o papel que o Firebase Authentication faria, mas rodando na nossa própria hospedagem.

As aplicações clientes, escritas em qualquer linguagem (PHP, JavaScript, Python etc.), chamam uma API REST e recebem a resposta "ok" ou "não ok".

**Vitrine e documentação da API:** https://roberto-severo.github.io/aut2x/
**Demonstração do painel (dados fictícios):** https://roberto-severo.github.io/aut2x/prototype/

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
| [`index.html`](index.html), [`prototype/`](prototype/) | Vitrine e prévia navegável (GitHub Pages). |

## Requisitos da v1

- Hospedagem com PHP 7.4 ou mais novo (extensão `pdo_mysql`, padrão no Hostinger) e MySQL 5.7+ ou MariaDB 10.3+.
- Interface somente em português.
- **Somente autenticação.** A aplicação envia usuário e senha e recebe ok ou não ok.
- Cada aplicação cadastrada tem sua própria **chave de API**, enviada no cabeçalho `X-Aut2x-Key`.
- Usuários são identificados por nome de usuário e senha, **únicos por aplicação** (o mesmo nome pode existir em aplicações diferentes, com senhas independentes).
- Só o administrador cadastra e edita aplicações e usuários, pelo painel ou pela API de administração.
- **Logs** de tentativas de login, com visualização geral e por aplicação.
- Sem recuperação de senha e sem verificação em duas etapas nesta versão.

## Modelo do banco

O arquivo [`aut2x-privado/schema.sql`](aut2x-privado/schema.sql) cria cinco tabelas (todas com prefixo `a2x_`, datas em UTC):

| Tabela | Conteúdo |
|---|---|
| `a2x_apps` | Aplicações: identificador, nome, cor, hash SHA-256 da chave de API, se está ativa. |
| `a2x_usuarios` | Usuários de cada aplicação: nome (único por aplicação), hash da senha (`password_hash`), situação, último acesso. |
| `a2x_logs` | Cada tentativa de login: data, aplicação, usuário, sucesso, motivo real, IP e origem (`api`, `teste`, `admin`, `painel`). |
| `a2x_admins` | Administradores do painel. |
| `a2x_opcoes` | Configurações (limite de tentativas, retenção de logs, hash da chave de admin). |

Não é preciso importar nada: com o banco vazio, o Aut2x cria as tabelas sozinho no primeiro acesso (a `/v1/status` ou ao painel). Se preferir, importe o `schema.sql` pelo phpMyAdmin; ele pode ser importado mais de uma vez sem apagar dados (`CREATE TABLE IF NOT EXISTS`).

## Instalação no Hostinger (do zero)

Os exemplos usam `seudominio.com.br`, a conta `u123456789` e a pasta pública `aut2x` (o Aut2x fica em `https://seudominio.com.br/aut2x`). Troque pelos seus. Se preferir um subdomínio (ex.: `auth.seudominio.com.br`), crie-o em **Domínios › Subdomínios** e use a pasta dele no lugar de `public_html/aut2x`.

O Aut2x tem duas partes, que ficam em lugares diferentes:

| Parte | Onde fica no servidor | Como chega lá |
|---|---|---|
| **Privada:** código da API, `schema.sql` e `config.php` (senha do banco) | `/home/u123456789/aut2x-privado`, **fora** da `public_html` | Enviada à mão, uma vez, pelo Gerenciador de arquivos |
| **Pública:** `index.php`, `.htaccess` e o painel | `public_html/aut2x` | Deploy via Git do branch `deploy`, ou pelo zip |

### 1. Preparar a hospedagem

1. **PHP.** Em **Avançado › Configuração do PHP**, confira que a versão é 7.4 ou mais nova (8.2 recomendada).
2. **SSL.** Em **Segurança › SSL**, confira que o domínio tem certificado ativo.
3. **Banco de dados.** Em **Bancos de dados › Gerenciamento**, crie um banco com usuário e senha próprios (ex.: banco e usuário `u123456789_aut2x`). Anote o nome do banco, o usuário e a senha. Não precisa criar tabelas: o Aut2x cria sozinho no primeiro acesso.

### 2. Parte privada (`aut2x-privado`)

1. Baixe o `aut2x.zip` da versão mais recente na página de [Releases](../../releases).
2. No **Gerenciador de arquivos**, vá até a pasta pessoal da conta (`/home/u123456789/`, a raiz que mostra `domains/` e `public_html`) e crie a pasta **`aut2x-privado`**. Ela não pode ficar dentro da `public_html`.
3. Envie para ela **todo o conteúdo** da pasta `aut2x-privado/` do zip: `bootstrap.php`, a pasta `src/`, `schema.sql`, `config.example.php` e o arquivo oculto `.htaccess`. (Dá para enviar o zip, extrair e mover os arquivos.)
4. Dentro de `aut2x-privado`, copie `config.example.php` para **`config.php`** e preencha:
   - `db`: host `localhost`, porta `3306`, nome do banco, usuário e senha anotados no passo 1;
   - `codigo_instalacao`: um texto longo e aleatório, usado uma única vez para criar o primeiro administrador;
   - `fuso`: deixe `America/Sao_Paulo`, se for o caso.
5. **Permissões:** pasta `aut2x-privado` com **750** e `config.php` com **600** (clique com o botão direito › Permissões). Se o site der erro 500 com essas permissões, use 755 e 644, que também são seguras aqui porque a pasta está fora da `public_html`.

O `index.php` público encontra a `aut2x-privado` sozinho: procura até cinco pastas acima dele e na pasta pessoal da conta.

### 3. Parte pública

**Opção A, deploy via Git (recomendada).** O GitHub Action [`deploy.yml`](.github/workflows/deploy.yml) mantém o branch **`deploy`** com apenas o conteúdo de `public/`, atualizado a cada mudança na `main`. O código privado nunca entra nesse branch.

1. No hPanel, abra **Avançado › Git**.
2. Em **Criar um novo repositório**, informe:
   - Repositório: `https://github.com/roberto-severo/aut2x.git`
   - Branch: `deploy`
   - Diretório: `aut2x` (a pasta precisa estar vazia ou não existir)
3. Clique em **Criar** e depois em **Implantar** (Deploy). Os arquivos aparecem em `public_html/aut2x`.
4. Para atualizar depois de uma mudança no repositório, clique em **Implantar** de novo (ou ative a implantação automática com o webhook que o hPanel mostra).

O `.htaccess` já bloqueia o acesso à pasta `.git` que o deploy cria.

**Opção B, pelo zip.** Envie o conteúdo da pasta `public/` do zip (inclusive o arquivo oculto `.htaccess`) para `public_html/aut2x`.

### 4. Primeiro acesso

1. Abra `https://seudominio.com.br/aut2x/v1/status`. A resposta deve ser `{"ok":true,"servico":"Aut2x","versao":"...","banco":"ok","schema":"1"}`. Essa chamada confirma a conexão com o banco e **cria as tabelas** (se preferir, dá para importar `schema.sql` pela aba **Importar** do phpMyAdmin antes; ele pode ser importado mais de uma vez sem apagar dados).
2. Abra `https://seudominio.com.br/aut2x/`. Na primeira vez aparece **Criar o administrador**: informe o código de instalação do `config.php`, o usuário e uma senha de pelo menos 10 caracteres. Depois disso essa tela some e o painel pede login.
3. No painel, cadastre as aplicações (a chave aparece uma vez: guarde na configuração do servidor de cada aplicação), crie os usuários e confira em **Testar API**.
4. Opcional: em **Configurações**, gere a chave de admin para usar a API de administração (ou para gerir usuários pelo chat com o Claude).

### Se algo der errado

| Sintoma | Causa provável |
|---|---|
| `{"erro":"nao_instalado"}` | A pasta `aut2x-privado` não foi encontrada ou está sem o `bootstrap.php`. |
| `{"erro":"nao_configurado"}` | Falta o `config.php` dentro de `aut2x-privado`. |
| `{"erro":"erro_interno"}` em `/v1/status` | Dados do banco errados no `config.php`. Para ver o detalhe, ponha `'depurar' => true` no `config.php`, teste e volte para `false`. |
| 404 em `/aut2x/v1/status` | O `.htaccess` não foi enviado (arquivo oculto) para `public_html/aut2x`. |
| Erro 500 genérico do servidor | Permissões restritivas demais: use 755 na pasta e 644 no `config.php`. |

### Atualizar

- **Parte pública:** clique em **Implantar** no hPanel (opção A) ou envie de novo a pasta `public/` do zip (opção B).
- **Parte privada:** envie os arquivos novos de `aut2x-privado/` do zip por cima, **sem apagar o `config.php`**. Se a versão mudar o banco, as notas da release dizem o que fazer.

## API de login (usada pelas aplicações)

```
POST https://seudominio.com.br/aut2x/v1/login
X-Aut2x-Key: <chave da aplicação>
Content-Type: application/json

{ "usuario": "maria.souza", "senha": "..." }
```

O corpo também pode ir como formulário (`usuario=...&senha=...`). O nome de usuário não diferencia maiúsculas de minúsculas.

| Situação | Status | Corpo |
|---|---|---|
| Credenciais corretas | 200 | `{"ok":true,"usuario":"maria.souza","aplicacao":"interpres","em":"2026-12-10T20:47:49Z"}` |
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
}
```

A chave da aplicação deve ficar **no servidor** (arquivo de configuração fora da pasta pública ou variável de ambiente). Em aplicações só de navegador, o JavaScript chama o back-end da própria aplicação, que chama o Aut2x.

## API de administração

Serve para gerir aplicações e usuários sem abrir o painel, inclusive pedindo ao Claude pelo chat. Fica desligada até você gerar a chave em **Configurações › Gerar chave de admin** no painel. A chave (`a2xadm_` + 40 hexadecimais) aparece uma vez; o servidor guarda só o hash. Quem tem essa chave controla todos os usuários: trate-a como uma senha.

Todas as chamadas levam o cabeçalho `X-Aut2x-Admin-Key`. Base: `https://seudominio.com.br/aut2x/v1/admin`. Onde se pede `{app}`, use o identificador (`interpres`) ou o id numérico. Para alterar, aceita `PATCH`, `PUT` ou `POST`.

| Método e caminho | O que faz | Corpo / parâmetros |
|---|---|---|
| `GET /aplicacoes` | Lista as aplicações, com totais de 7 dias | |
| `POST /aplicacoes` | Cria uma aplicação e devolve a chave (201) | `nome`, opcionais `slug`, `descricao`, `cor` (`#RRGGBB`) |
| `GET /aplicacoes/{app}` | Mostra uma aplicação | |
| `PATCH /aplicacoes/{app}` | Altera ou desativa | `nome`, `descricao`, `cor`, `ativa` (true/false) |
| `POST /aplicacoes/{app}/chave` | Gera nova chave (a antiga para na hora) | |
| `DELETE /aplicacoes/{app}/chave` | Revoga a chave (logins passam a receber 403) | |
| `GET /usuarios` | Lista usuários | `aplicacao`, `busca`, `ativo` (1/0), `pagina`, `por_pagina` (até 500) |
| `POST /usuarios` | Cria usuário (201) | `aplicacao`, `usuario`, `senha`, opcional `ativo` |
| `GET /usuarios/{id}` | Mostra um usuário | |
| `PATCH /usuarios/{id}` | Troca senha, nome ou situação | `senha`, `usuario`, `ativo` |
| `DELETE /usuarios/{id}` | Exclui o usuário | |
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
3. Peça pelo chat, por exemplo: "crie o usuário joao.lima no Interpres" ou "desative a maria.souza no AssessPro". O Claude usa a API acima.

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

1. **v2 (atual):** autenticação por aplicação, chaves de API, painel administrativo, logs e API de administração, em PHP puro.
2. **Autorização:** códigos de permissão definidos por aplicação e atribuídos aos usuários, retornados na resposta do login.
3. **Cadastro pelo próprio usuário**, protegido por captcha simples (soma).
4. **Recuperação de senha.**

## Identidade visual

Logo "Monograma": a letra A com o expoente 2x, em quadrado arredondado grafite `#111827`, com destaque âmbar `#F59E0B` e sublinhado âmbar. Fontes: Space Grotesk (títulos), Inter (texto) e JetBrains Mono (código).

![Aplicações e chaves de API](docs/img/aplicacoes.png)
