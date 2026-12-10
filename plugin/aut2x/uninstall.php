<?php
/**
 * Executado quando o plugin é excluído no wp-admin.
 * Por segurança, só apaga dados se a opção "Apagar ... quando o plugin for excluído" estiver marcada.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

wp_clear_scheduled_hook( 'aut2x_limpar_logs' );

if ( ! (int) get_option( 'aut2x_apagar_ao_excluir', 0 ) ) {
	return;
}

global $wpdb;
foreach ( array( 'aut2x_logs', 'aut2x_usuarios', 'aut2x_apps' ) as $t ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}$t" ); // phpcs:ignore
}
foreach ( array( 'aut2x_db_version', 'aut2x_limite_tentativas', 'aut2x_retencao_dias', 'aut2x_apagar_ao_excluir', 'aut2x_cabecalho_ip', 'aut2x_admin_chave_hash', 'aut2x_admin_chave_fim', 'aut2x_admin_chave_criada_em', 'aut2x_hash_ficticio' ) as $o ) {
	delete_option( $o );
}
