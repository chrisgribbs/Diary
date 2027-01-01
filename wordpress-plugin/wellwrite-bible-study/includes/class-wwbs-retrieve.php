<?php
/**
 * Choosing the sources for a study, so that it draws on several commentaries together.
 *
 *  1. Passages tagged with the verses being studied come first (closest verses first).
 *  2. Keyword search adds passages the verse tags miss: only when the verses have little commentary of their own,
 *     plus a few of the spiritual classics in the modes that want them.
 *  3. The lists are merged (reciprocal rank fusion), favouring the kinds of source the mode needs, and no work
 *     gives more than two passages, so several voices are heard. The total is kept within the length's budget.
 *
 * A port of the app's src/study/retrieve.js. (Search by meaning, which the app adds when the packs carry
 * embeddings, isn't in this version of the plugin.)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WWBS_Retrieve {
	/**
	 * Sources for a question or topic that names no passage ("AI search"), so that several commentaries answer together:
	 *  1. what the library says on the passages suggested for the question (see WWBS_Prompts::find_messages), taking
	 *     turns between the passages, up to about two thirds of the budget;
	 *  2. then the passages that share the question's most telling words.
	 * At most two from any one work.
	 */
	public static function for_question( $question, $budget = 24000, $refs = array(), $words = array() ) {
		$out      = array();
		$seen     = array();
		$per_work = array();
		$used     = 0;
		$take     = function ( $h, $why, $limit ) use ( &$out, &$seen, &$per_work, &$used ) {
			$key = $h['pack'] . ':' . $h['i'];
			$n   = isset( $per_work[ $h['src'] ] ) ? $per_work[ $h['src'] ] : 0;
			if ( isset( $seen[ $key ] ) || $n >= self::PER_WORK || count( $out ) >= 14 ) {
				return;
			}
			$p = WWBS_Library::passage( $h['pack'], $h['i'] );
			if ( ! $p || '' === trim( $p['text'] ) || ( $out && $used + strlen( $p['text'] ) > $limit ) ) {
				return;
			}
			$p['why']              = $why;
			$p['score']            = round( $h['score'], 4 );
			$out[]                 = $p;
			$seen[ $key ]          = 1;
			$used                 += strlen( $p['text'] );
			$per_work[ $h['src'] ] = $n + 1;
		};
		$lists = array();
		foreach ( array_slice( $refs, 0, 4 ) as $ref ) {
			$lists[] = array_values( array_filter( WWBS_Library::by_ref( $ref, 12, 2 ), function ( $h ) { return $h['score'] >= 0.3; } ) );
		}
		for ( $i = 0; $i < 12; $i++ ) {
			foreach ( $lists as $list ) {
				if ( isset( $list[ $i ] ) ) {
					$take( $list[ $i ], 'verses', $budget * 0.66 );
				}
			}
		}
		$text  = trim( $question . ' ' . implode( ' ', $words ) );
		$count = count( array_unique( WWBS_Text::tokenize( $text ) ) );
		// The passages suggested lead; word matches are looser, so only a few are added when the passages gave plenty.
		$room = count( $out ) >= 4 ? 3 : 8;
		$from = count( $out );
		foreach ( $count ? WWBS_Library::by_words( $text, 60, true ) : array() as $h ) {
			if ( $used >= $budget * 0.95 || count( $out ) - $from >= $room ) {
				break;
			}
			$take( $h, 'words', $budget );
		}
		return $out;
	}

	// Characters of source text to send, by length (about 4 characters a token).
	const BUDGET   = array( 'short' => 16000, 'standard' => 32000, 'extended' => 60000 );
	const PER_WORK = 2;
	const K        = 20;

	/**
	 * $q: [ ref (stored form), passageText, topic, question, mode, length ]
	 * Returns passages (as WWBS_Library::passage) each with 'why' ("verses" or "words") and 'score'.
	 */
	public static function sources( $q, $budget = 0 ) {
		$modes = WWBS_Prompts::modes();
		$mode  = isset( $modes[ $q['mode'] ] ) ? $modes[ $q['mode'] ] : $modes['devotional'];
		$max   = $budget ? $budget : ( isset( self::BUDGET[ $q['length'] ] ) ? self::BUDGET[ $q['length'] ] : self::BUDGET['standard'] );
		$get   = function ( $k ) use ( $q ) { return isset( $q[ $k ] ) ? (string) $q[ $k ] : ''; };

		$by_ref    = WWBS_Library::by_ref( $q['ref'], 80 );
		$all_words = WWBS_Library::by_words( implode( ' ', array_filter( array( $get( 'passageText' ), $get( 'topic' ), $get( 'question' ) ) ) ), 80 );
		$best      = $all_words ? $all_words[0]['score'] : 0;
		$on_verses = count( array_filter( $by_ref, function ( $h ) { return $h['score'] >= 0.3; } ) );
		$contempl  = in_array( 'contemplative', $mode['wants'], true );
		$classics  = 0;
		$others    = 0;
		$words     = array();
		foreach ( $all_words as $h ) {
			if ( $h['score'] < $best * 0.45 ) {
				continue;
			}
			if ( 'contemplative' === $h['cat'] ) {
				if ( ( $contempl || $on_verses < 3 ) && $h['hits'] >= 2 && $classics++ < ( $contempl ? 3 : 2 ) ) {
					$words[] = $h;
				}
			} elseif ( $on_verses < 3 && $h['hits'] >= 6 && $others++ < 3 ) {
				$words[] = $h;
			}
		}

		$fused = array();
		$add   = function ( $list, $weight, $why ) use ( &$fused ) {
			foreach ( $list as $rank => $h ) {
				$key = $h['pack'] . ':' . $h['i'];
				if ( ! isset( $fused[ $key ] ) ) {
					$fused[ $key ] = array_merge( $h, array( 'key' => $key, 'score' => 0, 'close' => 0, 'why' => array() ) );
				}
				$fused[ $key ]['score'] += $weight / ( self::K + $rank + 1 ) * ( 'verses' === $why ? 0.5 + $h['score'] : 1 );
				if ( 'verses' === $why ) {
					$fused[ $key ]['close'] = max( $fused[ $key ]['close'], $h['score'] );
				}
				if ( ! in_array( $why, $fused[ $key ]['why'], true ) ) {
					$fused[ $key ]['why'][] = $why;
				}
			}
		};
		$add( $by_ref, 2, 'verses' );
		$add( $words, 0.6, 'words' );
		foreach ( $fused as $k => $f ) {
			$w = array_search( $f['cat'], $mode['wants'], true );
			if ( false !== $w ) {
				$fused[ $k ]['score'] *= $w < 2 ? 1.5 : 1.25;
			}
		}
		// Passages on these very verses (or close to them) always come before the rest.
		$order = function ( $a, $b ) {
			$ca = $a['close'] >= 0.5 ? 1 : 0;
			$cb = $b['close'] >= 0.5 ? 1 : 0;
			if ( $ca !== $cb ) {
				return $cb - $ca;
			}
			if ( $a['score'] === $b['score'] ) {
				return strcmp( $a['key'], $b['key'] );
			}
			return $b['score'] > $a['score'] ? 1 : -1;
		};
		$ranked = array_values( $fused );
		usort( $ranked, $order );

		$chosen   = array();
		$per_work = array();
		$used     = 0;
		$take     = function ( $h ) use ( &$chosen, &$per_work, &$used, $max ) {
			if ( isset( $chosen[ $h['key'] ] ) ) {
				return;
			}
			$n = isset( $per_work[ $h['src'] ] ) ? $per_work[ $h['src'] ] : 0;
			if ( $n >= self::PER_WORK ) {
				return;
			}
			$p = WWBS_Library::passage( $h['pack'], $h['i'] );
			if ( ! $p || '' === trim( $p['text'] ) ) {
				return;
			}
			if ( $used + strlen( $p['text'] ) > $max && $chosen ) {
				return;
			}
			$h['p']               = $p;
			$chosen[ $h['key'] ]  = $h;
			$used                += strlen( $p['text'] );
			$per_work[ $h['src'] ] = $n + 1;
		};
		// First, the best of each kind the mode wants (if any is reasonably relevant), then the rest in order.
		$top = array_slice( $ranked, 0, 40 );
		foreach ( $mode['wants'] as $cat ) {
			foreach ( $top as $h ) {
				if ( $h['cat'] === $cat && ( $h['close'] > 0 || count( $h['why'] ) > 1 ) ) {
					$take( $h );
					break;
				}
			}
		}
		foreach ( $ranked as $h ) {
			if ( $used >= $max * 0.95 ) {
				break;
			}
			$take( $h );
		}
		$list = array_values( $chosen );
		usort( $list, $order );
		$out = array();
		foreach ( $list as $h ) {
			$p          = $h['p'];
			$p['why']   = in_array( 'verses', $h['why'], true ) ? 'verses' : 'words';
			$p['score'] = round( $h['score'], 4 );
			$out[]      = $p;
		}
		return $out;
	}
}
