<?php
/**
 * Shortcodes — [dictation_lesson] and [dictation_list].
 *
 * @package DictationEnglish
 */

namespace DictationEnglish;

defined( 'ABSPATH' ) || exit;

/**
 * Class Shortcodes
 */
class Shortcodes {

	public function __construct(
		private readonly Database $db,
		private readonly Settings $settings,
	) {}

	// ── Registration ──────────────────────────────────────────────────────────

	public function init(): void {
		add_shortcode( 'dictation_lesson', [ $this, 'render_lesson' ] );
		add_shortcode( 'dictation_list',   [ $this, 'render_list'   ] );
	}

	// ── [dictation_lesson id="123"] ───────────────────────────────────────────

	/**
	 * @param array<string,string>|string $atts
	 * @return string HTML output.
	 */
	public function render_lesson( array|string $atts ): string {
		$atts = shortcode_atts( [ 'id' => '0' ], $atts, 'dictation_lesson' );

		$lesson_id = absint( $atts['id'] );

		if ( ! $lesson_id ) {
			return '<p class="dictation-error">' . esc_html__( 'Please provide a valid lesson ID.', 'dictation-english' ) . '</p>';
		}

		$lesson = CPT::get_lesson( $lesson_id );

		if ( ! $lesson ) {
			return '<p class="dictation-error">' . esc_html__( 'Lesson not found.', 'dictation-english' ) . '</p>';
		}

		// Ensure assets are loaded.
		/** @var \DictationEnglish\PublicFacing\Frontend $frontend */
		$frontend = new \DictationEnglish\PublicFacing\Frontend(
			$this->settings,
			$this->db,
			\DictationEnglish\Plugin::get_instance()->stats
		);
		$frontend->enqueue_lesson_assets( $lesson_id );

		ob_start();
		require DICTATION_DIR . 'public/views/lesson.php';
		return ob_get_clean() ?: '';
	}

	// ── [dictation_list] ──────────────────────────────────────────────────────

	/**
	 * @param array<string,string>|string $atts
	 * @return string HTML output.
	 */
	public function render_list( array|string $atts ): string {
		$atts = shortcode_atts(
			[
				'category'   => '',
				'difficulty' => '',
				'per_page'   => (string) $this->settings->get( 'lessons_per_page', 12 ),
				'orderby'    => 'date',
				'order'      => 'DESC',
			],
			$atts,
			'dictation_list'
		);

		$query_args = [
			'posts_per_page' => min( 100, absint( $atts['per_page'] ) ),
			'orderby'        => sanitize_key( $atts['orderby'] ),
			'order'          => strtoupper( $atts['order'] ) === 'ASC' ? 'ASC' : 'DESC',
		];

		// Tax query.
		$tax_query = [];

		if ( $atts['category'] ) {
			$tax_query[] = [
				'taxonomy' => CPT::TAXONOMY_CAT,
				'field'    => 'slug',
				'terms'    => array_map( 'sanitize_text_field', explode( ',', $atts['category'] ) ),
			];
		}

		if ( $atts['difficulty'] ) {
			$tax_query[] = [
				'taxonomy' => CPT::TAXONOMY_DIFF,
				'field'    => 'slug',
				'terms'    => array_map( 'sanitize_text_field', explode( ',', $atts['difficulty'] ) ),
			];
		}

		if ( ! empty( $tax_query ) ) {
			$query_args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery
		}

		$lessons = CPT::query_lessons( $query_args );

		// Ensure base styles are loaded.
		wp_enqueue_style( 'dictation-public' );

		ob_start();
		require DICTATION_DIR . 'public/views/lesson-list.php';
		return ob_get_clean() ?: '';
	}
}
