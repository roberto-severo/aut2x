# Manual de operação do Aut2x

Este manual é para quem **administra** o Aut2x no dia a dia, pelo painel. Não exige programação. Para instalar, veja o [README](../README.md#instalação-no-hostinger-passo-a-passo). Para colocar o login numa aplicação, veja o [guia de integração](README.md).

Quer treinar antes? A [demonstração](https://roberto-severo.github.io/aut2x/prototype/) é o painel de verdade com dados fictícios. Nada do que você fizer lá é gravado.

## Sumário

- [Conceitos em um minuto](#conceitos-em-um-minuto)
- [Entrar e sair](#entrar-e-sair)
- [O que há em cada tela](#o-que-há-em-cada-tela)
- [Aplicações](#aplicações)
- [Usuários](#usuários)
- [Permissões](#permissões)
- [Cadastros feitos pelo próprio usuário](#cadastros-feitos-pelo-próprio-usuário)
- [Logs](#logs)
- [Testar um login](#testar-um-login)
- [Configurações](#configurações)
- [Rotina recomendada](#rotina-recomendada)
- [Backup e restauração](#backup-e-restauração)
- [Atualizar o Aut2x](#atualizar-o-aut2x)
- [Emergências](#emergências)
- [Perguntas comuns](#perguntas-comuns)

---

## Conceitos em um minuto

| Palavra | O que é |
|---|---|
| **Aplicação** | Um sistema que usa o Aut2x para conferir logins. Ex.: Interpres. |
| **Chave de API** | O segredo que a aplicação usa para falar com o Aut2x. Uma por aplicação. |
| **Usuário** | Uma pessoa **em uma aplicação**. A mesma pessoa em duas aplicações são dois usuários, com senhas independentes. |
| **Permissão** | Um código, como `relatorios.ver`, que a aplicação recebe no login e usa para decidir o que a pessoa pode fazer. |
| **Administrador** | Quem entra no painel. É separado dos usuários das aplicações. |

O Aut2x responde "pode entrar" ou "não pode". Quem mostra telas e guarda dados é a aplicação.

---

## Entrar e sair

1. Abra `https://seudominio.com.br/aut2x/`.
2. Digite o usuário e a senha do **administrador**.
3. Para sair, use o botão **Sair**, no canto inferior esquerdo. A sessão também termina depois de 12 horas sem uso.

Depois de 10 senhas erradas em 15 minutos, o painel bloqueia novas tentativas daquela conexão. Espere 15 minutos.

---

## O que há em cada tela

![Painel](../docs/img/painel.png)

| Tela | Para que serve |
|---|---|
| **Painel** | Resumo dos últimos 7 dias: tentativas, taxa de sucesso, logins recentes |
| **Aplicações** | Criar e editar aplicações, gerar e revogar chaves |
| **Usuários** | Criar, editar, bloquear e excluir usuários |
| **Cadastros** | Aprovar contas pedidas pelos próprios usuários e ligar essa opção |
| **Permissões** | Definir a lista de permissões de cada aplicação |
| **Logs** | Ver cada tentativa de login, com o motivo real da falha |
| **Testar API** | Conferir um login sem abrir a aplicação |
| **Configurações** | Chave de admin, bloqueio, retenção de logs, privacidade e sua senha |

No Painel, o quadro **Logins recentes** traz os logins com sucesso e as falhas dos últimos 7 dias. Use **Todos**, **Com sucesso** ou **Falhas** para filtrar, e **Mostrar todos** para expandir o quadro ali mesmo (até 500 linhas; além disso, use a tela **Logs**). Clicar no número **Usuários que entraram em 7 dias** abre o quadro já filtrado nos logins com sucesso.

No celular, o menu fica no topo e rola para o lado.

---

## Aplicações

![Aplicações](../docs/img/aplicacoes.png)

### Criar uma aplicação

1. Clique em **Nova aplicação**.
2. Preencha:
   - **Nome:** como ela aparece no painel e na página de cadastro.
   - **Identificador:** opcional. Se ficar em branco, é criado a partir do nome. **Não muda depois.**
   - **Descrição** e **Cor:** só para organizar.
   - **Devolver o e-mail do usuário no login:** marque só se a aplicação for usar o e-mail da pessoa.
3. Clique em **Criar e gerar chave**.
4. **Copie a chave na hora**, porque ela aparece uma única vez. Entregue-a a quem cuida da aplicação por um canal seguro.

### Editar

Clique em **Editar** no cartão da aplicação. Dá para mudar nome, descrição, cor, a opção do e-mail e se ela está ativa.

![Editar aplicação](../docs/img/aplicacao-editar.png)

### Pausar uma aplicação

Em **Editar**, desmarque **Aplicação ativa**. Todos os logins dela passam a ser recusados, sem perder usuários nem chave. Marque de novo para voltar.

### Trocar a chave

Use **Gerar nova chave** se a chave vazou ou se perdeu. **A antiga para de funcionar na hora:** ninguém entra na aplicação até a chave nova ser colocada nela. Combine o momento com quem cuida da aplicação.

**Revogar** apaga a chave sem criar outra. Os logins ficam recusados até você gerar uma nova.

---

## Usuários

![Usuários](../docs/img/usuarios.png)

### Criar um usuário

![Novo usuário](../docs/img/usuario-novo.png)

1. Clique em **Novo usuário** e escolha a **aplicação**.
2. **Nome de usuário:** de 2 a 60 caracteres, com letras sem acento, números e `. _ @ -`. Pode ser um nome simples (`maria.souza`) ou um e-mail. É guardado em minúsculas.
3. **Senha inicial:** mínimo de 8 caracteres. **Gerar** cria uma senha forte. Copie antes de salvar: ela não aparece de novo.
4. **E-mail** e **Celular:** opcionais. O celular leva DDD. Para número de fora do Brasil, comece com `+`.
5. **Permissões:** marque o que a pessoa pode fazer. Sem nada marcado, ela entra, mas sem permissão alguma.
6. Clique em **Criar usuário** e passe o nome e a senha à pessoa por um canal seguro.

**Nome simples ou e-mail?** Em aplicações novas, prefira um nome simples e preencha o e-mail no campo próprio. Em aplicações que já usam o e-mail como nome de usuário, continue assim.

### Editar

Clique em **Editar** na linha da pessoa. Dá para mudar nome de usuário, e-mail, celular, senha, permissões e situação de uma vez.

![Editar usuário](../docs/img/usuario-editar.png)

> **Cuidado ao trocar o nome de usuário.** A pessoa passa a entrar com o nome novo. Se a aplicação guarda dados com o nome antigo, ou usa o nome como e-mail, a troca pode separar a pessoa dos dados dela. Confirme com quem cuida da aplicação antes.

### A pessoa esqueceu a senha

O Aut2x não mostra senhas, nem para o administrador. Clique em **Editar**, depois em **Gerar** ao lado de **Nova senha**, copie, salve e passe a senha nova à pessoa.

### Bloquear ou excluir

- **Desativar** bloqueia o acesso e mantém o cadastro. É o recomendado para quem saiu. **Ativar** desfaz.
- **Excluir** apaga o cadastro, o e-mail, o celular e as permissões. **Não tem volta.**

As mudanças valem **no próximo login**. Quem já está dentro da aplicação continua até a sessão dela terminar.

### Encontrar alguém

Use a busca por nome, e-mail ou celular (pelo menos 4 números), os botões das aplicações e o filtro de situação.

---

## Permissões

![Permissões](../docs/img/permissoes.png)

Cada aplicação tem a própria lista. As novas começam com uma lista genérica de 10 itens.

- **Adicionar permissão:** o **código** é o que a aplicação recebe (`agenda.editar`), e o **nome** é o que aparece para você ("Editar agenda"). Combine os códigos com quem programa a aplicação: uma permissão que ela não conhece não tem efeito.
- **Remover (×):** tira a permissão de todos os usuários que a tinham.
- **Mudar um código:** os usuários continuam com a permissão, mas a aplicação passa a receber o código novo.
- Nada é gravado até você clicar em **Salvar permissões**.

Uma aplicação com a lista vazia **não usa autorização**: o login só confere usuário e senha. Para começar a usar, clique em **Usar a lista genérica** e salve.

---

## Cadastros feitos pelo próprio usuário

![Cadastros](../docs/img/cadastros.png)

Vem desligado. Quando ligado, a pessoa cria a própria conta por um link, e você só aprova.

1. **Ligar:** em **Cadastros**, clique em **Configurar** na aplicação e marque **Deixar o usuário criar a própria conta**. Mantenha **Esperar a minha aprovação** marcado.
2. **Divulgar:** clique em **Copiar link** e envie às pessoas, ou coloque na tela de login da aplicação.
3. **Aprovar:** o menu mostra quantos pedidos esperam. Confira os dados, clique em **Aprovar**, ajuste as permissões e confirme.
4. **Avisar:** sem envio de e-mail configurado, avise você mesmo a pessoa. O painel mostra o e-mail e o celular dela.
5. **Recusar:** apaga o pedido e os dados.

Desconfie de pedidos marcados com **Mesmo celular de…** ou **pedidos da mesma conexão**: podem ser contas repetidas. Detalhes, limites e LGPD no [README](../README.md#cadastro-pelo-próprio-usuário).

---

## Logs

![Logs](../docs/img/logs.png)

Cada tentativa de login fica registrada. Filtre por aplicação, resultado, período, usuário ou IP. **Baixar CSV** exporta o que está filtrado, até 10.000 linhas, e abre no Excel.

A pessoa vê sempre a mesma mensagem genérica. O **motivo real** só aparece aqui:

| Motivo | O que fazer |
|---|---|
| Senha incorreta | Se for a pessoa mesmo, gere uma senha nova |
| Usuário inexistente | Nome digitado errado, ou a pessoa foi cadastrada em outra aplicação, ou o cadastro espera aprovação |
| Usuário inativo | Ative em **Usuários**, se for o caso |
| Bloqueado: excesso de tentativas | Espere 15 minutos |
| Chave de API inválida | A aplicação está com a chave errada ou antiga. Se o IP é desconhecido, é alguém tentando adivinhar |
| Aplicação desativada / Chave de API revogada | Reative a aplicação ou gere uma chave |

---

## Testar um login

![Testar API](../docs/img/testar.png)

Em **Testar API**, escolha a aplicação, digite usuário e senha e clique em **Enviar requisição**. Aparece exatamente o que a aplicação receberia. Use para separar os problemas: se funciona aqui e não funciona na aplicação, o problema está na aplicação ou na chave dela.

---

## Configurações

- **Chave de admin:** permite administrar o Aut2x por programas. Gere só se for usar. Quem tem essa chave controla todos os usuários.
- **Falhas seguidas que bloqueiam um usuário:** o padrão é 10 em 15 minutos.
- **Guardar logs por (dias):** o padrão é 180. Os mais antigos são apagados sozinhos.
- **Cabeçalho com o IP real:** só se o site estiver atrás do Cloudflare. Preencha `CF-Connecting-IP`.
- **Contato do aviso de privacidade:** aparece na página de cadastro. Preencha antes de ligar o cadastro.
- **Envio de e-mail:** opcional. Mostra se está configurado e envia um teste.
- **Trocar minha senha:** a do administrador, com pelo menos 10 caracteres.

---

## Rotina recomendada

| Quando | O que fazer |
|---|---|
| Todo dia, se o cadastro estiver ligado | Ver os pedidos em **Cadastros** |
| Toda semana | Olhar **Logins recentes** no Painel, com o filtro **Falhas**. Muitas falhas do mesmo usuário ou IP merecem atenção |
| Todo mês | Desativar quem saiu. Fazer um backup |
| Antes de cada atualização | Fazer um backup |

---

## Backup e restauração

Duas coisas precisam ser guardadas: o **banco de dados** e o **`config.php`**. O resto pode ser baixado de novo do GitHub.

**Fazer o backup no Hostinger:**

1. No hPanel, abra **Bancos de dados › phpMyAdmin** e entre no banco do Aut2x.
2. Abra a aba **Exportar**, deixe o formato **SQL** e clique em **Exportar**. Guarde o arquivo.
3. No Gerenciador de arquivos, baixe `aut2x-privado/config.php`.

Os dois arquivos têm dados sigilosos. Guarde em local seguro, nunca no GitHub nem dentro da `public_html`.

**Restaurar:**

1. Restaure **sobre um banco vazio**. No phpMyAdmin, crie outro banco ou, no mesmo, apague as tabelas que começam com `a2x_`. **Isso apaga os dados atuais:** só faça se tiver certeza do backup.
2. Na aba **Importar**, envie o arquivo SQL.
3. Se o banco for outro, ajuste nome, usuário e senha no `config.php`.
4. Abra `/v1/status` e confira `"banco":"ok"`. Entre no painel e veja se os usuários estão lá.

As chaves das aplicações voltam junto com o banco, então elas não precisam de alteração.

---

## Atualizar o Aut2x

1. Faça um backup.
2. Atualize a **parte privada** e depois a **parte pública**, como explica o [README](../README.md#como-atualizar-para-uma-versão-nova). O `config.php` não é alterado.
3. Abra `/v1/status` e confira o número da versão. O banco se ajusta sozinho nesse acesso.
4. Se o painel estava aberto, recarregue a página.
5. Faça um login de verdade em uma das aplicações.

---

## Emergências

| Situação | O que fazer |
|---|---|
| A chave de uma aplicação vazou | **Aplicações › Gerar nova chave** e troque na aplicação em seguida |
| A chave de admin vazou | **Configurações › Revogar** ou **Gerar nova chave**, e confira se há usuários estranhos |
| A conta de um usuário foi invadida | **Usuários › Desativar**. Depois, troque a senha e ative de novo |
| Muitos cadastros falsos | **Cadastros › Configurar** e desmarque a opção de criar conta. Recuse os pedidos falsos |
| Ninguém entra em nenhuma aplicação | Abra `/v1/status`. Se não responder ou mostrar erro, veja a [tabela de erros](../README.md#se-algo-der-errado) |
| Ninguém entra em **uma** aplicação | Em **Logs**, filtre por ela. "Chave de API inválida" indica chave errada; nenhum registro indica que a aplicação nem está chamando o Aut2x |
| Esqueci a senha do painel | Veja abaixo |

### Esqueci a senha do administrador

Não há recuperação pela tela. Com acesso ao banco, dá para criar o administrador de novo, sem perder aplicações nem usuários:

1. Faça um backup do banco.
2. No `config.php`, coloque um texto novo e longo em `codigo_instalacao`.
3. No phpMyAdmin, abra a tabela **`a2x_admins`** e apague as linhas dela. **Só dessa tabela.**
4. **Logo em seguida**, abra o painel. Ele mostra a tela **Criar o administrador**: informe o código, um usuário e uma senha nova.
5. Volte ao `config.php` e troque o código por outro, ou deixe `''`.

---

## Perguntas comuns

**Consigo ver a senha de alguém?** Não. Ela é guardada com uma criptografia sem volta. Só dá para trocar.

**A mesma pessoa usa duas aplicações. Cadastro uma vez só?** Não. São dois usuários, um em cada aplicação.

**Mudei as permissões e nada aconteceu.** Valem no próximo login. Peça à pessoa para sair e entrar de novo.

**O login não devolve o e-mail.** Marque a opção em **Aplicações › Editar** e confira se o usuário tem e-mail cadastrado.

**Posso ter mais de um administrador?** Pelo painel, ainda não. Existe um só, criado na instalação.

**Trocar a opção do e-mail ou ligar o cadastro afeta outras aplicações?** Não. As duas opções são de cada aplicação.
