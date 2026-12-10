<?php
/**
 * Tabelas próprias do Aut2x e ciclo de vida do plugin.
 */

defined( 'ABSPATH' ) || exit;

class Aut2x_DB {

	public static function apps() {
		global $wpdb;
		return $wpdb->prefix . 'aut2x_apps';
	}

	public static function usuarios() {
		global $wpdb;
		return $wpdb->prefix . 'aut2x_usuarios';
	}

	public static function logs() {
		global $wpdb;
		return $wpdb->prefix . 'aut2x_logs';
	}

	/** Cria ou atualiza as tabelas (dbDelta é idempotente). */
	public static function instalar() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$apps    = self::apps();
		$users   = self::usuarios();
		$logs    = self::logs();

		dbDelta(
			"CREATE TABLE $apps (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  slug varchar(60) NOT NULL,
  nome varchar(100) NOT NULL,
  descricao varchar(255) NOT NULL DEFAULT '',
  cor varchar(7) NOT NULL DEFAULT '#0f766e',
  chave_hash char(64) DEFAULT NULL,
  chave_fim varchar(8) NOT NULL DEFAULT '',
  chave_criada_em datetime DEFAULT NULL,
  ativa tinyint(1) NOT NULL DEFAULT 1,
  criada_em datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY slug (slug),
  KEY chave_hash (chave_hash)
) $charset;"
		);

		dbDelta(
			"CREATE TABLE $users (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  app_id bigint(20) unsigned NOT NULL,
  usuario varchar(60) NOT NULL,
  senha_hash varchar(255) NOT NULL,
  ativo tinyint(1) NOT NULL DEFAULT 1,
  criado_em datetime NOT NULL,
  atualizado_em datetime NOT NULL,
  ultimo_acesso datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY app_usuario (app_id,usuario)
) $charset;"
		);

		dbDelta(
			"CREATE TABLE $logs (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  criado_em datetime NOT NULL,
  app_id bigint(20) unsigned DEFAULT NULL,
  usuario varchar(60) NOT NULL DEFAULT '',
  sucesso tinyint(1) NOT NULL DEFAULT 0,
  motivo varchar(80) NOT NULL DEFAULT '',
  ip varchar(45) NOT NULL DEFAULT '',
  origem varchar(10) NOT NULL DEFAULT 'api',
  PRIMARY KEY  (id),
  KEY criado_em (criado_em),
  KEY app_criado (app_id,criado_em),
  KEY ip_criado (ip,criado_em)
) $charset;"
		);

		add_option( 'aut2x_limite_tentativas', 10 );
		add_option( 'aut2x_retencao_dias', 180 );
		add_option( 'aut2x_apagar_ao_excluir', 0 );
		update_option( 'aut2x_db_version', AUT2X_DB_VERSION );
	}

	public static function ativar() {
		self::instalar();
		if ( ! wp_next_scheduled( 'aut2x_limpar_logs' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'aut2x_limpar_logs' );
		}
	}

	public static function desativar() {
		wp_clear_scheduled_hook( 'aut2x_limpar_logs' );
	}

	/** Atualizações do plugin por zip não disparam a ativação: confere a versão do banco. */
	public static function atualizar_se_preciso() {
		if ( get_option( 'aut2x_db_version' ) !== AUT2X_DB_VERSION ) {
			self::instalar();
		}
		if ( ! wp_next_scheduled( 'aut2x_limpar_logs' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'aut2x_limpar_logs' );
		}
	}
}
