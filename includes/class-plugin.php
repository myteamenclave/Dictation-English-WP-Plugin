<?php
/**
 * Main Plugin bootstrap class.
 *
 * Instantiates every subsystem and wires WordPress hooks.
 *
 * @package DictationEnglish
 */

namespace DictationEnglish;

defined( 'ABSPATH' ) || exit;

/**
 * Class Plugin
 *
 * Singleton entry point for Dictation English.
 */
final class Plugin {

	/** @var Plugin|null Singleton instance. */
	private static ?Plugin $instance = null;

	/** @var Database */
	public Database $db;

	/** @var Settings */
	public Settings $settings;

	/** @var CPT */
	public CPT $cpt;

	/** @var Statistics */
	public Statistics $stats;

	/** @var RestAPI */
	public RestAPI $rest;

	// ── Constructor ───────────────────────────────────────────────────────────

	private function __construct() {}

	/**
	 * Returns the singleton instance.
	 */
	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	// ── Lifecycle ─────────────────────────────────────────────────────────────

	/**
	 * Fired on plugin activation.
	 */
	public static function activate(): void {
		require_once DICTATION_DIR . 'includes/class-database.php';
		Database::create_tables();

		// Schedule default flush.
		if ( ! wp_next_scheduled( 'dictation_daily_cleanup' ) ) {
			wp_schedule_event( time(), 'daily', 'dictation_daily_cleanup' );
		}

		flush_rewrite_rules();
	}

	/**
	 * Fired on plugin deactivation.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'dictation_daily_cleanup' );
		flush_rewrite_rules();
	}

	// ── Initialisation ────────────────────────────────────────────────────────

	/**
	 * Wires all subsystems.  Called on `plugins_loaded`.
	 */
	public function init(): void {
		$this->load_textdomain();
		$this->load_dependencies();
		$this->register_hooks();
	}

	/**
	 * Load translation files.
	 */
	private function load_textdomain(): void {
		load_plugin_textdomain(
			'dictation-english',
			false,
			DICTATION_DIR . 'languages/'
		);
	}

	/**
	 * Instantiate every subsystem class.
	 */
	private function load_dependencies(): void {
		// Core helpers (always needed).
		require_once DICTATION_DIR . 'includes/class-database.php';
		require_once DICTATION_DIR . 'includes/class-settings.php';
		require_once DICTATION_DIR . 'includes/class-cpt.php';
		require_once DICTATION_DIR . 'includes/class-statistics.php';
		require_once DICTATION_DIR . 'includes/class-rest-api.php';
		require_once DICTATION_DIR . 'includes/class-shortcodes.php';

		$this->db       = new Database();
		$this->settings = new Settings();
		$this->cpt      = new CPT();
		$this->stats    = new Statistics( $this->db );
		$this->rest     = new RestAPI( $this->db, $this->settings, $this->stats );

		// Admin-only subsystems.
		if ( is_admin() ) {
			require_once DICTATION_DIR . 'admin/class-admin.php';
			( new \DictationEnglish\Admin\Admin( $this->settings, $this->db ) )->init();
		}

		// Frontend subsystems.
		require_once DICTATION_DIR . 'public/class-frontend.php';
		( new \DictationEnglish\PublicFacing\Frontend( $this->settings, $this->db, $this->stats ) )->init();

		// Shortcodes (always register, even in admin for preview).
		( new Shortcodes( $this->db, $this->settings ) )->init();
	}

	/**
	 * Register global WordPress hooks.
	 */
	private function register_hooks(): void {
		$this->cpt->register();
		$this->rest->register();

		add_action( 'dictation_daily_cleanup', [ $this->stats, 'cleanup_guest_data' ] );

		// Auto-import demo lessons on the very first run (runs once, then flag prevents it).
		add_action( 'wp_loaded', [ $this, 'maybe_auto_import_demo' ] );
	}

	/**
	 * Import bundled demo lessons automatically on first run.
	 *
	 * Checks a persistent flag so it only ever runs once.
	 * Skips AJAX, REST, Cron and WP-CLI requests to avoid interfering with them.
	 */
	public function maybe_auto_import_demo(): void {
		// Already done — return immediately (single option cache hit, costs nothing).
		if ( get_option( 'dictation_demo_imported' ) ) {
			return;
		}

		// Skip non-interactive request types.
		if (
			wp_doing_ajax()   ||
			wp_doing_cron()   ||
			( defined( 'REST_REQUEST' ) && REST_REQUEST ) ||
			( defined( 'WP_CLI' )       && WP_CLI )
		) {
			return;
		}

		// If lessons already exist (e.g., user created some manually), mark as done.
		$counts = wp_count_posts( CPT::POST_TYPE );
		$total  = ( (int) ( $counts->publish ?? 0 ) ) + ( (int) ( $counts->draft ?? 0 ) );

		if ( $total > 0 ) {
			update_option( 'dictation_demo_imported', '1', false );
			return;
		}

		// Locate the demo scripts folder.
		$scripts_dir = wp_normalize_path( DICTATION_DIR . 'data demo/english-conversations/scripts/' );

		if ( ! is_dir( $scripts_dir ) ) {
			// No demo data bundled — mark so we stop checking.
			update_option( 'dictation_demo_imported', 'no_data', false );
			return;
		}

		// Give the import plenty of time (especially on slow hosts).
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}

		require_once DICTATION_DIR . 'includes/class-importer.php';

		( new Importer() )->run();

		update_option( 'dictation_demo_imported', '1', false );
	}
}
