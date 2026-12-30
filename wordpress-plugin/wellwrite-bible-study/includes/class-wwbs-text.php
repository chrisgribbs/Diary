<?php
/**
 * Words: the same tokens the library was built with (src/study/library.js), and the flattening the checks use.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WWBS_Text {
	// Letters and digits of the scripts the library meets (Latin, Greek, Cyrillic, Hebrew), as in src/study/text.js.
	const LETTERS = 'A-Za-z0-9\x{00C0}-\x{024F}\x{1E00}-\x{1EFF}\x{0370}-\x{03FF}\x{1F00}-\x{1FFF}\x{0400}-\x{04FF}\x{0590}-\x{05FF}';

	private static $stop = null;

	private static function stop() {
		if ( null === self::$stop ) {
			$words      = 'the and that his for with was not but him they this from have which shall all are you thou thee thy said unto them were their one there what when who will would been has had into out upon also our your more than then its may can these those such very even only any some other most own same should could did does being made make like well how where why whom whose here now yet ever never every each both few much many must might let things thing said say says says it’s ' .
				'shall hath doth thus therefore wherefore because though although while whereas since until before after above below under over again further once';
			self::$stop = array_flip( preg_split( '/\s+/', $words ) );
		}
		return self::$stop;
	}

	private static function stem( $w ) {
		$n = strlen( $w );
		if ( $n > 5 && 'ing' === substr( $w, -3 ) ) {
			return substr( $w, 0, -3 );
		}
		if ( $n > 4 && 'ed' === substr( $w, -2 ) ) {
			return substr( $w, 0, -2 );
		}
		if ( $n > 4 && 'es' === substr( $w, -2 ) ) {
			return substr( $w, 0, -2 );
		}
		if ( $n > 3 && 's' === substr( $w, -1 ) && 'ss' !== substr( $w, -2 ) ) {
			return substr( $w, 0, -1 );
		}
		return $w;
	}

	/** Without accents: é → e, ἐν → εν; Hebrew points taken off. */
	public static function deaccent( $s ) {
		$s = (string) $s;
		if ( class_exists( 'Normalizer' ) ) {
			$d = Normalizer::normalize( $s, Normalizer::FORM_D );
			if ( false !== $d && null !== $d ) {
				$s = $d;
			}
		} else {
			$s = remove_accents( $s );
		}
		$out = preg_replace( '/[\x{0300}-\x{036F}\x{0591}-\x{05C7}]/u', '', $s );
		return null === $out ? $s : $out;
	}

	/** Words worth searching on: lower case, no accents, no common little words, plain stems. */
	public static function tokenize( $text ) {
		$out  = array();
		$stop = self::stop();
		foreach ( preg_split( '/[^a-z]+/', strtolower( self::deaccent( $text ) ) ) as $w ) {
			if ( strlen( $w ) > 2 && ! isset( $stop[ $w ] ) ) {
				$out[] = self::stem( $w );
			}
		}
		return $out;
	}

	/** Letters only, lower case, no accents, Greek final sigma made ordinary, quotes made plain: for comparing wording. */
	public static function flat( $s ) {
		$s = mb_strtolower( self::deaccent( $s ), 'UTF-8' );
		$s = str_replace( array( 'ς', '‘', '’', '`', '´' ), array( 'σ', "'", "'", "'", "'" ), $s );
		$s = preg_replace( '/[^' . self::LETTERS . '\']+/u', ' ', $s );
		return trim( (string) $s );
	}
}
