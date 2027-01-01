<?php
/**
 * More Bible versions from API.Bible (https://api.bible), with the site's own API.Bible key.
 *
 * API.Bible's terms, as they apply here: the free plan is for non-commercial sites; every app has its own key;
 * each passage shown is reported to their fair-use system (FUMS), which the page does from the reader's browser;
 * the version's copyright line is shown with the text; and text may be cached but must be refreshed within 30 days.
 * Nothing from API.Bible is ever sent to the AI.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WWBS_ApiBible {
	const BASE       = 'https://rest.api.bible/v1';
	const CODES      = 'GEN EXO LEV NUM DEU JOS JDG RUT 1SA 2SA 1KI 2KI 1CH 2CH EZR NEH EST JOB PSA PRO ECC SNG ISA JER LAM EZK DAN HOS JOL AMO OBA JON MIC NAM HAB ZEP HAG ZEC MAL MAT MRK LUK JHN ACT ROM 1CO 2CO GAL EPH PHP COL 1TH 2TH 1TI 2TI TIT PHM HEB JAS 1PE 2PE 1JN 2JN 3JN JUD REV';
	const CACHE_DAYS = 14;   // well inside API.Bible's 30-day refresh rule

	public static function key() {
		if ( defined( 'WWBS_APIBIBLE_KEY' ) && WWBS_APIBIBLE_KEY ) {
			return (string) WWBS_APIBIBLE_KEY;
		}
		return (string) get_option( 'wwbs_apibible_key', '' );
	}
	public static function has_key() {
		return '' !== self::key();
	}

	private static function get( $path, $key = null ) {
		$res = wp_remote_get(
			untrailingslashit( defined( 'WWBS_APIBIBLE_BASE' ) ? WWBS_APIBIBLE_BASE : self::BASE ) . $path,
			array( 'timeout' => 20, 'headers' => array( 'api-key' => null === $key ? self::key() : $key, 'accept' => 'application/json' ) )
		);
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'wwbs_apibible', 'API.Bible couldn’t be reached. Try again in a moment.' );
		}
		$code = wp_remote_retrieve_response_code( $res );
		if ( 401 === $code || 403 === $code ) {
			return new WP_Error( 'wwbs_apibible', 'API.Bible didn’t accept the key, or this version isn’t included in its plan.' );
		}
		if ( 404 === $code ) {
			return new WP_Error( 'wwbs_apibible', 'That chapter isn’t in this Bible version.' );
		}
		if ( 429 === $code ) {
			return new WP_Error( 'wwbs_apibible', 'This month’s allowance from API.Bible has run out. The World English Bible and King James Version are still here.' );
		}
		$j = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( $code < 200 || $code > 299 || ! is_array( $j ) ) {
			return new WP_Error( 'wwbs_apibible', 'API.Bible error ' . $code );
		}
		return $j;
	}

	/** Does this key work? Returns true or a WP_Error. */
	public static function check( $key ) {
		if ( ! preg_match( '/^[A-Za-z0-9_-]{8,128}$/', $key ) ) {
			return new WP_Error( 'wwbs_apibible', 'That doesn’t look like an API.Bible key.' );
		}
		$j = self::get( '/bibles?language=eng', $key );
		return is_wp_error( $j ) ? $j : true;
	}

	/** The English versions this key may show: [ { id, name, abbr } ], kept for a day. */
	public static function available() {
		$cached = get_transient( 'wwbs_ab_list' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$j = self::get( '/bibles?language=eng' );
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		$out = array();
		foreach ( (array) ( isset( $j['data'] ) ? $j['data'] : array() ) as $b ) {
			if ( empty( $b['id'] ) || ! preg_match( '/^[A-Za-z0-9-]{4,64}$/', $b['id'] ) ) {
				continue;
			}
			$abbr  = isset( $b['abbreviationLocal'] ) ? $b['abbreviationLocal'] : ( isset( $b['abbreviation'] ) ? $b['abbreviation'] : '' );
			$out[] = array(
				'id'   => $b['id'],
				'name' => sanitize_text_field( isset( $b['nameLocal'] ) ? $b['nameLocal'] : ( isset( $b['name'] ) ? $b['name'] : $b['id'] ) ),
				'abbr' => sanitize_text_field( $abbr ),
			);
		}
		usort( $out, function ( $a, $b ) { return strcasecmp( $a['name'], $b['name'] ); } );
		set_transient( 'wwbs_ab_list', $out, DAY_IN_SECONDS );
		return $out;
	}

	/** Is this one of the versions the site has chosen to offer? */
	public static function offered( $id ) {
		$s = wwbs_settings();
		foreach ( (array) $s['apibible'] as $v ) {
			if ( isset( $v['id'] ) && $v['id'] === $id ) {
				return true;
			}
		}
		return false;
	}

	/** A chapter: { blocks, copyright, fums } (fums is the token the page reports), or a WP_Error. */
	public static function chapter( $id, $b, $c ) {
		$codes = explode( ' ', self::CODES );
		if ( ! self::has_key() || ! self::offered( $id ) || ! isset( $codes[ $b ] ) ) {
			return new WP_Error( 'wwbs_apibible', 'That Bible version isn’t available here.' );
		}
		$tkey   = 'wwbs_ab_' . md5( "$id|$b|$c" );
		$cached = get_transient( $tkey );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$j = self::get( "/bibles/$id/chapters/{$codes[$b]}.$c?content-type=json&include-notes=false&include-titles=true&include-chapter-numbers=false&include-verse-numbers=true&include-verse-spans=false&fums-version=3" );
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		$data = isset( $j['data'] ) ? $j['data'] : array();
		$copy = isset( $data['copyright'] ) ? trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $data['copyright'] ) ) ) : '';
		$out  = array(
			'blocks'    => self::to_blocks( isset( $data['content'] ) ? $data['content'] : array() ),
			'copyright' => function_exists( 'mb_substr' ) ? mb_substr( $copy, 0, 600 ) : substr( $copy, 0, 600 ),
			'fums'      => isset( $j['meta']['fumsToken'] ) ? (string) $j['meta']['fumsToken'] : '',
		);
		set_transient( $tkey, $out, self::CACHE_DAYS * DAY_IN_SECONDS );
		return $out;
	}

	/** API.Bible's JSON content → the reader's blocks (a port of toBlocks in the app's src/apibible.js). */
	public static function to_blocks( $content ) {
		$blocks = array();
		$verse  = 0;
		foreach ( is_array( $content ) ? $content : array() as $para ) {
			$style = isset( $para['attrs']['style'] ) ? $para['attrs']['style'] : 'p';
			$parts = array();
			$verse = self::text_of( isset( $para['items'] ) ? $para['items'] : null, $parts, $verse );
			$clean = array();
			foreach ( $parts as $p ) {
				$t = trim( preg_replace( '/\s+/u', ' ', $p[1] ) );
				if ( '' !== $t ) {
					$clean[] = array( $p[0], $t );
				}
			}
			if ( ! $clean ) {
				continue;
			}
			$joined = implode( ' ', array_map( function ( $x ) { return $x[1]; }, $clean ) );
			if ( preg_match( '/^(s\d?|ms\d?|mr|d|r|sp|mt\d?)$/', $style ) ) {
				$blocks[] = array( 'h', $joined );
			} elseif ( preg_match( '/^(q\d?|qc|qr|qm\d?|qa)$/', $style ) ) {
				$line = array( $clean[0][0], $joined );
				$n    = count( $blocks );
				if ( $n && 'q' === $blocks[ $n - 1 ][0] ) {
					$blocks[ $n - 1 ][1][] = $line;
				} else {
					$blocks[] = array( 'q', array( $line ) );
				}
			} else {
				$blocks[] = array( 'p', $clean );
			}
		}
		return $blocks;
	}

	private static function text_of( $node, &$out, $verse ) {
		if ( ! is_array( $node ) ) {
			return $verse;
		}
		if ( ! isset( $node['type'] ) && ! isset( $node['name'] ) && ! isset( $node['items'] ) ) {   // a list of nodes
			foreach ( $node as $n ) {
				$verse = self::text_of( $n, $out, $verse );
			}
			return $verse;
		}
		if ( isset( $node['type'] ) && 'text' === $node['type'] ) {
			$v = $verse;
			if ( ! empty( $node['attrs']['verseId'] ) ) {
				$bits = explode( '.', (string) $node['attrs']['verseId'] );
				$v    = isset( $bits[2] ) && (int) $bits[2] ? (int) $bits[2] : $verse;
			}
			$t = isset( $node['text'] ) ? (string) $node['text'] : '';
			if ( '' === trim( $t ) ) {
				return $v;
			}
			$n = count( $out );
			if ( $n && $out[ $n - 1 ][0] === $v ) {
				$out[ $n - 1 ][1] .= $t;
			} else {
				$out[] = array( $v, $t );
			}
			return $v;
		}
		$name  = isset( $node['name'] ) ? $node['name'] : '';
		$style = isset( $node['attrs']['style'] ) ? $node['attrs']['style'] : '';
		if ( 'note' === $name || 'verse' === $name || preg_match( '/^(f|x|fe)$/', $style ) ) {
			return $verse;
		}
		return self::text_of( isset( $node['items'] ) ? $node['items'] : null, $out, $verse );
	}
}
