<?php
/**
 * Plugin Name:       Aut2x
 * Plugin URI:        https://github.com/roberto-severo/aut2x
 * Description:       Autenticação própria para as suas aplicações: chave de API por aplicação, usuários por aplicação, logs e API de administração.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Roberto Severo
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       aut2x
 */

defined( 'ABSPATH' ) || exit;

define( 'AUT2X_VERSION', '1.0.0' );
define( 'AUT2X_DB_VERSION', '1' );
define( 'AUT2X_FILE', __FILE__ );
define( 'AUT2X_DIR', plugin_dir_path( __FILE__ ) );
define( 'AUT2X_URL', plugin_dir_url( __FILE__ ) );

require_once AUT2X_DIR . 'includes/class-aut2x-db.php';
require_once AUT2X_DIR . 'includes/class-aut2x-core.php';
require_once AUT2X_DIR . 'includes/class-aut2x-api.php';

register_activation_hook( __FILE__, array( 'Aut2x_DB', 'ativar' ) );
register_deactivation_hook( __FILE__, array( 'Aut2x_DB', 'desativar' ) );

add_action( 'plugins_loaded', array( 'Aut2x_DB', 'atualizar_se_preciso' ) );
add_action( 'rest_api_init', array( 'Aut2x_API', 'registrar_rotas' ) );
add_action( 'aut2x_limpar_logs', array( 'Aut2x_Core', 'limpar_logs_antigos' ) );

if ( is_admin() ) {
	require_once AUT2X_DIR . 'includes/class-aut2x-admin.php';
	Aut2x_Admin::iniciar();
}
