<?php
/**
 * Admin view: Settings page.
 *
 * @package DictationEnglish
 */

defined( 'ABSPATH' ) || exit;

use DictationEnglish\Settings;

/** @var Settings $settings Injected by the Admin controller render_settings() */
$plugin    = DictationEnglish\Plugin::get_instance();
$settings  = $plugin->settings;
$all       = $settings->all();

$speed_options = [
	'0.5'  => '0.5×',
	'0.75' => '0.75×',
	'1'    => '1× (' . __( 'Normal', 'dictation-english' ) . ')',
	'1.25' => '1.25×',
	'1.5'  => '1.5×',
	'2'    => '2×',
];
?>
<div class="wrap dictation-admin-wrap">
	<h1><?php esc_html_e( 'Dictation English — Settings', 'dictation-english' ); ?></h1>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="dictation_save_settings">
		<?php wp_nonce_field( 'dictation_save_settings' ); ?>

		<!-- ── Comparison Options ─────────────────────────────────────── -->
		<h2 class="title"><?php esc_html_e( 'Answer Comparison', 'dictation-english' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Case Sensitive', 'dictation-english' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="case_sensitive" value="1" <?php checked( $all['case_sensitive'] ); ?>>
						<?php esc_html_e( 'Enable case-sensitive comparison (e.g. "Hello" ≠ "hello")', 'dictation-english' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Ignore Punctuation', 'dictation-english' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="ignore_punctuation" value="1" <?php checked( $all['ignore_punctuation'] ); ?>>
						<?php esc_html_e( 'Strip punctuation before comparing words', 'dictation-english' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Ignore Capitalisation', 'dictation-english' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="ignore_capitalization" value="1" <?php checked( $all['ignore_capitalization'] ); ?>>
						<?php esc_html_e( 'Treat upper- and lower-case letters as equal', 'dictation-english' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Ignore Extra Spaces', 'dictation-english' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="ignore_extra_spaces" value="1" <?php checked( $all['ignore_extra_spaces'] ); ?>>
						<?php esc_html_e( 'Collapse multiple spaces and trim leading/trailing whitespace', 'dictation-english' ); ?>
					</label>
				</td>
			</tr>
		</table>

		<!-- ── Hint & Reveal ─────────────────────────────────────────── -->
		<h2 class="title"><?php esc_html_e( 'Hint & Reveal', 'dictation-english' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Enable Hint', 'dictation-english' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="enable_hint" value="1" <?php checked( $all['enable_hint'] ); ?>>
						<?php esc_html_e( 'Show the Hint button on lesson pages', 'dictation-english' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Hint Type', 'dictation-english' ); ?></th>
				<td>
					<label>
						<input type="radio" name="hint_type" value="character" <?php checked( $all['hint_type'], 'character' ); ?>>
						<?php esc_html_e( 'Reveal one character', 'dictation-english' ); ?>
					</label>
					&nbsp;
					<label>
						<input type="radio" name="hint_type" value="word" <?php checked( $all['hint_type'], 'word' ); ?>>
						<?php esc_html_e( 'Reveal one word', 'dictation-english' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Hint Score Penalty (%)', 'dictation-english' ); ?></th>
				<td>
					<input type="number" name="hint_penalty" value="<?php echo esc_attr( $all['hint_penalty'] ); ?>" min="0" max="100" class="small-text">
					<p class="description"><?php esc_html_e( 'Percentage deducted from the final score per hint used.', 'dictation-english' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Enable Reveal Answer', 'dictation-english' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="enable_reveal" value="1" <?php checked( $all['enable_reveal'] ); ?>>
						<?php esc_html_e( 'Show the Reveal Answer button on lesson pages', 'dictation-english' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Reveal Score Penalty (%)', 'dictation-english' ); ?></th>
				<td>
					<input type="number" name="reveal_penalty" value="<?php echo esc_attr( $all['reveal_penalty'] ); ?>" min="0" max="100" class="small-text">
					<p class="description"><?php esc_html_e( 'Percentage deducted when the user reveals the full answer.', 'dictation-english' ); ?></p>
				</td>
			</tr>
		</table>

		<!-- ── Audio ─────────────────────────────────────────────────── -->
		<h2 class="title"><?php esc_html_e( 'Audio Player', 'dictation-english' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Default Playback Speed', 'dictation-english' ); ?></th>
				<td>
					<select name="default_speed">
						<?php foreach ( $speed_options as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $all['default_speed'], $value ); ?>>
							<?php echo esc_html( $label ); ?>
						</option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Auto Replay', 'dictation-english' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="auto_replay" value="1" <?php checked( $all['auto_replay'] ); ?>>
						<?php esc_html_e( 'Automatically replay audio when it ends', 'dictation-english' ); ?>
					</label>
				</td>
			</tr>
		</table>

		<!-- ── Access & Attempts ─────────────────────────────────────── -->
		<h2 class="title"><?php esc_html_e( 'Access & Attempts', 'dictation-english' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Allow Guests', 'dictation-english' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="allow_guests" value="1" <?php checked( $all['allow_guests'] ); ?>>
						<?php esc_html_e( 'Let non-logged-in users attempt lessons (progress saved in LocalStorage)', 'dictation-english' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Maximum Attempts', 'dictation-english' ); ?></th>
				<td>
					<input type="number" name="max_attempts" value="<?php echo esc_attr( $all['max_attempts'] ); ?>" min="0" max="9999" class="small-text">
					<p class="description"><?php esc_html_e( 'Set to 0 for unlimited attempts.', 'dictation-english' ); ?></p>
				</td>
			</tr>
		</table>

		<!-- ── Statistics ────────────────────────────────────────────── -->
		<h2 class="title"><?php esc_html_e( 'Statistics', 'dictation-english' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Enable Statistics', 'dictation-english' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="enable_statistics" value="1" <?php checked( $all['enable_statistics'] ); ?>>
						<?php esc_html_e( 'Record attempt data for logged-in users', 'dictation-english' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Guest Data Retention (days)', 'dictation-english' ); ?></th>
				<td>
					<input type="number" name="guest_stats_days" value="<?php echo esc_attr( $all['guest_stats_days'] ); ?>" min="1" max="365" class="small-text">
				</td>
			</tr>
		</table>

		<!-- ── UI ────────────────────────────────────────────────────── -->
		<h2 class="title"><?php esc_html_e( 'User Interface', 'dictation-english' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Dark Mode', 'dictation-english' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="dark_mode" value="1" <?php checked( $all['dark_mode'] ); ?>>
						<?php esc_html_e( 'Enable dark colour scheme for lesson pages', 'dictation-english' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Lessons Per Page', 'dictation-english' ); ?></th>
				<td>
					<input type="number" name="lessons_per_page" value="<?php echo esc_attr( $all['lessons_per_page'] ); ?>" min="1" max="100" class="small-text">
				</td>
			</tr>
		</table>

		<?php submit_button( __( 'Save Settings', 'dictation-english' ) ); ?>
	</form>
</div>
