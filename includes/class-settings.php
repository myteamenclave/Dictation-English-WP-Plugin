<?php
/**
 * Settings manager — wraps the WordPress Settings API.
 *
 * All plugin options are stored under a single option key: dictation_settings.
 *
 * @package DictationEnglish
 */

namespace DictationEnglish;

defined( 'ABSPATH' ) || exit;

/**
 * Class Settings
 */
class Settings {

	const OPTION_KEY = 'dictation_settings';

	/** @var array<string,mixed> Cached option values. */
	private array $options = [];

	// ── Defaults ──────────────────────────────────────────────────────────────

	/**
	 * All settings with their defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return [
			// Comparison behaviour
			'case_sensitive'         => false,
			'ignore_punctuation'     => true,
			'ignore_capitalization'  => true,
			'ignore_extra_spaces'    => true,

			// Gameplay
			'allow_guests'           => true,
			'enable_hint'            => true,
			'hint_type'              => 'character', // 'character' | 'word'
			'hint_penalty'           => 5,           // % penalty per hint
			'enable_reveal'          => true,
			'reveal_penalty'         => 50,          // % penalty for full reveal
			'auto_replay'            => false,
			'max_attempts'           => 0,           // 0 = unlimited

			// Audio
			'default_speed'          => '1',         // string to match select value
			'volume'                 => 100,

			// Statistics
			'enable_statistics'      => true,
			'guest_stats_days'       => 30,          // days to keep guest data

			// UI
			'dark_mode'              => false,
			'lessons_per_page'       => 12,
		];
	}

	// ── Getters / Setters ─────────────────────────────────────────────────────

	/**
	 * Load options (once) and return the merged array.
	 *
	 * @return array<string,mixed>
	 */
	public function all(): array {
		if ( empty( $this->options ) ) {
			$saved         = get_option( self::OPTION_KEY, [] );
			$this->options = wp_parse_args( $saved, self::defaults() );
		}

		return $this->options;
	}

	/**
	 * Get a single setting value.
	 *
	 * @param string $key
	 * @param mixed  $fallback Returned when the key does not exist.
	 * @return mixed
	 */
	public function get( string $key, mixed $fallback = null ): mixed {
		$all = $this->all();

		return $all[ $key ] ?? $fallback;
	}

	/**
	 * Persist a full settings array (already sanitized).
	 *
	 * @param array<string,mixed> $data
	 */
	public function save( array $data ): void {
		$sanitized     = $this->sanitize( $data );
		$this->options = $sanitized;
		update_option( self::OPTION_KEY, $sanitized );
	}

	// ── Sanitization ──────────────────────────────────────────────────────────

	/**
	 * Sanitize raw POST data against known keys and types.
	 *
	 * @param array<string,mixed> $raw
	 * @return array<string,mixed>
	 */
	public function sanitize( array $raw ): array {
		$defaults = self::defaults();
		$clean    = [];

		// Boolean fields.
		$booleans = [
			'case_sensitive', 'ignore_punctuation', 'ignore_capitalization',
			'ignore_extra_spaces', 'allow_guests', 'enable_hint', 'enable_reveal',
			'auto_replay', 'enable_statistics', 'dark_mode',
		];

		foreach ( $booleans as $key ) {
			$clean[ $key ] = ! empty( $raw[ $key ] );
		}

		// Integer fields.
		$integers = [
			'hint_penalty'    => [ 0, 100 ],
			'reveal_penalty'  => [ 0, 100 ],
			'max_attempts'    => [ 0, 9999 ],
			'volume'          => [ 0, 100 ],
			'guest_stats_days'=> [ 1, 365 ],
			'lessons_per_page'=> [ 1, 100 ],
		];

		foreach ( $integers as $key => [ $min, $max ] ) {
			$val           = isset( $raw[ $key ] ) ? (int) $raw[ $key ] : $defaults[ $key ];
			$clean[ $key ] = max( $min, min( $max, $val ) );
		}

		// String enums.
		$clean['hint_type'] = in_array( $raw['hint_type'] ?? '', [ 'character', 'word' ], true )
			? $raw['hint_type']
			: $defaults['hint_type'];

		$valid_speeds = [ '0.5', '0.75', '1', '1.25', '1.5', '2' ];
		$clean['default_speed'] = in_array( $raw['default_speed'] ?? '', $valid_speeds, true )
			? $raw['default_speed']
			: $defaults['default_speed'];

		return $clean;
	}

	// ── Convenience helpers ───────────────────────────────────────────────────

	/** @return bool */
	public function case_sensitive(): bool {
		return (bool) $this->get( 'case_sensitive' );
	}

	/** @return bool */
	public function ignore_punctuation(): bool {
		return (bool) $this->get( 'ignore_punctuation' );
	}

	/** @return bool */
	public function ignore_capitalization(): bool {
		return (bool) $this->get( 'ignore_capitalization' );
	}

	/** @return bool */
	public function allow_guests(): bool {
		return (bool) $this->get( 'allow_guests' );
	}

	/** @return bool */
	public function enable_hint(): bool {
		return (bool) $this->get( 'enable_hint' );
	}

	/** @return bool */
	public function enable_reveal(): bool {
		return (bool) $this->get( 'enable_reveal' );
	}

	/** @return bool */
	public function enable_statistics(): bool {
		return (bool) $this->get( 'enable_statistics' );
	}

	/** @return string */
	public function default_speed(): string {
		return (string) $this->get( 'default_speed', '1' );
	}

	/**
	 * Return settings as a JSON-safe array for JS localisation.
	 *
	 * Only expose values the frontend needs (no server-only settings).
	 *
	 * @return array<string,mixed>
	 */
	public function for_js(): array {
		$all = $this->all();

		return [
			'caseSensitive'        => $all['case_sensitive'],
			'ignorePunctuation'    => $all['ignore_punctuation'],
			'ignoreCapitalization' => $all['ignore_capitalization'],
			'ignoreExtraSpaces'    => $all['ignore_extra_spaces'],
			'enableHint'           => $all['enable_hint'],
			'hintType'             => $all['hint_type'],
			'hintPenalty'          => $all['hint_penalty'],
			'enableReveal'         => $all['enable_reveal'],
			'revealPenalty'        => $all['reveal_penalty'],
			'autoReplay'           => $all['auto_replay'],
			'defaultSpeed'         => $all['default_speed'],
			'volume'               => $all['volume'],
			'maxAttempts'          => $all['max_attempts'],
			'darkMode'             => $all['dark_mode'],
		];
	}
}
