<?php
/**
 * Plugin Name:       Dictation English
 * Plugin URI:        https://github.com/myteamenclave/Dictation-English-WP-Plugin
 * Description:       Learn English through dictation — listen to audio and type what you hear. Replicates DailyDictation.com functionality inside WordPress.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.2
 * Author:            Dictation English Team
 * Author URI:        https://github.com/myteamenclave
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       dictation-english
 * Domain Path:       /languages
 *
 * @package DictationEnglish
 */

defined( 'ABSPATH' ) || exit;

// ─── Constants ────────────────────────────────────────────────────────────────

define( 'DICTATION_VERSION',   '1.0.0' );
define( 'DICTATION_FILE',      __FILE__ );
define( 'DICTATION_DIR',       plugin_dir_path( __FILE__ ) );
define( 'DICTATION_URL',       plugin_dir_url( __FILE__ ) );
define( 'DICTATION_BASENAME',  plugin_basename( __FILE__ ) );

// ─── Autoloader ───────────────────────────────────────────────────────────────

spl_autoload_register( function ( string $class_name ): void {
	// Only handle our own namespace.
	if ( strpos( $class_name, 'DictationEnglish\\' ) !== 0 ) {
		return;
	}

	$relative = substr( $class_name, strlen( 'DictationEnglish\\' ) );
	$parts    = explode( '\\', $relative );

	// Map namespace segments to directory paths.
	$dir_map = [
		'Admin'   => DICTATION_DIR . 'admin/',
		'Public'  => DICTATION_DIR . 'public/',
		'Api'     => DICTATION_DIR . 'includes/',
	];

	$first = array_shift( $parts );
	$base  = $dir_map[ $first ] ?? ( DICTATION_DIR . 'includes/' );

	$class_file = 'class-' . strtolower(
		preg_replace( '/([A-Z])/', '-$1', lcfirst( implode( '-', array_merge( [ $first ], $parts ) ) ) )
	) . '.php';

	// Fallback: also try includes/ directly.
	$candidates = [
		$base . $class_file,
		DICTATION_DIR . 'includes/class-' . strtolower(
			preg_replace( '/([A-Z])/', '-$1', lcfirst( $relative ) )
		) . '.php',
	];

	foreach ( $candidates as $file ) {
		if ( file_exists( $file ) ) {
			require_once $file;
			return;
		}
	}
} );

// ─── Activation / Deactivation / Uninstall ────────────────────────────────────

register_activation_hook( __FILE__, [ 'DictationEnglish\\Plugin', 'activate' ] );
register_deactivation_hook( __FILE__, [ 'DictationEnglish\\Plugin', 'deactivate' ] );

// ─── Bootstrap ────────────────────────────────────────────────────────────────

require_once DICTATION_DIR . 'includes/class-plugin.php';

add_action( 'plugins_loaded', function (): void {
	DictationEnglish\Plugin::get_instance()->init();
} );
