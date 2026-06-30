<?php
/**
 * Database layer — table creation and raw query helpers.
 *
 * Tables created (prefixed with $wpdb->prefix . 'dictation_'):
 *   - attempts      : every user attempt on a lesson
 *   - word_stats    : aggregated per-word accuracy
 *   - guest_progress: localStorage-style persistence for guests (server-side backup)
 *
 * @package DictationEnglish
 */

namespace DictationEnglish;

defined( 'ABSPATH' ) || exit;

/**
 * Class Database
 */
class Database {

	/** Database schema version stored in wp_options. */
	const SCHEMA_VERSION = 4;
	const OPTION_KEY     = 'dictation_db_version';

	// ── Table names ───────────────────────────────────────────────────────────

	public function attempts_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'dictation_attempts';
	}

	public function word_stats_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'dictation_word_stats';
	}

	public function guest_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'dictation_guest_progress';
	}

	// ── Installation ──────────────────────────────────────────────────────────

	/**
	 * Create (or upgrade) all plugin tables.
	 * Safe to call multiple times — uses dbDelta.
	 */
	public static function create_tables(): void {
		global $wpdb;

		$charset = $wpdb->get_charset_collate();

		$attempts_table    = $wpdb->prefix . 'dictation_attempts';
		$word_stats_table  = $wpdb->prefix . 'dictation_word_stats';
		$guest_table       = $wpdb->prefix . 'dictation_guest_progress';

		$sql = "
CREATE TABLE {$attempts_table} (
  id            BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  lesson_id     BIGINT(20) UNSIGNED NOT NULL,
  user_id       BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
  guest_token   VARCHAR(64)         NOT NULL DEFAULT '',
  typed_text    LONGTEXT            NOT NULL,
  accuracy      DECIMAL(5,2)        NOT NULL DEFAULT 0.00,
  correct_words SMALLINT UNSIGNED   NOT NULL DEFAULT 0,
  wrong_words   SMALLINT UNSIGNED   NOT NULL DEFAULT 0,
  missing_words SMALLINT UNSIGNED   NOT NULL DEFAULT 0,
  extra_words   SMALLINT UNSIGNED   NOT NULL DEFAULT 0,
  total_words   SMALLINT UNSIGNED   NOT NULL DEFAULT 0,
  hints_used    TINYINT UNSIGNED    NOT NULL DEFAULT 0,
  duration_sec  SMALLINT UNSIGNED   NOT NULL DEFAULT 0,
  completed     TINYINT(1)          NOT NULL DEFAULT 0,
  created_at    DATETIME            NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY lesson_id (lesson_id),
  KEY user_id   (user_id),
  KEY guest_token (guest_token)
) $charset;

CREATE TABLE {$word_stats_table} (
  id          BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  lesson_id   BIGINT(20) UNSIGNED NOT NULL,
  user_id     BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
  word        VARCHAR(255)        NOT NULL DEFAULT '',
  correct     INT UNSIGNED        NOT NULL DEFAULT 0,
  incorrect   INT UNSIGNED        NOT NULL DEFAULT 0,
  updated_at  DATETIME            NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY lesson_user_word (lesson_id, user_id, word(191))
) $charset;

CREATE TABLE {$guest_table} (
  id          BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  guest_token VARCHAR(64)         NOT NULL,
  lesson_id   BIGINT(20) UNSIGNED NOT NULL,
  best_score  DECIMAL(5,2)        NOT NULL DEFAULT 0.00,
  attempts    SMALLINT UNSIGNED   NOT NULL DEFAULT 0,
  last_typed  LONGTEXT,
  updated_at  DATETIME            NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY token_lesson (guest_token, lesson_id)
) $charset;
";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		update_option( self::OPTION_KEY, self::SCHEMA_VERSION );
	}

	/**
	 * Drop all plugin tables.  Called from uninstall.php.
	 */
	public static function drop_tables(): void {
		global $wpdb;

		$tables = [
			$wpdb->prefix . 'dictation_attempts',
			$wpdb->prefix . 'dictation_word_stats',
			$wpdb->prefix . 'dictation_guest_progress',
		];

		foreach ( $tables as $table ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );
		}

		delete_option( self::OPTION_KEY );
	}

	// ── Attempt helpers ───────────────────────────────────────────────────────

	/**
	 * Insert a new attempt row and return the new ID.
	 *
	 * @param array<string,mixed> $data Sanitized attempt data.
	 * @return int|false New row ID or false on failure.
	 */
	public function insert_attempt( array $data ): int|false {
		global $wpdb;

		$defaults = [
			'lesson_id'     => 0,
			'user_id'       => 0,
			'guest_token'   => '',
			'typed_text'    => '',
			'accuracy'      => 0.00,
			'correct_words' => 0,
			'wrong_words'   => 0,
			'missing_words' => 0,
			'extra_words'   => 0,
			'total_words'   => 0,
			'hints_used'    => 0,
			'duration_sec'  => 0,
			'completed'     => 0,
		];

		$row = wp_parse_args( $data, $defaults );

		$formats = [
			'%d', '%d', '%s', '%s',
			'%f', '%d', '%d', '%d', '%d', '%d',
			'%d', '%d', '%d',
		];

		$result = $wpdb->insert( $this->attempts_table(), $row, $formats );

		return $result ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Get all attempts for a user+lesson pair.
	 *
	 * @param int $lesson_id
	 * @param int $user_id   0 = guest (use token instead).
	 * @param string $guest_token
	 * @return array<int,object>
	 */
	public function get_attempts( int $lesson_id, int $user_id = 0, string $guest_token = '' ): array {
		global $wpdb;

		$table = $this->attempts_table();

		if ( $user_id > 0 ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM `{$table}` WHERE lesson_id = %d AND user_id = %d ORDER BY created_at DESC",
					$lesson_id,
					$user_id
				)
			) ?: [];
		}

		if ( $guest_token ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM `{$table}` WHERE lesson_id = %d AND guest_token = %s ORDER BY created_at DESC",
					$lesson_id,
					$guest_token
				)
			) ?: [];
		}

		return [];
	}

	/**
	 * Get aggregated statistics for a user across all lessons.
	 *
	 * @param int $user_id
	 * @return object|null
	 */
	public function get_user_global_stats( int $user_id ): ?object {
		global $wpdb;

		$table = $this->attempts_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					COUNT(*)           AS total_attempts,
					MAX(accuracy)      AS best_score,
					AVG(accuracy)      AS avg_score,
					SUM(duration_sec)  AS total_time,
					MAX(created_at)    AS last_attempt
				FROM `{$table}`
				WHERE user_id = %d",
				$user_id
			)
		);
	}

	/**
	 * Get per-lesson statistics for a user.
	 *
	 * @param int $user_id
	 * @param int $lesson_id
	 * @return object|null
	 */
	public function get_user_lesson_stats( int $user_id, int $lesson_id ): ?object {
		global $wpdb;

		$table = $this->attempts_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					COUNT(*)           AS attempts,
					MAX(accuracy)      AS best_score,
					AVG(accuracy)      AS avg_score,
					MIN(duration_sec)  AS best_time,
					MAX(created_at)    AS last_attempt
				FROM `{$table}`
				WHERE user_id = %d AND lesson_id = %d",
				$user_id,
				$lesson_id
			)
		);
	}

	/**
	 * Upsert word-level statistics.
	 *
	 * @param int    $lesson_id
	 * @param int    $user_id
	 * @param string $word
	 * @param bool   $correct
	 */
	public function record_word_stat( int $lesson_id, int $user_id, string $word, bool $correct ): void {
		global $wpdb;

		$table = $this->word_stats_table();
		$col   = $correct ? 'correct' : 'incorrect';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO `{$table}` (lesson_id, user_id, word, {$col})
				 VALUES (%d, %d, %s, 1)
				 ON DUPLICATE KEY UPDATE {$col} = {$col} + 1",
				$lesson_id,
				$user_id,
				mb_strtolower( $word )
			)
		);
	}

	/**
	 * Delete stale guest records older than 30 days.
	 */
	public function cleanup_old_guest_data(): void {
		global $wpdb;

		$table = $this->guest_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			"DELETE FROM `{$table}` WHERE updated_at < DATE_SUB(NOW(), INTERVAL 30 DAY)"
		);
	}

	/**
	 * Upsert guest progress.
	 *
	 * @param string $token
	 * @param int    $lesson_id
	 * @param float  $score
	 * @param string $typed_text
	 */
	public function upsert_guest_progress( string $token, int $lesson_id, float $score, string $typed_text ): void {
		global $wpdb;

		$table = $this->guest_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO `{$table}` (guest_token, lesson_id, best_score, attempts, last_typed)
				 VALUES (%s, %d, %f, 1, %s)
				 ON DUPLICATE KEY UPDATE
				   best_score = GREATEST(best_score, VALUES(best_score)),
				   attempts   = attempts + 1,
				   last_typed = VALUES(last_typed)",
				$token,
				$lesson_id,
				$score,
				$typed_text
			)
		);
	}
}
