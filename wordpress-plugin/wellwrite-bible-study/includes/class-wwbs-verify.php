<?php
/**
 * Checks on what the AI wrote, before a student sees it. A port of the app's src/study/verify.js, plus check 5.
 *
 *  1. Quotations: anything in quotation marks (four words or more) must appear word for word in a source it was
 *     given, in the passage, or in the World English Bible. If not, the quotation marks come off (the words stay,
 *     as paraphrase) and it's noted.
 *  2. Greek and Hebrew: every word in Greek or Hebrew letters, and every word put in italics in the word-study
 *     part, must appear in at least one source given. If not, "(not found in the sources)" follows it.
 *  3. Source labels: [S4] when only three sources were sent is removed.
 *  4. Reflection questions: each is checked against the rules; the caller asks once for better ones if any fail.
 *  5. Facts need a source: a paragraph of history or word study with no source label behind it is noted, so the
 *     student knows to treat it with care.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WWBS_Verify {
	const STOCK = array( 'lean into', 'journey', 'unpack', 'hold space', 'season of life', 'in this space', 'tapestry', 'delve', 'let go and let god', 'god-sized' );
	const GREEK = '\x{0370}-\x{03FF}\x{1F00}-\x{1FFF}';
	const HEBREW = '\x{0590}-\x{05FF}';

	/** Where a part's text starts and ends in the Markdown, or null. */
	public static function section_of( $md, $heading ) {
		if ( ! preg_match( '/^##\s+' . preg_quote( $heading, '/' ) . '\s*$/mi', $md, $m, PREG_OFFSET_CAPTURE ) ) {
			return null;
		}
		$start = $m[0][1] + strlen( $m[0][0] );
		$end   = preg_match( '/^##\s/m', $md, $n, PREG_OFFSET_CAPTURE, $start ) ? $n[0][1] : strlen( $md );
		return array( $start, $end );
	}

	/** The reflection questions, as written. */
	public static function questions_of( $md ) {
		$s = self::section_of( $md, WWBS_Prompts::PARTS['questions'] );
		if ( ! $s ) {
			return array();
		}
		$out = array();
		foreach ( explode( "\n", substr( $md, $s[0], $s[1] - $s[0] ) ) as $l ) {
			if ( preg_match( '/^\s*(?:\d+[.)]|[-*•])\s+(.+)$/u', $l, $m ) ) {
				$out[] = trim( $m[1] );
			}
		}
		return $out;
	}

	/** What's wrong with a question, if anything (empty list if it keeps the rules). */
	public static function question_problems( $q ) {
		$p = array();
		$t = trim( str_replace( '*', '', $q ) );
		if ( ! preg_match( '/\?$/', $t ) ) {
			$p[] = 'not a question';
		}
		if ( preg_match_all( '/[.!?](\s|$)/', $t ) > 1 ) {
			$p[] = 'more than one sentence';
		}
		if ( preg_match( '/^(do|does|did|are|is|am|was|were|will|would|should|could|can|have|has)\b/i', $t ) ) {
			$p[] = 'can be answered yes or no';
		}
		if ( preg_match( '/^how (can|could|might) (i|you|we)\b.*\bmore\b/i', $t ) ) {
			$p[] = 'assumes the answer is "more"';
		}
		if ( preg_match( '/\b(you|your)\b/i', $t ) && ! preg_match( '/\b(i|my|me)\b/i', $t ) ) {
			$p[] = 'not in the first person';
		}
		if ( count( preg_split( '/\s+/', $t ) ) > 32 ) {
			$p[] = 'too long';
		}
		$low = strtolower( $t );
		foreach ( self::STOCK as $s ) {
			if ( false !== strpos( $low, $s ) ) {
				$p[] = "stock phrase \"$s\"";
			}
		}
		return $p;
	}

	/**
	 * $md: what the AI wrote; $sources: the sources sent, in label order; $passage_text: the passage.
	 * $fact_parts: check 5 for a study (true) or not for a follow-up answer (false).
	 * Returns [ md, flags: [ { kind, text } ], questionProblems: [...] ].
	 */
	public static function check( $md, $sources, $passage_text, $fact_parts = true ) {
		$flags = array();
		$texts = array();
		foreach ( $sources as $s ) {
			$texts[] = WWBS_Text::flat( $s['text'] );
		}
		$src_pool = implode( " \n ", $texts );
		$pool     = WWBS_Text::flat( $passage_text ) . " \n " . $src_pool;
		$count    = count( $sources );
		$out      = (string) $md;

		// 3. source labels
		$out = preg_replace_callback(
			'/\[S(\d+)((?:\s*,\s*S?\d+)*)\]/',
			function ( $m ) use ( $count, &$flags ) {
				preg_match_all( '/\d+/', $m[1] . $m[2], $all );
				$ok = array();
				foreach ( $all[0] as $n ) {
					if ( $n >= 1 && $n <= $count ) {
						$ok[] = 'S' . (int) $n;
					}
				}
				if ( count( $ok ) < count( $all[0] ) ) {
					$flags[] = array( 'kind' => 'label', 'text' => "Removed a reference to a source that wasn’t given ({$m[0]})." );
				}
				return $ok ? '[' . implode( ', ', $ok ) . ']' : '';
			},
			$out
		);
		$out = preg_replace( '/ +([.,;:])/', '$1', $out );

		// 1. quotations
		$out = preg_replace_callback(
			'/“([^”\n]{3,600})”|"([^"\n]{3,600})"/u',
			function ( $m ) use ( $pool, &$flags ) {
				$inner = isset( $m[2] ) && '' !== $m[2] ? $m[2] : $m[1];
				$words = WWBS_Text::flat( $inner );
				if ( count( explode( ' ', $words ) ) < 4 ) {
					return $m[0];
				}
				if ( false !== strpos( $pool, $words ) || WWBS_Bible::in_bible( $inner ) ) {
					return $m[0];
				}
				$flags[] = array( 'kind' => 'quote', 'text' => mb_strlen( $inner ) > 90 ? mb_substr( $inner, 0, 87 ) . '…' : $inner );
				return $inner;
			},
			$out
		);

		// 2. Greek and Hebrew
		$seen  = array();
		$found = function ( $w ) use ( $src_pool ) {
			$f = WWBS_Text::flat( $w );
			return '' === $f || false !== strpos( $src_pool, $f );
		};
		$g   = self::GREEK;
		$h   = self::HEBREW;
		$out = preg_replace_callback(
			"/[$g]{2,}(?:\\s+[$g]{2,})*|[$h]{2,}(?:\\s+[$h]{2,})*/u",
			function ( $m ) use ( $found, &$seen, &$flags ) {
				$w = $m[0];
				if ( $found( $w ) ) {
					return $w;
				}
				if ( ! isset( $seen[ $w ] ) ) {
					$seen[ $w ] = 1;
					$flags[]    = array( 'kind' => 'word', 'text' => $w );
				}
				return "$w (not found in the sources)";
			},
			$out
		);
		$ws = self::section_of( $out, WWBS_Prompts::PARTS['words'] );
		if ( $ws ) {
			$part = preg_replace_callback(
				'/(?<![*\w])\*([^*\n]{2,40})\*(?!\*)/u',
				function ( $m ) use ( $found, &$seen, &$flags, $g, $h ) {
					$term = $m[1];
					if ( preg_match( "/[$g$h]/u", $term ) || $found( $term ) || isset( $seen[ $term ] ) ) {
						return $m[0];
					}
					$seen[ $term ] = 1;
					$flags[]       = array( 'kind' => 'word', 'text' => $term );
					return $m[0] . ' (not found in the sources)';
				},
				substr( $out, $ws[0], $ws[1] - $ws[0] )
			);
			$out  = substr( $out, 0, $ws[0] ) . $part . substr( $out, $ws[1] );
		}

		// 5. facts need a source
		if ( $fact_parts && $count ) {
			foreach ( WWBS_Prompts::FACT_PARTS as $key ) {
				$s = self::section_of( $out, WWBS_Prompts::PARTS[ $key ] );
				if ( ! $s ) {
					continue;
				}
				$bare = 0;
				foreach ( preg_split( '/\n\s*\n/', trim( substr( $out, $s[0], $s[1] - $s[0] ) ) ) as $para ) {
					$para = trim( $para );
					// A one-sentence note that the library has nothing here needs no label.
					if ( strlen( $para ) > 200 && ! preg_match( '/\[S\d+/', $para ) ) {
						$bare++;
					}
				}
				if ( $bare ) {
					$flags[] = array( 'kind' => 'uncited', 'text' => ( 1 === $bare ? 'A paragraph' : "$bare paragraphs" ) . ' under “' . WWBS_Prompts::PARTS[ $key ] . '” ' . ( 1 === $bare ? 'names' : 'name' ) . ' no source. Check it against the commentaries before relying on it.' );
				}
			}
		}

		// 4. questions
		$problems = array();
		foreach ( self::questions_of( $out ) as $q ) {
			$p = self::question_problems( $q );
			if ( $p ) {
				$problems[] = "\"$q\": " . implode( ', ', $p );
			}
		}
		return array( 'md' => $out, 'flags' => $flags, 'questionProblems' => $problems );
	}

	/** Put new questions in place of the old ones. */
	public static function replace_questions( $md, $questions ) {
		$s = self::section_of( $md, WWBS_Prompts::PARTS['questions'] );
		if ( ! $s || ! $questions ) {
			return $md;
		}
		$list = array();
		foreach ( array_values( $questions ) as $i => $q ) {
			$list[] = ( $i + 1 ) . '. ' . $q;
		}
		return substr( $md, 0, $s[0] ) . "\n\n" . implode( "\n", $list ) . "\n\n" . ltrim( substr( $md, $s[1] ), "\n" );
	}
}
