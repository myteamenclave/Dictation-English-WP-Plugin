/**
 * Dictation English — Frontend Orchestrator
 *
 * Wires DictationAudioPlayer + DictationEngine into the lesson UI.
 * Handles: timer, hints, reveal, check answer, restart, statistics,
 * guest LocalStorage persistence, and REST API submission.
 *
 * Depends on:  audio-player.js  dictation-engine.js
 * Localised:   dictationData  (wp_localize_script)
 *
 * @module DictationPublic
 */

/* global dictationData, DictationAudioPlayer, DictationEngine */

( function () {
	'use strict';

	// ── Guard ──────────────────────────────────────────────────────────────────

	if ( typeof dictationData === 'undefined' ) return;

	const DATA     = dictationData;
	const SETTINGS = DATA.settings || {};
	const STR      = DATA.strings  || {};

	// ── LocalStorage helpers ──────────────────────────────────────────────────

	const LS_KEY = `dictation_guest_${ DATA.lessonId }`;

	function lsGet() {
		try { return JSON.parse( localStorage.getItem( LS_KEY ) ) || {}; }
		catch { return {}; }
	}

	function lsSet( data ) {
		try { localStorage.setItem( LS_KEY, JSON.stringify( data ) ); }
		catch { /* quota exceeded */ }
	}

	// ── Guest token ───────────────────────────────────────────────────────────

	function getGuestToken() {
		let token = localStorage.getItem( 'dictation_guest_token' );
		if ( ! token ) {
			token = ( crypto.randomUUID ? crypto.randomUUID() : Math.random().toString(36).slice(2) );
			localStorage.setItem( 'dictation_guest_token', token );
		}
		return token;
	}

	// ── Format helpers ────────────────────────────────────────────────────────

	function fmtTime( sec ) {
		if ( ! isFinite( sec ) || sec < 0 ) return '0:00';
		const m = Math.floor( sec / 60 );
		const s = Math.floor( sec % 60 );
		return `${ m }:${ s.toString().padStart( 2, '0' ) }`;
	}

	// ── Diff renderer ─────────────────────────────────────────────────────────

	/**
	 * Build the annotated HTML from a diff result.
	 *
	 * @param {Array} diff
	 * @returns {string} HTML
	 */
	function renderDiff( diff ) {
		return diff.map( item => {
			const { status, transcriptWord, userWord } = item;

			if ( status === 'correct' ) {
				return `<span class="dct-word dct-word--correct" aria-label="${ escHtml( STR.correct ) }">${ escHtml( transcriptWord ) }</span>`;
			}

			if ( status === 'wrong' ) {
				return `<span class="dct-word dct-word--wrong" aria-label="${ escHtml( STR.incorrect ) }: ${ escHtml( userWord ) }"
							  title="${ escHtml( userWord ) }">${ escHtml( transcriptWord ) }</span>`;
			}

			if ( status === 'missing' ) {
				return `<span class="dct-word dct-word--missing" aria-label="${ escHtml( STR.missing ) }">${ escHtml( transcriptWord ) }</span>`;
			}

			if ( status === 'extra' ) {
				return `<span class="dct-word dct-word--extra" aria-label="${ escHtml( STR.extra ) }">${ escHtml( userWord ) }</span>`;
			}

			return '';
		} ).join( ' ' );
	}

	function escHtml( str ) {
		return String( str ?? '' )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&#39;' );
	}

	// ── REST API call ─────────────────────────────────────────────────────────

	async function submitAttempt( payload ) {
		try {
			const res = await fetch( DATA.restUrl + 'attempt', {
				method  : 'POST',
				headers : {
					'Content-Type'    : 'application/json',
					'X-WP-Nonce'      : DATA.restNonce,
				},
				body    : JSON.stringify( payload ),
			} );

			if ( ! res.ok ) throw new Error( `HTTP ${ res.status }` );

			return await res.json();
		} catch ( e ) {
			console.warn( '[Dictation] Could not submit attempt:', e );
			return null;
		}
	}

	// ── App class ─────────────────────────────────────────────────────────────

	class DictationApp {

		constructor( appEl ) {
			this.app        = appEl;
			this.lessonId   = parseInt( appEl.dataset.lessonId, 10 );
			this.transcript = DATA.transcript || '';
			this.engine     = new DictationEngine( SETTINGS );
			this.player     = new DictationAudioPlayer( appEl, SETTINGS );

			// State.
			this._timerInterval = null;
			this._elapsed       = 0;
			this._hintsUsed     = 0;
			this._revealed      = false;
			this._attemptActive = false;
			this._attemptCount  = 0;
			this._maxAttempts   = parseInt( SETTINGS.maxAttempts, 10 ) || 0;
		}

		// ── Init ──────────────────────────────────────────────────────────────

		init() {
			this.player.init();
			this._cacheEls();
			this._bindEvents();
			this._restoreGuestProgress();
			this._loadUserStats();
		}

		_cacheEls() {
			const $ = ( sel ) => this.app.querySelector( sel );

			this.textarea     = $( '.dictation-textarea' );
			this.charCount    = $( '.dictation-char-current' );
			this.timerDisplay = $( '.dictation-timer-display' );
			this.attemptNum   = $( '.dictation-attempt-number' );
			this.resultsPanel = $( '.dictation-results' );
			this.diffOutput   = $( '.dictation-diff-output' );
			this.ringFill     = $( '.dictation-ring-fill' );
			this.ringPct      = $( '.dictation-ring-pct' );
			this.statsPanel   = $( '.dictation-personal-stats' );
			this.btnCheck     = $( '.dictation-check-btn' );
			this.btnHint      = $( '.dictation-hint-btn' );
			this.btnReveal    = $( '.dictation-reveal-btn' );
			this.btnRestart   = $( '.dictation-restart-btn' );

			// Result grid items.
			this.resultItems = {
				correct : $( '.dictation-result-item--correct  .dictation-result-value' ),
				wrong   : $( '.dictation-result-item--wrong    .dictation-result-value' ),
				missing : $( '.dictation-result-item--missing  .dictation-result-value' ),
				extra   : $( '.dictation-result-item--extra    .dictation-result-value' ),
				hints   : this.app.querySelectorAll( '.dictation-result-item' )[4]?.querySelector( '.dictation-result-value' ),
				time    : this.app.querySelectorAll( '.dictation-result-item' )[5]?.querySelector( '.dictation-result-value' ),
			};
		}

		_bindEvents() {
			this.btnCheck?.addEventListener(  'click', () => this._onCheck() );
			this.btnHint?.addEventListener(   'click', () => this._onHint() );
			this.btnReveal?.addEventListener( 'click', () => this._onReveal() );
			this.btnRestart?.addEventListener('click', () => this._onRestart() );

			this.textarea?.addEventListener( 'input', () => this._onInput() );

			// Start timer on first keydown in textarea.
			this.textarea?.addEventListener( 'keydown', () => {
				if ( ! this._attemptActive ) this._startAttempt();
			}, { once: false } );

			// Play-count increment.
			this.app.addEventListener( 'dictation:audioPlay', () => {
				if ( ! this._played ) {
					this._played = true;
					this._incrementPlayCount();
				}
			} );
		}

		// ── Attempt lifecycle ─────────────────────────────────────────────────

		_startAttempt() {
			if ( this._maxAttempts && this._attemptCount >= this._maxAttempts ) {
				this._showNotice( STR.maxAttempts );
				return;
			}

			if ( ! DATA.isLoggedIn && ! SETTINGS.allowGuests ) {
				this._showNotice( STR.loginRequired );
				return;
			}

			this._attemptActive = true;
			this._elapsed = 0;
			this._hintsUsed = 0;
			this._revealed = false;

			clearInterval( this._timerInterval );
			this._timerInterval = setInterval( () => {
				this._elapsed++;
				if ( this.timerDisplay ) {
					this.timerDisplay.textContent = fmtTime( this._elapsed );
				}
			}, 1000 );
		}

		_stopAttempt() {
			clearInterval( this._timerInterval );
			this._timerInterval = null;
			this._attemptActive = false;
			this._attemptCount++;

			if ( this.attemptNum ) {
				this.attemptNum.textContent = this._attemptCount + 1;
			}
		}

		// ── Input handler ─────────────────────────────────────────────────────

		_onInput() {
			if ( this.charCount ) {
				this.charCount.textContent = ( this.textarea?.value ?? '' ).length;
			}
		}

		// ── Check Answer ──────────────────────────────────────────────────────

		_onCheck() {
			if ( ! this.transcript ) return;

			const typed  = this.textarea?.value ?? '';
			const result = this.engine.compare( this.transcript, typed );
			const score  = this.engine.applyPenalties(
				result.accuracy,
				this._hintsUsed,
				this._revealed
			);

			this._stopAttempt();
			this._showResults( result, score );
			this._saveProgress( result, score, typed );
		}

		// ── Hint ──────────────────────────────────────────────────────────────

		_onHint() {
			if ( ! SETTINGS.enableHint ) return;
			if ( ! this._attemptActive ) this._startAttempt();

			const current = this.textarea?.value ?? '';
			const hinted  = this.engine.applyHint(
				this.transcript,
				current,
				SETTINGS.hintType || 'character'
			);

			if ( hinted !== current ) {
				this._hintsUsed++;
				if ( this.textarea ) {
					this.textarea.value = hinted;
					this._onInput();
				}
			}
		}

		// ── Reveal Answer ─────────────────────────────────────────────────────

		_onReveal() {
			if ( ! SETTINGS.enableReveal ) return;

			if ( ! confirm( STR.confirmReveal ) ) return;

			this._revealed = true;
			if ( this.textarea ) {
				this.textarea.value = this.transcript;
				this.textarea.disabled = true;
				this._onInput();
			}

			// Auto-check after reveal.
			this._onCheck();
		}

		// ── Restart ───────────────────────────────────────────────────────────

		_onRestart() {
			clearInterval( this._timerInterval );
			this._elapsed       = 0;
			this._hintsUsed     = 0;
			this._revealed      = false;
			this._attemptActive = false;
			this._played        = false;

			if ( this.textarea ) {
				this.textarea.value    = '';
				this.textarea.disabled = false;
			}
			if ( this.charCount    ) this.charCount.textContent    = '0';
			if ( this.timerDisplay ) this.timerDisplay.textContent = '0:00';
			if ( this.resultsPanel ) this.resultsPanel.hidden       = true;

			this.player.stop();
		}

		// ── Results display ───────────────────────────────────────────────────

		_showResults( result, score ) {
			if ( ! this.resultsPanel ) return;

			this.resultsPanel.hidden = false;

			// Animate accuracy ring.
			const circumference = 339.29; // 2π × 54
			const offset = circumference - ( score / 100 ) * circumference;
			if ( this.ringFill ) this.ringFill.style.strokeDashoffset = offset;
			if ( this.ringPct  ) this.ringPct.textContent = Math.round( score ) + '%';

			// Stats grid.
			const ri = this.resultItems;
			if ( ri.correct ) ri.correct.textContent = result.correct;
			if ( ri.wrong   ) ri.wrong.textContent   = result.wrong;
			if ( ri.missing ) ri.missing.textContent = result.missing;
			if ( ri.extra   ) ri.extra.textContent   = result.extra;
			if ( ri.hints   ) ri.hints.textContent   = this._hintsUsed;
			if ( ri.time    ) ri.time.textContent     = fmtTime( this._elapsed );

			// Diff output.
			if ( this.diffOutput ) {
				this.diffOutput.innerHTML = renderDiff( result.diff );
			}

			// Scroll to results.
			this.resultsPanel.scrollIntoView( { behavior: 'smooth', block: 'nearest' } );
		}

		// ── Persistence ───────────────────────────────────────────────────────

		async _saveProgress( result, score, typed ) {
			const payload = {
				lesson_id    : this.lessonId,
				typed_text   : typed,
				accuracy     : score,
				correct_words: result.correct,
				wrong_words  : result.wrong,
				missing_words: result.missing,
				extra_words  : result.extra,
				total_words  : result.total,
				hints_used   : this._hintsUsed,
				duration_sec : this._elapsed,
				completed    : true,
				word_results : result.wordResults,
				guest_token  : DATA.isLoggedIn ? '' : getGuestToken(),
			};

			// Always update LocalStorage for guests.
			if ( ! DATA.isLoggedIn ) {
				const ls = lsGet();
				ls.best_score  = Math.max( score, ls.best_score || 0 );
				ls.attempts    = ( ls.attempts || 0 ) + 1;
				ls.last_typed  = typed;
				ls.last_date   = new Date().toISOString();
				lsSet( ls );
			}

			// Submit to REST API.
			const response = await submitAttempt( payload );

			if ( response?.data?.stats && this.statsPanel ) {
				this._renderPersonalStats( response.data.stats );
			}
		}

		_restoreGuestProgress() {
			if ( DATA.isLoggedIn ) return;

			const ls = lsGet();
			if ( ls.last_typed && this.textarea ) {
				// Don't auto-fill, just show a restore notice.
				// User must explicitly restart or continue.
			}
		}

		_loadUserStats() {
			if ( ! DATA.isLoggedIn || ! DATA.userStats ) return;

			if ( this.statsPanel && DATA.userStats ) {
				this._renderPersonalStats( DATA.userStats );
			}
		}

		_renderPersonalStats( stats ) {
			if ( ! this.statsPanel ) return;

			this.statsPanel.innerHTML = `
				<div class="dictation-pstats">
					<span class="dictation-pstats__label">${ escHtml( DATA.strings?.accuracy ?? 'Best' ) }: </span>
					<strong>${ escHtml( stats.best_score + '%' ) }</strong>
					&nbsp;|&nbsp;
					<span class="dictation-pstats__label">Attempts: </span>
					<strong>${ escHtml( String( stats.attempts ) ) }</strong>
				</div>
			`;
		}

		// ── Play count ────────────────────────────────────────────────────────

		_incrementPlayCount() {
			// Fire-and-forget REST call.
			fetch( DATA.restUrl + 'play-count', {
				method  : 'POST',
				headers : {
					'Content-Type': 'application/json',
					'X-WP-Nonce'  : DATA.restNonce,
				},
				body    : JSON.stringify( { lesson_id: this.lessonId } ),
			} ).catch( () => {} );
		}

		// ── Notices ───────────────────────────────────────────────────────────

		_showNotice( message ) {
			const notice = document.createElement( 'p' );
			notice.className = 'dictation-notice dictation-notice--info';
			notice.textContent = message;

			this.textarea?.parentNode?.insertBefore( notice, this.textarea?.nextSibling );

			setTimeout( () => notice.remove(), 5000 );
		}
	}

	// ── Bootstrap ─────────────────────────────────────────────────────────────

	document.addEventListener( 'DOMContentLoaded', () => {
		document.querySelectorAll( '.dictation-app' ).forEach( el => {
			new DictationApp( el ).init();
		} );
	} );

} )();
