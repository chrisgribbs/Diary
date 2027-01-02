<?php
/**
 * Plugin Name:       WellWrite
 * Description:       A Bible reader, a library of free commentaries and study guides, and AI-written studies drawn only from that library. For logged-in students; works with LearnDash. Add it to a page or lesson with [wellwrite].
 * Version:           0.6.1
 * Requires at least: 5.9
 * Requires PHP:      7.4
 * Author:            Chris Gribble
 * Update URI:        https://github.com/chrisgribbs/Diary
 * License:           MIT (code). The library texts and Bible versions keep their own licences; see the credits shown with each.
 * Text Domain:       wellwrite-bible-study
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WWBS_VERSION', '0.6.1' );
define( 'WWBS_DIR', plugin_dir_path( __FILE__ ) );
define( 'WWBS_URL', plugin_dir_url( __FILE__ ) );
define( 'WWBS_DB_VERSION', '2' );
define( 'WWBS_NOTICE', 'WellWrite keeps a record of the passages and commentaries you open, what you search for, and your AI studies and questions, with the date and time. This site’s administrators can read it, including studies you take off your list. Other students can’t. What you ask the AI goes to an outside AI service, without your name. Please leave out private details about yourself or anyone else.' );

require_once WWBS_DIR . 'includes/class-wwbs-refs.php';
require_once WWBS_DIR . 'includes/class-wwbs-text.php';
require_once WWBS_DIR . 'includes/class-wwbs-bible.php';
require_once WWBS_DIR . 'includes/class-wwbs-apibible.php';
require_once WWBS_DIR . 'includes/class-wwbs-library.php';
require_once WWBS_DIR . 'includes/class-wwbs-importer.php';
require_once WWBS_DIR . 'includes/class-wwbs-retrieve.php';
require_once WWBS_DIR . 'includes/class-wwbs-prompts.php';
require_once WWBS_DIR . 'includes/class-wwbs-verify.php';
require_once WWBS_DIR . 'includes/class-wwbs-openrouter.php';
require_once WWBS_DIR . 'includes/class-wwbs-access.php';
require_once WWBS_DIR . 'includes/class-wwbs-studies.php';
require_once WWBS_DIR . 'includes/class-wwbs-rest.php';
require_once WWBS_DIR . 'includes/class-wwbs-admin.php';
require_once WWBS_DIR . 'includes/class-wwbs-page.php';
require_once WWBS_DIR . 'includes/class-wwbs-updater.php';
require_once WWBS_DIR . 'includes/class-wwbs-activity.php';

/** The plugin's settings, with their defaults. */
function wwbs_settings() {
	$defaults = array(
		'model'          => WWBS_OpenRouter::DEFAULT_MODEL,
		'private_hosts'  => 1,      // ask OpenRouter for hosts that don't keep what is sent
		'access'         => 'any',  // any logged-in user | learndash (any course) | courses (the ones listed)
		'courses'        => array(),
		'studies_a_day'  => 5,
		'asks_a_day'     => 20,
		'monthly_budget' => 20,     // US dollars; 0 means no cap
		'apibible'       => array(), // chosen API.Bible versions: [ { id, name, abbr } ]
		'record_notice'  => WWBS_NOTICE,
	);
	$saved = get_option( 'wwbs_settings', array() );
	if ( is_array( $saved ) && isset( $saved['record_notice'] ) && 'What you read, search for and write here is recorded for your training provider.' === $saved['record_notice'] ) {
		unset( $saved['record_notice'] );   // the wording up to 0.5.0, never changed here: use the fuller one
	}
	return array_merge( $defaults, is_array( $saved ) ? $saved : array() );
}

register_activation_hook( __FILE__, array( 'WWBS_Library', 'create_tables' ) );

add_action(
	'plugins_loaded',
	function () {
		if ( get_option( 'wwbs_db_version' ) !== WWBS_DB_VERSION ) {
			WWBS_Library::create_tables();
		}
		if ( get_option( 'wwbs_corrected' ) !== WWBS_VERSION && WWBS_Library::has_packs() && ! WWBS_Importer::running() ) {
			update_option( 'wwbs_corrected', WWBS_VERSION );   // first, so two visits at once don't both do it
			WWBS_Library::correct();
		}
		WWBS_Rest::init();
		WWBS_Admin::init();
		WWBS_Page::init();
		WWBS_Updater::init();
	}
);

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	/** wp wwbs library [pack …]: download and load the library (all packs, or the ones named). */
	WP_CLI::add_command(
		'wwbs library',
		function ( $args ) {
			$r = WWBS_Importer::start( $args );
			if ( is_wp_error( $r ) ) {
				WP_CLI::error( $r->get_error_message() );
			}
			do {
				$r = WWBS_Importer::step();
				if ( is_wp_error( $r ) ) {
					WP_CLI::error( $r->get_error_message() );
				}
				WP_CLI::log( $r['message'] );
			} while ( empty( $r['done'] ) );
			WP_CLI::success( 'Library ready.' );
		}
	);
}
