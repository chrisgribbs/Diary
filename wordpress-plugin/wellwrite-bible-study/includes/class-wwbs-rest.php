<?php
/**
 * What the page asks the site for (REST routes under /wp-json/wwbs/v1). Every route needs a logged-in student
 * who is allowed to use Bible study (see WWBS_Access); nothing here answers a visitor.
 *
 *   GET  ref?text=                       a typed reference → where it is
 *   GET  chapter?v=&b=&c=                a chapter of a Bible version
 *   GET  commentary?b=&c=&v1=&v2=        what the library's works say on those verses (or the whole chapter)
 *   GET  passage?id=                     one commentary passage in full, with its credit
 *   GET  search?q=                       the library by keyword
 *   POST study                           write a study (the answer streams as it's written)
 *   POST answer                          "AI search": a question or topic answered from the library (streams)
 *   GET  study/<id>   DELETE study/<id>  a saved study
 *   POST study/<id>/ask                  a follow-up question (streams)
 *   GET  studies                         my saved studies (and any study still being written)
 *   POST state                           remember where I am (passage, version, tab, open study), to return to
 *
 * Reading, looking at commentaries, searching and every AI request are written to the record (WWBS_Activity).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WWBS_Rest {
	const NS = 'wwbs/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function may( $req = null ) {
		if ( $req instanceof WP_REST_Request ) {   // which page or lesson this is happening on, for the record
			WWBS_Activity::set_place( $req->get_header( 'x_wwbs_post' ) );
		}
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'wwbs_login', 'Please log in to use WellWrite.', array( 'status' => 401 ) );
		}
		if ( ! WWBS_Access::allowed() ) {
			return new WP_Error( 'wwbs_access', 'WellWrite is for students enrolled in a course here.', array( 'status' => 403 ) );
		}
		return true;
	}

	public static function routes() {
		$r = function ( $path, $method, $fn ) {
			register_rest_route( self::NS, $path, array( 'methods' => $method, 'callback' => array( __CLASS__, $fn ), 'permission_callback' => array( __CLASS__, 'may' ) ) );
		};
		$r( '/ref', 'GET', 'ref' );
		$r( '/chapter', 'GET', 'chapter' );
		$r( '/commentary', 'GET', 'commentary' );
		$r( '/passage', 'GET', 'passage' );
		$r( '/search', 'GET', 'search' );
		$r( '/studies', 'GET', 'studies' );
		$r( '/state', 'POST', 'state' );
		$r( '/study', 'POST', 'study' );
		$r( '/answer', 'POST', 'answer' );
		$r( '/study/(?P<id>\d+)', 'GET', 'study_get' );
		$r( '/study/(?P<id>\d+)', 'DELETE', 'study_delete' );
		$r( '/study/(?P<id>\d+)/ask', 'POST', 'ask' );
	}

	private static function bad( $message, $status = 400 ) {
		return new WP_Error( 'wwbs_bad', $message, array( 'status' => $status ) );
	}

	public static function ref( $req ) {
		$r = WWBS_Refs::parse( (string) $req['text'] );
		if ( ! $r ) {
			// The chapter is real but the verse isn't: say how far the chapter goes.
			if ( preg_match( '/^(.+?\d+)\s?[:.,]\s?\d/u', trim( (string) $req['text'] ), $m ) ) {
				$ch = WWBS_Refs::parse( $m[1] );
				if ( $ch && ! $ch[2] ) {
					return self::bad( WWBS_Refs::label( $ch ) . ' has ' . WWBS_Refs::last_verse( $ch[0], $ch[1] ) . ' verses. Check the verse number.' );
				}
			}
			return self::bad( 'That reference wasn’t recognised. Try something like “Matthew 11:28–30”.' );
		}
		return array( 'ref' => $r, 'label' => WWBS_Refs::label( $r ), 'last' => WWBS_Refs::last_verse( $r[0], $r[1] ) );
	}

	public static function chapter( $req ) {
		$b     = (int) $req['b'];
		$c     = (int) $req['c'];
		$v     = (string) $req['v'];
		$books = WWBS_Refs::books();
		if ( ! isset( $books[ $b ] ) || $c < 1 || $c > $books[ $b ]['chapters'] ) {
			return self::bad( 'That chapter isn’t in the Bible.', 404 );
		}
		$out = array( 'b' => $b, 'c' => $c, 'label' => WWBS_Refs::label( array( $b, $c, 0, $c, 0 ) ), 'copyright' => '', 'fums' => '' );
		if ( isset( WWBS_Bible::BUILT_IN[ $v ] ) ) {
			$out['copyright'] = WWBS_Bible::BUILT_IN[ $v ]['name'] . '. Public domain.';
			$out['v']      = $v;
			$out['blocks'] = WWBS_Bible::chapter( $v, $b, $c );
			WWBS_Activity::log( 'read', $out['label'] . ' (' . WWBS_Bible::BUILT_IN[ $v ]['abbr'] . ')', array(), 0, 10 * MINUTE_IN_SECONDS );
			return $out;
		}
		if ( ! preg_match( '/^[A-Za-z0-9-]{4,64}$/', $v ) ) {
			return self::bad( 'That Bible version isn’t available here.', 404 );
		}
		$ch = WWBS_ApiBible::chapter( $v, $b, $c );
		if ( is_wp_error( $ch ) ) {
			return self::bad( $ch->get_error_message(), 502 );
		}
		$abbr = $v;
		foreach ( WWBS_Bible::versions() as $ver ) {
			if ( $ver['id'] === $v ) {
				$abbr = $ver['abbr'] ? $ver['abbr'] : $ver['name'];
			}
		}
		WWBS_Activity::log( 'read', $out['label'] . ' (' . $abbr . ')', array(), 0, 10 * MINUTE_IN_SECONDS );
		return array_merge( $out, array( 'v' => $v ), $ch );
	}

	/** A short opening of a passage, for lists. */
	private static function snippet( $text, $n = 260 ) {
		$t = trim( preg_replace( '/\s+/u', ' ', str_replace( '**', '', (string) $text ) ) );
		if ( mb_strlen( $t ) <= $n ) {
			return $t;
		}
		$cut = mb_substr( $t, 0, $n );
		$sp  = mb_strrpos( $cut, ' ' );
		return ( $sp > $n * 0.6 ? mb_substr( $cut, 0, $sp ) : $cut ) . '…';
	}

	private static function listed( $hits ) {
		$out = array();
		$wide = array();
		foreach ( $hits as $h ) {
			$wide[ $h['pack'] . ':' . $h['i'] ] = ! empty( $h['wide'] );
		}
		foreach ( WWBS_Library::passages( $hits ) as $p ) {
			$out[] = array( 'wide' => ! empty( $wide[ $p['id'] ] ), 'id' => $p['id'], 'author' => $p['author'], 'work' => $p['work'], 'year' => $p['year'], 'section' => $p['section'], 'category' => $p['category'], 'snippet' => self::snippet( $p['text'] ), 'length' => mb_strlen( $p['text'] ) );
		}
		return $out;
	}

	public static function commentary( $req ) {
		$ref = WWBS_Refs::clean( array( (int) $req['b'], (int) $req['c'], (int) $req['v1'], (int) $req['c'], (int) $req['v2'] ? (int) $req['v2'] : (int) $req['v1'] ) );
		if ( ! $ref ) {
			return self::bad( 'That passage isn’t in the Bible.', 404 );
		}
		// What is about these verses first. Then the wider chapter: a few from each work, and of those the parts that
		// share the passage's own words, so a long chapter's opening pages don't stand in for the part that matters.
		$near = array();
		$wide = array();
		foreach ( WWBS_Library::by_ref( $ref, 400, 60 ) as $h ) {
			$k = $h['pack'] . $h['src'];
			if ( $h['wide'] ) {
				$wide[] = $h;
			} elseif ( ( isset( $near[ $k ] ) ? count( $near[ $k ] ) : 0 ) < 6 ) {
				$near[ $k ][] = $h;
			}
		}
		$hits = $near ? call_user_func_array( 'array_merge', array_values( $near ) ) : array();
		usort( $hits, function ( $a, $b ) { return $a['score'] === $b['score'] ? ( $a['i'] - $b['i'] ) : ( $b['score'] > $a['score'] ? 1 : -1 ); } );
		if ( $wide ) {
			$p     = WWBS_Bible::passage( $ref );
			$words = array();
			foreach ( WWBS_Library::by_words( $p['passageText'], 600 ) as $h ) {
				$words[ $h['pack'] . ':' . $h['i'] ] = $h['score'];
			}
			foreach ( $wide as $n => $h ) {
				$k                   = $h['pack'] . ':' . $h['i'];
				$wide[ $n ]['words'] = isset( $words[ $k ] ) ? $words[ $k ] : 0;
			}
			usort( $wide, function ( $a, $b ) { return $a['words'] === $b['words'] ? ( $a['i'] - $b['i'] ) : ( $b['words'] > $a['words'] ? 1 : -1 ); } );
			$per = array();
			foreach ( $wide as $h ) {
				$k         = $h['pack'] . $h['src'];
				$per[ $k ] = isset( $per[ $k ] ) ? $per[ $k ] + 1 : 1;
				if ( $per[ $k ] <= 2 ) {
					$hits[] = $h;
				}
			}
		}
		$items = self::listed( array_slice( $hits, 0, 80 ) );
		if ( ! empty( $req['seen'] ) ) {   // the page says the student has the Commentaries tab in front of them
			WWBS_Activity::log( 'commentary', 'Commentaries on ' . WWBS_Refs::label( $ref ), array( 'found' => count( $items ) ), 0, 10 * MINUTE_IN_SECONDS );
		}
		return array( 'ref' => $ref, 'label' => WWBS_Refs::label( $ref ), 'items' => $items, 'library' => WWBS_Library::has_packs() );
	}

	public static function passage( $req ) {
		$p = WWBS_Library::by_id( (string) $req['id'] );
		if ( ! $p ) {
			return self::bad( 'That passage isn’t in the library.', 404 );
		}
		unset( $p['src'] );
		WWBS_Activity::log( 'opened', ( 'Tyndale House Publishers' === $p['author'] ? $p['work'] : $p['author'] . ', ' . $p['work'] ) . ( $p['section'] ? ': ' . $p['section'] : '' ), array( 'passage' => $p['id'] ), 0, 10 * MINUTE_IN_SECONDS );
		return $p;
	}

	public static function search( $req ) {
		$q = trim( mb_substr( (string) $req['q'], 0, 200 ) );
		if ( mb_strlen( $q ) < 3 ) {
			return self::bad( 'Type a word or two to search for.' );
		}
		$hits = array_filter( WWBS_Library::by_words( $q, 40 ), function ( $h ) use ( $q ) { return $h['hits'] >= min( 2, count( array_unique( WWBS_Text::tokenize( $q ) ) ) ); } );
		$items = self::listed( array_slice( array_values( $hits ), 0, 30 ) );
		WWBS_Activity::log( 'search', $q, array( 'found' => count( $items ) ), 0, MINUTE_IN_SECONDS );
		return array( 'items' => $items );
	}

	public static function studies() {
		return array( 'items' => WWBS_Studies::history( get_current_user_id() ), 'left' => WWBS_Access::left( get_current_user_id() ), 'writing' => WWBS_Studies::writing( get_current_user_id() ) );
	}

	/** Where the student is, kept with their account so the page opens there next time, on any device. */
	public static function state( $req ) {
		$p   = $req->get_json_params();
		$ref = WWBS_Refs::clean( isset( $p['ref'] ) ? $p['ref'] : null );
		$v   = isset( $p['v'] ) && preg_match( '/^[A-Za-z0-9-]{2,64}$/', (string) $p['v'] ) ? (string) $p['v'] : 'web';
		$tab = isset( $p['tab'] ) && in_array( $p['tab'], array( 'bible', 'commentary', 'study', 'ask', 'mine' ), true ) ? $p['tab'] : 'commentary';
		update_user_meta( get_current_user_id(), 'wwbs_state', array( 'ref' => $ref, 'v' => $v, 'tab' => $tab, 'study' => isset( $p['study'] ) ? (int) $p['study'] : 0, 'answer' => isset( $p['answer'] ) ? (int) $p['answer'] : 0 ) );
		return array( 'saved' => true );
	}

	public static function study_get( $req ) {
		$s = WWBS_Studies::get( (int) $req['id'], get_current_user_id() );
		if ( $s && ! empty( $req['reopen'] ) && 'done' === $s['status'] ) {
			WWBS_Activity::log( 'reopened', ( $s['title'] ? $s['title'] . ' · ' : '' ) . $s['label'], array( 'kind' => $s['modeLabel'] ), $s['id'], 10 * MINUTE_IN_SECONDS );
		}
		return $s ? $s : self::bad( 'That study couldn’t be found.', 404 );
	}

	public static function study_delete( $req ) {
		return array( 'deleted' => WWBS_Studies::forget( (int) $req['id'], get_current_user_id() ) );
	}

	/**
	 * Begin a streamed answer (server-sent events) and return the function that sends each event. The study carries on
	 * and is saved even if the student's connection drops; the page then asks for it by its id.
	 */
	private static function stream() {
		ignore_user_abort( true );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 600 );
		}
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: text/event-stream; charset=utf-8' );
		header( 'X-Accel-Buffering: no' );   // ask nginx not to hold the answer back
		header( 'Content-Encoding: none' );
		$last = 0;
		return function ( $event, $data ) use ( &$last ) {
			if ( 'beat' === $event ) {
				if ( time() - $last < 5 ) {
					return;
				}
				echo ": still working\n\n";
			} else {
				echo 'event: ' . $event . "\ndata: " . wp_json_encode( $data ) . "\n\n";
			}
			$last = time();
			if ( function_exists( 'ob_flush' ) && ob_get_level() ) {
				@ob_flush();
			}
			flush();
		};
	}

	public static function study( $req ) {
		$p   = $req->get_json_params();
		$ref = WWBS_Refs::clean( isset( $p['ref'] ) ? $p['ref'] : null );
		if ( ! $ref ) {
			return self::bad( 'Choose a passage first: a chapter, or a few verses of one.' );
		}
		$emit = self::stream();
		WWBS_Studies::generate( get_current_user_id(), array( 'ref' => $ref, 'mode' => isset( $p['mode'] ) ? (string) $p['mode'] : '', 'length' => isset( $p['length'] ) ? (string) $p['length'] : '' ), $emit );
		exit;
	}

	/** "AI search": a question or topic answered from the library (streams like a study). */
	public static function answer( $req ) {
		$p    = $req->get_json_params();
		$emit = self::stream();
		WWBS_Studies::search( get_current_user_id(), isset( $p['question'] ) ? (string) $p['question'] : '', $emit );
		exit;
	}

	public static function ask( $req ) {
		$p    = $req->get_json_params();
		$emit = self::stream();
		WWBS_Studies::ask( get_current_user_id(), (int) $req['id'], isset( $p['question'] ) ? (string) $p['question'] : '', $emit );
		exit;
	}
}
