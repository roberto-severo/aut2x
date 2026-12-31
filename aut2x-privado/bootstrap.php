<?php
/**
 * Carrega a configuração e as classes do Aut2x.
 * Esta pasta (aut2x-privado) deve ficar FORA da pasta pública do site.
 */

define( 'AUT2X_VERSAO', '2.3.0' );
define( 'AUT2X_PRIVADO', __DIR__ );

if ( ! is_file( __DIR__ . '/config.php' ) ) {
	http_response_code( 500 );
	header( 'Content-Type: application/json; charset=utf-8' );
	echo json_encode( array( 'ok' => false, 'erro' => 'nao_configurado', 'mensagem' => 'Crie o arquivo config.php a partir do config.example.php.' ), JSON_UNESCAPED_UNICODE );
	exit;
}

$GLOBALS['AUT2X_CONFIG'] = require __DIR__ . '/config.php';

require __DIR__ . '/src/Erro.php';
require __DIR__ . '/src/Db.php';
require __DIR__ . '/src/Core.php';
require __DIR__ . '/src/Permissoes.php';
require __DIR__ . '/src/Email.php';
require __DIR__ . '/src/Cadastro.php';
require __DIR__ . '/src/Sessao.php';
require __DIR__ . '/src/Api.php';

function aut2x_config( $chave, $padrao = null ) {
	$c = $GLOBALS['AUT2X_CONFIG'];
	return array_key_exists( $chave, $c ) ? $c[ $chave ] : $padrao;
}
