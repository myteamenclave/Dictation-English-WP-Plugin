<?php
/**
 * Demo Data Importer.
 *
 * Reads the bundled `data demo/english-conversations/` folder and creates
 * 100 dictation_lesson posts — each with the MP3 audio imported into the
 * WordPress Media Library and the transcript from the matching .txt file.
 *
 * Usage:  ( new Importer() )->run();
 *
 * @package DictationEnglish
 */

namespace DictationEnglish;

defined( 'ABSPATH' ) || exit;

/**
 * Class Importer
 */
class Importer {

	/** Absolute path to the bundled demo audio folder. */
	private string $audio_dir;

	/** Absolute path to the bundled demo scripts folder. */
	private string $scripts_dir;

	public function __construct() {
		$this->audio_dir   = wp_normalize_path( DICTATION_DIR . 'data demo/english-conversations/' );
		$this->scripts_dir = wp_normalize_path( DICTATION_DIR . 'data demo/english-conversations/scripts/' );
	}

	// ── Public entry point ────────────────────────────────────────────────────

	/**
	 * Import all demo lessons.
	 *
	 * @return array{created:int, skipped:int, errors:string[]}
	 */
	public function run(): array {
		// Raise execution time for the bulk import.
		if ( ! ini_get( 'safe_mode' ) ) {
			set_time_limit( 300 );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$results = [ 'created' => 0, 'skipped' => 0, 'errors' => [] ];

		// Verify the demo data folder exists.
		if ( ! is_dir( $this->scripts_dir ) ) {
			$results['errors'][] = 'Demo scripts folder not found: ' . esc_html( $this->scripts_dir );
			return $results;
		}

		// Create default taxonomy terms.
		$cat_id  = $this->ensure_term( 'English Conversations', CPT::TAXONOMY_CAT,  'english-conversations' );
		$diff_id = $this->ensure_term( 'Beginner',              CPT::TAXONOMY_DIFF, 'beginner' );

		// Loop through every .txt script file.
		$script_files = glob( $this->scripts_dir . '*.txt' );

		if ( empty( $script_files ) ) {
			$results['errors'][] = 'No .txt files found in scripts folder.';
			return $results;
		}

		sort( $script_files );

		foreach ( $script_files as $script_path ) {
			$result = $this->import_one( $script_path, $cat_id, $diff_id );

			if ( $result === 'skipped' ) {
				$results['skipped']++;
			} elseif ( is_string( $result ) && str_starts_with( $result, 'error:' ) ) {
				$results['errors'][] = substr( $result, 6 );
			} else {
				$results['created']++;
			}
		}

		// Flush rewrite rules so lesson permalinks work immediately.
		flush_rewrite_rules();

		return $results;
	}

	// ── Single-lesson import ──────────────────────────────────────────────────

	/**
	 * Import one lesson from a script .txt file.
	 *
	 * @param  string     $script_path  Absolute path to the .txt file.
	 * @param  int|\WP_Error $cat_id
	 * @param  int|\WP_Error $diff_id
	 * @return 'created'|'skipped'|string  'error:...' on failure.
	 */
	private function import_one( string $script_path, int|\WP_Error $cat_id, int|\WP_Error $diff_id ): string {
		$base     = basename( $script_path, '.txt' );
		$title    = $this->filename_to_title( $base );

		// Skip if a lesson with this slug already exists.
		$existing = get_page_by_path( sanitize_title( $title ), OBJECT, CPT::POST_TYPE );
		if ( $existing ) {
			return 'skipped';
		}

		// Read transcript.
		$transcript = file_get_contents( $script_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( $transcript === false ) {
			return 'error:Could not read script: ' . $base;
		}
		$transcript = trim( $transcript );

		// Estimate duration: ~3 seconds per line.
		$line_count = max( 1, substr_count( $transcript, "\n" ) + 1 );
		$duration   = $line_count * 3;

		// Create the post.
		$post_id = wp_insert_post( [
			'post_title'   => wp_slash( $title ),
			'post_content' => '',
			'post_excerpt' => wp_trim_words( $transcript, 15 ),
			'post_status'  => 'publish',
			'post_type'    => CPT::POST_TYPE,
		], true );

		if ( is_wp_error( $post_id ) ) {
			return 'error:' . $post_id->get_error_message() . " ($title)";
		}

		// Save meta.
		update_post_meta( $post_id, '_dictation_transcript', $transcript );
		update_post_meta( $post_id, '_dictation_duration',   $duration );

		// Assign taxonomy terms.
		if ( ! is_wp_error( $cat_id ) ) {
			wp_set_post_terms( $post_id, [ $cat_id ], CPT::TAXONOMY_CAT );
		}
		if ( ! is_wp_error( $diff_id ) ) {
			wp_set_post_terms( $post_id, [ $diff_id ], CPT::TAXONOMY_DIFF );
		}

		// Import corresponding MP3.
		$mp3_path = $this->audio_dir . $base . '.mp3';
		if ( file_exists( $mp3_path ) ) {
			$attachment_id = $this->import_audio( $mp3_path, $post_id, $title );
			if ( $attachment_id > 0 ) {
				update_post_meta( $post_id, '_dictation_audio_id', $attachment_id );
			}
		}

		return 'created';
	}

	// ── Audio import ──────────────────────────────────────────────────────────

	/**
	 * Copy an MP3 into the WP uploads folder and create a media attachment.
	 *
	 * @param  string $file_path  Absolute path to the source MP3.
	 * @param  int    $post_id    Parent post (lesson).
	 * @param  string $title
	 * @return int  Attachment ID, or 0 on failure.
	 */
	private function import_audio( string $file_path, int $post_id, string $title ): int {
		$upload_dir = wp_upload_dir();

		if ( ! empty( $upload_dir['error'] ) ) {
			return 0;
		}

		$target_dir = trailingslashit( $upload_dir['path'] );
		$filename   = wp_unique_filename( $target_dir, basename( $file_path ) );
		$target     = $target_dir . $filename;

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! @copy( $file_path, $target ) ) {
			return 0;
		}

		$attachment = [
			'post_mime_type' => 'audio/mpeg',
			'post_title'     => sanitize_text_field( $title ),
			'post_content'   => '',
			'post_status'    => 'inherit',
			'post_parent'    => $post_id,
		];

		$attachment_id = wp_insert_attachment( $attachment, $target, $post_id, true );

		if ( is_wp_error( $attachment_id ) ) {
			return 0;
		}

		// Generate attachment metadata (reads audio duration if available).
		$metadata = wp_generate_attachment_metadata( $attachment_id, $target );
		wp_update_attachment_metadata( $attachment_id, $metadata );

		return (int) $attachment_id;
	}

	// ── Helpers ───────────────────────────────────────────────────────────────

	/**
	 * Convert a demo filename to a human-readable lesson title.
	 *
	 * Format: english-conversations-0001-1-at-home-1
	 *                               ^^^^  ^  ^^^^^^^^
	 *               padded number ──┘    │  slug parts
	 *               plain number  ───────┘
	 *
	 * Result: "At Home 1"
	 *
	 * @param  string $filename  Filename without extension.
	 * @return string
	 */
	private function filename_to_title( string $filename ): string {
		$parts = explode( '-', $filename );

		// Skip: english(0) conversations(1) 0001(2) 1(3)
		if ( count( $parts ) > 4 ) {
			$slug_parts = array_slice( $parts, 4 );
		} else {
			$slug_parts = $parts;
		}

		return implode( ' ', array_map( 'ucfirst', $slug_parts ) );
	}

	/**
	 * Get or create a taxonomy term, returning the term ID.
	 *
	 * @param  string $name
	 * @param  string $taxonomy
	 * @param  string $slug
	 * @return int|\WP_Error
	 */
	private function ensure_term( string $name, string $taxonomy, string $slug ): int|\WP_Error {
		$term = get_term_by( 'slug', $slug, $taxonomy );

		if ( $term instanceof \WP_Term ) {
			return $term->term_id;
		}

		$result = wp_insert_term( $name, $taxonomy, [ 'slug' => $slug ] );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return (int) $result['term_id'];
	}
}
