<?php
/**
 * Bible references as the library stores them: [book, chapterFrom, verseFrom, chapterTo, verseTo].
 * book is 0–65; a verse of 0 means the whole chapter ("Psalm 23" = [18, 23, 0, 23, 0]).
 * A port of the app's src/study/refs.js; keep the two in step.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WWBS_Refs {
	const BIG = 999;
	private static $data = null;

	private static function data() {
		if ( null === self::$data ) {
			$j          = json_decode( (string) file_get_contents( WWBS_DIR . 'data/books.json' ), true );
			self::$data = is_array( $j ) ? $j : array( 'books' => array(), 'abbr' => array() );
		}
		return self::$data;
	}

	/** [ { name, chapters } … ] */
	public static function books() {
		$d = self::data();
		return $d['books'];
	}

	/** The last verse of a chapter (0 if there is no such chapter). */
	public static function last_verse( $b, $c ) {
		$books = self::books();
		return isset( $books[ $b ]['verses'][ $c - 1 ] ) ? (int) $books[ $b ]['verses'][ $c - 1 ] : 0;
	}

	/**
	 * A reference kept inside the Bible: one that starts past the end of its chapter is refused (null), and one that
	 * only ends past it is brought back to the last verse. One verse over is let through, because some translations
	 * number the end of a chapter differently (3 John has 15 verses in some, 14 in others).
	 */
	public static function inside( $r ) {
		$r  = self::norm( $r );
		$n1 = self::last_verse( $r[0], $r[1] );
		$n2 = self::last_verse( $r[0], $r[3] );
		if ( ! $n1 || ! $n2 || $r[3] < $r[1] || $r[2] > $n1 + 1 ) {
			return null;
		}
		if ( $r[4] > $n2 + 1 ) {
			$r[4] = $n2;
		}
		return $r;
	}

	public static function book_name( $b ) {
		$books = self::books();
		return isset( $books[ $b ] ) ? $books[ $b ]['name'] : '?';
	}

	private static function book_key( $s ) {
		$s = strtolower( trim( (string) $s ) );
		$s = preg_replace( '/^(iii|third)\s*/', '3', $s );
		$s = preg_replace( '/^(ii|second)\s*/', '2', $s );
		$s = preg_replace( '/^(i|first)\s+/', '1', $s );
		return preg_replace( '/[^a-z0-9]/', '', $s );
	}

	/** A book as people type it ("1 Cor", "I John", "Psalm", "Matt") → its number, or -1. */
	public static function find_book( $text ) {
		$k = self::book_key( $text );
		if ( '' === $k || preg_match( '/^\d+$/', $k ) ) {
			return -1;
		}
		$d = self::data();
		if ( isset( $d['abbr'][ $k ] ) ) {
			return (int) $d['abbr'][ $k ];
		}
		$hits = array();
		foreach ( $d['books'] as $i => $b ) {
			$f = self::book_key( $b['name'] );
			if ( $f === $k ) {
				return $i;
			}
			if ( strlen( $k ) >= 3 && 0 === strpos( $f, $k ) ) {
				$hits[] = $i;
			}
		}
		return 1 === count( $hits ) ? $hits[0] : -1;
	}

	public static function norm( $r ) {
		$b  = (int) $r[0];
		$c1 = (int) $r[1];
		$v1 = isset( $r[2] ) ? (int) $r[2] : 0;
		if ( ! isset( $r[3] ) || null === $r[3] ) {
			return array( $b, $c1, $v1, $c1, $v1 );
		}
		$c2 = (int) $r[3] ? (int) $r[3] : $c1;
		$v2 = isset( $r[4] ) ? (int) $r[4] : 0;
		return array( $b, $c1, $v1, $c2, $v2 );
	}

	// Positions as numbers, so ranges compare simply: chapter × 1000 + verse (a whole chapter runs 0 to 999).
	public static function lo( $r ) {
		return $r[1] * 1000 + $r[2];
	}
	public static function hi( $r ) {
		return $r[3] * 1000 + ( $r[4] ? $r[4] : self::BIG );
	}

	public static function overlaps( $a, $b ) {
		$a = self::norm( $a );
		$b = self::norm( $b );
		return $a[0] === $b[0] && self::lo( $a ) <= self::hi( $b ) && self::lo( $b ) <= self::hi( $a );
	}

	/** About how many verses a reference covers (a whole chapter counts as 30). */
	public static function span( $r ) {
		$r = self::norm( $r );
		if ( $r[1] === $r[3] ) {
			return $r[2] ? max( 1, $r[4] - $r[2] + 1 ) : 30;
		}
		return ( $r[3] - $r[1] + 1 ) * 30;
	}

	/**
	 * How closely a stored reference matches the passage being studied: 0 (not at all) to 1.
	 * A note on exactly these verses beats one on a few around them, which beats one on the whole chapter.
	 */
	public static function closeness( $stored, $passage ) {
		if ( ! self::overlaps( $stored, $passage ) ) {
			return 0;
		}
		$s      = self::span( $stored );
		$p      = self::span( $passage );
		$a      = self::norm( $stored );
		$q      = self::norm( $passage );
		$shared = max( 1, min( self::hi( $a ), self::hi( $q ) ) - max( self::lo( $a ), self::lo( $q ) ) + 1 );
		$cover  = min( 1, ( $a[1] === $a[3] && $q[1] === $q[3] && $a[2] && $q[2] ) ? $shared / $p : 0.5 );
		$tight  = min( 1, $p / $s );
		return 0.15 + 0.85 * ( 0.6 * $tight + 0.4 * $cover );
	}

	/** "Matthew 11:28–30", "Psalm 23", "John 3:16–4:2". */
	public static function label( $r ) {
		$r    = self::norm( $r );
		$name = preg_replace( '/^Psalms$/', 'Psalm', self::book_name( $r[0] ) );
		if ( ! $r[2] ) {
			return $r[1] === $r[3] ? "$name {$r[1]}" : "$name {$r[1]}–{$r[3]}";
		}
		if ( $r[1] === $r[3] ) {
			return $r[2] === $r[4] ? "$name {$r[1]}:{$r[2]}" : "$name {$r[1]}:{$r[2]}–{$r[4]}";
		}
		return "$name {$r[1]}:{$r[2]}–{$r[3]}:{$r[4]}";
	}

	private static function num( $t ) {
		if ( preg_match( '/^\d+$/', $t ) ) {
			return (int) $t;
		}
		$roman = array( 'i' => 1, 'v' => 5, 'x' => 10, 'l' => 50, 'c' => 100 );
		$s     = strtolower( $t );
		$n     = 0;
		$len   = strlen( $s );
		for ( $i = 0; $i < $len; $i++ ) {
			if ( ! isset( $roman[ $s[ $i ] ] ) ) {
				return 0;
			}
			$a  = $roman[ $s[ $i ] ];
			$b  = ( $i + 1 < $len && isset( $roman[ $s[ $i + 1 ] ] ) ) ? $roman[ $s[ $i + 1 ] ] : 0;
			$n += $a < $b ? -$a : $a;
		}
		return $n;
	}

	/**
	 * One reference as typed: "Mt 11:28-30", "Matt. xi. 28", "Rom 8", "John 3:16–4:2", "1 Cor. 13:4, 5", or a book alone.
	 * Returns a stored reference, or null. Chapters and verses beyond the end of the book are refused.
	 */
	public static function parse( $text ) {
		$s = trim( preg_replace( '/\s+/u', ' ', str_replace( array( '–', '—' ), '-', (string) $text ) ) );
		if ( '' === $s || strlen( $s ) > 80 ) {
			return null;
		}
		$re = '/^((?:[1-3]|i{1,3})\s?[A-Za-z][A-Za-z .]*?|[A-Za-z][A-Za-z .]*?)\.?\s*([0-9]{1,3}|[ivxlc]{1,8})(?:\s?[:.,]\s?([0-9]{1,3})(?:\s?-\s?(?:([0-9]{1,3}|[ivxlc]{1,8})\s?[:.]\s?)?([0-9]{1,3}))?(?:\s?,\s?([0-9]{1,3}))?)?\.?$/i';
		if ( ! preg_match( $re, $s, $m ) ) {
			$b = self::find_book( $s );
			return $b >= 0 ? array( $b, 1, 0, 1, 0 ) : null;
		}
		$b = self::find_book( rtrim( $m[1], '.' ) );
		if ( $b < 0 ) {
			// "Song of Solomon" and the like end in letters a roman numeral could be: try the whole thing as a book.
			$b = self::find_book( $s );
			return $b >= 0 ? array( $b, 1, 0, 1, 0 ) : null;
		}
		$books = self::books();
		$c     = self::num( $m[2] );
		// "Jude 5", "Philemon 4-7": in a book of one chapter, a lone number is a verse.
		if ( 1 === $books[ $b ]['chapters'] && empty( $m[3] ) && $c > 1 && $c <= 200 ) {
			return self::inside( array( $b, 1, $c, 1, $c ) );
		}
		if ( ! $c || $c > $books[ $b ]['chapters'] ) {
			return null;
		}
		$v  = ! empty( $m[3] ) ? (int) $m[3] : 0;
		$c2 = ! empty( $m[4] ) ? self::num( $m[4] ) : $c;
		$v2 = ! empty( $m[5] ) ? (int) $m[5] : $v;
		if ( ! empty( $m[6] ) && empty( $m[5] ) ) {
			$v2 = (int) $m[6];
		}
		if ( ! $v ) {
			return array( $b, $c, 0, $c, 0 );
		}
		if ( $c2 > $books[ $b ]['chapters'] ) {
			$c2 = $c;
			$v2 = $v;
		}
		if ( $c2 < $c || ( $c2 === $c && $v2 < $v ) ) {
			$c2 = $c;
			$v2 = $v;
		}
		return self::inside( array( $b, $c, $v, $c2, $v2 ) );
	}

	/** A reference sent by the page ([b, c1, v1, c2, v2] of whole numbers, inside the Bible) made safe, or null. */
	public static function clean( $r ) {
		if ( ! is_array( $r ) || count( $r ) < 2 ) {
			return null;
		}
		$r     = self::norm( array_map( 'intval', array_values( $r ) ) );
		$books = self::books();
		if ( ! isset( $books[ $r[0] ] ) ) {
			return null;
		}
		$max = $books[ $r[0] ]['chapters'];
		if ( $r[1] < 1 || $r[1] > $max || $r[3] < $r[1] || $r[3] > $max || $r[2] < 0 || $r[4] < 0 || $r[2] > 200 || $r[4] > 200 ) {
			return null;
		}
		if ( $r[1] === $r[3] && $r[2] && $r[4] < $r[2] ) {
			$r[4] = $r[2];
		}
		if ( $r[3] - $r[1] > 2 ) {
			return null;   // a study is on a passage, not a whole book
		}
		return self::inside( $r );
	}

	/**
	 * William Barclay's Daily Study Bible on StudyLight.org for a passage's chapter (New Testament only), or null.
	 * It's in copyright, so this is only ever a link: nothing is fetched, stored or summarised.
	 */
	public static function barclay_link( $r ) {
		$r     = self::norm( $r );
		$books = self::books();
		if ( $r[0] < 39 || ! isset( $books[ $r[0] ] ) || $r[1] < 1 ) {
			return null;
		}
		$slug = str_replace( ' ', '-', strtolower( $books[ $r[0] ]['name'] ) );
		return array(
			'url'   => "https://www.studylight.org/commentaries/eng/dsb/{$slug}-{$r[1]}.html",
			'label' => $books[ $r[0] ]['name'] . ' ' . $r[1],
		);
	}
}
