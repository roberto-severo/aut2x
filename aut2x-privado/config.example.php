<?php
/**
 * Configuração do Aut2x.
 *
 * Copie este arquivo para config.php (na mesma pasta aut2x-privado, FORA da pasta pública)
 * e preencha com os dados reais. Nunca envie o config.php para o GitHub.
 */

return array(
	// Banco criado no hPanel (Bancos de dados › Gerenciamento). No Hostinger, use localhost.
	'db' => array(
		'host'    => 'localhost',
		'porta'   => 3306,
		'nome'    => 'u000000000_aut2x',
		'usuario' => 'u000000000_aut2x',
		'senha'   => 'TROQUE-PELA-SENHA-DO-BANCO',
	),

	// Código exigido uma única vez, na tela de criação do primeiro administrador do painel.
	// Use um texto longo e aleatório. Depois que o primeiro admin existir, ele não serve para mais nada.
	'codigo_instalacao' => 'TROQUE-POR-UM-TEXTO-LONGO-E-ALEATORIO',

	// Opcional: só para quem quiser ligar a confirmação por e-mail no cadastro pelo próprio usuário.
	// Endereço público do Aut2x, sem barra no fim, usado nos links dos e-mails.
	'url' => 'https://seudominio.com.br/aut2x',

	// Opcional: caixa de e-mail que envia as mensagens. Crie no hPanel (E-mails).
	// Com a senha vazia, o Aut2x não envia nada e o resto funciona normalmente.
	'email' => array(
		'host'      => 'smtp.hostinger.com',
		'porta'     => 465,
		'seguranca' => 'ssl',                          // ssl (465) ou tls (587)
		'usuario'   => 'cadastro@seudominio.com.br',   // também é o remetente
		'senha'     => '',
		'nome'      => 'Aut2x',                        // nome que aparece no remetente
		'avisar'    => '',                             // seu e-mail, para saber de cada pedido novo (opcional)
	),

	// Fuso usado nos gráficos por dia do painel.
	'fuso' => 'America/Sao_Paulo',

	// true só para depurar: mostra detalhes de erros internos nas respostas.
	'depurar' => false,
);
