<?php
/**
 * Frontend controller — enqueues assets and renders the lesson template.
 *
 * @package DictationEnglish
 */

namespace DictationEnglish\PublicFacing;

defined( 'ABSPATH' ) || exit;

use DictationEnglish\CPT;
use DictationEnglish\Settings;
use DictationEnglish\Database;
use DictationEnglish\Statistics;

/**
 * Class Frontend
 */
class Frontend {

	public function __construct(
		private readonly Settings   $settings,
		private readonly Database   $db,
		private readonly Statistics $stats,
	) {}

	// ── Bootstrap ─────────────────────────────────────────────────────────────

	public function init(): void {
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_filter( 'body_class',         [ $this, 'body_classes' ] );
		add_filter( 'the_content',        [ $this, 'render_lesson_content' ] );
	}

	// ── Assets ────────────────────────────────────────────────────────────────

	/**
	 * Enqueue CSS and JS only when a dictation shortcode or CPT single is present.
	 */
	public function enqueue_assets(): void {
		// Always register so shortcode can call wp_enqueue_* at render time.
		wp_register_style(
			'dictation-public',
			DICTATION_URL . 'public/css/public.css',
			[],
			DICTATION_VERSION
		);

		wp_register_script(
			'dictation-audio-player',
			DICTATION_URL . 'public/js/audio-player.js',
			[],
			DICTATION_VERSION,
			true
		);

		wp_register_script(
			'dictation-engine',
			DICTATION_URL . 'public/js/dictation-engine.js',
			[ 'dictation-audio-player' ],
			DICTATION_VERSION,
			true
		);

		wp_register_script(
			'dictation-public',
			DICTATION_URL . 'public/js/public.js',
			[ 'dictation-engine' ],
			DICTATION_VERSION,
			true
		);

		// If we're on a single lesson page, enqueue immediately.
		if ( is_singular( CPT::POST_TYPE ) ) {
			$this->enqueue_lesson_assets( get_the_ID() );
		}
	}

	/**
	 * Enqueue all lesson assets and localise JS variables.
	 *
	 * @param int $lesson_id
	 */
	public function enqueue_lesson_assets( int $lesson_id ): void {
		if ( ! $lesson_id ) {
			return;
		}

		wp_enqueue_style( 'dictation-public' );
		wp_enqueue_script( 'dictation-audio-player' );
		wp_enqueue_script( 'dictation-engine' );
		wp_enqueue_script( 'dictation-public' );

		$lesson    = CPT::get_lesson( $lesson_id );
		$user_id   = get_current_user_id();
		$user_stats = null;

		if ( $user_id && $this->settings->enable_statistics() ) {
			$user_stats = $this->stats->get_user_lesson_stats( $user_id, $lesson_id );
		}

		wp_localize_script(
			'dictation-public',
			'dictationData',
			[
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'restUrl'    => rest_url( 'dictation/v1/' ),
				'nonce'      => wp_create_nonce( 'dictation_frontend_' . $lesson_id ),
				'restNonce'  => wp_create_nonce( 'wp_rest' ),
				'lessonId'   => $lesson_id,
				'transcript' => $lesson ? $lesson->transcript : '',
				'audioUrl'   => $lesson ? $lesson->audio_url  : '',
				'settings'   => $this->settings->for_js(),
				'userStats'  => $user_stats,
				'isLoggedIn' => (bool) $user_id,
				'strings'    => $this->js_strings(),
			]
		);

		// Add dark-mode class if needed.
		if ( $this->settings->get( 'dark_mode' ) ) {
			add_filter( 'body_class', static fn( $c ) => array_merge( $c, [ 'dictation-dark-mode' ] ) );
		}
	}

	/**
	 * Translatable strings exposed to JavaScript.
	 *
	 * @return array<string,string>
	 */
	private function js_strings(): array {
		return [
			'correct'        => __( 'Correct', 'dictation-english' ),
			'incorrect'      => __( 'Incorrect', 'dictation-english' ),
			'missing'        => __( 'Missing', 'dictation-english' ),
			'extra'          => __( 'Extra word', 'dictation-english' ),
			'accuracy'       => __( 'Accuracy', 'dictation-english' ),
			'correctWords'   => __( 'Correct words', 'dictation-english' ),
			'wrongWords'     => __( 'Wrong words', 'dictation-english' ),
			'missingWords'   => __( 'Missing words', 'dictation-english' ),
			'extraWords'     => __( 'Extra words', 'dictation-english' ),
			'mistakes'       => __( 'Mistakes', 'dictation-english' ),
			'charsTyped'     => __( 'Characters typed', 'dictation-english' ),
			'timeSpent'      => __( 'Time spent', 'dictation-english' ),
			'hintsUsed'      => __( 'Hints used', 'dictation-english' ),
			'checkAnswer'    => __( 'Check Answer', 'dictation-english' ),
			'revealAnswer'   => __( 'Reveal Answer', 'dictation-english' ),
			'hint'           => __( 'Hint', 'dictation-english' ),
			'restart'        => __( 'Restart', 'dictation-english' ),
			'play'           => __( 'Play', 'dictation-english' ),
			'pause'          => __( 'Pause', 'dictation-english' ),
			'replay'         => __( 'Replay', 'dictation-english' ),
			'noAudio'        => __( 'No audio file attached to this lesson.', 'dictation-english' ),
			'loginRequired'  => __( 'Please log in to save your progress.', 'dictation-english' ),
			'maxAttempts'    => __( 'You have reached the maximum number of attempts for this lesson.', 'dictation-english' ),
			'savedScore'     => __( 'Your score has been saved.', 'dictation-english' ),
			'confirmReveal'  => __( 'Revealing the answer will end this attempt. Continue?', 'dictation-english' ),
		];
	}

	// ── Body Classes ──────────────────────────────────────────────────────────

	/**
	 * @param string[] $classes
	 * @return string[]
	 */
	public function body_classes( array $classes ): array {
		if ( is_singular( CPT::POST_TYPE ) ) {
			$classes[] = 'dictation-lesson-single';
		}

		return $classes;
	}

	// ── Content injection ──────────────────────────────────────────────────────

	/**
	 * Replace the (empty) post content with the lesson player template
	 * when viewing a single dictation_lesson in the main query loop.
	 *
	 * @param string $content
	 * @return string
	 */
	public function render_lesson_content( string $content ): string {
		if ( ! is_singular( CPT::POST_TYPE ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		$lesson_id = (int) get_the_ID();
		$lesson    = CPT::get_lesson( $lesson_id );

		if ( ! $lesson ) {
			return $content;
		}

		$this->enqueue_lesson_assets( $lesson_id );

		ob_start();
		require DICTATION_DIR . 'public/views/lesson.php';
		return ob_get_clean() ?: $content;
	}
}
