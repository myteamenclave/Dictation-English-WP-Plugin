<?php
/**
 * Statistics subsystem.
 *
 * Records attempt data for logged-in users and guest tokens,
 * recalculates cached averages on the lesson post.
 *
 * @package DictationEnglish
 */

namespace DictationEnglish;

defined( 'ABSPATH' ) || exit;

/**
 * Class Statistics
 */
class Statistics {

	public function __construct( private readonly Database $db ) {}

	// ── Recording ─────────────────────────────────────────────────────────────

	/**
	 * Record a completed attempt and update lesson caches.
	 *
	 * @param array{
	 *   lesson_id: int,
	 *   typed_text: string,
	 *   accuracy: float,
	 *   correct_words: int,
	 *   wrong_words: int,
	 *   missing_words: int,
	 *   extra_words: int,
	 *   total_words: int,
	 *   hints_used: int,
	 *   duration_sec: int,
	 *   completed: bool,
	 *   word_results?: array<array{word:string,status:string}>
	 * } $data
	 * @param int    $user_id      0 for guests.
	 * @param string $guest_token  Used only when user_id === 0.
	 * @return int|false  Inserted attempt ID.
	 */
	public function record_attempt( array $data, int $user_id = 0, string $guest_token = '' ): int|false {
		$lesson_id = (int) ( $data['lesson_id'] ?? 0 );

		if ( ! $lesson_id ) {
			return false;
		}

		// Build the row.
		$row = [
			'lesson_id'     => $lesson_id,
			'user_id'       => $user_id,
			'guest_token'   => $user_id ? '' : sanitize_text_field( $guest_token ),
			'typed_text'    => wp_kses_post( $data['typed_text'] ?? '' ),
			'accuracy'      => round( (float) ( $data['accuracy'] ?? 0 ), 2 ),
			'correct_words' => absint( $data['correct_words'] ?? 0 ),
			'wrong_words'   => absint( $data['wrong_words']   ?? 0 ),
			'missing_words' => absint( $data['missing_words'] ?? 0 ),
			'extra_words'   => absint( $data['extra_words']   ?? 0 ),
			'total_words'   => absint( $data['total_words']   ?? 0 ),
			'hints_used'    => absint( $data['hints_used']    ?? 0 ),
			'duration_sec'  => absint( $data['duration_sec']  ?? 0 ),
			'completed'     => (int) ! empty( $data['completed'] ),
		];

		$attempt_id = $this->db->insert_attempt( $row );

		if ( ! $attempt_id ) {
			return false;
		}

		// Per-word stats for logged-in users.
		if ( $user_id > 0 && ! empty( $data['word_results'] ) ) {
			foreach ( $data['word_results'] as $word_result ) {
				$this->db->record_word_stat(
					$lesson_id,
					$user_id,
					(string) ( $word_result['word'] ?? '' ),
					( $word_result['status'] ?? '' ) === 'correct'
				);
			}
		}

		// Guest progress upsert.
		if ( ! $user_id && $guest_token ) {
			$this->db->upsert_guest_progress(
				$guest_token,
				$lesson_id,
				$row['accuracy'],
				$row['typed_text']
			);
		}

		// Update lesson-level caches asynchronously (in-process is fine here).
		$this->update_lesson_caches( $lesson_id );

		return $attempt_id;
	}

	// ── Cached aggregates ─────────────────────────────────────────────────────

	/**
	 * Recalculate and persist the lesson's average accuracy.
	 *
	 * @param int $lesson_id
	 */
	public function update_lesson_caches( int $lesson_id ): void {
		global $wpdb;

		$table = $this->db->attempts_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$avg = (float) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT AVG(accuracy) FROM `{$table}` WHERE lesson_id = %d AND user_id > 0",
				$lesson_id
			)
		);

		update_post_meta( $lesson_id, '_dictation_avg_accuracy', round( $avg, 2 ) );
	}

	// ── Retrieval ─────────────────────────────────────────────────────────────

	/**
	 * Get per-lesson statistics for a user, formatted for the frontend.
	 *
	 * @param int    $user_id
	 * @param int    $lesson_id
	 * @return array<string,mixed>|null
	 */
	public function get_user_lesson_stats( int $user_id, int $lesson_id ): ?array {
		$row = $this->db->get_user_lesson_stats( $user_id, $lesson_id );

		if ( ! $row ) {
			return null;
		}

		return [
			'attempts'    => (int) $row->attempts,
			'best_score'  => round( (float) $row->best_score, 1 ),
			'avg_score'   => round( (float) $row->avg_score, 1 ),
			'best_time'   => (int) $row->best_time,
			'last_attempt'=> $row->last_attempt,
		];
	}

	/**
	 * Get recent attempts for display in the user profile / lesson history.
	 *
	 * @param int $user_id
	 * @param int $lesson_id
	 * @return object[]
	 */
	public function get_recent_attempts( int $user_id, int $lesson_id ): array {
		return $this->db->get_attempts( $lesson_id, $user_id );
	}

	// ── Cleanup ───────────────────────────────────────────────────────────────

	/**
	 * Remove stale guest data.  Hooked to a daily cron event.
	 */
	public function cleanup_guest_data(): void {
		$this->db->cleanup_old_guest_data();
	}
}
