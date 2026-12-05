<?php
/**
 * Plugin Name: BS Cenník
 * Description: Jeden cenník pre celý web. Ceny sa upravujú len v menu Cenník, na stránky sa vkladajú blokom „Cenník“ a aktualizujú sa samé.
 * Version: 2.3.0
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * Author: Parmigiana
 * Text Domain: bs-cennik
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'BS_CENNIK_VER', '2.3.0' );
define( 'BS_CENNIK_DB_VER', '2.1' );
define( 'BS_CENNIK_PATH', plugin_dir_path( __FILE__ ) );
define( 'BS_CENNIK_URL', plugin_dir_url( __FILE__ ) );

require_once BS_CENNIK_PATH . 'includes/db.php';
require_once BS_CENNIK_PATH . 'includes/render.php';
require_once BS_CENNIK_PATH . 'includes/rest.php';
require_once BS_CENNIK_PATH . 'includes/block.php';
require_once BS_CENNIK_PATH . 'includes/admin.php';
require_once BS_CENNIK_PATH . 'includes/tools.php';
require_once BS_CENNIK_PATH . 'includes/pdf.php';

register_activation_hook( __FILE__, 'bs_cennik_install' );
add_action( 'plugins_loaded', 'bs_cennik_maybe_upgrade' );

function bs_cennik_asset_ver( $file ) {
	return BS_CENNIK_VER . '.' . filemtime( BS_CENNIK_PATH . 'assets/' . $file );
}
