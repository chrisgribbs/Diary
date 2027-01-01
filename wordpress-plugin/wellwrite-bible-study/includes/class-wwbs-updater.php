<?php
/**
 * Updates from inside WordPress. The plugin isn't on wordpress.org, so it tells WordPress where its newer versions
 * are: a small file, update.json, beside the zip on the GitHub release "wp-plugin" (built by the repository's
 * wp-plugin workflow on every change). With that, WordPress treats it like any other plugin: it appears under
 * Dashboard → Updates and on the Plugins page with "update now", "View details" and "Enable auto-updates".
 *
 * The plugin's header carries "Update URI: https://github.com/chrisgribbs/Diary", which makes WordPress ask the
 * filter update_plugins_github.com (below) instead of wordpress.org, so a plugin of the same name there can
 * never be offered in its place.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WWBS_Updater {
	const SLUG  = 'wellwrite-bible-study';
	const FEED  = 'https://github.com/chrisgribbs/Diary/releases/download/wp-plugin/update.json';
	const CACHE = 'wwbs_update_feed';

	public static function init() {
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'offer' ), 10, 2 );
		add_filter( 'plugins_api', array( __CLASS__, 'details' ), 10, 3 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'forget' ) );
	}

	/** The plugin's file as WordPress names it: wellwrite-bible-study/wellwrite-bible-study.php. */
	public static function file() {
		return plugin_basename( WWBS_DIR . 'wellwrite-bible-study.php' );
	}
	public static function forget() {
		delete_site_transient( self::CACHE );
	}

	/**
	 * What the release says is newest: [ version, package, requires, requires_php, tested, released, changes ],
	 * or a WP_Error. Remembered for six hours (an error for ten minutes), unless $fresh.
	 */
	public static function latest( $fresh = false ) {
		$cached = $fresh ? false : get_site_transient( self::CACHE );
		if ( is_array( $cached ) ) {
			return isset( $cached['error'] ) ? new WP_Error( 'wwbs_update', $cached['error'] ) : $cached;
		}
		$url = defined( 'WWBS_UPDATE_FEED' ) ? WWBS_UPDATE_FEED : self::FEED;
		$res = wp_remote_get( $url, array( 'timeout' => 15, 'headers' => array( 'Accept' => 'application/json' ) ) );
		$j   = is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ? null : json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $j ) || empty( $j['version'] ) || empty( $j['package'] ) || ! preg_match( '/^\d+(\.\d+){1,3}$/', (string) $j['version'] ) || 0 !== strpos( (string) $j['package'], 'https://' ) && ! defined( 'WWBS_UPDATE_FEED' ) ) {
			$why = 'Couldn’t reach the update server (github.com)' . ( is_wp_error( $res ) ? ': ' . $res->get_error_message() : '' ) . '. Try again in a few minutes.';
			set_site_transient( self::CACHE, array( 'error' => $why ), 10 * MINUTE_IN_SECONDS );
			return new WP_Error( 'wwbs_update', $why );
		}
		$out = array(
			'version'      => (string) $j['version'],
			'package'      => esc_url_raw( (string) $j['package'] ),
			'requires'     => isset( $j['requires'] ) ? (string) $j['requires'] : '',
			'requires_php' => isset( $j['requires_php'] ) ? (string) $j['requires_php'] : '',
			'tested'       => isset( $j['tested'] ) ? (string) $j['tested'] : '',
			'released'     => isset( $j['released'] ) ? (string) $j['released'] : '',
			'changes'      => isset( $j['changes'] ) && is_array( $j['changes'] ) ? $j['changes'] : array(),
		);
		set_site_transient( self::CACHE, $out, 6 * HOUR_IN_SECONDS );
		return $out;
	}

	/** Is a newer version waiting? Returns it, false if this is the newest, or a WP_Error. */
	public static function waiting( $fresh = false ) {
		$l = self::latest( $fresh );
		if ( is_wp_error( $l ) ) {
			return $l;
		}
		return version_compare( $l['version'], WWBS_VERSION, '>' ) ? $l : false;
	}

	/** WordPress asking "is there an update?" for plugins whose Update URI is on github.com. */
	public static function offer( $update, $plugin_data ) {
		if ( empty( $plugin_data['UpdateURI'] ) || false === stripos( $plugin_data['UpdateURI'], 'github.com/chrisgribbs/Diary' ) ) {
			return $update;
		}
		$l = self::latest();
		if ( is_wp_error( $l ) ) {
			return $update;
		}
		return array(
			'id'           => 'https://github.com/chrisgribbs/Diary',
			'slug'         => self::SLUG,
			'version'      => $l['version'],
			'url'          => 'https://github.com/chrisgribbs/Diary/releases/tag/wp-plugin',
			'package'      => $l['package'],
			'tested'       => $l['tested'],
			'requires'     => $l['requires'],
			'requires_php' => $l['requires_php'],
		);
	}

	/** "View details" on the Plugins and Updates pages. */
	public static function details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || self::SLUG !== $args->slug ) {
			return $result;
		}
		$l = self::latest();
		if ( is_wp_error( $l ) ) {
			return $result;
		}
		$log = '';
		foreach ( $l['changes'] as $c ) {
			if ( empty( $c['version'] ) ) {
				continue;
			}
			$log .= '<h4>' . esc_html( $c['version'] ) . '</h4><ul>';
			foreach ( (array) ( isset( $c['notes'] ) ? $c['notes'] : array() ) as $n ) {
				$log .= '<li>' . esc_html( $n ) . '</li>';
			}
			$log .= '</ul>';
		}
		return (object) array(
			'name'          => 'WellWrite Bible Study',
			'slug'          => self::SLUG,
			'version'       => $l['version'],
			'author'        => 'Chris Gribble',
			'homepage'      => 'https://github.com/chrisgribbs/Diary/releases/tag/wp-plugin',
			'requires'      => $l['requires'],
			'requires_php'  => $l['requires_php'],
			'tested'        => $l['tested'],
			'last_updated'  => $l['released'],
			'download_link' => $l['package'],
			'sections'      => array(
				'description' => '<p>A Bible reader, a library of free commentaries, and AI-written studies drawn only from that library, for logged-in students.</p>',
				'changelog'   => '' !== $log ? $log : '<p>See the release page.</p>',
			),
		);
	}

	/** Look now, and have WordPress refresh its own list so the Plugins and Updates pages agree. */
	public static function check_now() {
		self::forget();
		$w = self::waiting( true );
		delete_site_transient( 'update_plugins' );
		if ( function_exists( 'wp_update_plugins' ) ) {
			wp_update_plugins();
		}
		return $w;
	}

	/** The link that updates the plugin straight away (WordPress's own updater). */
	public static function update_url() {
		return wp_nonce_url( self_admin_url( 'update.php?action=upgrade-plugin&plugin=' . rawurlencode( self::file() ) ), 'upgrade-plugin_' . self::file() );
	}

	/** Does WordPress update this plugin by itself? */
	public static function auto() {
		return in_array( self::file(), (array) get_site_option( 'auto_update_plugins', array() ), true );
	}
	public static function set_auto( $on ) {
		$list = array_values( array_diff( (array) get_site_option( 'auto_update_plugins', array() ), array( self::file() ) ) );
		if ( $on ) {
			$list[] = self::file();
		}
		update_site_option( 'auto_update_plugins', $list );
	}
}
