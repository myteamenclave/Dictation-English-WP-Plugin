<?php
/**
 * Admin view: Statistics overview page.
 *
 * @package DictationEnglish
 */

defined( 'ABSPATH' ) || exit;

global $wpdb;

$plugin = DictationEnglish\Plugin::get_instance();
$db     = $plugin->db;

$attempts_table = $db->attempts_table();

// Top-level aggregates.
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$totals = $wpdb->get_row( "
	SELECT
		COUNT(*)            AS total_attempts,
		COUNT(DISTINCT user_id)  AS unique_users,
		COUNT(DISTINCT lesson_id) AS unique_lessons,
		AVG(accuracy)       AS avg_accuracy,
		SUM(duration_sec)   AS total_seconds
	FROM `{$attempts_table}`
	WHERE user_id > 0
" );

// Top 10 most attempted lessons.
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$top_lessons = $wpdb->get_results( "
	SELECT
		lesson_id,
		COUNT(*) AS attempts,
		AVG(accuracy) AS avg_acc
	FROM `{$attempts_table}`
	GROUP BY lesson_id
	ORDER BY attempts DESC
	LIMIT 10
" );

// Recent 20 attempts.
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$recent = $wpdb->get_results( "
	SELECT *
	FROM `{$attempts_table}`
	ORDER BY created_at DESC
	LIMIT 20
" );
?>
<div class="wrap dictation-admin-wrap">
	<h1><?php esc_html_e( 'Dictation English — Statistics', 'dictation-english' ); ?></h1>

	<!-- ── Global Totals ─────────────────────────────────────────────── -->
	<div class="dictation-dashboard-cards">
		<div class="dictation-card">
			<span class="dictation-card-icon dashicons dashicons-chart-bar"></span>
			<div class="dictation-card-body">
				<h2><?php echo esc_html( number_format_i18n( (int) $totals->total_attempts ) ); ?></h2>
				<p><?php esc_html_e( 'Total Attempts', 'dictation-english' ); ?></p>
			</div>
		</div>
		<div class="dictation-card">
			<span class="dictation-card-icon dashicons dashicons-groups"></span>
			<div class="dictation-card-body">
				<h2><?php echo esc_html( number_format_i18n( (int) $totals->unique_users ) ); ?></h2>
				<p><?php esc_html_e( 'Unique Users', 'dictation-english' ); ?></p>
			</div>
		</div>
		<div class="dictation-card">
			<span class="dictation-card-icon dashicons dashicons-microphone"></span>
			<div class="dictation-card-body">
				<h2><?php echo esc_html( number_format_i18n( (float) $totals->avg_accuracy, 1 ) ); ?>%</h2>
				<p><?php esc_html_e( 'Average Accuracy', 'dictation-english' ); ?></p>
			</div>
		</div>
	</div>

	<!-- ── Top Lessons ───────────────────────────────────────────────── -->
	<h2><?php esc_html_e( 'Most Attempted Lessons', 'dictation-english' ); ?></h2>
	<table class="widefat striped">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Lesson', 'dictation-english' ); ?></th>
				<th><?php esc_html_e( 'Attempts', 'dictation-english' ); ?></th>
				<th><?php esc_html_e( 'Avg. Accuracy', 'dictation-english' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( empty( $top_lessons ) ) : ?>
			<tr><td colspan="3"><?php esc_html_e( 'No data yet.', 'dictation-english' ); ?></td></tr>
			<?php else : ?>
			<?php foreach ( $top_lessons as $row ) : ?>
			<tr>
				<td>
					<a href="<?php echo esc_url( get_edit_post_link( (int) $row->lesson_id ) ); ?>">
						<?php echo esc_html( get_the_title( (int) $row->lesson_id ) ); ?>
					</a>
					<span class="description">(ID: <?php echo esc_html( $row->lesson_id ); ?>)</span>
				</td>
				<td><?php echo esc_html( number_format_i18n( (int) $row->attempts ) ); ?></td>
				<td><?php echo esc_html( number_format_i18n( (float) $row->avg_acc, 1 ) ); ?>%</td>
			</tr>
			<?php endforeach; ?>
			<?php endif; ?>
		</tbody>
	</table>

	<!-- ── Recent Attempts ───────────────────────────────────────────── -->
	<h2 style="margin-top:2em"><?php esc_html_e( 'Recent Attempts', 'dictation-english' ); ?></h2>
	<table class="widefat striped">
		<thead>
			<tr>
				<th><?php esc_html_e( 'User', 'dictation-english' ); ?></th>
				<th><?php esc_html_e( 'Lesson', 'dictation-english' ); ?></th>
				<th><?php esc_html_e( 'Accuracy', 'dictation-english' ); ?></th>
				<th><?php esc_html_e( 'Duration', 'dictation-english' ); ?></th>
				<th><?php esc_html_e( 'Date', 'dictation-english' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( empty( $recent ) ) : ?>
			<tr><td colspan="5"><?php esc_html_e( 'No attempts recorded yet.', 'dictation-english' ); ?></td></tr>
			<?php else : ?>
			<?php foreach ( $recent as $row ) : ?>
			<?php
				$user_id   = (int) $row->user_id;
				$user_info = $user_id ? get_userdata( $user_id ) : null;
				$user_name = $user_info ? esc_html( $user_info->display_name ) : esc_html__( 'Guest', 'dictation-english' );
			?>
			<tr>
				<td><?php echo $user_name; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
				<td><?php echo esc_html( get_the_title( (int) $row->lesson_id ) ); ?></td>
				<td><?php echo esc_html( number_format_i18n( (float) $row->accuracy, 1 ) ); ?>%</td>
				<td><?php echo esc_html( gmdate( 'i:s', (int) $row->duration_sec ) ); ?></td>
				<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $row->created_at ) ) ); ?></td>
			</tr>
			<?php endforeach; ?>
			<?php endif; ?>
		</tbody>
	</table>
</div>
