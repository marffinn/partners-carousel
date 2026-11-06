<?php
/**
 * Plugin Name:       Partners Carousel
 * Description:       Responsive, touch-friendly slider of partner/company logos with per-logo links, autoplay and an easy admin page for managing uploads. Use the [partners_carousel] shortcode.
 * Version:           1.1.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Your Name
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       partners-carousel
 */

defined( 'ABSPATH' ) || exit;

define( 'PCAR_VERSION', '1.1.0' );
define( 'PCAR_FILE', __FILE__ );
define( 'PCAR_PATH', plugin_dir_path( __FILE__ ) );
define( 'PCAR_URL', plugin_dir_url( __FILE__ ) );

/**
 * Default settings.
 */
function pcar_defaults() {
	return array(
		'autoplay'        => 1,
		'delay'           => 3000,   // ms between slides.
		'speed'           => 600,    // ms transition.
		'pause_hover'     => 1,
		'loop'            => 1,
		'arrows'          => 1,
		'dots'            => 0,
		'per_desktop'     => 5,
		'per_tablet'      => 3,
		'per_mobile'      => 2,
		'bp_tablet'       => 992,    // container width (px) at/below which "tablet" applies.
		'bp_mobile'       => 600,    // container width (px) at/below which "mobile" applies.
		'gap'             => 24,
		'logo_height'     => 80,
		'image_size'      => 'medium',
		'grayscale'       => 0,
		'border'          => 0,
		'accent'          => '',     // empty = inherit theme text colour.
		'default_new_tab' => 1,
	);
}

/**
 * Saved settings merged with defaults.
 */
function pcar_get_settings() {
	$saved = get_option( 'pcar_settings', array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), pcar_defaults() );
}

require_once PCAR_PATH . 'includes/class-pcar-admin.php';
require_once PCAR_PATH . 'includes/class-pcar-frontend.php';

add_action(
	'plugins_loaded',
	function () {
		load_plugin_textdomain( 'partners-carousel', false, dirname( plugin_basename( PCAR_FILE ) ) . '/languages' );
		new PCAR_Admin();
		new PCAR_Frontend();
	}
);

register_activation_hook(
	__FILE__,
	function () {
		if ( false === get_option( 'pcar_settings', false ) ) {
			add_option( 'pcar_settings', pcar_defaults() );
		}
		if ( false === get_option( 'pcar_partners', false ) ) {
			add_option( 'pcar_partners', array() );
		}
	}
);
