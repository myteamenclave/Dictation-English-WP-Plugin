/**
 * Dictation English — Admin JavaScript
 *
 * Handles:
 *  - Audio media uploader (WP Media Library integration)
 *  - Remove audio button
 *  - Live character counter for transcript textarea
 *
 * @package DictationEnglish
 */

/* global dictationAdmin, wp */

( function ( $, config ) {
	'use strict';

	if ( typeof config === 'undefined' ) return;

	// ── Audio uploader ────────────────────────────────────────────────────────

	let mediaFrame;

	$( '#dictation-upload-audio' ).on( 'click', function ( e ) {
		e.preventDefault();

		// Reuse frame if already created.
		if ( mediaFrame ) {
			mediaFrame.open();
			return;
		}

		mediaFrame = wp.media( {
			title   : config.strings.selectAudio,
			button  : { text: config.strings.useAudio },
			library : { type: [ 'audio/mpeg', 'audio/wav', 'audio/ogg', 'audio/mp4', 'audio/x-m4a' ] },
			multiple: false,
		} );

		mediaFrame.on( 'select', function () {
			const attachment = mediaFrame.state().get( 'selection' ).first().toJSON();

			$( '#dictation_audio_id' ).val( attachment.id );
			$( '#dictation-audio-player' ).attr( 'src', attachment.url );
			$( '#dictation-audio-filename' ).text( attachment.filename );
			$( '#dictation-audio-mime' ).text( attachment.mime );
			$( '#dictation-audio-preview' ).removeClass( 'hidden' );

			// Swap button label.
			$( '#dictation-upload-audio' ).text( 'Replace Audio' );

			// Show remove button if not yet visible.
			if ( ! $( '#dictation-remove-audio' ).length ) {
				$( '#dictation-upload-audio' ).after(
					$( '<button>', {
						type : 'button',
						id   : 'dictation-remove-audio',
						class: 'button button-secondary',
						text : config.strings.removeAudio,
					} )
				);
				bindRemoveButton();
			}
		} );

		mediaFrame.open();
	} );

	function bindRemoveButton() {
		$( document ).on( 'click', '#dictation-remove-audio', function ( e ) {
			e.preventDefault();
			$( '#dictation_audio_id' ).val( '' );
			$( '#dictation-audio-preview' ).addClass( 'hidden' );
			$( '#dictation-audio-player' ).attr( 'src', '' );
			$( '#dictation-remove-audio' ).remove();
			$( '#dictation-upload-audio' ).text( 'Upload / Select Audio' );
		} );
	}

	bindRemoveButton();

	// ── Transcript character counter ──────────────────────────────────────────

	const $transcript   = $( '#dictation_transcript' );
	const $description  = $transcript.siblings( '.description' );

	if ( $transcript.length ) {
		function updateCharCount() {
			const count = $transcript.val().length;
			$description.text( 'Characters: ' + count.toLocaleString() );
		}

		$transcript.on( 'input', updateCharCount );
		updateCharCount();
	}

} )( jQuery, window.dictationAdmin );
