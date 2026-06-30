<?php
/**
 * Admin view: Dashboard overview.
 *
 * @package DictationEnglish
 */

defined( 'ABSPATH' ) || exit;

use DictationEnglish\CPT;

// Quick stats.
$published = wp_count_posts( CPT::POST_TYPE );
$drafts    = $published->draft ?? 0;
$published = $published->publish ?? 0;
?>
<div class="wrap dictation-admin-wrap">
	<h1><?php esc_html_e( 'Dictation English — Dashboard', 'dictation-english' ); ?></h1>

	<div class="dictation-dashboard-cards">

		<div class="dictation-card">
			<span class="dictation-card-icon dashicons dashicons-book-alt"></span>
			<div class="dictation-card-body">
				<h2><?php echo esc_html( number_format_i18n( $published ) ); ?></h2>
				<p><?php esc_html_e( 'Published Lessons', 'dictation-english' ); ?></p>
			</div>
			<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . CPT::POST_TYPE . '&post_status=publish' ) ); ?>" class="dictation-card-link">
				<?php esc_html_e( 'View all', 'dictation-english' ); ?> &rarr;
			</a>
		</div>

		<div class="dictation-card">
			<span class="dictation-card-icon dashicons dashicons-edit"></span>
			<div class="dictation-card-body">
				<h2><?php echo esc_html( number_format_i18n( $drafts ) ); ?></h2>
				<p><?php esc_html_e( 'Draft Lessons', 'dictation-english' ); ?></p>
			</div>
			<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . CPT::POST_TYPE . '&post_status=draft' ) ); ?>" class="dictation-card-link">
				<?php esc_html_e( 'View drafts', 'dictation-english' ); ?> &rarr;
			</a>
		</div>

		<div class="dictation-card">
			<span class="dictation-card-icon dashicons dashicons-plus-alt"></span>
			<div class="dictation-card-body">
				<h2><?php esc_html_e( 'New Lesson', 'dictation-english' ); ?></h2>
				<p><?php esc_html_e( 'Start building a new lesson', 'dictation-english' ); ?></p>
			</div>
			<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . CPT::POST_TYPE ) ); ?>" class="dictation-card-link">
				<?php esc_html_e( 'Create', 'dictation-english' ); ?> &rarr;
			</a>
		</div>

		<div class="dictation-card">
			<span class="dictation-card-icon dashicons dashicons-admin-settings"></span>
			<div class="dictation-card-body">
				<h2><?php esc_html_e( 'Settings', 'dictation-english' ); ?></h2>
				<p><?php esc_html_e( 'Configure plugin behaviour', 'dictation-english' ); ?></p>
			</div>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=dictation-settings' ) ); ?>" class="dictation-card-link">
				<?php esc_html_e( 'Go to settings', 'dictation-english' ); ?> &rarr;
			</a>
		</div>

	</div><!-- .dictation-dashboard-cards -->

	<div class="dictation-shortcode-help">
		<h2><?php esc_html_e( 'Shortcode Usage', 'dictation-english' ); ?></h2>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Shortcode', 'dictation-english' ); ?></th>
					<th><?php esc_html_e( 'Description', 'dictation-english' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<tr>
					<td><code>[dictation_lesson id="123"]</code></td>
					<td><?php esc_html_e( 'Display a single lesson player by its post ID.', 'dictation-english' ); ?></td>
				</tr>
				<tr>
					<td><code>[dictation_list]</code></td>
					<td><?php esc_html_e( 'Display a grid of all published lessons.', 'dictation-english' ); ?></td>
				</tr>
				<tr>
					<td><code>[dictation_list category="beginner" per_page="6"]</code></td>
					<td><?php esc_html_e( 'Filter by category slug and limit items per page.', 'dictation-english' ); ?></td>
				</tr>
			</tbody>
		</table>
	</div>

	<!-- ── Demo Data Importer ────────────────────────────────────────────── -->
	<div class="dictation-import-wrap" style="margin-top:2rem;padding:1.25rem 1.5rem;background:#fff;border:1px solid #e2e4e7;border-radius:6px;">
		<h2 style="margin-top:0"><?php esc_html_e( 'Import Demo Lessons', 'dictation-english' ); ?></h2>
		<p>
			<?php
			printf(
				esc_html__( 'Import the %d bundled English conversation lessons (audio + transcripts) with one click. Already-imported lessons are skipped automatically.', 'dictation-english' ),
				100
			);
			?>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="dictation_import_demo">
			<?php wp_nonce_field( 'dictation_import_demo' ); ?>
			<input type="submit"
				   class="button button-primary button-hero"
				   value="<?php esc_attr_e( 'Import 100 Demo Lessons', 'dictation-english' ); ?>"
				   onclick="return confirm('<?php echo esc_js( __( 'This will create up to 100 lessons and copy 100 MP3 files into your Media Library. Continue?', 'dictation-english' ) ); ?>');">
		</form>
		<p style="color:#d63638;margin-top:.75rem;font-size:.875rem">
			<?php esc_html_e( 'This may take 30-60 seconds on first run. Do not navigate away until the page reloads.', 'dictation-english' ); ?>
		</p>
	</div>

</div>
