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

	// Fuso usado nos gráficos por dia do painel.
	'fuso' => 'America/Sao_Paulo',

	// true só para depurar: mostra detalhes de erros internos nas respostas.
	'depurar' => false,
);
