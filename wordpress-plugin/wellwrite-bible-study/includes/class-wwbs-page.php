<?php
/**
 * The [wellwrite] shortcode (also answers to its first name, [wellwrite_bible_study]): the reader, the commentaries and the studies, for a logged-in student.
 * Options: passage="John 15" (where to open), version="web".
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WWBS_Page {
	private static $shown = false;

	public static function init() {
		add_shortcode( 'wellwrite', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'wellwrite_bible_study', array( __CLASS__, 'shortcode' ) );   // its first name; pages that use it keep working
	}

	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'passage' => '', 'version' => 'web' ), $atts, 'wellwrite_bible_study' );
		if ( ! is_user_logged_in() ) {
			return '<div class="wwbs-gate"><p>Please <a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">log in</a> to use WellWrite.</p></div>';
		}
		if ( ! WWBS_Access::allowed() ) {
			return '<div class="wwbs-gate"><p>WellWrite is for students enrolled in a course here.</p></div>';
		}
		if ( self::$shown ) {
			return '';   // one to a page
		}
		self::$shown = true;
		$uid         = get_current_user_id();
		$post_id     = (int) get_the_ID();
		$state       = get_user_meta( $uid, 'wwbs_state', true );
		$settings    = wwbs_settings();
		WWBS_Activity::set_place( $post_id );
		WWBS_Activity::log( 'session', 'Opened WellWrite', array(), 0, 30 * MINUTE_IN_SECONDS );
		$start       = '' !== $atts['passage'] ? WWBS_Refs::parse( $atts['passage'] ) : null;
		$modes       = array();
		foreach ( WWBS_Prompts::modes() as $id => $m ) {
			$modes[] = array( 'id' => $id, 'label' => $m['label'], 'about' => $m['about'] );
		}
		$lengths = array();
		foreach ( WWBS_Prompts::lengths() as $id => $l ) {
			$lengths[] = array( 'id' => $id, 'label' => $l['label'], 'words' => $l['words'] );
		}
		wp_enqueue_style( 'wwbs', WWBS_URL . 'assets/app.css', array(), WWBS_VERSION );
		wp_enqueue_script( 'wwbs', WWBS_URL . 'assets/app.js', array(), WWBS_VERSION, true );
		wp_add_inline_script(
			'wwbs',
			'window.WWBS = ' . wp_json_encode(
				array(
					'rest'     => esc_url_raw( rest_url( WWBS_Rest::NS ) ),
					'nonce'    => wp_create_nonce( 'wp_rest' ),
					'versions' => WWBS_Bible::versions(),
					'version'  => (string) $atts['version'],
					'books'    => WWBS_Refs::books(),
					'start'    => $start ? $start : array( 42, 1, 0, 1, 0 ),
					'modes'    => $modes,
					'lengths'  => $lengths,
					'library'  => WWBS_Library::installed(),
					'hasPacks' => WWBS_Library::has_packs(),
					'ai'       => WWBS_OpenRouter::has_key(),
					'left'     => WWBS_Access::left( $uid ),
					'post'     => $post_id,
					'fixed'    => (bool) $start,                               // the page names its passage, so don't return to another
					'state'    => is_array( $state ) ? $state : null,         // where this student was last time
					'writing'  => WWBS_Studies::writing( $uid ),              // a study still being written from before
					'notice'   => (string) $settings['record_notice'],
					'admin'    => current_user_can( 'manage_options' ) ? WWBS_Admin::url() : '',
				)
			) . ';',
			'before'
		);
		return '<div id="wwbs-app" class="wwbs alignwide"><noscript>WellWrite needs JavaScript turned on.</noscript></div>';
	}
}
