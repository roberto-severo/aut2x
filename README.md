# Aut2x

Serviço de autenticação próprio, hospedado em WordPress, para as aplicações da Fábrica de Serviços (Interpres, AssessPro e outras). Faz o papel que o Firebase Authentication faria, mas rodando na nossa própria hospedagem.

As aplicações clientes, escritas em qualquer linguagem (PHP, JavaScript, Python etc.), chamam uma API REST e recebem a resposta "ok" ou "não ok".

**Vitrine e documentação da API:** https://roberto-severo.github.io/aut2x/
**Demonstração do painel (dados fictícios):** https://roberto-severo.github.io/aut2x/prototype/

## Situação atual

O projeto está na fase de protótipo. A página inicial ([`index.html`](index.html)) é a vitrine publicada no GitHub Pages, com a documentação da API. A pasta [`prototype/`](prototype/) contém a prévia navegável do painel administrativo, em um único arquivo HTML sem dependências de servidor. Basta abrir `prototype/index.html` no navegador. Os dados são fictícios e ficam só na memória da página.

Telas da prévia: login do administrador, Painel, Aplicações, Usuários, Logs (geral e por aplicação) e Testar API.

## Onde cada parte roda

- **GitHub Pages:** apenas a vitrine e a demonstração, arquivos estáticos com dados fictícios. O Pages não executa PHP nem banco de dados.
- **Hostinger:** o plugin WordPress com a API, os usuários e os logs.
- **Administração remota:** uma API de administração protegida por chave de admin, para criar, alterar e desativar usuários sem abrir o painel.

## Requisitos da v1

- Plugin WordPress, instalado em hospedagem compartilhada Hostinger.
- Interface somente em português.
- **Somente autenticação.** A aplicação envia usuário e senha e recebe ok ou não ok.
- Cada aplicação cadastrada tem sua própria **chave de API**, enviada no cabeçalho `X-Aut2x-Key`.
- Usuários são identificados por nome de usuário e senha, **únicos por aplicação** (o mesmo nome pode existir em aplicações diferentes, com senhas independentes).
- Só o administrador cadastra e edita aplicações e usuários.
- **Logs** de tentativas de login, com visualização geral e por aplicação.
- Sem recuperação de senha e sem verificação em duas etapas nesta versão.

### API proposta (em aprovação)

```
POST /wp-json/aut2x/v1/login
X-Aut2x-Key: <chave da aplicação>
Content-Type: application/json

{ "usuario": "maria", "senha": "..." }
```

| Situação | Status | Resposta |
|---|---|---|
| Credenciais corretas | 200 | `{ "ok": true }` |
| Chave ausente ou inválida | 403 | `chave_invalida` |
| Usuário ou senha incorretos | 401 | `credenciais_invalidas` (genérico; o motivo real fica só no log) |

As chaves seguem o formato `a2x_` + 40 caracteres hexadecimais, são exibidas uma única vez na criação e o servidor guarda apenas o hash.

## Roadmap

1. **v1:** autenticação por aplicação, chaves de API, painel administrativo e logs.
2. **Autorização:** códigos de permissão definidos por aplicação e atribuídos aos usuários, retornados na resposta do login.
3. **Cadastro pelo próprio usuário**, protegido por captcha simples (soma).
4. **Recuperação de senha.**

## Identidade visual

Logo "Monograma": a letra A com o expoente 2x, em quadrado arredondado grafite `#111827`, com destaque âmbar `#F59E0B` e sublinhado âmbar. Fontes: Space Grotesk (títulos), Inter (texto) e JetBrains Mono (código).

## Segurança

Este repositório é público. Nunca versione chaves de API, senhas, `wp-config.php`, arquivos `.env` ou dumps de banco de dados. O `.gitignore` já bloqueia os casos mais comuns.
