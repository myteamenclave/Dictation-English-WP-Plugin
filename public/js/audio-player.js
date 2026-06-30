/**
 * DictationAudioPlayer
 *
 * Wraps the native HTML5 <audio> element with:
 * - Play / Pause / Stop / Replay
 * - Seek (click + drag on progress bar)
 * - Volume + Mute toggle
 * - Playback speed (0.5× – 2×)
 * - Keyboard shortcuts (Space, ←, →)
 * - Auto-replay option
 * - Custom events dispatched on the app root element
 *
 * Usage:
 *   const player = new DictationAudioPlayer(appEl, settings);
 *   player.init();
 *
 * @module DictationAudioPlayer
 */

/* global dictationData */

( function () {
	'use strict';

	/**
	 * Format seconds → "m:ss"
	 * @param {number} sec
	 * @returns {string}
	 */
	function fmtTime( sec ) {
		if ( ! isFinite( sec ) || sec < 0 ) return '0:00';
		const m = Math.floor( sec / 60 );
		const s = Math.floor( sec % 60 );
		return `${ m }:${ s.toString().padStart( 2, '0' ) }`;
	}

	/**
	 * @class DictationAudioPlayer
	 */
	class DictationAudioPlayer {

		/**
		 * @param {HTMLElement} appEl   The .dictation-app wrapper element.
		 * @param {object}      settings Plugin settings from wp_localize_script.
		 */
		constructor( appEl, settings ) {
			this.app      = appEl;
			this.settings = settings || {};
			this.audio    = appEl.querySelector( '.dictation-native-audio' );
			this._seekDragging = false;
		}

		// ── Initialise ────────────────────────────────────────────────────────

		init() {
			if ( ! this.audio ) return;

			this._cacheEls();
			this._bindAudioEvents();
			this._bindControlEvents();
			this._bindKeyboard();
			this._applySettings();
		}

		_cacheEls() {
			const $ = ( sel ) => this.app.querySelector( sel );

			this.btnPlayPause   = $( '.dictation-play-pause' );
			this.iconPlay       = $( '.dictation-icon-play' );
			this.iconPause      = $( '.dictation-icon-pause' );
			this.btnRewind      = $( '.dictation-rewind' );
			this.btnForward     = $( '.dictation-forward' );
			this.speedSelect    = $( '.dictation-speed-select' );
			this.btnMute        = $( '.dictation-mute' );
			this.volumeSlider   = $( '.dictation-volume-slider' );
			this.progressBar    = $( '.dictation-progress-bar' );
			this.progressFill   = $( '.dictation-progress-fill' );
			this.progressThumb  = $( '.dictation-progress-thumb' );
			this.timeCurrent    = $( '.dictation-time-current' );
			this.timeTotal      = $( '.dictation-time-total' );
		}

		// ── Audio events ──────────────────────────────────────────────────────

		_bindAudioEvents() {
			const a = this.audio;

			a.addEventListener( 'loadedmetadata', () => {
				this.timeTotal.textContent = fmtTime( a.duration );
			} );

			a.addEventListener( 'timeupdate', () => {
				if ( this._seekDragging ) return;
				this._updateProgress();
			} );

			a.addEventListener( 'play', () => this._setPlayState( true ) );
			a.addEventListener( 'pause', () => this._setPlayState( false ) );
			a.addEventListener( 'ended', () => {
				this._setPlayState( false );
				if ( this.settings.autoReplay ) {
					a.currentTime = 0;
					a.play().catch( () => {} );
				}
				this._dispatch( 'dictation:audioEnded' );
			} );

			a.addEventListener( 'error', ( e ) => {
				console.warn( '[DictationPlayer] Audio error:', e );
				this._dispatch( 'dictation:audioError' );
			} );

			// Expose play-count tracking.
			a.addEventListener( 'play', () => this._dispatch( 'dictation:audioPlay' ) );
		}

		// ── Control events ────────────────────────────────────────────────────

		_bindControlEvents() {
			// Play / Pause.
			this.btnPlayPause?.addEventListener( 'click', () => this.togglePlay() );

			// Rewind / Forward.
			this.btnRewind?.addEventListener( 'click', () => this.seek( -3 ) );
			this.btnForward?.addEventListener( 'click', () => this.seek( 3 ) );

			// Speed.
			this.speedSelect?.addEventListener( 'change', ( e ) => {
				this.audio.playbackRate = parseFloat( e.target.value );
			} );

			// Mute toggle.
			this.btnMute?.addEventListener( 'click', () => this.toggleMute() );

			// Volume slider.
			this.volumeSlider?.addEventListener( 'input', ( e ) => {
				this.audio.volume = parseInt( e.target.value, 10 ) / 100;
				if ( this.audio.muted && this.audio.volume > 0 ) {
					this.audio.muted = false;
					this._updateMuteIcon();
				}
			} );

			// Progress bar — mouse.
			if ( this.progressBar ) {
				this.progressBar.addEventListener( 'mousedown', ( e ) => this._seekStart( e ) );
				this.progressBar.addEventListener( 'touchstart', ( e ) => this._seekStart( e ), { passive: true } );
				this.progressBar.addEventListener( 'click', ( e ) => this._seekTo( e ) );

				// Keyboard seek on progress bar.
				this.progressBar.addEventListener( 'keydown', ( e ) => {
					if ( e.key === 'ArrowLeft'  ) { e.preventDefault(); this.seek( -3 ); }
					if ( e.key === 'ArrowRight' ) { e.preventDefault(); this.seek(  3 ); }
				} );
			}

			document.addEventListener( 'mousemove', ( e ) => this._seekMove( e ) );
			document.addEventListener( 'mouseup',   ()  => this._seekEnd() );
			document.addEventListener( 'touchmove', ( e ) => this._seekMove( e ), { passive: true } );
			document.addEventListener( 'touchend',  ()  => this._seekEnd() );
		}

		// ── Keyboard shortcuts ────────────────────────────────────────────────

		_bindKeyboard() {
			// Only when focus is inside the dictation app or on document.
			document.addEventListener( 'keydown', ( e ) => {
				// Ignore when user is typing in the textarea.
				if (
					e.target.tagName === 'TEXTAREA' ||
					e.target.tagName === 'INPUT'    ||
					e.target.isContentEditable
				) {
					return;
				}

				switch ( e.key ) {
					case ' ':
						e.preventDefault();
						this.togglePlay();
						break;
					case 'ArrowLeft':
						e.preventDefault();
						this.seek( -3 );
						break;
					case 'ArrowRight':
						e.preventDefault();
						this.seek( 3 );
						break;
				}
			} );
		}

		// ── Settings application ──────────────────────────────────────────────

		_applySettings() {
			const s = this.settings;

			if ( s.defaultSpeed && this.audio ) {
				this.audio.playbackRate = parseFloat( s.defaultSpeed );
				if ( this.speedSelect ) {
					this.speedSelect.value = s.defaultSpeed;
				}
			}

			if ( s.volume !== undefined && this.audio ) {
				this.audio.volume = parseInt( s.volume, 10 ) / 100;
				if ( this.volumeSlider ) {
					this.volumeSlider.value = s.volume;
				}
			}
		}

		// ── Public API ────────────────────────────────────────────────────────

		togglePlay() {
			if ( ! this.audio ) return;
			if ( this.audio.paused ) {
				this.audio.play().catch( () => {} );
			} else {
				this.audio.pause();
			}
		}

		pause() {
			this.audio?.pause();
		}

		stop() {
			if ( ! this.audio ) return;
			this.audio.pause();
			this.audio.currentTime = 0;
		}

		replay() {
			if ( ! this.audio ) return;
			this.audio.currentTime = 0;
			this.audio.play().catch( () => {} );
		}

		/**
		 * Seek by delta seconds (negative = rewind).
		 * @param {number} delta
		 */
		seek( delta ) {
			if ( ! this.audio ) return;
			this.audio.currentTime = Math.max(
				0,
				Math.min( this.audio.duration || 0, this.audio.currentTime + delta )
			);
		}

		/**
		 * Seek to a specific time in seconds.
		 * @param {number} time
		 */
		seekTo( time ) {
			if ( ! this.audio ) return;
			this.audio.currentTime = Math.max( 0, Math.min( this.audio.duration || 0, time ) );
		}

		toggleMute() {
			if ( ! this.audio ) return;
			this.audio.muted = ! this.audio.muted;
			this._updateMuteIcon();
		}

		get currentTime() { return this.audio?.currentTime ?? 0; }
		get duration()    { return this.audio?.duration    ?? 0; }
		get paused()      { return this.audio?.paused      ?? true; }

		// ── Internal helpers ──────────────────────────────────────────────────

		_setPlayState( playing ) {
			if ( this.iconPlay  ) this.iconPlay.style.display  = playing ? 'none'  : '';
			if ( this.iconPause ) this.iconPause.style.display = playing ? ''      : 'none';
			this.btnPlayPause?.setAttribute(
				'aria-label',
				playing
					? ( dictationData?.strings?.pause ?? 'Pause' )
					: ( dictationData?.strings?.play  ?? 'Play' )
			);
		}

		_updateProgress() {
			const a   = this.audio;
			const dur = a.duration || 0;
			const pct = dur ? ( a.currentTime / dur ) * 100 : 0;

			if ( this.progressFill  ) this.progressFill.style.width = pct + '%';
			if ( this.progressThumb ) this.progressThumb.style.left  = pct + '%';
			if ( this.timeCurrent   ) this.timeCurrent.textContent   = fmtTime( a.currentTime );

			this.progressBar?.setAttribute( 'aria-valuenow', Math.round( pct ) );
		}

		_updateMuteIcon() {
			// Simple icon swap via CSS class.
			if ( this.btnMute ) {
				this.btnMute.classList.toggle( 'is-muted', !! this.audio?.muted );
			}
		}

		// ── Seek drag ─────────────────────────────────────────────────────────

		_getClientX( e ) {
			return e.touches ? e.touches[0].clientX : e.clientX;
		}

		_pctFromEvent( e ) {
			const rect = this.progressBar.getBoundingClientRect();
			return Math.max( 0, Math.min( 1, ( this._getClientX(e) - rect.left ) / rect.width ) );
		}

		_seekStart( e ) {
			this._seekDragging = true;
			this._seekTo( e );
		}

		_seekMove( e ) {
			if ( ! this._seekDragging ) return;
			const pct = this._pctFromEvent( e );
			if ( this.progressFill  ) this.progressFill.style.width = ( pct * 100 ) + '%';
			if ( this.progressThumb ) this.progressThumb.style.left  = ( pct * 100 ) + '%';
		}

		_seekEnd() {
			if ( ! this._seekDragging ) return;
			this._seekDragging = false;
		}

		_seekTo( e ) {
			if ( ! this.audio || ! this.progressBar ) return;
			const pct = this._pctFromEvent( e );
			this.audio.currentTime = pct * ( this.audio.duration || 0 );
		}

		// ── Event helpers ─────────────────────────────────────────────────────

		_dispatch( name, detail = {} ) {
			this.app.dispatchEvent( new CustomEvent( name, { bubbles: true, detail } ) );
		}
	}

	// Export to window so other modules can use it.
	window.DictationAudioPlayer = DictationAudioPlayer;

} )();
