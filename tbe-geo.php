<?php
/**
 * Plugin Name:       TBE GEO
 * Plugin URI:        https://github.com/torresburriel-estudio/tbe-geo
 * Description:       See which AI crawlers and assistants read your website, and give them a clean Markdown version of every post and page.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Torresburriel Estudio
 * Author URI:        https://torresburriel.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Text Domain:       tbe-geo
 * Domain Path:       /languages
 *
 * @package TBE_GEO
 */

defined( 'ABSPATH' ) || exit;

define( 'TBE_GEO_VERSION', '1.0.0' );
define( 'TBE_GEO_FILE', __FILE__ );
define( 'TBE_GEO_DIR', plugin_dir_path( __FILE__ ) );
define( 'TBE_GEO_URL', plugin_dir_url( __FILE__ ) );

require_once TBE_GEO_DIR . 'includes/class-tbe-geo-settings.php';
require_once TBE_GEO_DIR . 'includes/class-tbe-geo-bots.php';
require_once TBE_GEO_DIR . 'includes/class-tbe-geo-log.php';
require_once TBE_GEO_DIR . 'includes/class-tbe-geo-html-to-markdown.php';
require_once TBE_GEO_DIR . 'includes/class-tbe-geo-markdown.php';
require_once TBE_GEO_DIR . 'includes/class-tbe-geo-static.php';
require_once TBE_GEO_DIR . 'includes/class-tbe-geo-admin.php';

add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'tbe-geo', false, dirname( plugin_basename( TBE_GEO_FILE ) ) . '/languages' );
	}
);

TBE_GEO_Log::init();
TBE_GEO_Static::init();
TBE_GEO_Markdown::init();
if ( is_admin() ) {
	TBE_GEO_Admin::init();
}

register_activation_hook(
	__FILE__,
	static function () {
		TBE_GEO_Log::install();
		if ( false === get_option( TBE_GEO_Settings::OPTION, false ) ) {
			add_option( TBE_GEO_Settings::OPTION, TBE_GEO_Settings::defaults(), '', false );
		}
		TBE_GEO_Static::write_rules();
		if ( ! wp_next_scheduled( 'tbe_geo_purge' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'tbe_geo_purge' );
		}
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		TBE_GEO_Static::remove_rules();
		wp_clear_scheduled_hook( 'tbe_geo_purge' );
	}
);
