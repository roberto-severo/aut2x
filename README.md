# Aut2x

Serviço de autenticação próprio, hospedado em WordPress, para as aplicações da Fábrica de Serviços (Interpres, AssessPro e outras). Faz o papel que o Firebase Authentication faria, mas rodando na nossa própria hospedagem.

As aplicações clientes, escritas em qualquer linguagem (PHP, JavaScript, Python etc.), chamam uma API REST e recebem a resposta "ok" ou "não ok".

**Vitrine e documentação da API:** https://roberto-severo.github.io/aut2x/
**Demonstração do painel (dados fictícios):** https://roberto-severo.github.io/aut2x/prototype/

![Painel do Aut2x no wp-admin](docs/img/painel.png)

## Onde cada parte roda

- **Hostinger:** o plugin WordPress ([`plugin/aut2x/`](plugin/aut2x/)) com a API, os usuários e os logs.
- **GitHub Pages:** apenas a vitrine ([`index.html`](index.html)) e a demonstração ([`prototype/`](prototype/)), arquivos estáticos com dados fictícios. O Pages não executa PHP nem banco de dados.
- **Administração remota:** a API de administração do plugin, protegida por chave de admin, para criar, alterar e desativar usuários sem abrir o painel (inclusive pedindo ao Claude pelo chat).

## Conteúdo do repositório

| Pasta | O que é |
|---|---|
| [`plugin/aut2x/`](plugin/aut2x/) | O plugin WordPress de verdade: tabelas próprias, API de login, API de administração e painel no wp-admin. |
| [`index.html`](index.html) | Vitrine publicada no GitHub Pages. |
| [`prototype/`](prototype/) | A prévia navegável do painel (HTML estático, dados fictícios). |
| [`scripts/empacotar-plugin.sh`](scripts/empacotar-plugin.sh) | Gera `dist/aut2x.zip` para instalar pelo wp-admin. |
| [`.github/workflows/plugin-zip.yml`](.github/workflows/plugin-zip.yml) | A cada mudança no plugin na `main`, publica o `aut2x.zip` na página de [Releases](../../releases). |

## Requisitos da v1

- Plugin WordPress, instalado em hospedagem compartilhada Hostinger (PHP 7.4 ou mais novo, MySQL/MariaDB). Nenhuma extensão especial.
- Interface somente em português.
- **Somente autenticação.** A aplicação envia usuário e senha e recebe ok ou não ok.
- Cada aplicação cadastrada tem sua própria **chave de API**, enviada no cabeçalho `X-Aut2x-Key`.
- Usuários são identificados por nome de usuário e senha, **únicos por aplicação** (o mesmo nome pode existir em aplicações diferentes, com senhas independentes).
- Só o administrador cadastra e edita aplicações e usuários (pelo wp-admin ou pela API de administração).
- **Logs** de tentativas de login, com visualização geral e por aplicação.
- Sem recuperação de senha e sem verificação em duas etapas nesta versão.

## Instalação no Hostinger

1. **Baixe o zip.** Na página de [Releases](../../releases) do repositório, baixe o `aut2x.zip` da versão mais recente. (Ou gere localmente com `./scripts/empacotar-plugin.sh`.) Não use o botão "Download ZIP" do GitHub: ele traz o repositório inteiro, não só o plugin.
2. **Envie pelo wp-admin.** No WordPress do domínio que vai hospedar o Aut2x, abra **Plugins › Adicionar novo › Enviar plugin**, escolha o `aut2x.zip`, clique em **Instalar agora** e depois em **Ativar**. As tabelas `wp_aut2x_apps`, `wp_aut2x_usuarios` e `wp_aut2x_logs` são criadas na ativação.
3. **Links permanentes.** Em **Configurações › Links permanentes**, deixe qualquer opção diferente de "Simples" (por exemplo, "Nome do post") e salve. Assim a API fica em `https://seu-dominio/wp-json/aut2x/v1/...`.
4. **HTTPS.** Ative o SSL do domínio no hPanel (**Segurança › SSL**). Senhas e chaves nunca devem trafegar sem HTTPS.
5. **Cache.** Se o site usa o LiteSpeed Cache (padrão na Hostinger), o Aut2x já manda os cabeçalhos para não ser guardado em cache. Por garantia, em **LiteSpeed Cache › Cache › Excluir**, adicione `/wp-json/aut2x/` em "URIs a não armazenar em cache".
6. **Primeiro uso.** No menu **Aut2x** do wp-admin:
   - **Aplicações › Nova aplicação:** cadastre cada aplicação (Interpres, AssessPro...). A chave aparece uma única vez: copie e guarde na configuração do servidor da aplicação.
   - **Usuários › Novo usuário:** crie os usuários de cada aplicação.
   - **Testar API:** confira se o login funciona antes de integrar.
   - **Configurações:** gere a chave de admin, se quiser gerir usuários pela API ou pelo chat com o Claude.

Para **atualizar** para uma versão nova, envie o zip novo da mesma forma e escolha **Substituir o atual pelo enviado**. Os dados ficam no banco e não são perdidos.

Excluir o plugin **não apaga** aplicações, usuários nem logs, a menos que a opção "Apagar ... quando o plugin for excluído" esteja marcada em **Aut2x › Configurações**.

## API de login (usada pelas aplicações)

```
POST /wp-json/aut2x/v1/login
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

Exemplo em PHP (a tela **Testar API** do painel mostra também JavaScript, Python e curl, já com o endereço do seu site):

```php
// config.php fora da pasta pública: define('AUT2X_KEY', 'a2x_...');
$ch = curl_init('https://seu-dominio/wp-json/aut2x/v1/login');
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

Serve para gerir aplicações e usuários sem abrir o wp-admin, inclusive pedindo ao Claude pelo chat. Fica desligada até você gerar a chave em **Aut2x › Configurações › Gerar chave de admin**. A chave (`a2xadm_` + 40 hexadecimais) aparece uma vez; o servidor guarda só o hash. Quem tem essa chave controla todos os usuários: trate-a como uma senha.

Todas as chamadas levam o cabeçalho `X-Aut2x-Admin-Key`. Base: `https://seu-dominio/wp-json/aut2x/v1/admin`. Onde se pede `{app}`, use o identificador (`interpres`) ou o id numérico. Para alterar, aceita `PATCH`, `PUT` ou `POST`.

| Método e caminho | O que faz | Corpo / parâmetros |
|---|---|---|
| `GET /aplicacoes` | Lista as aplicações | |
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
| `GET /resumo` | Totais por aplicação | `dias` (padrão 7) |

Exemplos:

```sh
A=https://seu-dominio/wp-json/aut2x/v1/admin
K="X-Aut2x-Admin-Key: $AUT2X_ADMIN_KEY"

# criar usuário
curl -X POST "$A/usuarios" -H "$K" -H 'Content-Type: application/json' \
  -d '{"aplicacao":"interpres","usuario":"maria.souza","senha":"uma-senha-forte"}'

# desativar usuário 12
curl -X PATCH "$A/usuarios/12" -H "$K" -H 'Content-Type: application/json' -d '{"ativo":false}'

# falhas da última semana no AssessPro
curl "$A/logs?aplicacao=assesspro&resultado=0&dias=7" -H "$K"
```

Erros seguem o formato do WordPress, com mensagem em português: `{"code":"usuario_existente","message":"O usuário \"maria.souza\" já existe em Interpres.","data":{"status":409}}`. Códigos usados: 400 (dado inválido), 403 (`chave_admin_invalida`), 404, 409 (já existe) e 429.

### Gerir usuários pelo chat com o Claude

1. Gere a chave de admin no wp-admin.
2. Guarde-a como segredo no ambiente do Claude Code (variável `AUT2X_ADMIN_KEY`) e informe o endereço do site (`AUT2X_URL`). Nunca cole a chave em arquivos do repositório, que é público.
3. Peça pelo chat, por exemplo: "crie o usuário joao.lima no Interpres" ou "desative a maria.souza no AssessPro". O Claude usa a API acima.

Se a chave vazar, gere uma nova em **Configurações**: a anterior para de funcionar na hora.

## Segurança

- Senhas dos usuários: `password_hash` do PHP (bcrypt), regravadas automaticamente se o algoritmo padrão mudar.
- Chaves de aplicação e de admin: geradas com `random_bytes`, exibidas uma vez, guardadas só como hash SHA-256.
- Bloqueio contra força bruta: depois de 10 falhas seguidas do mesmo usuário na mesma aplicação em 15 minutos (configurável), as tentativas recebem 429. O bloqueio é por usuário, e não por IP, porque as chamadas chegam todas do servidor da aplicação. Chaves erradas repetidas do mesmo IP (30 para a de aplicação, 10 para a de admin) também recebem 429.
- Tempo de resposta igual para usuário inexistente e senha errada, para não revelar quais usuários existem.
- Respostas da API marcadas como não armazenáveis em cache.
- Logs guardados por 180 dias (configurável) e apagados automaticamente.
- Se o site estiver atrás do Cloudflare ou de outro proxy, informe em **Configurações** o cabeçalho com o IP real (ex.: `CF-Connecting-IP`).

Este repositório é público. Nunca versione chaves de API, senhas, `wp-config.php`, arquivos `.env` ou dumps de banco de dados. O `.gitignore` já bloqueia os casos mais comuns.

## Desenvolvimento local

Com Docker:

```sh
docker network create a2x
docker run -d --name a2xdb --network a2x -e MARIADB_ROOT_PASSWORD=root -e MARIADB_DATABASE=wp \
  -e MARIADB_USER=wp -e MARIADB_PASSWORD=wp mariadb:11
docker run -d --name a2xwp --network a2x -p 8080:80 -e WORDPRESS_DB_HOST=a2xdb \
  -e WORDPRESS_DB_USER=wp -e WORDPRESS_DB_PASSWORD=wp -e WORDPRESS_DB_NAME=wp \
  -v "$PWD/plugin/aut2x:/var/www/html/wp-content/plugins/aut2x" wordpress:php8.2-apache
```

Abra `http://localhost:8080`, conclua a instalação do WordPress, ative o plugin Aut2x e ajuste os links permanentes.

## Roadmap

1. **v1 (atual):** autenticação por aplicação, chaves de API, painel administrativo, logs e API de administração.
2. **Autorização:** códigos de permissão definidos por aplicação e atribuídos aos usuários, retornados na resposta do login.
3. **Cadastro pelo próprio usuário**, protegido por captcha simples (soma).
4. **Recuperação de senha.**

## Identidade visual

Logo "Monograma": a letra A com o expoente 2x, em quadrado arredondado grafite `#111827`, com destaque âmbar `#F59E0B` e sublinhado âmbar. Fontes: Space Grotesk (títulos), Inter (texto) e JetBrains Mono (código). O painel no wp-admin segue a mesma identidade da prévia.

![Aplicações e chaves de API](docs/img/aplicacoes.png)
