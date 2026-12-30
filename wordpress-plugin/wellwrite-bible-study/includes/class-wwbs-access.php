<?php
/**
 * Who may use Bible study, and how much. Students must be logged in. The site can open it to every logged-in
 * user, to anyone enrolled in a LearnDash course, or to chosen courses only. Because the site pays for the AI,
 * each student has a daily allowance and the site has a monthly budget.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WWBS_Access {
	public static function learndash() {
		return function_exists( 'sfwd_lms_has_access' );
	}

	/** May this person use Bible study at all? */
	public static function allowed( $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( ! $user_id ) {
			return false;
		}
		if ( user_can( $user_id, 'manage_options' ) ) {
			return true;
		}
		$s = wwbs_settings();
		if ( 'any' === $s['access'] ) {
			return true;
		}
		if ( ! self::learndash() ) {
			return false;   // set to courses only, but LearnDash isn't running: closed rather than open to everyone
		}
		if ( 'courses' === $s['access'] ) {
			foreach ( array_map( 'intval', (array) $s['courses'] ) as $course ) {
				if ( $course && sfwd_lms_has_access( $course, $user_id ) ) {
					return true;
				}
			}
			return false;
		}
		if ( function_exists( 'learndash_user_get_enrolled_courses' ) ) {
			return (bool) learndash_user_get_enrolled_courses( $user_id, array(), true );
		}
		return false;
	}

	private static function today() {
		return current_time( 'Y-m-d' );
	}

	/** How many AI requests of a kind ('study' or 'ask') this person has made today. */
	public static function used_today( $user_id, $kind ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . WWBS_Library::table( 'usage' ) . ' WHERE user_id = %d AND day = %s AND kind = %s', $user_id, self::today(), $kind ) );
	}

	/** What the site has spent this month, in US dollars, and how many requests that was. */
	public static function month() {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT COALESCE(SUM(cost),0) AS usd, COUNT(*) AS n FROM ' . WWBS_Library::table( 'usage' ) . ' WHERE day >= %s', current_time( 'Y-m-01' ) ), ARRAY_A );
		return array( 'usd' => $row ? (float) $row['usd'] : 0, 'requests' => $row ? (int) $row['n'] : 0 );
	}

	/** What's left of today's allowance: [ studies, asks ] (null = no limit for this person). */
	public static function left( $user_id ) {
		if ( user_can( $user_id, 'manage_options' ) ) {
			return array( 'studies' => null, 'asks' => null );
		}
		$s = wwbs_settings();
		return array(
			'studies' => max( 0, (int) $s['studies_a_day'] - self::used_today( $user_id, 'study' ) ),
			'asks'    => max( 0, (int) $s['asks_a_day'] - self::used_today( $user_id, 'ask' ) ),
		);
	}

	/**
	 * Take one from today's allowance before the AI is asked (so several requests at once can't slip past the limit).
	 * Returns the record's id, or a WP_Error saying why not. Call settle() when the cost is known, or refund() if it failed.
	 */
	public static function spend( $user_id, $kind ) {
		global $wpdb;
		$s = wwbs_settings();
		if ( (float) $s['monthly_budget'] > 0 ) {
			$m = self::month();
			if ( $m['usd'] >= (float) $s['monthly_budget'] ) {
				return new WP_Error( 'wwbs_budget', 'This site’s AI budget for the month has been used. The Bible and the commentaries are still here to read; AI studies return next month.' );
			}
		}
		$left = self::left( $user_id );
		$key  = 'study' === $kind ? 'studies' : 'asks';
		if ( null !== $left[ $key ] && $left[ $key ] < 1 ) {
			return new WP_Error( 'wwbs_limit', 'study' === $kind ? 'You’ve written today’s studies. The Bible and the commentaries are still here to read, and you can write more tomorrow.' : 'You’ve asked today’s follow-up questions. You can ask more tomorrow.' );
		}
		$wpdb->insert( WWBS_Library::table( 'usage' ), array( 'user_id' => $user_id, 'day' => self::today(), 'kind' => $kind, 'cost' => 0 ) );
		return (int) $wpdb->insert_id;
	}
	public static function settle( $id, $cost ) {
		global $wpdb;
		$wpdb->update( WWBS_Library::table( 'usage' ), array( 'cost' => (float) $cost ), array( 'id' => (int) $id ) );
	}
	public static function refund( $id ) {
		global $wpdb;
		$wpdb->delete( WWBS_Library::table( 'usage' ), array( 'id' => (int) $id ) );
	}
}
