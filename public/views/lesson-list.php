<?php
/**
 * Frontend view: lesson list grid (used by [dictation_list] shortcode).
 *
 * Variables:
 * @var \WP_Post[] $lessons  Array of lesson posts.
 *
 * @package DictationEnglish
 */

defined( 'ABSPATH' ) || exit;

if ( empty( $lessons ) ) :
	if ( current_user_can( 'manage_options' ) ) :
		$import_url = wp_nonce_url(
			add_query_arg( 'action', 'dictation_import_demo', admin_url( 'admin-post.php' ) ),
			'dictation_import_demo'
		);
		?>
	<div class="dictation-no-lessons dictation-no-lessons--admin">
		<p><strong><?php esc_html_e( 'No lessons found.', 'dictation-english' ); ?></strong></p>
		<p><?php esc_html_e( 'The demo import may still be in progress. Reload this page in a moment, or click the button below to import 100 demo lessons now.', 'dictation-english' ); ?></p>
		<a href="<?php echo esc_url( $import_url ); ?>"
		   class="dictation-btn dictation-btn--primary"
		   onclick="return confirm('<?php echo esc_js( __( 'Import 100 demo lessons now?', 'dictation-english' ) ); ?>');">
			<?php esc_html_e( 'Import Demo Lessons', 'dictation-english' ); ?>
		</a>
		&nbsp;
		<button type="button"
				class="dictation-btn dictation-btn--secondary"
				onclick="location.reload();">
			<?php esc_html_e( 'Reload Page', 'dictation-english' ); ?>
		</button>
	</div>
	<?php else : ?>
	<p class="dictation-no-lessons">
		<?php esc_html_e( 'No lessons found.', 'dictation-english' ); ?>
	</p>
	<?php endif; ?>
<?php return; ?>
<?php endif; ?>

<div class="dictation-lesson-grid">
	<?php foreach ( $lessons as $post ) :
		$lesson = DictationEnglish\CPT::get_lesson( $post->ID );
		if ( ! $lesson ) continue;
		$difficulties = $lesson->difficulties ?? [];
		$categories   = $lesson->categories   ?? [];
		$duration_min = $lesson->duration ? ceil( $lesson->duration / 60 ) : null;
	?>
	<article class="dictation-lesson-card" data-lesson-id="<?php echo esc_attr( $lesson->id ); ?>">

		<a href="<?php echo esc_url( $lesson->permalink ); ?>" class="dictation-lesson-card__link" tabindex="-1" aria-hidden="true">
			<?php if ( $lesson->thumbnail ) : ?>
			<div class="dictation-lesson-card__thumb">
				<img src="<?php echo esc_url( $lesson->thumbnail ); ?>"
					 alt=""
					 loading="lazy">
			</div>
			<?php else : ?>
			<div class="dictation-lesson-card__thumb dictation-lesson-card__thumb--placeholder">
				<svg viewBox="0 0 48 48" aria-hidden="true" fill="currentColor"><path d="M24 4C13 4 4 13 4 24s9 20 20 20 20-9 20-20S35 4 24 4zm-4 28V16l12 8-12 8z"/></svg>
			</div>
			<?php endif; ?>
		</a>

		<div class="dictation-lesson-card__body">
			<h2 class="dictation-lesson-card__title">
				<a href="<?php echo esc_url( $lesson->permalink ); ?>">
					<?php echo esc_html( $lesson->title ); ?>
				</a>
			</h2>

			<?php if ( $lesson->excerpt ) : ?>
			<p class="dictation-lesson-card__excerpt">
				<?php echo esc_html( wp_trim_words( $lesson->excerpt, 18 ) ); ?>
			</p>
			<?php endif; ?>

			<!-- Taxonomy badges. -->
			<div class="dictation-lesson-card__meta">
				<?php foreach ( $difficulties as $term ) : ?>
				<span class="dictation-badge dictation-badge--difficulty">
					<?php echo esc_html( $term->name ); ?>
				</span>
				<?php endforeach; ?>

				<?php foreach ( $categories as $term ) : ?>
				<span class="dictation-badge dictation-badge--category">
					<?php echo esc_html( $term->name ); ?>
				</span>
				<?php endforeach; ?>

				<?php if ( $duration_min ) : ?>
				<span class="dictation-badge dictation-badge--duration">
					<?php
					printf(
						/* translators: %d: duration in minutes */
						esc_html( _n( '%d min', '%d mins', $duration_min, 'dictation-english' ) ),
						esc_html( number_format_i18n( $duration_min ) )
					);
					?>
				</span>
				<?php endif; ?>
			</div>

			<!-- Avg accuracy mini-bar. -->
			<?php if ( $lesson->avg_accuracy > 0 ) : ?>
			<div class="dictation-lesson-card__accuracy">
				<div class="dictation-mini-bar" title="<?php echo esc_attr( sprintf( __( 'Average accuracy: %.1f%%', 'dictation-english' ), $lesson->avg_accuracy ) ); ?>">
					<div class="dictation-mini-bar__fill" style="width:<?php echo esc_attr( min( 100, $lesson->avg_accuracy ) ); ?>%"></div>
				</div>
				<span class="dictation-mini-bar__label"><?php echo esc_html( number_format_i18n( $lesson->avg_accuracy, 1 ) ); ?>%</span>
			</div>
			<?php endif; ?>

			<a href="<?php echo esc_url( $lesson->permalink ); ?>" class="dictation-btn dictation-btn--primary dictation-lesson-card__cta">
				<?php esc_html_e( 'Start Lesson', 'dictation-english' ); ?>
			</a>
		</div><!-- .dictation-lesson-card__body -->

	</article>
	<?php endforeach; ?>
</div><!-- .dictation-lesson-grid -->
