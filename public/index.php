<?php
/**
 * Aut2x · ponto de entrada público.
 *
 * Procura a pasta privada "aut2x-privado" (código e config.php) fora da pasta pública.
 * Se ela estiver em outro lugar, defina AUT2X_DIR no servidor ou ajuste a lista abaixo.
 */

$candidatos = array_filter(
	array(
		getenv( 'AUT2X_DIR' ) ?: null,
		dirname( __DIR__ ) . '/aut2x-privado',
		dirname( __DIR__, 2 ) . '/aut2x-privado',
		dirname( __DIR__, 3 ) . '/aut2x-privado',
	)
);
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

// Qualquer outro endereço leva ao painel.
header( 'Location: ' . $base . '/painel/', true, 302 );
