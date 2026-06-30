<?php
/**
 * Frontend view: single lesson player.
 *
 * Variables available in this scope (set by shortcode / CPT template):
 * @var object $lesson  Result of CPT::get_lesson()
 *
 * @package DictationEnglish
 */

defined( 'ABSPATH' ) || exit;

$lesson_id   = $lesson->id;
$has_audio   = ! empty( $lesson->audio_url );
$difficulties = $lesson->difficulties ?? [];
$categories   = $lesson->categories ?? [];
?>
<div id="dictation-app-<?php echo esc_attr( $lesson_id ); ?>"
	 class="dictation-app"
	 data-lesson-id="<?php echo esc_attr( $lesson_id ); ?>">

	<!-- ── Lesson Header ─────────────────────────────────────────────── -->
	<div class="dictation-header">
		<?php if ( $lesson->thumbnail ) : ?>
		<div class="dictation-thumbnail">
			<img src="<?php echo esc_url( $lesson->thumbnail ); ?>"
				 alt="<?php echo esc_attr( $lesson->title ); ?>"
				 loading="lazy">
		</div>
		<?php endif; ?>

		<div class="dictation-header-info">
			<h1 class="dictation-title"><?php echo esc_html( $lesson->title ); ?></h1>

			<?php if ( ! empty( $difficulties ) ) : ?>
			<div class="dictation-meta-terms">
				<?php foreach ( $difficulties as $term ) : ?>
				<span class="dictation-badge dictation-badge--difficulty">
					<?php echo esc_html( $term->name ); ?>
				</span>
				<?php endforeach; ?>
			</div>
			<?php endif; ?>

			<?php if ( ! empty( $categories ) ) : ?>
			<div class="dictation-meta-terms">
				<?php foreach ( $categories as $term ) : ?>
				<span class="dictation-badge dictation-badge--category">
					<?php echo esc_html( $term->name ); ?>
				</span>
				<?php endforeach; ?>
			</div>
			<?php endif; ?>
		</div>
	</div><!-- .dictation-header -->

	<?php if ( ! $has_audio ) : ?>
	<p class="dictation-notice dictation-notice--warning">
		<?php esc_html_e( 'No audio file is attached to this lesson yet.', 'dictation-english' ); ?>
	</p>
	<?php endif; ?>

	<!-- ── Audio Player ──────────────────────────────────────────────── -->
	<div class="dictation-player-section" <?php echo $has_audio ? '' : 'aria-hidden="true"'; ?>>

		<!-- Native audio element (hidden visually; JS controls it). -->
		<audio id="dictation-audio-<?php echo esc_attr( $lesson_id ); ?>"
			   class="dictation-native-audio"
			   preload="metadata"
			   <?php echo $lesson->audio_url ? 'src="' . esc_url( $lesson->audio_url ) . '"' : ''; ?>
			   aria-label="<?php esc_attr_e( 'Lesson audio', 'dictation-english' ); ?>">
		</audio>

		<!-- Custom player UI. -->
		<div class="dictation-player">

			<!-- Progress bar. -->
			<div class="dictation-progress-bar" role="slider"
				 aria-label="<?php esc_attr_e( 'Audio progress', 'dictation-english' ); ?>"
				 aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"
				 tabindex="0">
				<div class="dictation-progress-fill"></div>
				<div class="dictation-progress-thumb"></div>
			</div>

			<!-- Time display. -->
			<div class="dictation-time">
				<span class="dictation-time-current">0:00</span>
				<span class="dictation-time-separator"> / </span>
				<span class="dictation-time-total">0:00</span>
			</div>

			<!-- Playback controls. -->
			<div class="dictation-controls">

				<button type="button" class="dictation-btn dictation-btn--icon dictation-rewind"
						aria-label="<?php esc_attr_e( 'Rewind 3 seconds', 'dictation-english' ); ?>"
						title="<?php esc_attr_e( 'Rewind 3 s (←)', 'dictation-english' ); ?>">
					<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12.5 3A9 9 0 1 0 21 12h-2a7 7 0 1 1-6.5-7v3l5-4-5-4v3A9 9 0 0 0 12.5 3z"/><text x="6" y="15" font-size="7" fill="currentColor">3</text></svg>
				</button>

				<button type="button" class="dictation-btn dictation-btn--play dictation-play-pause"
						aria-label="<?php esc_attr_e( 'Play / Pause (Space)', 'dictation-english' ); ?>"
						title="<?php esc_attr_e( 'Play / Pause (Space)', 'dictation-english' ); ?>">
					<svg class="dictation-icon-play"  viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg>
					<svg class="dictation-icon-pause" viewBox="0 0 24 24" aria-hidden="true" style="display:none"><path d="M6 19h4V5H6v14zm8-14v14h4V5h-4z"/></svg>
				</button>

				<button type="button" class="dictation-btn dictation-btn--icon dictation-forward"
						aria-label="<?php esc_attr_e( 'Forward 3 seconds', 'dictation-english' ); ?>"
						title="<?php esc_attr_e( 'Forward 3 s (→)', 'dictation-english' ); ?>">
					<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M11.5 3v3A9 9 0 1 1 3 12H1a11 11 0 1 0 7.5-10.4V3l-5 4 5 4V8A7 7 0 1 0 13.5 6V3z"/><text x="9" y="15" font-size="7" fill="currentColor">3</text></svg>
				</button>

				<!-- Speed selector. -->
				<div class="dictation-speed-wrap">
					<label for="dictation-speed-<?php echo esc_attr( $lesson_id ); ?>"
						   class="screen-reader-text">
						<?php esc_html_e( 'Playback speed', 'dictation-english' ); ?>
					</label>
					<select id="dictation-speed-<?php echo esc_attr( $lesson_id ); ?>"
							class="dictation-speed-select"
							aria-label="<?php esc_attr_e( 'Playback speed', 'dictation-english' ); ?>">
						<?php
						foreach ( [ '0.5', '0.75', '1', '1.25', '1.5', '2' ] as $speed ) :
							$selected = selected(
								DictationEnglish\Plugin::get_instance()->settings->default_speed(),
								$speed,
								false
							);
						?>
						<option value="<?php echo esc_attr( $speed ); ?>" <?php echo $selected; ?>>
							<?php echo esc_html( $speed ); ?>×
						</option>
						<?php endforeach; ?>
					</select>
				</div>

				<!-- Volume. -->
				<div class="dictation-volume-wrap">
					<button type="button" class="dictation-btn dictation-btn--icon dictation-mute"
							aria-label="<?php esc_attr_e( 'Mute', 'dictation-english' ); ?>">
						<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 9v6h4l5 5V4L7 9H3zm13.5 3A4.5 4.5 0 0 0 14 7.97v8.05c1.48-.73 2.5-2.25 2.5-4.02zM14 3.23v2.06c2.89.86 5 3.54 5 6.71s-2.11 5.85-5 6.71v2.06c4.01-.91 7-4.49 7-8.77s-2.99-7.86-7-8.77z"/></svg>
					</button>
					<input type="range"
						   class="dictation-volume-slider"
						   min="0" max="100"
						   value="<?php echo esc_attr( DictationEnglish\Plugin::get_instance()->settings->get( 'volume', 100 ) ); ?>"
						   aria-label="<?php esc_attr_e( 'Volume', 'dictation-english' ); ?>">
				</div>

			</div><!-- .dictation-controls -->
		</div><!-- .dictation-player -->
	</div><!-- .dictation-player-section -->

	<!-- ── Dictation Workspace ───────────────────────────────────────── -->
	<div class="dictation-workspace">

		<!-- Timer and attempt counter. -->
		<div class="dictation-stats-bar">
			<div class="dictation-timer" aria-live="off">
				<span class="dictation-timer-icon" aria-hidden="true">⏱</span>
				<span class="dictation-timer-display">0:00</span>
			</div>
			<div class="dictation-attempt-count">
				<?php esc_html_e( 'Attempt:', 'dictation-english' ); ?>
				<span class="dictation-attempt-number">1</span>
			</div>
		</div>

		<!-- Typing area. -->
		<div class="dictation-typing-wrap">
			<textarea
				id="dictation-textarea-<?php echo esc_attr( $lesson_id ); ?>"
				class="dictation-textarea"
				placeholder="<?php esc_attr_e( 'Listen to the audio, then type what you hear here…', 'dictation-english' ); ?>"
				aria-label="<?php esc_attr_e( 'Type what you hear', 'dictation-english' ); ?>"
				autocomplete="off"
				autocorrect="off"
				autocapitalize="off"
				spellcheck="false"
				rows="5"
			></textarea>

			<!-- Real-time character count. -->
			<p class="dictation-char-count">
				<span class="dictation-char-current">0</span>
				<?php esc_html_e( 'characters', 'dictation-english' ); ?>
			</p>
		</div>

		<!-- Action buttons. -->
		<div class="dictation-actions">
			<button type="button" class="dictation-btn dictation-btn--primary dictation-check-btn">
				<?php esc_html_e( 'Check Answer', 'dictation-english' ); ?>
			</button>

			<?php if ( DictationEnglish\Plugin::get_instance()->settings->enable_hint() ) : ?>
			<button type="button" class="dictation-btn dictation-btn--secondary dictation-hint-btn">
				<?php esc_html_e( 'Hint', 'dictation-english' ); ?>
			</button>
			<?php endif; ?>

			<?php if ( DictationEnglish\Plugin::get_instance()->settings->enable_reveal() ) : ?>
			<button type="button" class="dictation-btn dictation-btn--ghost dictation-reveal-btn">
				<?php esc_html_e( 'Reveal Answer', 'dictation-english' ); ?>
			</button>
			<?php endif; ?>

			<button type="button" class="dictation-btn dictation-btn--ghost dictation-restart-btn">
				<?php esc_html_e( 'Restart', 'dictation-english' ); ?>
			</button>
		</div>

		<!-- Results panel (shown after Check Answer). -->
		<div class="dictation-results" aria-live="polite" hidden>

			<!-- Accuracy ring. -->
			<div class="dictation-accuracy-ring">
				<svg viewBox="0 0 120 120" class="dictation-ring-svg" aria-hidden="true">
					<circle class="dictation-ring-bg" cx="60" cy="60" r="54" fill="none" stroke-width="12"/>
					<circle class="dictation-ring-fill" cx="60" cy="60" r="54" fill="none" stroke-width="12"
							stroke-dasharray="339.29" stroke-dashoffset="339.29"
							transform="rotate(-90 60 60)"/>
				</svg>
				<div class="dictation-ring-label">
					<span class="dictation-ring-pct">0%</span>
					<span class="dictation-ring-text"><?php esc_html_e( 'Accuracy', 'dictation-english' ); ?></span>
				</div>
			</div>

			<!-- Stat grid. -->
			<div class="dictation-result-grid">
				<div class="dictation-result-item dictation-result-item--correct">
					<span class="dictation-result-value">0</span>
					<span class="dictation-result-label"><?php esc_html_e( 'Correct', 'dictation-english' ); ?></span>
				</div>
				<div class="dictation-result-item dictation-result-item--wrong">
					<span class="dictation-result-value">0</span>
					<span class="dictation-result-label"><?php esc_html_e( 'Wrong', 'dictation-english' ); ?></span>
				</div>
				<div class="dictation-result-item dictation-result-item--missing">
					<span class="dictation-result-value">0</span>
					<span class="dictation-result-label"><?php esc_html_e( 'Missing', 'dictation-english' ); ?></span>
				</div>
				<div class="dictation-result-item dictation-result-item--extra">
					<span class="dictation-result-value">0</span>
					<span class="dictation-result-label"><?php esc_html_e( 'Extra', 'dictation-english' ); ?></span>
				</div>
				<div class="dictation-result-item">
					<span class="dictation-result-value">0</span>
					<span class="dictation-result-label"><?php esc_html_e( 'Hints used', 'dictation-english' ); ?></span>
				</div>
				<div class="dictation-result-item">
					<span class="dictation-result-value">0:00</span>
					<span class="dictation-result-label"><?php esc_html_e( 'Time', 'dictation-english' ); ?></span>
				</div>
			</div>

			<!-- Word-level diff output. -->
			<div class="dictation-diff-output" aria-label="<?php esc_attr_e( 'Annotated transcript', 'dictation-english' ); ?>"></div>

		</div><!-- .dictation-results -->

		<!-- Previous best (for logged-in users). -->
		<?php if ( get_current_user_id() ) : ?>
		<div class="dictation-personal-stats" aria-live="polite"></div>
		<?php endif; ?>

	</div><!-- .dictation-workspace -->

</div><!-- .dictation-app -->
