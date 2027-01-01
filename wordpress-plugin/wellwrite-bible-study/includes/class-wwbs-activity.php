<?php
/**
 * The record of what each student has done: chapters read, commentaries looked at and opened, searches, studies
 * written, AI searches, follow-up questions. Kept so a training provider can show, student by student and date by
 * date, how the tool was used.
 *
 * Table {prefix}wwbs_activity, one row per action. Rows are only ever added: nothing in the plugin edits or deletes
 * them (a student "deleting" a study hides it from their own list; the study and its record stay). Each row carries
 * the time (UTC, from the server's clock, never the browser's), who (id, plus login and name as they were then, so
 * the record still reads if the account is later removed), what kind of action, a plain description, the details as
 * JSON, the study it belongs to if any, and where it happened (the page or lesson, and its LearnDash course).
 *
 * The full text of every study, its sources, the checks' findings and the whole conversation are in
 * {prefix}wwbs_studies; the record points to them.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WWBS_Activity {
	/** Every kind of action recorded, as an administrator reads it. */
	const KINDS = array(
		'session'    => 'Opened WellWrite',
		'read'       => 'Read the Bible',
		'commentary' => 'Looked at commentaries',
		'opened'     => 'Opened a commentary',
		'search'     => 'Searched the commentaries',
		'study'      => 'Wrote a study (AI)',
		'ai_search'  => 'AI search',
		'question'   => 'Follow-up question (AI)',
		'failed'     => 'AI request failed',
		'reopened'   => 'Reopened a saved study',
		'removed'    => 'Removed a study from their list',
	);

	private static $post = 0;

	public static function table() {
		return WWBS_Library::table( 'activity' );
	}

	/** Where the student is: the page or lesson the plugin is on (sent by the page with each request, and checked). */
	public static function set_place( $post_id ) {
		$post_id    = (int) $post_id;
		self::$post = $post_id > 0 && get_post_status( $post_id ) ? $post_id : 0;
	}
	public static function place() {
		$course = 0;
		if ( self::$post && function_exists( 'learndash_get_course_id' ) ) {
			$course = (int) learndash_get_course_id( self::$post );
		}
		return array( 'post_id' => self::$post, 'course_id' => $course );
	}

	/**
	 * Add a row. $again: don't record the same action (same kind and description) by the same person again within
	 * this many seconds, so paging back and forth doesn't fill the record with repeats.
	 */
	public static function log( $kind, $label, $detail = array(), $study_id = 0, $again = 0, $user_id = 0 ) {
		global $wpdb;
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( ! $user_id || ! isset( self::KINDS[ $kind ] ) ) {
			return;
		}
		$label = trim( preg_replace( '/\s+/u', ' ', (string) $label ) );
		$label = mb_strlen( $label ) > 250 ? mb_substr( $label, 0, 249 ) . '…' : $label;
		if ( $again ) {
			$key = 'wwbs_seen_' . $user_id . '_' . md5( $kind . '|' . $label );
			if ( get_transient( $key ) ) {
				return;
			}
			set_transient( $key, 1, $again );
		}
		$user            = get_userdata( $user_id );
		$place           = self::place();
		$detail          = is_array( $detail ) ? $detail : array();
		$detail['plugin'] = WWBS_VERSION;
		$wpdb->insert(
			self::table(),
			array(
				'user_id'    => $user_id,
				'user_login' => $user ? $user->user_login : '',
				'user_name'  => $user ? $user->display_name : '',
				'at'         => current_time( 'mysql', true ),
				'kind'       => $kind,
				'label'      => $label,
				'detail'     => wp_json_encode( $detail ),
				'study_id'   => (int) $study_id,
				'post_id'    => $place['post_id'],
				'course_id'  => $place['course_id'],
			)
		);
	}

	/** The WHERE for a set of filters: [ user, kind, from (Y-m-d), to (Y-m-d), course ], in the site's time zone. */
	private static function where( $f ) {
		global $wpdb;
		$w = array( '1=1' );
		if ( ! empty( $f['user'] ) ) {
			$w[] = $wpdb->prepare( 'user_id = %d', (int) $f['user'] );
		}
		if ( ! empty( $f['kind'] ) && isset( self::KINDS[ $f['kind'] ] ) ) {
			$w[] = $wpdb->prepare( 'kind = %s', $f['kind'] );
		}
		if ( ! empty( $f['course'] ) ) {
			$w[] = $wpdb->prepare( 'course_id = %d', (int) $f['course'] );
		}
		foreach ( array( 'from' => array( '>=', ' 00:00:00' ), 'to' => array( '<=', ' 23:59:59' ) ) as $k => $op ) {
			if ( ! empty( $f[ $k ] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $f[ $k ] ) ) {
				$w[] = $wpdb->prepare( "at {$op[0]} %s", get_gmt_from_date( $f[ $k ] . $op[1] ) );   // phpcs:ignore WordPress.DB.PreparedSQL
			}
		}
		return implode( ' AND ', $w );
	}

	public static function count( $f ) {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() . ' WHERE ' . self::where( $f ) );   // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/** Rows, newest first (oldest first for an export). */
	public static function rows( $f, $limit = 50, $offset = 0, $oldest_first = false ) {
		global $wpdb;
		return (array) $wpdb->get_results( 'SELECT * FROM ' . self::table() . ' WHERE ' . self::where( $f ) . ' ORDER BY id ' . ( $oldest_first ? 'ASC' : 'DESC' ) . $wpdb->prepare( ' LIMIT %d OFFSET %d', $limit, $offset ), ARRAY_A );   // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/** Everyone who has a record: [ id => "Name (login)" ], by name. */
	public static function people() {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( 'SELECT user_id, MAX(user_login) AS l, MAX(user_name) AS n FROM ' . self::table() . ' GROUP BY user_id', ARRAY_A ) as $r ) {
			$u                            = get_userdata( (int) $r['user_id'] );
			$out[ (int) $r['user_id'] ] = $u ? $u->display_name . ' (' . $u->user_login . ')' : $r['n'] . ' (' . $r['l'] . ', account removed)';
		}
		asort( $out, SORT_NATURAL | SORT_FLAG_CASE );
		return $out;
	}

	/** A row's time in the site's time zone, e.g. "2 Jan 2027, 8:16 am". */
	public static function when( $gmt, $format = 'j M Y, g:i a' ) {
		return get_date_from_gmt( $gmt, $format );
	}

	/** The details of a row as a short line an auditor can read. */
	public static function describe( $row ) {
		$d    = json_decode( (string) $row['detail'], true );
		$d    = is_array( $d ) ? $d : array();
		$bits = array();
		if ( ! empty( $d['kind'] ) ) {
			$bits[] = $d['kind'];
		}
		if ( ! empty( $d['length'] ) ) {
			$bits[] = $d['length'] . ' length';
		}
		if ( isset( $d['found'] ) ) {
			$bits[] = (int) $d['found'] . ' found';
		}
		if ( ! empty( $d['looked'] ) ) {
			$bits[] = 'looked in ' . implode( '; ', (array) $d['looked'] );
		}
		if ( ! empty( $d['works'] ) ) {
			$bits[] = 'sources: ' . implode( '; ', (array) $d['works'] );
		}
		if ( isset( $d['flags'] ) && $d['flags'] ) {
			$bits[] = (int) $d['flags'] . ' point' . ( 1 === (int) $d['flags'] ? '' : 's' ) . ' flagged by the checks';
		}
		if ( ! empty( $d['model'] ) ) {
			$bits[] = 'model ' . $d['model'];
		}
		if ( ! empty( $d['error'] ) ) {
			$bits[] = $d['error'];
		}
		return implode( ' · ', $bits );
	}

	/** Where a row happened: "Lesson title (Course title)", or "". */
	public static function where_label( $row ) {
		$post   = (int) $row['post_id'] ? get_the_title( (int) $row['post_id'] ) : '';
		$course = (int) $row['course_id'] && (int) $row['course_id'] !== (int) $row['post_id'] ? get_the_title( (int) $row['course_id'] ) : '';
		return trim( $post . ( $course ? ' (' . $course . ')' : '' ) );
	}

	/** Send the record as a spreadsheet file (CSV) and stop. */
	public static function export( $f ) {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="wellwrite-record-' . current_time( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" );   // so Excel reads the accents and dashes correctly
		fputcsv( $out, array( 'Record no.', 'Date (' . wp_timezone_string() . ')', 'Time', 'Student', 'Login', 'User ID', 'Action', 'Description', 'Details', 'Page or lesson', 'Course', 'Study no.', 'Date and time (UTC)' ) );
		$safe = function ( $v ) {   // a cell starting with = + - @ could be run as a formula by a spreadsheet
			$v = (string) $v;
			return preg_match( '/^[=+\-@\t\r]/', $v ) ? "'" . $v : $v;
		};
		for ( $offset = 0; ; $offset += 500 ) {
			$rows = self::rows( $f, 500, $offset, true );
			foreach ( $rows as $r ) {
				fputcsv(
					$out,
					array_map(
						$safe,
						array(
							$r['id'],
							self::when( $r['at'], 'Y-m-d' ),
							self::when( $r['at'], 'H:i:s' ),
							$r['user_name'],
							$r['user_login'],
							$r['user_id'],
							self::KINDS[ $r['kind'] ],
							$r['label'],
							self::describe( $r ),
							(int) $r['post_id'] ? get_the_title( (int) $r['post_id'] ) : '',
							(int) $r['course_id'] ? get_the_title( (int) $r['course_id'] ) : '',
							(int) $r['study_id'] ? $r['study_id'] : '',
							$r['at'],
						)
					)
				);
			}
			if ( count( $rows ) < 500 ) {
				break;
			}
		}
		fclose( $out );
		exit;
	}
}
