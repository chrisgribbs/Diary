<?php
/**
 * The Bible text. Built in: the World English Bible and the King James Version (both public domain), one small
 * file per book. Other versions come from API.Bible when the site has its own key (see WWBS_ApiBible).
 * Studies always quote the World English Bible, so no copyrighted translation is ever sent to the AI.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WWBS_Bible {
	const BUILT_IN = array(
		'web' => array( 'name' => 'World English Bible', 'abbr' => 'WEB' ),
		'kjv' => array( 'name' => 'King James Version', 'abbr' => 'KJV' ),
	);
	private static $cache = array();
	private static $flat  = null;

	/** Every version a student can read: [ { id, name, abbr, builtin } ]. */
	public static function versions() {
		$out   = array();
		$names = array();
		foreach ( self::BUILT_IN as $id => $v ) {
			$names[] = array( $v['name'], $v['abbr'] );
			$out[] = array( 'id' => $id, 'name' => $v['name'], 'abbr' => $v['abbr'], 'builtin' => true );
		}
		if ( WWBS_ApiBible::has_key() ) {
			$s = wwbs_settings();
			foreach ( (array) $s['apibible'] as $v ) {
				// A version already built in isn't offered twice.
				if ( ! empty( $v['id'] ) && ! in_array( array( $v['name'], $v['abbr'] ), $names, true ) ) {
					$out[] = array( 'id' => $v['id'], 'name' => $v['name'], 'abbr' => $v['abbr'], 'builtin' => false );
				}
			}
		}
		return $out;
	}

	private static function book( $version, $b ) {
		$k = "$version:$b";
		if ( ! isset( self::$cache[ $k ] ) ) {
			$file              = WWBS_DIR . 'data/' . $version . '/' . sprintf( '%02d', $b ) . '.json';
			$j                 = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null;
			self::$cache       = array( $k => is_array( $j ) ? $j : array() );   // one book in memory at a time
		}
		return self::$cache[ $k ];
	}

	/** A chapter of a built-in version: blocks of ['h', heading] | ['p', [[verse, text]…]] | ['q', [[verse, line]…]], or null. */
	public static function chapter( $version, $b, $c ) {
		if ( ! isset( self::BUILT_IN[ $version ] ) ) {
			return null;
		}
		$book = self::book( $version, (int) $b );
		return isset( $book[ $c - 1 ] ) ? $book[ $c - 1 ] : null;
	}

	/** The verses from..to of a chapter as one string (prose joined with spaces, poetry a line per line). */
	private static function verses( $b, $c, $from, $to ) {
		$ch = self::chapter( 'web', $b, $c );
		if ( ! $ch ) {
			return '';
		}
		$out = '';
		foreach ( $ch as $block ) {
			if ( 'h' === $block[0] ) {
				continue;
			}
			foreach ( $block[1] as $vt ) {
				if ( $vt[0] < $from || $vt[0] > $to ) {
					continue;
				}
				$out .= '' === $out ? $vt[1] : ( 'q' === $block[0] ? "\n" : ' ' ) . $vt[1];
			}
		}
		return $out;
	}

	/** What a study needs to know about a passage: { ref, label, passageText, translation }, in the World English Bible. */
	public static function passage( $ref ) {
		$r    = WWBS_Refs::norm( $ref );
		$text = '';
		if ( $r[1] === $r[3] ) {
			$text = self::verses( $r[0], $r[1], $r[2] ? $r[2] : 1, $r[2] ? $r[4] : 200 );
		} else {
			for ( $c = $r[1]; $c <= $r[3]; $c++ ) {
				$v = self::verses( $r[0], $c, $c === $r[1] ? ( $r[2] ? $r[2] : 1 ) : 1, $c === $r[3] ? ( $r[4] ? $r[4] : 200 ) : 200 );
				if ( '' !== $v ) {
					$text .= ( '' === $text ? '' : "\n\n" ) . $v;
				}
			}
		}
		return array( 'ref' => $r, 'label' => WWBS_Refs::label( $r ), 'passageText' => $text, 'translation' => 'World English Bible' );
	}

	/** Is this wording (its first eight words) somewhere in the World English Bible? For checking quotations. */
	public static function in_bible( $phrase ) {
		$words = preg_split( '/\s+/', WWBS_Text::flat( $phrase ), -1, PREG_SPLIT_NO_EMPTY );
		if ( count( $words ) < 4 ) {
			return false;
		}
		if ( null === self::$flat ) {
			self::$flat = (string) @file_get_contents( WWBS_DIR . 'data/web-flat.txt' );
		}
		return false !== strpos( self::$flat, implode( ' ', array_slice( $words, 0, 8 ) ) );
	}
}
