<?php
/**
 * REST API — /wp-json/dictation/v1/
 *
 * Endpoints:
 *   POST  /attempt          — Submit a completed attempt
 *   POST  /play-count       — Increment lesson play count
 *   GET   /lesson/{id}      — Lesson data (transcript, audio URL, meta)
 *   GET   /stats/{user_id}  — User global stats (admin only or self)
 *
 * @package DictationEnglish
 */

namespace DictationEnglish;

defined( 'ABSPATH' ) || exit;

/**
 * Class RestAPI
 */
class RestAPI {

	const NAMESPACE = 'dictation/v1';

	public function __construct(
		private readonly Database   $db,
		private readonly Settings   $settings,
		private readonly Statistics $stats,
	) {}

	// ── Registration ──────────────────────────────────────────────────────────

	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_routes(): void {
		// Submit attempt.
		register_rest_route( self::NAMESPACE, '/attempt', [
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => [ $this, 'submit_attempt' ],
			'permission_callback' => [ $this, 'can_attempt' ],
			'args'                => $this->attempt_schema(),
		] );

		// Increment play count.
		register_rest_route( self::NAMESPACE, '/play-count', [
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => [ $this, 'increment_play_count' ],
			'permission_callback' => '__return_true',
			'args'                => [
				'lesson_id' => [
					'type'     => 'integer',
					'required' => true,
					'minimum'  => 1,
				],
			],
		] );

		// Get lesson data.
		register_rest_route( self::NAMESPACE, '/lesson/(?P<id>\d+)', [
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => [ $this, 'get_lesson' ],
			'permission_callback' => '__return_true',
			'args'                => [
				'id' => [
					'type'    => 'integer',
					'minimum' => 1,
				],
			],
		] );

		// User statistics (admin or self).
		register_rest_route( self::NAMESPACE, '/stats/(?P<user_id>\d+)', [
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => [ $this, 'get_user_stats' ],
			'permission_callback' => [ $this, 'can_read_stats' ],
			'args'                => [
				'user_id' => [
					'type'    => 'integer',
					'minimum' => 1,
				],
			],
		] );
	}

	// ── Permission callbacks ──────────────────────────────────────────────────

	/**
	 * Who may submit an attempt?
	 *
	 * @param \WP_REST_Request $request
	 */
	public function can_attempt( \WP_REST_Request $request ): bool|\WP_Error {
		// Logged-in users always allowed.
		if ( is_user_logged_in() ) {
			return true;
		}

		// Guests allowed only if the setting permits it.
		if ( $this->settings->allow_guests() ) {
			return true;
		}

		return new \WP_Error(
			'rest_forbidden',
			__( 'You must be logged in to submit attempts.', 'dictation-english' ),
			[ 'status' => 401 ]
		);
	}

	/**
	 * Who may read stats?
	 *
	 * @param \WP_REST_Request $request
	 */
	public function can_read_stats( \WP_REST_Request $request ): bool|\WP_Error {
		$user_id = (int) $request->get_param( 'user_id' );

		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}

		if ( is_user_logged_in() && get_current_user_id() === $user_id ) {
			return true;
		}

		return new \WP_Error(
			'rest_forbidden',
			__( 'You are not allowed to view these statistics.', 'dictation-english' ),
			[ 'status' => 403 ]
		);
	}

	// ── Endpoint handlers ─────────────────────────────────────────────────────

	/**
	 * POST /attempt
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function submit_attempt( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		if ( ! $this->settings->enable_statistics() ) {
			return rest_ensure_response( [ 'saved' => false, 'message' => 'Statistics disabled.' ] );
		}

		$lesson_id = (int) $request->get_param( 'lesson_id' );

		// Verify lesson exists.
		if ( ! get_post( $lesson_id ) || CPT::POST_TYPE !== get_post_type( $lesson_id ) ) {
			return new \WP_Error(
				'dictation_invalid_lesson',
				__( 'Invalid lesson.', 'dictation-english' ),
				[ 'status' => 404 ]
			);
		}

		$user_id     = get_current_user_id();
		$guest_token = $user_id ? '' : sanitize_text_field( (string) $request->get_param( 'guest_token' ) );

		// Enforce max attempts.
		$max = (int) $this->settings->get( 'max_attempts' );
		if ( $max > 0 && $user_id ) {
			$existing = $this->db->get_user_lesson_stats( $user_id, $lesson_id );
			if ( $existing && (int) $existing->attempts >= $max ) {
				return new \WP_Error(
					'dictation_max_attempts',
					__( 'Maximum attempts reached.', 'dictation-english' ),
					[ 'status' => 429 ]
				);
			}
		}

		// Collect word results.
		$word_results_raw = $request->get_param( 'word_results' ) ?? [];
		$word_results     = [];

		foreach ( (array) $word_results_raw as $wr ) {
			if ( ! is_array( $wr ) ) continue;
			$word_results[] = [
				'word'   => sanitize_text_field( (string) ( $wr['word']   ?? '' ) ),
				'status' => in_array( $wr['status'] ?? '', [ 'correct', 'wrong', 'missing', 'extra' ], true )
					? $wr['status']
					: 'wrong',
			];
		}

		$data = [
			'lesson_id'     => $lesson_id,
			'typed_text'    => sanitize_textarea_field( (string) $request->get_param( 'typed_text' ) ),
			'accuracy'      => min( 100, max( 0, (float) $request->get_param( 'accuracy' ) ) ),
			'correct_words' => absint( $request->get_param( 'correct_words' ) ),
			'wrong_words'   => absint( $request->get_param( 'wrong_words' ) ),
			'missing_words' => absint( $request->get_param( 'missing_words' ) ),
			'extra_words'   => absint( $request->get_param( 'extra_words' ) ),
			'total_words'   => absint( $request->get_param( 'total_words' ) ),
			'hints_used'    => absint( $request->get_param( 'hints_used' ) ),
			'duration_sec'  => absint( $request->get_param( 'duration_sec' ) ),
			'completed'     => (bool) $request->get_param( 'completed' ),
			'word_results'  => $word_results,
		];

		$attempt_id = $this->stats->record_attempt( $data, $user_id, $guest_token );

		if ( ! $attempt_id ) {
			return new \WP_Error(
				'dictation_save_failed',
				__( 'Could not save attempt.', 'dictation-english' ),
				[ 'status' => 500 ]
			);
		}

		// Fetch updated stats for the response.
		$updated_stats = $user_id ? $this->stats->get_user_lesson_stats( $user_id, $lesson_id ) : null;

		return rest_ensure_response( [
			'saved'      => true,
			'attempt_id' => $attempt_id,
			'stats'      => $updated_stats,
		] );
	}

	/**
	 * POST /play-count
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function increment_play_count( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$lesson_id = (int) $request->get_param( 'lesson_id' );

		if ( CPT::POST_TYPE !== get_post_type( $lesson_id ) ) {
			return new \WP_Error( 'dictation_invalid_lesson', 'Invalid lesson.', [ 'status' => 404 ] );
		}

		$count = (int) get_post_meta( $lesson_id, '_dictation_play_count', true );
		update_post_meta( $lesson_id, '_dictation_play_count', $count + 1 );

		return rest_ensure_response( [ 'play_count' => $count + 1 ] );
	}

	/**
	 * GET /lesson/{id}
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_lesson( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$lesson_id = (int) $request->get_param( 'id' );
		$lesson    = CPT::get_lesson( $lesson_id );

		if ( ! $lesson ) {
			return new \WP_Error( 'dictation_not_found', __( 'Lesson not found.', 'dictation-english' ), [ 'status' => 404 ] );
		}

		// Never expose the full transcript via public API (would defeat the exercise).
		// Only expose it to logged-in users who are actively on the lesson.
		$expose_transcript = is_user_logged_in();

		return rest_ensure_response( [
			'id'           => $lesson->id,
			'title'        => $lesson->title,
			'excerpt'      => $lesson->excerpt,
			'audio_url'    => $lesson->audio_url,
			'duration'     => $lesson->duration,
			'play_count'   => $lesson->play_count,
			'avg_accuracy' => $lesson->avg_accuracy,
			'permalink'    => $lesson->permalink,
			'thumbnail'    => $lesson->thumbnail,
			'categories'   => $lesson->categories,
			'difficulties' => $lesson->difficulties,
			'transcript'   => $expose_transcript ? $lesson->transcript : null,
		] );
	}

	/**
	 * GET /stats/{user_id}
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_user_stats( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$user_id = (int) $request->get_param( 'user_id' );
		$row     = $this->db->get_user_global_stats( $user_id );

		if ( ! $row ) {
			return rest_ensure_response( [] );
		}

		return rest_ensure_response( [
			'total_attempts' => (int)   $row->total_attempts,
			'best_score'     => (float) $row->best_score,
			'avg_score'      => round( (float) $row->avg_score, 2 ),
			'total_time_sec' => (int)   $row->total_time,
			'last_attempt'   => $row->last_attempt,
		] );
	}

	// ── Schema ────────────────────────────────────────────────────────────────

	/**
	 * REST arg schema for the attempt endpoint.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private function attempt_schema(): array {
		return [
			'lesson_id'     => [ 'type' => 'integer', 'required' => true, 'minimum' => 1 ],
			'typed_text'    => [ 'type' => 'string',  'required' => true ],
			'accuracy'      => [ 'type' => 'number',  'required' => true, 'minimum' => 0, 'maximum' => 100 ],
			'correct_words' => [ 'type' => 'integer', 'required' => true, 'minimum' => 0 ],
			'wrong_words'   => [ 'type' => 'integer', 'required' => true, 'minimum' => 0 ],
			'missing_words' => [ 'type' => 'integer', 'required' => true, 'minimum' => 0 ],
			'extra_words'   => [ 'type' => 'integer', 'required' => true, 'minimum' => 0 ],
			'total_words'   => [ 'type' => 'integer', 'required' => true, 'minimum' => 0 ],
			'hints_used'    => [ 'type' => 'integer', 'default'  => 0,    'minimum' => 0 ],
			'duration_sec'  => [ 'type' => 'integer', 'default'  => 0,    'minimum' => 0 ],
			'completed'     => [ 'type' => 'boolean', 'default'  => true ],
			'word_results'  => [ 'type' => 'array',   'default'  => [] ],
			'guest_token'   => [ 'type' => 'string',  'default'  => '',   'sanitize_callback' => 'sanitize_text_field' ],
		];
	}
}
