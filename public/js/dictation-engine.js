/**
 * DictationEngine
 *
 * Core dictation comparison engine.  Compares the user's typed text against
 * the lesson transcript using a configurable algorithm, then produces a
 * word-by-word diff result.
 *
 * Word statuses:
 *   'correct'  — word matches the transcript
 *   'wrong'    — word present but doesn't match
 *   'missing'  — word in transcript but not typed
 *   'extra'    — word typed but not in transcript
 *
 * Score formula:
 *   base  = correct / total_transcript_words * 100
 *   deductions: hints × hintPenalty + (revealed ? revealPenalty : 0)
 *
 * @module DictationEngine
 */

( function () {
	'use strict';

	// ── Levenshtein distance (for fuzzy "wrong" detection) ───────────────────

	/**
	 * Compute edit distance between two strings.
	 * @param {string} a
	 * @param {string} b
	 * @returns {number}
	 */
	function levenshtein( a, b ) {
		if ( a === b ) return 0;
		const m = a.length, n = b.length;
		const dp = Array.from( { length: m + 1 }, ( _, i ) =>
			Array.from( { length: n + 1 }, ( _, j ) => ( i === 0 ? j : j === 0 ? i : 0 ) )
		);
		for ( let i = 1; i <= m; i++ ) {
			for ( let j = 1; j <= n; j++ ) {
				dp[i][j] = a[i-1] === b[j-1]
					? dp[i-1][j-1]
					: 1 + Math.min( dp[i-1][j], dp[i][j-1], dp[i-1][j-1] );
			}
		}
		return dp[m][n];
	}

	// ── Text normalisation helpers ────────────────────────────────────────────

	/**
	 * Strip punctuation from a word token.
	 * @param {string} word
	 * @returns {string}
	 */
	function stripPunctuation( word ) {
		// Remove common punctuation while keeping hyphens inside compound words.
		return word.replace( /^[^\w]+|[^\w]+$/gu, '' );
	}

	/**
	 * Normalise a single token according to plugin settings.
	 * @param {string}  token
	 * @param {object}  settings
	 * @returns {string}
	 */
	function normalise( token, settings ) {
		let t = token;

		if ( settings.ignorePunctuation ) {
			t = stripPunctuation( t );
		}

		if ( settings.ignoreCapitalization || ! settings.caseSensitive ) {
			t = t.toLowerCase();
		}

		return t;
	}

	/**
	 * Split text into non-empty word tokens.
	 * @param {string} text
	 * @param {object} settings
	 * @returns {string[]}  Raw (un-normalised) tokens.
	 */
	function tokenise( text, settings ) {
		let t = text;

		if ( settings.ignoreExtraSpaces ) {
			t = t.trim().replace( /\s+/g, ' ' );
		}

		return t.split( /\s+/ ).filter( Boolean );
	}

	// ── Myers-style diff via LCS ──────────────────────────────────────────────

	/**
	 * Compute LCS table for two token arrays (normalised).
	 * Returns a 2-D array of lengths.
	 *
	 * @param {string[]} a  Transcript tokens (normalised).
	 * @param {string[]} b  User tokens (normalised).
	 * @returns {number[][]}
	 */
	function lcsTable( a, b ) {
		const m = a.length, n = b.length;
		const dp = Array.from( { length: m + 1 }, () => new Array( n + 1 ).fill( 0 ) );

		for ( let i = 1; i <= m; i++ ) {
			for ( let j = 1; j <= n; j++ ) {
				dp[i][j] = a[i-1] === b[j-1]
					? dp[i-1][j-1] + 1
					: Math.max( dp[i-1][j], dp[i][j-1] );
			}
		}

		return dp;
	}

	/**
	 * Back-trace the LCS table to produce an edit script.
	 *
	 * Each item:  { transcriptWord, userWord, status }
	 *
	 * @param {string[]} aToks  Raw transcript tokens.
	 * @param {string[]} bToks  Raw user tokens.
	 * @param {string[]} aNorm  Normalised transcript tokens.
	 * @param {string[]} bNorm  Normalised user tokens.
	 * @param {number[][]} dp
	 * @returns {Array<{transcriptWord:string|null, userWord:string|null, status:string}>}
	 */
	function backTrace( aToks, bToks, aNorm, bNorm, dp ) {
		const result = [];
		let i = aToks.length, j = bToks.length;

		while ( i > 0 || j > 0 ) {
			if ( i > 0 && j > 0 && aNorm[i-1] === bNorm[j-1] ) {
				result.push( {
					transcriptWord : aToks[i-1],
					userWord       : bToks[j-1],
					status         : 'correct',
				} );
				i--; j--;
			} else if ( j > 0 && ( i === 0 || dp[i][j-1] >= dp[i-1][j] ) ) {
				result.push( {
					transcriptWord : null,
					userWord       : bToks[j-1],
					status         : 'extra',
				} );
				j--;
			} else {
				result.push( {
					transcriptWord : aToks[i-1],
					userWord       : null,
					status         : 'missing',
				} );
				i--;
			}
		}

		result.reverse();
		return result;
	}

	/**
	 * Post-process: pair adjacent missing+extra items as 'wrong' when
	 * the edit distance is small (≤ half the length of the transcript word).
	 *
	 * @param {Array} diff
	 * @returns {Array}
	 */
	function mergeWrong( diff ) {
		const out = [];
		let i = 0;

		while ( i < diff.length ) {
			const cur  = diff[i];
			const next = diff[i + 1];

			if (
				cur.status === 'missing' && next?.status === 'extra' &&
				levenshtein( cur.transcriptWord.toLowerCase(), next.userWord.toLowerCase() )
				<= Math.floor( cur.transcriptWord.length / 2 )
			) {
				out.push( {
					transcriptWord : cur.transcriptWord,
					userWord       : next.userWord,
					status         : 'wrong',
				} );
				i += 2;
				continue;
			}

			// Also check extra + missing order.
			if (
				cur.status === 'extra' && next?.status === 'missing' &&
				levenshtein( next.transcriptWord.toLowerCase(), cur.userWord.toLowerCase() )
				<= Math.floor( next.transcriptWord.length / 2 )
			) {
				out.push( {
					transcriptWord : next.transcriptWord,
					userWord       : cur.userWord,
					status         : 'wrong',
				} );
				i += 2;
				continue;
			}

			out.push( cur );
			i++;
		}

		return out;
	}

	// ── Public API ────────────────────────────────────────────────────────────

	/**
	 * @class DictationEngine
	 */
	class DictationEngine {

		/**
		 * @param {object} settings  Plugin settings (caseSensitive, ignorePunctuation, …).
		 */
		constructor( settings ) {
			this.settings = settings || {};
		}

		/**
		 * Compare the user's text against the transcript.
		 *
		 * @param {string}  transcript
		 * @param {string}  userText
		 * @param {object}  [overrides]  Per-call setting overrides.
		 * @returns {{
		 *   diff       : Array<{transcriptWord,userWord,status}>,
		 *   accuracy   : number,
		 *   correct    : number,
		 *   wrong      : number,
		 *   missing    : number,
		 *   extra      : number,
		 *   total      : number,
		 *   wordResults: Array<{word:string, status:string}>
		 * }}
		 */
		compare( transcript, userText, overrides = {} ) {
			const settings = Object.assign( {}, this.settings, overrides );

			const aToks = tokenise( transcript, settings );
			const bToks = tokenise( userText,   settings );
			const aNorm = aToks.map( t => normalise( t, settings ) );
			const bNorm = bToks.map( t => normalise( t, settings ) );

			const dp   = lcsTable( aNorm, bNorm );
			let diff   = backTrace( aToks, bToks, aNorm, bNorm, dp );
			diff       = mergeWrong( diff );

			let correct = 0, wrong = 0, missing = 0, extra = 0;

			for ( const item of diff ) {
				switch ( item.status ) {
					case 'correct': correct++; break;
					case 'wrong':   wrong++;   break;
					case 'missing': missing++; break;
					case 'extra':   extra++;   break;
				}
			}

			const total    = aToks.length;
			const accuracy = total > 0 ? ( correct / total ) * 100 : 0;

			// Word results for per-word stat recording.
			const wordResults = diff
				.filter( d => d.transcriptWord )
				.map( d => ( { word: d.transcriptWord, status: d.status } ) );

			return {
				diff,
				accuracy : parseFloat( accuracy.toFixed( 2 ) ),
				correct,
				wrong,
				missing,
				extra,
				total,
				wordResults,
			};
		}

		/**
		 * Apply score penalties for hints and reveal.
		 *
		 * @param {number}  baseAccuracy  0-100.
		 * @param {number}  hintsUsed
		 * @param {boolean} revealed
		 * @returns {number}  Final score (0-100), floored at 0.
		 */
		applyPenalties( baseAccuracy, hintsUsed, revealed ) {
			const s       = this.settings;
			let score     = baseAccuracy;

			score -= hintsUsed * ( s.hintPenalty || 0 );

			if ( revealed ) {
				score -= s.revealPenalty || 0;
			}

			return Math.max( 0, parseFloat( score.toFixed( 2 ) ) );
		}

		/**
		 * Generate the next hint character.
		 *
		 * Reveals the next hidden character in the transcript that has not yet
		 * been typed correctly.
		 *
		 * @param {string}   transcript
		 * @param {string}   currentText  What the user has typed so far.
		 * @param {'character'|'word'} hintType
		 * @returns {string}  The text to set in the textarea.
		 */
		applyHint( transcript, currentText, hintType = 'character' ) {
			const settings  = this.settings;
			const transcriptWords = tokenise( transcript, settings );
			const typedWords      = tokenise( currentText, settings );

			if ( hintType === 'word' ) {
				// Find the first unmatched transcript word and reveal it.
				for ( let i = 0; i < transcriptWords.length; i++ ) {
					const tNorm = normalise( transcriptWords[i], settings );
					const uNorm = normalise( typedWords[i] ?? '', settings );

					if ( tNorm !== uNorm ) {
						const newWords        = [ ...typedWords ];
						newWords[i]           = transcriptWords[i];
						return newWords.join( ' ' );
					}
				}
				return currentText;
			}

			// Character-level hint: reveal the next missing character in the
			// full transcript string.
			const full = transcriptWords.join( ' ' );
			const cur  = typedWords.join( ' ' );

			for ( let i = cur.length; i < full.length; i++ ) {
				const ch = full[i];
				if ( ch !== ' ' ) {
					return full.slice( 0, i + 1 );
				}
				// Preserve spaces automatically.
			}

			return currentText;
		}
	}

	window.DictationEngine = DictationEngine;

} )();
