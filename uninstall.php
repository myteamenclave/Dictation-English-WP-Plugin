<?php
/**
 * Plugin uninstall handler.
 *
 * Called automatically by WordPress when the user clicks "Delete" on the
 * Plugins screen.  Removes all plugin data from the database.
 *
 * IMPORTANT: This file is executed in isolation — the plugin is NOT loaded.
 * Guard against direct access and only use WordPress functions.
 *
 * @package DictationEnglish
 */

// Must be triggered by WordPress.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Only proceed if the user explicitly chose to delete all data.
// (You could wrap this in an option check, but for simplicity we always clean up.)

global $wpdb;

// ── Drop custom tables ────────────────────────────────────────────────────────

$tables = [
	$wpdb->prefix . 'dictation_attempts',
	$wpdb->prefix . 'dictation_word_stats',
	$wpdb->prefix . 'dictation_guest_progress',
];

foreach ( $tables as $table ) {
	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );
}

// ── Remove all plugin options ─────────────────────────────────────────────────

delete_option( 'dictation_settings' );
delete_option( 'dictation_db_version' );

// ── Remove all post meta for dictation lessons ────────────────────────────────

$meta_keys = [
	'_dictation_audio_id',
	'_dictation_transcript',
	'_dictation_duration',
	'_dictation_play_count',
	'_dictation_avg_accuracy',
];

foreach ( $meta_keys as $key ) {
	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	$wpdb->delete( $wpdb->postmeta, [ 'meta_key' => $key ], [ '%s' ] );
}

// ── Delete all dictation_lesson posts ─────────────────────────────────────────

$post_ids = $wpdb->get_col(
	"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'dictation_lesson'"
);

foreach ( $post_ids as $post_id ) {
	wp_delete_post( (int) $post_id, true );
}

// ── Remove scheduled events ───────────────────────────────────────────────────

wp_clear_scheduled_hook( 'dictation_daily_cleanup' );

// ── Flush rewrite rules ───────────────────────────────────────────────────────

flush_rewrite_rules();
