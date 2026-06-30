<?php
/**
 * Admin controller — menus, meta boxes, asset enqueuing, AJAX handlers.
 *
 * @package DictationEnglish
 */

namespace DictationEnglish\Admin;

defined( 'ABSPATH' ) || exit;

use DictationEnglish\Settings;
use DictationEnglish\Database;
use DictationEnglish\CPT;

/**
 * Class Admin
 */
class Admin {

	public function __construct(
		private readonly Settings $settings,
		private readonly Database $db,
	) {}

	// ── Bootstrap ─────────────────────────────────────────────────────────────

	public function init(): void {
		add_action( 'admin_menu',            [ $this, 'register_menus' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_action( 'add_meta_boxes',        [ $this, 'register_meta_boxes' ] );
		add_action( 'save_post_' . CPT::POST_TYPE, [ $this, 'save_meta_boxes' ], 10, 2 );
		add_action( 'admin_post_dictation_duplicate',    [ $this, 'handle_duplicate' ] );
		add_action( 'admin_post_dictation_save_settings', [ $this, 'handle_save_settings' ] );
		add_action( 'admin_post_dictation_import_demo',   [ $this, 'handle_import_demo' ] );
		add_action( 'admin_notices',         [ $this, 'show_notices' ] );

		// AJAX handlers.
		add_action( 'wp_ajax_dictation_delete_lesson',  [ $this, 'ajax_delete_lesson' ] );
		add_action( 'wp_ajax_dictation_get_audio_info', [ $this, 'ajax_get_audio_info' ] );

		// Row actions on the CPT list table.
		add_filter( 'post_row_actions', [ $this, 'add_row_actions' ], 10, 2 );
	}

	// ── Menus ─────────────────────────────────────────────────────────────────

	public function register_menus(): void {
		// Top-level menu.
		add_menu_page(
			__( 'Dictation English', 'dictation-english' ),
			__( 'Dictation', 'dictation-english' ),
			'manage_options',
			'dictation-english',
			[ $this, 'render_dashboard' ],
			'dashicons-microphone',
			26
		);

		// Lessons sub-menu (points to the CPT list).
		add_submenu_page(
			'dictation-english',
			__( 'All Lessons', 'dictation-english' ),
			__( 'Lessons', 'dictation-english' ),
			'edit_posts',
			'edit.php?post_type=' . CPT::POST_TYPE
		);

		// Add New Lesson.
		add_submenu_page(
			'dictation-english',
			__( 'Add New Lesson', 'dictation-english' ),
			__( 'Add New', 'dictation-english' ),
			'edit_posts',
			'post-new.php?post_type=' . CPT::POST_TYPE
		);

		// Settings.
		add_submenu_page(
			'dictation-english',
			__( 'Dictation Settings', 'dictation-english' ),
			__( 'Settings', 'dictation-english' ),
			'manage_options',
			'dictation-settings',
			[ $this, 'render_settings' ]
		);

		// Statistics.
		add_submenu_page(
			'dictation-english',
			__( 'Statistics', 'dictation-english' ),
			__( 'Statistics', 'dictation-english' ),
			'manage_options',
			'dictation-statistics',
			[ $this, 'render_statistics' ]
		);
	}

	// ── Asset enqueuing ───────────────────────────────────────────────────────

	public function enqueue_assets( string $hook ): void {
		$cpt = CPT::POST_TYPE;

		$is_lesson_screen = in_array(
			$hook,
			[ 'post.php', 'post-new.php', "edit.php" ],
			true
		) && ( get_post_type() === $cpt || ( isset( $_GET['post_type'] ) && $_GET['post_type'] === $cpt ) ); // phpcs:ignore

		$is_plugin_screen = str_contains( $hook, 'dictation' ) || $is_lesson_screen;

		if ( ! $is_plugin_screen ) {
			return;
		}

		// CSS.
		wp_enqueue_style(
			'dictation-admin',
			DICTATION_URL . 'admin/css/admin.css',
			[],
			DICTATION_VERSION
		);

		// Media library (for audio upload).
		if ( $is_lesson_screen ) {
			wp_enqueue_media();
		}

		// JS.
		wp_enqueue_script(
			'dictation-admin',
			DICTATION_URL . 'admin/js/admin.js',
			[ 'jquery', 'media-upload', 'thickbox' ],
			DICTATION_VERSION,
			true
		);

		wp_localize_script(
			'dictation-admin',
			'dictationAdmin',
			[
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'dictation_admin_nonce' ),
				'strings'   => [
					'selectAudio'    => __( 'Select Audio File', 'dictation-english' ),
					'useAudio'       => __( 'Use this audio', 'dictation-english' ),
					'removeAudio'    => __( 'Remove audio', 'dictation-english' ),
					'confirmDelete'  => __( 'Delete this lesson permanently? This cannot be undone.', 'dictation-english' ),
					'confirmReveal'  => __( 'Reveal the full answer? This ends the attempt.', 'dictation-english' ),
				],
			]
		);
	}

	// ── Meta Boxes ────────────────────────────────────────────────────────────

	public function register_meta_boxes(): void {
		$screen = CPT::POST_TYPE;

		add_meta_box(
			'dictation_audio',
			__( 'Audio File', 'dictation-english' ),
			[ $this, 'render_audio_meta_box' ],
			$screen,
			'normal',
			'high'
		);

		add_meta_box(
			'dictation_transcript',
			__( 'Transcript (Script)', 'dictation-english' ),
			[ $this, 'render_transcript_meta_box' ],
			$screen,
			'normal',
			'high'
		);

		add_meta_box(
			'dictation_details',
			__( 'Lesson Details', 'dictation-english' ),
			[ $this, 'render_details_meta_box' ],
			$screen,
			'side',
			'default'
		);

		add_meta_box(
			'dictation_stats_summary',
			__( 'Lesson Statistics', 'dictation-english' ),
			[ $this, 'render_stats_meta_box' ],
			$screen,
			'side',
			'low'
		);
	}

	// ── Meta Box Renderers ────────────────────────────────────────────────────

	public function render_audio_meta_box( \WP_Post $post ): void {
		wp_nonce_field( 'dictation_save_lesson_' . $post->ID, 'dictation_lesson_nonce' );

		$audio_id  = (int) get_post_meta( $post->ID, '_dictation_audio_id', true );
		$audio_url = $audio_id ? wp_get_attachment_url( $audio_id ) : '';
		$mime      = $audio_id ? get_post_mime_type( $audio_id ) : '';
		?>
		<div class="dictation-audio-wrap">
			<input type="hidden"
				   id="dictation_audio_id"
				   name="dictation_audio_id"
				   value="<?php echo esc_attr( $audio_id ); ?>">

			<div id="dictation-audio-preview" class="<?php echo $audio_url ? '' : 'hidden'; ?>">
				<audio id="dictation-audio-player"
					   controls
					   preload="metadata"
					   src="<?php echo esc_url( $audio_url ); ?>">
				</audio>
				<p class="dictation-audio-info">
					<span id="dictation-audio-filename"><?php echo $audio_id ? esc_html( basename( $audio_url ) ) : ''; ?></span>
					&nbsp;|&nbsp;
					<span id="dictation-audio-mime"><?php echo esc_html( $mime ); ?></span>
				</p>
			</div>

			<div class="dictation-audio-buttons">
				<button type="button" id="dictation-upload-audio" class="button button-primary">
					<?php echo $audio_id ? esc_html__( 'Replace Audio', 'dictation-english' ) : esc_html__( 'Upload / Select Audio', 'dictation-english' ); ?>
				</button>
				<?php if ( $audio_id ) : ?>
				<button type="button" id="dictation-remove-audio" class="button button-secondary">
					<?php esc_html_e( 'Remove Audio', 'dictation-english' ); ?>
				</button>
				<?php endif; ?>
			</div>

			<p class="description">
				<?php esc_html_e( 'Accepted formats: MP3, WAV, OGG, M4A. The attachment ID is stored, not the URL.', 'dictation-english' ); ?>
			</p>
		</div>
		<?php
	}

	public function render_transcript_meta_box( \WP_Post $post ): void {
		$transcript = get_post_meta( $post->ID, '_dictation_transcript', true );
		?>
		<div class="dictation-transcript-wrap">
			<textarea
				id="dictation_transcript"
				name="dictation_transcript"
				rows="10"
				class="large-text code"
				placeholder="<?php esc_attr_e( 'Enter the lesson transcript here. Supports multiple paragraphs, punctuation, apostrophes, quotes, and Unicode characters.', 'dictation-english' ); ?>"
			><?php echo esc_textarea( $transcript ); ?></textarea>
			<p class="description">
				<?php
				printf(
					/* translators: %d: character count */
					esc_html__( 'Characters: %d', 'dictation-english' ),
					strlen( $transcript )
				);
				?>
			</p>
		</div>
		<?php
	}

	public function render_details_meta_box( \WP_Post $post ): void {
		$duration = (int) get_post_meta( $post->ID, '_dictation_duration', true );
		?>
		<p>
			<label for="dictation_duration">
				<strong><?php esc_html_e( 'Estimated Duration (seconds)', 'dictation-english' ); ?></strong>
			</label>
			<input type="number"
				   id="dictation_duration"
				   name="dictation_duration"
				   value="<?php echo esc_attr( $duration ); ?>"
				   min="0"
				   step="1"
				   class="small-text">
		</p>
		<?php
	}

	public function render_stats_meta_box( \WP_Post $post ): void {
		$play_count   = (int) get_post_meta( $post->ID, '_dictation_play_count', true );
		$avg_accuracy = (float) get_post_meta( $post->ID, '_dictation_avg_accuracy', true );
		?>
		<p><?php esc_html_e( 'Play count:', 'dictation-english' ); ?> <strong><?php echo esc_html( number_format_i18n( $play_count ) ); ?></strong></p>
		<p><?php esc_html_e( 'Avg. accuracy:', 'dictation-english' ); ?> <strong><?php echo esc_html( number_format_i18n( $avg_accuracy, 1 ) ); ?>%</strong></p>
		<?php
	}

	// ── Save Meta Boxes ───────────────────────────────────────────────────────

	/**
	 * Persist lesson meta on save_post.
	 *
	 * @param int      $post_id
	 * @param \WP_Post $post
	 */
	public function save_meta_boxes( int $post_id, \WP_Post $post ): void {
		// Standard WordPress save guards.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( ! isset( $_POST['dictation_lesson_nonce'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['dictation_lesson_nonce'] ) ), 'dictation_save_lesson_' . $post_id ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Audio ID.
		if ( isset( $_POST['dictation_audio_id'] ) ) {
			$audio_id = absint( $_POST['dictation_audio_id'] );
			if ( $audio_id ) {
				update_post_meta( $post_id, '_dictation_audio_id', $audio_id );
			} else {
				delete_post_meta( $post_id, '_dictation_audio_id' );
			}
		}

		// Transcript.
		if ( isset( $_POST['dictation_transcript'] ) ) {
			update_post_meta(
				$post_id,
				'_dictation_transcript',
				wp_kses_post( wp_unslash( $_POST['dictation_transcript'] ) )
			);
		}

		// Duration.
		if ( isset( $_POST['dictation_duration'] ) ) {
			update_post_meta(
				$post_id,
				'_dictation_duration',
				absint( $_POST['dictation_duration'] )
			);
		}
	}

	// ── Row Actions ───────────────────────────────────────────────────────────

	/**
	 * Add Duplicate link to the CPT list table row actions.
	 *
	 * @param array<string,string> $actions
	 * @param \WP_Post             $post
	 * @return array<string,string>
	 */
	public function add_row_actions( array $actions, \WP_Post $post ): array {
		if ( CPT::POST_TYPE !== $post->post_type ) {
			return $actions;
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			return $actions;
		}

		$duplicate_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=dictation_duplicate&post_id=' . $post->ID ),
			'dictation_duplicate_' . $post->ID
		);

		$actions['duplicate'] = sprintf(
			'<a href="%s">%s</a>',
			esc_url( $duplicate_url ),
			esc_html__( 'Duplicate', 'dictation-english' )
		);

		return $actions;
	}

	// ── POST / AJAX Handlers ──────────────────────────────────────────────────

	/**
	 * Handle lesson duplication via GET request.
	 */
	public function handle_duplicate(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to duplicate lessons.', 'dictation-english' ) );
		}

		$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0;

		if ( ! $post_id ) {
			wp_die( esc_html__( 'Invalid lesson ID.', 'dictation-english' ) );
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), 'dictation_duplicate_' . $post_id ) ) {
			wp_die( esc_html__( 'Security check failed.', 'dictation-english' ) );
		}

		$new_id = CPT::duplicate_lesson( $post_id );

		if ( $new_id ) {
			wp_safe_redirect(
				add_query_arg( 'dictation_notice', 'duplicated', admin_url( 'edit.php?post_type=' . CPT::POST_TYPE ) )
			);
		} else {
			wp_safe_redirect(
				add_query_arg( 'dictation_notice', 'duplicate_failed', admin_url( 'edit.php?post_type=' . CPT::POST_TYPE ) )
			);
		}

		exit;
	}

	/**
	 * Handle demo data import.
	 */
	public function handle_import_demo(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'dictation-english' ) );
		}

		check_admin_referer( 'dictation_import_demo' );

		require_once DICTATION_DIR . 'includes/class-importer.php';

		$results = ( new \DictationEnglish\Importer() )->run();

		$notice = 'import_done&created=' . $results['created'] . '&skipped=' . $results['skipped'];

		wp_safe_redirect(
			add_query_arg(
				[ 'page' => 'dictation-english', 'dictation_notice' => $notice ],
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Handle settings form submission.
	 */
	public function handle_save_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'dictation-english' ) );
		}

		check_admin_referer( 'dictation_save_settings' );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$this->settings->save( wp_unslash( $_POST ) );

		wp_safe_redirect(
			add_query_arg(
				[ 'page' => 'dictation-settings', 'dictation_notice' => 'settings_saved' ],
				admin_url( 'admin.php' )
			)
		);

		exit;
	}

	/**
	 * AJAX: delete a lesson.
	 */
	public function ajax_delete_lesson(): void {
		check_ajax_referer( 'dictation_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'delete_posts' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'dictation-english' ) ], 403 );
		}

		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;

		if ( ! $post_id ) {
			wp_send_json_error( [ 'message' => __( 'Invalid ID.', 'dictation-english' ) ], 400 );
		}

		$result = wp_delete_post( $post_id, true );

		if ( $result ) {
			wp_send_json_success( [ 'message' => __( 'Lesson deleted.', 'dictation-english' ) ] );
		} else {
			wp_send_json_error( [ 'message' => __( 'Could not delete lesson.', 'dictation-english' ) ], 500 );
		}
	}

	/**
	 * AJAX: retrieve audio file metadata for the preview.
	 */
	public function ajax_get_audio_info(): void {
		check_ajax_referer( 'dictation_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'dictation-english' ) ], 403 );
		}

		$attachment_id = isset( $_POST['attachment_id'] ) ? absint( $_POST['attachment_id'] ) : 0;

		if ( ! $attachment_id ) {
			wp_send_json_error( [ 'message' => __( 'Invalid attachment.', 'dictation-english' ) ], 400 );
		}

		$url  = wp_get_attachment_url( $attachment_id );
		$mime = get_post_mime_type( $attachment_id );

		if ( ! $url || ! str_starts_with( $mime, 'audio/' ) ) {
			wp_send_json_error( [ 'message' => __( 'Not a valid audio file.', 'dictation-english' ) ], 400 );
		}

		wp_send_json_success( [
			'url'      => $url,
			'filename' => basename( $url ),
			'mime'     => $mime,
		] );
	}

	// ── Page Renderers ────────────────────────────────────────────────────────

	public function render_dashboard(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		require_once DICTATION_DIR . 'admin/views/dashboard.php';
	}

	public function render_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		require_once DICTATION_DIR . 'admin/views/settings.php';
	}

	public function render_statistics(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		require_once DICTATION_DIR . 'admin/views/statistics.php';
	}

	// ── Admin Notices ─────────────────────────────────────────────────────────

	public function show_notices(): void {
		if ( ! isset( $_GET['dictation_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		$notice = sanitize_text_field( wp_unslash( $_GET['dictation_notice'] ) ); // phpcs:ignore WordPress.Security.NonceVerification

		// Handle import_done notice which carries query-string sub-params.
		if ( str_starts_with( $notice, 'import_done' ) ) {
			parse_str( $notice, $parsed );
			$created = absint( $parsed['created'] ?? 0 );
			$skipped = absint( $parsed['skipped'] ?? 0 );
			printf(
				'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: 1: created count 2: skipped count */
						__( 'Demo import complete. Created: %1$d  |  Skipped (already exist): %2$d', 'dictation-english' ),
						$created,
						$skipped
					)
				)
			);
			return;
		}

		$messages = [
			'duplicated'      => [ 'success', __( 'Lesson duplicated successfully.', 'dictation-english' ) ],
			'duplicate_failed'=> [ 'error',   __( 'Could not duplicate lesson.', 'dictation-english' ) ],
			'settings_saved'  => [ 'success', __( 'Settings saved.', 'dictation-english' ) ],
		];

		if ( ! isset( $messages[ $notice ] ) ) {
			return;
		}

		[ $type, $message ] = $messages[ $notice ];

		printf(
			'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
			esc_attr( $type ),
			esc_html( $message )
		);
	}
}
