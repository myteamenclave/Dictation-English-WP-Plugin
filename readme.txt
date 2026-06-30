=== Dictation English ===
Contributors:       dictation-english-team
Tags:               dictation, english, learning, audio, esl
Requires at least:  6.0
Tested up to:       6.7
Requires PHP:       8.2
Stable tag:         1.0.0
License:            GPLv2 or later
License URI:        https://www.gnu.org/licenses/gpl-2.0.html

Improve your English listening skills by listening to audio and typing exactly what you hear.

== Description ==

**Dictation English** lets you embed fully-interactive English dictation lessons anywhere on your WordPress site — replicating the core experience of [DailyDictation.com](https://dailydictation.com/) inside your own installation.

= Key features =
* Custom Post Type for lessons with audio, transcript, difficulty, and categories
* HTML5 audio player with custom controls (play/pause, seek, volume, speed 0.5× – 2×)
* Keyboard shortcuts: Space (play/pause), ← (rewind 3 s), → (forward 3 s)
* Word-by-word diff engine using LCS + Levenshtein (correct / wrong / missing / extra)
* Hint system — reveal one character or one word at a time (configurable penalty)
* Reveal Answer — shows the full transcript with mistake highlights
* Detailed results: accuracy ring, stats grid, annotated transcript
* Statistics for logged-in users (stored in custom DB tables)
* LocalStorage fallback for guest users
* REST API (`/wp-json/dictation/v1/`) for headless use
* Shortcodes: `[dictation_lesson id="123"]` and `[dictation_list]`
* Admin settings page: comparison rules, hints, audio, access, statistics, UI
* Dark mode, mobile-responsive, translation-ready (i18n)
* Nonce verification, capability checks, prepared SQL, output escaping throughout

== Installation ==

1. Upload the `dictation-english` folder to `/wp-content/plugins/`.
2. Activate the plugin from the **Plugins** screen.
3. Go to **Dictation › Add New** to create your first lesson.
4. Add `[dictation_lesson id="POST_ID"]` to any page/post.
5. Configure behaviour under **Dictation › Settings**.

== Frequently Asked Questions ==

= Can guests use the plugin without logging in? =
Yes — enable *Allow Guests* in Settings. Progress is saved in the browser's LocalStorage.

= What audio formats are supported? =
MP3, WAV, OGG, and M4A. The plugin stores the WordPress Attachment ID, so audio is managed via the standard Media Library.

= How is accuracy calculated? =
Accuracy = (correct words / total transcript words) × 100, then reduced by hint and reveal penalties.

== Changelog ==

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.0 =
Initial release. No upgrade steps required.
