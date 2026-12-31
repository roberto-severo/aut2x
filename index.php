<?php
/**
 * Aut2x · ponto de entrada público.
 *
 * Procura a pasta privada "aut2x-privado" (código e config.php) fora da pasta pública.
 * Procura em até 5 pastas acima desta e na pasta pessoal da conta (ex.: /home/u123/aut2x-privado).
 * Se ela estiver em outro lugar, defina AUT2X_DIR no servidor ou ajuste a lista abaixo.
 */

$candidatos = array();
if ( getenv( 'AUT2X_DIR' ) ) {
	$candidatos[] = getenv( 'AUT2X_DIR' );
}
for ( $nivel = 1; $nivel <= 5; $nivel++ ) {
	$candidatos[] = dirname( __DIR__, $nivel ) . '/aut2x-privado';
}
if ( getenv( 'HOME' ) ) {
	$candidatos[] = rtrim( getenv( 'HOME' ), '/' ) . '/aut2x-privado';
}
$privado = null;
foreach ( $candidatos as $c ) {
	if ( is_file( $c . '/bootstrap.php' ) ) {
		$privado = $c;
		break;
	}
}
if ( ! $privado ) {
	http_response_code( 500 );
	header( 'Content-Type: application/json; charset=utf-8' );
	echo json_encode( array( 'ok' => false, 'erro' => 'nao_instalado', 'mensagem' => 'Pasta aut2x-privado não encontrada fora da pasta pública.' ), JSON_UNESCAPED_UNICODE );
	exit;
}

require $privado . '/bootstrap.php';

// Caminho pedido, relativo à pasta onde este index.php está (funciona em subpasta também).
$uri   = (string) parse_url( isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH );
$base  = rtrim( str_replace( '\\', '/', dirname( $_SERVER['SCRIPT_NAME'] ) ), '/' );
$rota  = isset( $_GET['r'] ) && is_string( $_GET['r'] ) ? $_GET['r'] : ( '' !== $base && 0 === strpos( $uri, $base ) ? substr( $uri, strlen( $base ) ) : $uri );
$rota  = '/' . ltrim( preg_replace( '#^/index\.php#', '', $rota ), '/' );

if ( 0 === strpos( $rota, '/v1/' ) || '/v1' === $rota ) {
	Aut2x_Api::executar( $rota );
	exit;
}

// Link curto da página de cadastro: /cadastro/interpres
if ( preg_match( '#^/cadastro/([a-z0-9-]+)/?$#', $rota, $m ) ) {
	header( 'Location: ' . $base . '/cadastro/?app=' . $m[1], true, 302 );
	exit;
}

// Qualquer outro endereço leva ao painel.
header( 'Location: ' . $base . '/painel/', true, 302 );
