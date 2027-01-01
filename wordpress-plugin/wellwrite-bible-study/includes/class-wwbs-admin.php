<?php
/**
 * The "WellWrite" panel in the WordPress dashboard (its own item in the side menu).
 *
 * It is laid out as the four steps to full use, shown across the top of every tab with what is done and what is
 * next: 1 install the library, 2 connect the AI, 3 choose who can use it, 4 add it to a page. "Get started" is the
 * checklist; each step has its own tab; Bible versions is the optional step 5; Student records shows and exports
 * what every student has done (see WWBS_Activity); Updates checks for new versions. Each tab saves only
 * its own settings.
 *
 * OpenRouter is connected by signing in there and pressing Authorize (OAuth with PKCE), so nobody handles a key:
 *   1. "Connect to OpenRouter" makes a one-time secret, keeps it on this server for ten minutes, and sends the
 *      administrator to openrouter.ai/auth with only the secret's SHA-256 and this site's return address.
 *   2. OpenRouter sends them back to /wp-json/wwbs/v1/openrouter with a code. The site checks it is the same
 *      logged-in administrator and the same attempt, swaps the code and the secret for a key, and stores the key.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WWBS_Admin {
	const PAGE = 'wwbs';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'save' ) );
		add_action( 'wp_ajax_wwbs_library', array( __CLASS__, 'ajax_library' ) );
		add_action( 'admin_post_wwbs_or_connect', array( __CLASS__, 'connect' ) );
		add_action( 'admin_post_wwbs_or_disconnect', array( __CLASS__, 'disconnect' ) );
		add_action( 'admin_post_wwbs_make_page', array( __CLASS__, 'make_page' ) );
		add_action( 'admin_post_wwbs_check_updates', array( __CLASS__, 'check_updates' ) );
		add_action( 'admin_post_wwbs_export', array( __CLASS__, 'export' ) );
		add_action( 'save_post', function () { delete_transient( 'wwbs_pages' ); } );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( WWBS_DIR . 'wellwrite-bible-study.php' ), array( __CLASS__, 'link' ) );
	}

	public static function menu() {
		add_menu_page( 'WellWrite', 'WellWrite', 'manage_options', self::PAGE, array( __CLASS__, 'page' ), 'dashicons-book-alt', 58 );
	}
	/** The panel's address, with anything extra for the query string. */
	public static function url( $more = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $more ), admin_url( 'admin.php' ) );
	}
	public static function link( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">Settings</a>' );
		return $links;
	}

	/** The tab to go back to after an action. */
	private static $return = 'ai';

	/** Go back to the panel, showing what happened. */
	private static function back( $text = '', $type = 'success' ) {
		if ( '' !== $text ) {
			self::notice( $text, $type );
		}
		set_transient( 'settings_errors', self::$notes, 30 );
		wp_safe_redirect( self::url( array_filter( array( 'tab' => 'setup' === self::$return ? '' : self::$return, 'settings-updated' => 1 ) ) ) );
		exit;
	}

	/** Step 1 of connecting: off to OpenRouter to sign in and authorise. */
	public static function connect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		check_admin_referer( 'wwbs_or_connect' );
		$verifier = wp_generate_password( 64, false );
		$state    = wp_generate_password( 32, false );
		set_transient( 'wwbs_or_pending_' . get_current_user_id(), array( 'verifier' => $verifier, 'state' => $state ), 10 * MINUTE_IN_SECONDS );
		wp_redirect( WWBS_OpenRouter::auth_url( rest_url( WWBS_Rest::NS . '/openrouter' ), $verifier, $state ) );   // phpcs:ignore WordPress.Security.SafeRedirect -- to openrouter.ai
		exit;
	}

	public static function routes() {
		// Open to the redirect from OpenRouter; who may finish is checked inside (a logged-in administrator with an attempt waiting).
		register_rest_route( WWBS_Rest::NS, '/openrouter', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'connected' ), 'permission_callback' => '__return_true' ) );
	}

	/** Step 2 of connecting: back from OpenRouter with a code. */
	public static function connected( $req ) {
		// A redirect carries the login cookie but no REST nonce, so read the cookie directly.
		$uid = (int) wp_validate_auth_cookie( '', 'logged_in' );
		if ( ! $uid || ! user_can( $uid, 'manage_options' ) ) {
			wp_safe_redirect( wp_login_url( self::url() ) );
			exit;
		}
		wp_set_current_user( $uid );
		$pending = get_transient( 'wwbs_or_pending_' . $uid );
		delete_transient( 'wwbs_or_pending_' . $uid );
		$code  = (string) $req['code'];
		$state = (string) $req['state'];
		if ( ! is_array( $pending ) || '' === $code ) {
			self::back( 'Connecting to OpenRouter didn’t finish (it waits ten minutes at most). Press Connect to try again.', 'error' );
		}
		if ( '' !== $state && ! hash_equals( $pending['state'], $state ) ) {
			self::back( 'That reply from OpenRouter didn’t match this attempt, so it was ignored. Press Connect to try again.', 'error' );
		}
		$key = WWBS_OpenRouter::exchange( $code, $pending['verifier'] );
		if ( is_wp_error( $key ) ) {
			self::back( $key->get_error_message(), 'error' );
		}
		update_option( 'wwbs_openrouter_key', $key, false );
		delete_transient( 'wwbs_or_info' );
		self::back( 'OpenRouter is connected. AI studies are ready.' );
	}

	public static function disconnect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		check_admin_referer( 'wwbs_or_disconnect' );
		delete_option( 'wwbs_openrouter_key' );
		delete_transient( 'wwbs_or_info' );
		self::back( 'OpenRouter is disconnected, and this site has forgotten its key. To cancel the key itself, delete it at openrouter.ai under Keys.' );
	}

	// Messages for the panel's next showing. Kept here (not with add_settings_error) because connecting to OpenRouter
	// finishes on a REST request, where WordPress hasn't loaded its admin functions.
	private static $notes = array();
	private static function notice( $text, $type = 'success' ) {
		self::$notes[] = array( 'setting' => 'wwbs', 'code' => 'wwbs', 'message' => $text, 'type' => $type );
	}

	/** Save the form of one tab: only that tab's settings change. */
	public static function save() {
		if ( ! isset( $_POST['wwbs_save'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'wwbs_settings' );
		$in           = wp_unslash( $_POST );
		$s            = wwbs_settings();
		$tab          = isset( $in['wwbs_tab'] ) ? sanitize_key( $in['wwbs_tab'] ) : '';
		self::$return = $tab;

		if ( 'ai' === $tab ) {
			// A pasted key is checked with OpenRouter before it's kept. Leaving the box empty keeps the connection as it is.
			$key = isset( $in['openrouter_key'] ) ? trim( (string) $in['openrouter_key'] ) : '';
			if ( '' !== $key ) {
				$info = preg_match( '/^sk-or-[\w-]{10,200}$/', $key ) ? WWBS_OpenRouter::key_info( $key ) : new WP_Error( 'wwbs_key', 'That doesn’t look like an OpenRouter key (they start “sk-or-”).' );
				if ( is_wp_error( $info ) ) {
					self::notice( $info->get_error_message(), 'error' );
				} else {
					update_option( 'wwbs_openrouter_key', $key, false );
					delete_transient( 'wwbs_or_info' );
					self::notice( 'OpenRouter accepted the key' . ( $info['label'] ? ' (' . $info['label'] . ')' : '' ) . '.' );
				}
			}
			$model              = isset( $in['model_other'] ) && '' !== trim( (string) $in['model_other'] ) ? trim( (string) $in['model_other'] ) : ( isset( $in['model'] ) ? (string) $in['model'] : '' );
			$s['model']         = preg_match( WWBS_OpenRouter::MODEL_RE, $model ) ? $model : WWBS_OpenRouter::DEFAULT_MODEL;
			$s['private_hosts'] = empty( $in['private_hosts'] ) ? 0 : 1;
		} elseif ( 'students' === $tab ) {
			$access              = isset( $in['access'] ) ? (string) $in['access'] : 'any';
			$s['access']         = in_array( $access, array( 'any', 'learndash', 'courses' ), true ) ? $access : 'any';
			$s['courses']        = isset( $in['courses'] ) ? array_values( array_filter( array_map( 'intval', (array) $in['courses'] ) ) ) : array();
			$s['studies_a_day']  = max( 0, min( 100, (int) ( isset( $in['studies_a_day'] ) ? $in['studies_a_day'] : 5 ) ) );
			$s['asks_a_day']     = max( 0, min( 500, (int) ( isset( $in['asks_a_day'] ) ? $in['asks_a_day'] : 20 ) ) );
			$s['monthly_budget'] = max( 0, round( (float) ( isset( $in['monthly_budget'] ) ? $in['monthly_budget'] : 20 ), 2 ) );
			update_option( 'wwbs_access_set', 1, false );   // step 3 is done once this has been looked at and saved
			if ( 'courses' === $s['access'] && ! $s['courses'] ) {
				self::notice( 'No course is ticked, so only administrators can use WellWrite. Tick at least one course.', 'warning' );
			}
		} elseif ( 'bibles' === $tab ) {
			$akey = isset( $in['apibible_key'] ) ? trim( (string) $in['apibible_key'] ) : '';
			if ( ! empty( $in['apibible_forget'] ) ) {
				delete_option( 'wwbs_apibible_key' );
				delete_transient( 'wwbs_ab_list' );
				$s['apibible'] = array();
				self::notice( 'The API.Bible key was removed.' );
			} elseif ( '' !== $akey ) {
				$ok = WWBS_ApiBible::check( $akey );
				if ( is_wp_error( $ok ) ) {
					self::notice( $ok->get_error_message(), 'error' );
				} else {
					update_option( 'wwbs_apibible_key', $akey, false );
					delete_transient( 'wwbs_ab_list' );
					$list = WWBS_ApiBible::available();
					if ( ! is_wp_error( $list ) && $list && empty( $s['apibible'] ) ) {
						$s['apibible'] = self::popular( $list );
						unset( $in['apibible_shown'] );   // the ticks on the form are from before the key; keep the ones just chosen
						self::notice( 'API.Bible accepted the key. ' . count( $s['apibible'] ) . ' versions are now offered to students (' . implode( ', ', array_map( function ( $v ) { return $v['abbr'] ? $v['abbr'] : $v['name']; }, $s['apibible'] ) ) . '). Change the ticks below if you wish.' );
					} else {
						self::notice( 'API.Bible accepted the key. Tick the versions to offer and save again.' );
					}
				}
			}
			if ( isset( $in['apibible_shown'] ) && WWBS_ApiBible::has_key() ) {
				$list  = WWBS_ApiBible::available();
				$picks = isset( $in['apibible'] ) ? array_map( 'strval', (array) $in['apibible'] ) : array();
				if ( ! is_wp_error( $list ) ) {
					$s['apibible'] = array_values( array_filter( $list, function ( $v ) use ( $picks ) { return in_array( $v['id'], $picks, true ); } ) );
				}
			}
		} elseif ( 'records' === $tab ) {
			$s['record_notice'] = isset( $in['record_notice'] ) ? sanitize_text_field( mb_substr( (string) $in['record_notice'], 0, 300 ) ) : '';
		} elseif ( 'updates' === $tab ) {
			WWBS_Updater::set_auto( ! empty( $in['auto_update'] ) );
		} else {
			return;
		}
		update_option( 'wwbs_settings', $s, false );
		self::notice( 'Saved.' );
		self::back();
	}

	/** One step of loading the library, asked for again and again by the Settings page until it's done. */
	public static function ajax_library() {
		check_ajax_referer( 'wwbs_library' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Not allowed.' ), 403 );
		}
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : 'step';
		if ( 'remove' === $do ) {
			WWBS_Importer::remove( isset( $_POST['pack'] ) ? sanitize_key( wp_unslash( $_POST['pack'] ) ) : '' );
			wp_send_json_success( array( 'done' => true, 'message' => 'Removed.' ) );
		}
		if ( 'start' === $do ) {
			$r = WWBS_Importer::start();
			if ( is_wp_error( $r ) ) {
				wp_send_json_error( array( 'message' => $r->get_error_message() ) );
			}
		}
		$r = WWBS_Importer::step();
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ) );
		}
		wp_send_json_success( $r );
	}

	/** "Create the page for me": a published page holding the shortcode. */
	public static function make_page() {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'publish_pages' ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		check_admin_referer( 'wwbs_make_page' );
		$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'WellWrite', 'post_content' => "<!-- wp:shortcode -->\n[wellwrite]\n<!-- /wp:shortcode -->" ), true );
		delete_transient( 'wwbs_pages' );
		self::$return = 'setup';
		if ( is_wp_error( $id ) ) {
			self::back( 'The page couldn’t be created: ' . $id->get_error_message(), 'error' );
		}
		self::back( 'A “WellWrite” page was created and published. Add it to your menu, or link to it from a course.' );
	}

	/** "Check for updates now". */
	public static function check_updates() {
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		check_admin_referer( 'wwbs_check_updates' );
		self::$return = 'updates';
		$w            = WWBS_Updater::check_now();
		if ( is_wp_error( $w ) ) {
			self::back( $w->get_error_message(), 'error' );
		}
		self::back( $w ? 'Version ' . $w['version'] . ' is available. Press “Update now” below.' : 'You have the newest version (' . WWBS_VERSION . ').', $w ? 'warning' : 'success' );
	}

	/** Published pages, lessons and topics that hold the shortcode: [ { id, title, type } ], looked up at most every two minutes. */
	private static function pages() {
		$found = get_transient( 'wwbs_pages' );
		if ( ! is_array( $found ) ) {
			global $wpdb;
			$found = array();
			$rows  = $wpdb->get_results( "SELECT ID, post_title, post_type FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type NOT IN ('revision','nav_menu_item') AND ( post_content LIKE '%[wellwrite]%' OR post_content LIKE '%[wellwrite %' OR post_content LIKE '%[wellwrite\_bible\_study%' ) ORDER BY ID LIMIT 20" );
			foreach ( (array) $rows as $r ) {
				$type    = get_post_type_object( $r->post_type );
				$found[] = array( 'id' => (int) $r->ID, 'title' => '' !== $r->post_title ? $r->post_title : '(no title)', 'type' => $type ? $type->labels->singular_name : $r->post_type );
			}
			set_transient( 'wwbs_pages', $found, 2 * MINUTE_IN_SECONDS );
		}
		return $found;
	}

	/** The four steps to full use, and whether each is done: [ key => [ n, label, done, tab ] ]. */
	private static function steps() {
		$s = wwbs_settings();
		return array(
			'library'  => array( 'n' => 1, 'label' => 'Install the library', 'done' => WWBS_Library::has_packs(), 'tab' => 'library' ),
			'ai'       => array( 'n' => 2, 'label' => 'Connect the AI', 'done' => WWBS_OpenRouter::has_key(), 'tab' => 'ai' ),
			'students' => array( 'n' => 3, 'label' => 'Choose who can use it', 'done' => (bool) get_option( 'wwbs_access_set' ), 'tab' => 'students' ),
			'page'     => array( 'n' => 4, 'label' => 'Add it to a page', 'done' => (bool) self::pages(), 'tab' => 'setup' ),
			// Not needed for full use (two Bibles are built in), so it never counts as "next".
			'bibles'   => array( 'n' => 5, 'label' => 'More Bible versions', 'done' => WWBS_ApiBible::has_key() && ! empty( $s['apibible'] ), 'tab' => 'bibles', 'optional' => true ),
		);
	}

	const TABS = array( 'setup' => 'Get started', 'library' => '1. Library', 'ai' => '2. AI', 'students' => '3. Students', 'bibles' => '5. Bible versions', 'records' => 'Student records', 'updates' => 'Updates' );

	private static function styles() {
		?>
		<style>
			.wwbs-steps { display: flex; flex-wrap: wrap; gap: 8px; margin: 14px 0 6px; padding: 0; list-style: none; max-width: 1000px; }
			.wwbs-steps li { flex: 1 1 200px; margin: 0; }
			.wwbs-steps a { display: flex; align-items: center; gap: 10px; padding: 10px 12px; background: #fff; border: 1px solid #c3c4c7; border-radius: 6px; text-decoration: none; color: #1d2327; height: 100%; box-sizing: border-box; }
			.wwbs-steps a:hover, .wwbs-steps a:focus { border-color: #2271b1; }
			.wwbs-steps .n { flex: 0 0 28px; height: 28px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-weight: 600; background: #dcdcde; color: #1d2327; }
			.wwbs-steps .done .n { background: #00a32a; color: #fff; }
			.wwbs-steps .next a { border-color: #2271b1; box-shadow: 0 0 0 1px #2271b1; }
			.wwbs-steps .next .n { background: #2271b1; color: #fff; }
			.wwbs-steps small { display: block; color: #50575e; }
			.wwbs-step { background: #fff; border: 1px solid #c3c4c7; border-left: 4px solid #c3c4c7; border-radius: 4px; padding: 14px 18px; margin: 12px 0; max-width: 1000px; box-sizing: border-box; }
			.wwbs-step.done { border-left-color: #00a32a; }
			.wwbs-step.next { border-left-color: #2271b1; }
			.wwbs-step h2 { margin: 0 0 6px; font-size: 1.15em; }
			.wwbs-step p { margin: 6px 0; }
			.wwbs-badge { display: inline-block; font-size: 12px; font-weight: 600; padding: 1px 8px; border-radius: 10px; margin-left: 8px; vertical-align: middle; background: #dcdcde; color: #1d2327; }
			.wwbs-badge.done { background: #edfaef; color: #005c12; }
			.wwbs-badge.next { background: #f0f6fc; color: #0a4b78; }
			.wwbs-panel { max-width: 1000px; }
			.wwbs-panel .wwbs-lead { font-size: 14px; max-width: 760px; }
			.wwbs-box { max-height: 240px; overflow: auto; border: 1px solid #c3c4c7; padding: 8px 12px; max-width: 520px; background: #fff; }
			.wwbs-nextbar { margin: 18px 0; padding: 12px 16px; background: #f0f6fc; border: 1px solid #c5d9ed; border-radius: 4px; max-width: 1000px; box-sizing: border-box; }
		</style>
		<?php
	}

	/** The four steps across the top of every tab, so it is always plain what is done and what is next. */
	private static function tracker( $steps ) {
		$next = '';
		foreach ( $steps as $k => $st ) {
			if ( ! $st['done'] && empty( $st['optional'] ) ) {
				$next = $k;
				break;
			}
		}
		echo '<ol class="wwbs-steps" aria-label="Steps to set up WellWrite">';
		foreach ( $steps as $k => $st ) {
			$class = $st['done'] ? 'done' : ( $k === $next ? 'next' : '' );
			$state = $st['done'] ? 'Done' : ( $k === $next ? 'Do this next' : ( ! empty( $st['optional'] ) ? 'Optional' : 'To do' ) );
			echo '<li class="' . esc_attr( $class ) . '"><a href="' . esc_url( self::url( array( 'tab' => $st['tab'] ) ) . ( 'page' === $k ? '#wwbs-step-page' : '' ) ) . '"><span class="n" aria-hidden="true">' . ( $st['done'] ? '✓' : (int) $st['n'] ) . '</span><span><strong>Step ' . (int) $st['n'] . ': ' . esc_html( $st['label'] ) . '</strong><small>' . esc_html( $state ) . '</small></span></a></li>';
		}
		echo '</ol>';
		return $next;
	}

	private static function badge( $st, $is_next ) {
		return '<span class="wwbs-badge ' . ( $st['done'] ? 'done' : ( $is_next ? 'next' : '' ) ) . '">' . ( $st['done'] ? '✓ Done' : ( $is_next ? 'Do this next' : ( ! empty( $st['optional'] ) ? 'Optional' : 'To do' ) ) ) . '</span>';
	}

	/** At the foot of a step's tab: where to go now. */
	private static function onward( $steps, $here ) {
		foreach ( $steps as $k => $st ) {
			if ( ! $st['done'] && $k !== $here && empty( $st['optional'] ) ) {
				echo '<div class="wwbs-nextbar">' . ( $steps[ $here ]['done'] ? '<strong>Step ' . (int) $steps[ $here ]['n'] . ' is done.</strong> ' : '' ) . 'Next: <a class="button button-primary" style="margin-left:6px" href="' . esc_url( self::url( array( 'tab' => $st['tab'] ) ) . ( 'page' === $k ? '#wwbs-step-page' : '' ) ) . '">Step ' . (int) $st['n'] . ': ' . esc_html( $st['label'] ) . ' →</a></div>';
				return;
			}
		}
		if ( $steps[ $here ]['done'] && empty( $steps[ $here ]['optional'] ) ) {
			echo '<div class="wwbs-nextbar"><strong>All four steps are done.</strong> WellWrite is ready for students. <a href="' . esc_url( self::url() ) . '">Back to Get started</a></div>';
		}
	}

	private static function form_open( $tab ) {
		echo '<form method="post" action="' . esc_url( self::url( array( 'tab' => $tab ) ) ) . '">';
		wp_nonce_field( 'wwbs_settings' );
		echo '<input type="hidden" name="wwbs_tab" value="' . esc_attr( $tab ) . '">';
	}
	private static function form_close( $label = 'Save' ) {
		echo '<p class="submit"><button type="submit" name="wwbs_save" value="1" class="button button-primary">' . esc_html( $label ) . '</button></p></form>';
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'setup';   // phpcs:ignore WordPress.Security.NonceVerification
		$tab = isset( self::TABS[ $tab ] ) ? $tab : 'setup';
		$steps = self::steps();
		$wait  = WWBS_Updater::waiting();
		self::styles();
		echo '<div class="wrap wwbs-panel"><h1>WellWrite</h1>';
		settings_errors( 'wwbs' );
		if ( is_array( $wait ) && 'updates' !== $tab ) {
			echo '<div class="notice notice-info inline"><p>Version ' . esc_html( $wait['version'] ) . ' of WellWrite is available. <a href="' . esc_url( self::url( array( 'tab' => 'updates' ) ) ) . '">See what’s new and update</a></p></div>';
		}
		$next = self::tracker( $steps );
		echo '<nav class="nav-tab-wrapper" aria-label="WellWrite settings">';
		foreach ( self::TABS as $k => $label ) {
			$mark = isset( $steps[ $k ] ) && $steps[ $k ]['done'] ? ' ✓' : ( 'updates' === $k && is_array( $wait ) ? ' •' : '' );
			echo '<a class="nav-tab' . ( $k === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::url( array( 'tab' => $k ) ) ) . '"' . ( $k === $tab ? ' aria-current="page"' : '' ) . '>' . esc_html( $label . $mark ) . '</a>';
		}
		echo '</nav>';
		call_user_func( array( __CLASS__, 'tab_' . $tab ), $steps, $next );
		echo '</div>';
	}

	// ---------- Get started ----------
	private static function tab_setup( $steps, $next ) {
		$all   = ! $next;
		$pages = self::pages();
		$month = WWBS_Access::month();
		$s     = wwbs_settings();
		echo '<p class="wwbs-lead">' . ( $all ? '<strong>WellWrite is ready for students.</strong> The four steps are done; come back here to see how it’s going.' : 'Four steps make WellWrite ready for your students. Do them in order; each one shows when it’s done. Step 5 is optional.' ) . '</p>';

		$st = $steps['library'];
		echo '<div class="wwbs-step ' . ( $st['done'] ? 'done' : ( 'library' === $next ? 'next' : '' ) ) . '"><h2>Step 1: Install the library' . self::badge( $st, 'library' === $next ) . '</h2>';   // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p>The commentaries and study guides your students read. They are also the only material the AI is allowed to draw on. Free to use; it takes a few minutes to download.</p>';
		$count = 0;
		foreach ( WWBS_Library::installed() as $p ) {
			$count += $p['passages'];
		}
		echo $st['done'] ? '<p>' . esc_html( number_format_i18n( $count ) ) . ' passages installed. <a href="' . esc_url( self::url( array( 'tab' => 'library' ) ) ) . '">See or update the library</a></p>' : '<p><a class="button ' . ( 'library' === $next ? 'button-primary' : '' ) . '" href="' . esc_url( self::url( array( 'tab' => 'library' ) ) ) . '">Go to step 1 →</a></p>';
		echo '</div>';

		$st = $steps['ai'];
		echo '<div class="wwbs-step ' . ( $st['done'] ? 'done' : ( 'ai' === $next ? 'next' : '' ) ) . '"><h2>Step 2: Connect the AI' . self::badge( $st, 'ai' === $next ) . '</h2>';   // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p>Studies are written through your OpenRouter account. You log in there and press Authorize; there is no key to copy.</p>';
		echo $st['done'] ? '<p>OpenRouter is connected. <a href="' . esc_url( self::url( array( 'tab' => 'ai' ) ) ) . '">Change the model or the connection</a></p>' : '<p><a class="button ' . ( 'ai' === $next ? 'button-primary' : '' ) . '" href="' . esc_url( self::url( array( 'tab' => 'ai' ) ) ) . '">Go to step 2 →</a></p>';
		echo '</div>';

		$st  = $steps['students'];
		$who = 'any' === $s['access'] ? 'anyone logged in to this site' : ( 'learndash' === $s['access'] ? 'anyone enrolled in a LearnDash course' : count( (array) $s['courses'] ) . ' chosen course' . ( 1 === count( (array) $s['courses'] ) ? '' : 's' ) );
		echo '<div class="wwbs-step ' . ( $st['done'] ? 'done' : ( 'students' === $next ? 'next' : '' ) ) . '"><h2>Step 3: Choose who can use it' . self::badge( $st, 'students' === $next ) . '</h2>';   // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p>Pick which students may use WellWrite, how many studies each may write a day, and the most the site may spend on AI in a month.</p>';
		echo $st['done'] ? '<p>Open to ' . esc_html( $who ) . '; ' . (int) $s['studies_a_day'] . ' studies a day each; US$' . esc_html( number_format( (float) $s['monthly_budget'], 2 ) ) . ' a month. <a href="' . esc_url( self::url( array( 'tab' => 'students' ) ) ) . '">Change</a></p>' : '<p><a class="button ' . ( 'students' === $next ? 'button-primary' : '' ) . '" href="' . esc_url( self::url( array( 'tab' => 'students' ) ) ) . '">Go to step 3 →</a></p>';
		echo '</div>';

		$st = $steps['page'];
		echo '<div id="wwbs-step-page" class="wwbs-step ' . ( $st['done'] ? 'done' : ( 'page' === $next ? 'next' : '' ) ) . '"><h2>Step 4: Add it to a page' . self::badge( $st, 'page' === $next ) . '</h2>';   // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p>Students use WellWrite wherever this shortcode is placed: <code>[wellwrite]</code></p>';
		if ( $pages ) {
			echo '<p>It is on:</p><ul style="list-style:disc;margin-left:20px">';
			foreach ( $pages as $pg ) {
				echo '<li>' . esc_html( $pg['type'] ) . ': <strong>' . esc_html( $pg['title'] ) . '</strong> &nbsp; <a href="' . esc_url( get_permalink( $pg['id'] ) ) . '" target="_blank" rel="noopener">View as a student would</a> · <a href="' . esc_url( get_edit_post_link( $pg['id'] ) ) . '">Edit</a></li>';
			}
			echo '</ul>';
		}
		echo '<p><strong>The quick way:</strong> <a class="button ' . ( 'page' === $next ? 'button-primary' : '' ) . '" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wwbs_make_page' ), 'wwbs_make_page' ) ) . '">Create a “WellWrite” page for me</a></p>';
		echo '<p><strong>In a LearnDash lesson or topic:</strong> edit the lesson, add a “Shortcode” block, and paste <code>[wellwrite]</code>. To open at a set passage: <code>[wellwrite passage="John 15"]</code></p>';
		echo '</div>';

		$st = $steps['bibles'];
		echo '<div class="wwbs-step ' . ( $st['done'] ? 'done' : '' ) . '"><h2>Step 5: More Bible versions' . self::badge( $st, false ) . '</h2>';   // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p>The World English Bible and the King James Version are built in. To offer more (such as the NIV, ESV or NLT, depending on what API.Bible allows your key), connect a free API.Bible key.</p>';
		echo $st['done'] ? '<p>Also offered: ' . esc_html( implode( ', ', array_map( function ( $v ) { return $v['abbr'] ? $v['abbr'] : $v['name']; }, (array) $s['apibible'] ) ) ) . '. <a href="' . esc_url( self::url( array( 'tab' => 'bibles' ) ) ) . '">Change</a></p>' : '<p><a class="button" href="' . esc_url( self::url( array( 'tab' => 'bibles' ) ) ) . '">Go to step 5 →</a></p>';
		echo '</div>';

		echo '<h2 style="margin-top:26px">Once it’s running</h2><div class="wwbs-step"><p><strong>This month:</strong> US$' . esc_html( number_format( $month['usd'], 2 ) ) . ' of AI over ' . esc_html( number_format_i18n( $month['requests'] ) ) . ' requests' . ( (float) $s['monthly_budget'] > 0 ? ', of a US$' . esc_html( number_format( (float) $s['monthly_budget'], 2 ) ) . ' budget' : '' ) . '.</p>';
		echo '<p><a href="' . esc_url( self::url( array( 'tab' => 'records' ) ) ) . '"><strong>Student records</strong></a>: ' . esc_html( number_format_i18n( WWBS_Activity::count( array() ) ) ) . ' actions recorded so far, to view or download. &nbsp; <a href="' . esc_url( self::url( array( 'tab' => 'updates' ) ) ) . '">Check for updates</a> (you have version ' . esc_html( WWBS_VERSION ) . ').</p></div>';
	}

	// ---------- Step 1 ----------
	private static function tab_library( $steps, $next ) {
		$packs = WWBS_Library::installed();
		echo '<h2>Step 1: Install the library' . self::badge( $steps['library'], 'library' === $next ) . '</h2>';   // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p class="wwbs-lead">The commentaries and study guides students read, and the only material the AI may draw on. They are free to use: public-domain works, and Tyndale’s Open Study Notes and Open Bible Dictionary (CC BY-SA 4.0). About 130 MB once unpacked.</p>';
		if ( ! WWBS_Library::has_packs() ) {
			echo '<p><strong>Press the button and leave this page open.</strong> It downloads eight collections a piece at a time and takes a few minutes. If it stops, press the button again and it carries on.</p>';
		}
		echo '<p><button type="button" class="button button-primary button-hero" id="wwbs-install">' . ( WWBS_Library::has_packs() ? 'Update the library' : 'Install the library' ) . '</button> <span id="wwbs-progress" style="margin-left:10px;font-weight:600" role="status"></span></p>';
		if ( $packs ) {
			echo '<h3>Installed</h3><table class="widefat striped"><thead><tr><th>Collection</th><th>Works</th><th>Passages</th><th></th></tr></thead><tbody>';
			foreach ( $packs as $p ) {
				echo '<tr><td><strong>' . esc_html( $p['name'] ) . '</strong></td><td>' . esc_html( count( $p['works'] ) > 4 ? implode( '; ', array_slice( $p['works'], 0, 4 ) ) . '; and ' . ( count( $p['works'] ) - 4 ) . ' more' : implode( '; ', $p['works'] ) ) . '</td><td>' . esc_html( number_format_i18n( $p['passages'] ) ) . '</td><td>' . ( 'classics' !== $p['id'] ? '<button type="button" class="button-link wwbs-remove" data-pack="' . esc_attr( $p['id'] ) . '">Remove</button>' : '' ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		self::onward( $steps, 'library' );
		?>
		<script>
		(function () {
			var btn = document.getElementById('wwbs-install'), out = document.getElementById('wwbs-progress');
			var url = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, nonce = <?php echo wp_json_encode( wp_create_nonce( 'wwbs_library' ) ); ?>;
			function call(what, extra) {
				var body = new URLSearchParams(Object.assign({ action: 'wwbs_library', _ajax_nonce: nonce, do: what }, extra || {}));
				return fetch(url, { method: 'POST', credentials: 'same-origin', body: body }).then(function (r) { return r.json(); });
			}
			function run(what) {
				call(what).then(function (j) {
					if (!j || !j.success) { out.textContent = (j && j.data && j.data.message) || 'Something went wrong. Press the button to try again.'; btn.disabled = false; return; }
					out.textContent = j.data.message + (j.data.done ? '' : ' (collection ' + (j.data.at + 1) + ' of ' + j.data.of + ')');
					if (j.data.done) { location.reload(); } else { run('step'); }
				}).catch(function () { out.textContent = 'The connection dropped. Press the button to carry on.'; btn.disabled = false; });
			}
			btn.addEventListener('click', function () { btn.disabled = true; out.textContent = 'Starting…'; run('start'); });
			<?php if ( WWBS_Importer::running() ) : ?>btn.disabled = true; out.textContent = 'Carrying on…'; run('step');<?php endif; ?>
			document.querySelectorAll('.wwbs-remove').forEach(function (b) {
				b.addEventListener('click', function () {
					if (!confirm('Remove this collection from the library? You can install it again later.')) return;
					call('remove', { pack: b.dataset.pack }).then(function () { location.reload(); });
				});
			});
		})();
		</script>
		<?php
	}

	// ---------- Step 2 ----------
	private static function tab_ai( $steps, $next ) {
		$s       = wwbs_settings();
		$has_key = WWBS_OpenRouter::has_key();
		$in_conf = defined( 'WWBS_OPENROUTER_KEY' ) && WWBS_OPENROUTER_KEY;
		$info    = $has_key ? WWBS_OpenRouter::account() : null;
		$known   = wp_list_pluck( WWBS_OpenRouter::models(), 'id' );
		$connect = wp_nonce_url( admin_url( 'admin-post.php?action=wwbs_or_connect' ), 'wwbs_or_connect' );
		echo '<h2>Step 2: Connect the AI' . self::badge( $steps['ai'], 'ai' === $next ) . '</h2>';   // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p class="wwbs-lead">Studies are written through your OpenRouter account and paid for from its credit. The connection stays on this server and is never sent to a student’s browser.</p>';
		echo '<div class="wwbs-step ' . ( $has_key ? 'done' : 'next' ) . '">';
		if ( $in_conf ) {
			echo '<p><strong>✓ Connected</strong> with the key set in <code>wp-config.php</code> (<code>WWBS_OPENROUTER_KEY</code>).</p>';
		} elseif ( $has_key ) {
			echo '<p><strong>✓ Connected to OpenRouter</strong>' . ( is_array( $info ) && $info['label'] ? ' (key ' . esc_html( $info['label'] ) . ')' : '' ) . '.';
			if ( is_array( $info ) ) {
				echo ' Used so far on this key: US$' . esc_html( number_format( $info['usage'], 2 ) ) . ( null !== $info['limit'] ? ' of a US$' . esc_html( number_format( (float) $info['limit'], 2 ) ) . ' limit' : ' (no spending limit is set on it at OpenRouter)' ) . '.';
			} elseif ( is_wp_error( $info ) ) {
				echo '<br><span style="color:#b32d2e">' . esc_html( $info->get_error_message() ) . '</span>';
			}
			echo '</p><p><a class="button" href="' . esc_url( $connect ) . '">Connect again</a> <a class="button-link" style="margin-left:12px;color:#b32d2e" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wwbs_or_disconnect' ), 'wwbs_or_disconnect' ) ) . '">Disconnect</a></p>';
		} else {
			echo '<ol style="margin-left:18px"><li>Press the button. You go to openrouter.ai.</li><li>Log in there (or create an account and add some credit).</li><li>Press <strong>Authorize</strong>. You come straight back here, connected.</li></ol>';
			echo '<p><a class="button button-primary button-hero" href="' . esc_url( $connect ) . '">Connect to OpenRouter</a></p>';
		}
		echo '</div>';

		self::form_open( 'ai' );
		if ( ! $in_conf ) {
			echo '<details style="margin:8px 0 16px"><summary>Or paste an OpenRouter key instead</summary><p><input type="password" name="openrouter_key" class="regular-text" autocomplete="off" aria-label="OpenRouter key" placeholder="sk-or-v1-…"> <span class="description">then press Save.</span></p></details>';
		}
		echo '<h3>Settings for the AI</h3><table class="form-table" role="presentation"><tr><th scope="row">AI model</th><td>';
		foreach ( WWBS_OpenRouter::models() as $m ) {
			echo '<label style="display:block;margin-bottom:4px"><input type="radio" name="model" value="' . esc_attr( $m['id'] ) . '" ' . checked( $s['model'], $m['id'], false ) . '> ' . esc_html( $m['name'] ) . ' <span class="description">' . esc_html( $m['note'] ) . '</span></label>';
		}
		echo '<label>Another OpenRouter model: <input type="text" name="model_other" class="regular-text" value="' . esc_attr( in_array( $s['model'], $known, true ) ? '' : $s['model'] ) . '" placeholder="maker/model-name"></label></td></tr>';
		echo '<tr><th scope="row">Privacy</th><td><label><input type="checkbox" name="private_hosts" value="1" ' . checked( ! empty( $s['private_hosts'] ), true, false ) . '> Only use AI hosts that don’t keep or train on what is sent</label><p class="description">What is sent: the Bible passage (World English Bible), extracts from the library, and a student’s follow-up question. Never their name or email.</p></td></tr></table>';
		self::form_close();
		self::onward( $steps, 'ai' );
	}

	// ---------- Step 3 ----------
	private static function tab_students( $steps, $next ) {
		$s       = wwbs_settings();
		$ld      = WWBS_Access::learndash();
		$courses = $ld ? get_posts( array( 'post_type' => 'sfwd-courses', 'numberposts' => 300, 'orderby' => 'title', 'order' => 'ASC', 'post_status' => 'publish' ) ) : array();
		$month   = WWBS_Access::month();
		echo '<h2>Step 3: Choose who can use it' . self::badge( $steps['students'], 'students' === $next ) . '</h2>';   // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p class="wwbs-lead">Students must always be logged in. Choose which of them may use WellWrite and how much AI each may use, then press <strong>Save</strong>' . ( $steps['students']['done'] ? '.' : ' to finish this step (the choices already filled in are sensible ones to start with).' ) . '</p>';
		self::form_open( 'students' );
		echo '<table class="form-table" role="presentation"><tr><th scope="row">Who</th><td>';
		echo '<label style="display:block;margin-bottom:4px"><input type="radio" name="access" value="any" ' . checked( $s['access'], 'any', false ) . '> Anyone logged in to this site</label>';
		echo '<label style="display:block;margin-bottom:4px"><input type="radio" name="access" value="learndash" ' . checked( $s['access'], 'learndash', false ) . ' ' . disabled( ! $ld, true, false ) . '> Anyone enrolled in a LearnDash course</label>';
		echo '<label style="display:block;margin-bottom:4px"><input type="radio" name="access" value="courses" ' . checked( $s['access'], 'courses', false ) . ' ' . disabled( ! $ld, true, false ) . '> Only students enrolled in these courses:</label>';
		if ( ! $ld ) {
			echo '<p class="description">LearnDash isn’t active on this site, so the two course choices are switched off.</p>';
		} else {
			echo '<div class="wwbs-box">';
			foreach ( $courses as $c ) {
				echo '<label style="display:block"><input type="checkbox" name="courses[]" value="' . esc_attr( $c->ID ) . '" ' . checked( in_array( $c->ID, array_map( 'intval', (array) $s['courses'] ), true ), true, false ) . '> ' . esc_html( $c->post_title ) . '</label>';
			}
			echo $courses ? '' : '<em>No published courses yet.</em>';
			echo '</div>';
		}
		echo '<p class="description">Administrators can always use it. If the shortcode is inside a lesson, that lesson’s own LearnDash rules apply as well.</p></td></tr>';
		echo '<tr><th scope="row">Each student, each day</th><td><label><input type="number" name="studies_a_day" min="0" max="100" class="small-text" value="' . esc_attr( $s['studies_a_day'] ) . '"> studies</label> &nbsp; <label><input type="number" name="asks_a_day" min="0" max="500" class="small-text" value="' . esc_attr( $s['asks_a_day'] ) . '"> follow-up questions</label><p class="description">Reading the Bible and the commentaries is never limited. A study costs roughly 1–2¢ with the default model. Administrators have no daily limit.</p></td></tr>';
		echo '<tr><th scope="row"><label for="wwbs-budget">Monthly budget for the site</label></th><td>US$ <input type="number" id="wwbs-budget" name="monthly_budget" min="0" step="0.5" class="small-text" value="' . esc_attr( $s['monthly_budget'] ) . '"><p class="description">When this month’s AI cost reaches this, studies pause until next month (0 = no cap). So far this month: <strong>US$' . esc_html( number_format( $month['usd'], 2 ) ) . '</strong> over ' . esc_html( number_format_i18n( $month['requests'] ) ) . ' requests.</p></td></tr></table>';
		self::form_close( $steps['students']['done'] ? 'Save' : 'Save and finish step 3' );
		self::onward( $steps, 'students' );
	}

	// ---------- optional ----------
	/** The versions most people ask for, in order; the first eight this key may show are ticked to begin with. */
	const POPULAR = array( 'NIV', 'ESV', 'NLT', 'NKJV', 'NASB', 'CSB', 'BSB', 'NRSV', 'MSG', 'AMP', 'ASV', 'LSV', 'FBV' );

	private static function popular( $list ) {
		$picks = array();
		foreach ( self::POPULAR as $want ) {
			foreach ( $list as $v ) {
				if ( preg_replace( '/\d+$/', '', strtoupper( (string) $v['abbr'] ) ) === $want ) {
					$picks[] = $v;
					break;
				}
			}
		}
		return array_slice( $picks ? $picks : $list, 0, $picks ? 8 : 6 );
	}

	private static function tab_bibles( $steps ) {
		$s      = wwbs_settings();
		$ab_key = WWBS_ApiBible::has_key();
		$list   = $ab_key ? WWBS_ApiBible::available() : array();
		$picks  = wp_list_pluck( (array) $s['apibible'], 'id' );
		echo '<h2>Step 5: More Bible versions' . self::badge( $steps['bibles'], false ) . '</h2>';   // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p class="wwbs-lead"><strong>Built in and ready:</strong> the World English Bible and the King James Version. More versions come from API.Bible, the service WellWrite’s app uses; which ones you may show is set by API.Bible and the publishers, not by this plugin.</p>';
		echo '<div class="wwbs-step ' . ( $steps['bibles']['done'] ? 'done' : '' ) . '"><h2>' . ( $steps['bibles']['done'] ? '✓ More versions are being offered' : 'How to add more versions' ) . '</h2><ol style="margin-left:18px"><li>Log in at <a href="https://api.bible" target="_blank" rel="noopener">api.bible</a> and add an app for this website (the free plan is for non-commercial sites, which a free course is). Copy its API key. Each site needs its own: the app’s key can’t be shared with it.</li><li>Paste the key below and press <strong>Save</strong>. The popular versions your key may show are ticked for you.</li><li>Change the ticks if you wish and press Save again. Students then choose a version above the Bible text.</li></ol><p class="description">A version missing from the list needs requesting or approving in your API.Bible account first. Studies always quote the World English Bible, so no copyrighted Bible text is ever sent to the AI.</p></div>';
		self::form_open( 'bibles' );
		echo '<table class="form-table" role="presentation"><tr><th scope="row"><label for="wwbs-ab">API.Bible key</label></th><td>';
		if ( defined( 'WWBS_APIBIBLE_KEY' ) && WWBS_APIBIBLE_KEY ) {
			echo '<p>Set in <code>wp-config.php</code> (<code>WWBS_APIBIBLE_KEY</code>).</p>';
		} else {
			echo '<input type="password" id="wwbs-ab" name="apibible_key" class="regular-text" autocomplete="off" placeholder="' . ( $ab_key ? 'A key is saved. Paste a new one to replace it.' : '' ) . '">';
			echo $ab_key ? '<label style="margin-left:10px"><input type="checkbox" name="apibible_forget" value="1"> Remove the saved key</label>' : '';
		}
		echo '</td></tr>';
		if ( $ab_key ) {
			echo '<tr><th scope="row">Versions to offer</th><td><input type="hidden" name="apibible_shown" value="1">';
			if ( is_wp_error( $list ) ) {
				echo '<p>' . esc_html( $list->get_error_message() ) . '</p>';
			} else {
				echo '<div class="wwbs-box">';
				foreach ( $list as $v ) {
					echo '<label style="display:block"><input type="checkbox" name="apibible[]" value="' . esc_attr( $v['id'] ) . '" ' . checked( in_array( $v['id'], $picks, true ), true, false ) . '> ' . esc_html( $v['name'] . ( $v['abbr'] ? ' (' . $v['abbr'] . ')' : '' ) ) . '</label>';
				}
				echo '</div>';
			}
			echo '</td></tr>';
		}
		echo '</table>';
		self::form_close();
	}

	private static function tab_updates() {
		$l    = WWBS_Updater::latest();
		$wait = WWBS_Updater::waiting();
		$can  = current_user_can( 'update_plugins' );
		echo '<h2>Updates</h2><p class="wwbs-lead">You have version <strong>' . esc_html( WWBS_VERSION ) . '</strong>. New versions also show on WordPress’s own Plugins and Dashboard → Updates pages, like any other plugin. Your settings, the library and students’ saved studies are kept when it updates.</p>';
		echo '<div class="wwbs-step ' . ( is_array( $wait ) ? 'next' : ( is_wp_error( $l ) ? '' : 'done' ) ) . '">';
		if ( is_wp_error( $l ) ) {
			echo '<p>' . esc_html( $l->get_error_message() ) . '</p>';
		} elseif ( is_array( $wait ) ) {
			echo '<h2>Version ' . esc_html( $wait['version'] ) . ' is available</h2>';
			foreach ( $wait['changes'] as $c ) {
				if ( ! empty( $c['version'] ) && version_compare( $c['version'], WWBS_VERSION, '>' ) ) {
					echo '<p><strong>New in ' . esc_html( $c['version'] ) . ':</strong></p><ul style="list-style:disc;margin-left:20px">';
					foreach ( (array) ( isset( $c['notes'] ) ? $c['notes'] : array() ) as $n ) {
						echo '<li>' . esc_html( $n ) . '</li>';
					}
					echo '</ul>';
				}
			}
			echo $can ? '<p><a class="button button-primary button-hero" href="' . esc_url( WWBS_Updater::update_url() ) . '">Update now</a></p>' : '<p>Ask an administrator who can update plugins.</p>';
		} else {
			echo '<p><strong>✓ You have the newest version.</strong></p>';
		}
		echo $can ? '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wwbs_check_updates' ), 'wwbs_check_updates' ) ) . '">Check for updates now</a> <span class="description" style="margin-left:8px">WordPress also checks by itself about twice a day.</span></p>' : '';
		echo '</div>';
		self::form_open( 'updates' );
		echo '<table class="form-table" role="presentation"><tr><th scope="row">Automatic updates</th><td><label><input type="checkbox" name="auto_update" value="1" ' . checked( WWBS_Updater::auto(), true, false ) . '> Install new versions of WellWrite automatically</label><p class="description">WordPress then updates it in the background, usually within a day of a new version. Leave this off to update by hand with the button above.</p></td></tr></table>';
		self::form_close();
	}

	// ---------- the record of what students did ----------
	private static function filters() {
		$f = array();
		foreach ( array( 'user', 'kind', 'course', 'from', 'to' ) as $k ) {
			$f[ $k ] = isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : '';   // phpcs:ignore WordPress.Security.NonceVerification
		}
		return $f;
	}

	/** "Download as a spreadsheet": the record, with the same filters as on screen. */
	public static function export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		check_admin_referer( 'wwbs_export' );
		WWBS_Activity::export( self::filters() );
	}

	/** Study text as plain, safe HTML for the record (headings and paragraphs; nothing the AI wrote is run as markup). */
	private static function plain( $md ) {
		$out = '';
		foreach ( preg_split( '/\n{2,}/', trim( (string) $md ) ) as $block ) {
			$block = trim( $block );
			if ( '' === $block ) {
				continue;
			}
			if ( preg_match( '/^(#{1,3})\s+(.+)$/', $block, $m ) ) {
				$out .= '<h' . ( strlen( $m[1] ) + 2 ) . '>' . esc_html( $m[2] ) . '</h' . ( strlen( $m[1] ) + 2 ) . '>';
			} else {
				$out .= '<p>' . nl2br( esc_html( $block ) ) . '</p>';
			}
		}
		return $out;
	}

	private static function record_study( $id ) {
		$s = WWBS_Studies::for_record( $id );
		echo '<p><a href="' . esc_url( self::url( array( 'tab' => 'records' ) ) ) . '">← Back to the records</a></p>';
		if ( ! $s ) {
			echo '<p>That study isn’t in the records.</p>';
			return;
		}
		$u     = get_userdata( $s['user_id'] );
		$where = WWBS_Activity::where_label( array( 'post_id' => $s['post_id'], 'course_id' => $s['course_id'] ) );
		echo '<h2>Study no. ' . (int) $s['id'] . ': ' . esc_html( $s['title'] ? $s['title'] : $s['label'] ) . '</h2>';
		echo '<table class="widefat striped" style="max-width:760px"><tbody>';
		$row = function ( $k, $v ) {
			echo '<tr><th scope="row" style="width:200px">' . esc_html( $k ) . '</th><td>' . esc_html( $v ) . '</td></tr>';
		};
		$row( 'Student', $u ? $u->display_name . ' (' . $u->user_login . ')' : 'User ' . $s['user_id'] . ' (account removed)' );
		$row( 'When', WWBS_Activity::when( $s['created'] ) . ' (' . wp_timezone_string() . ')' );
		$row( 'Kind', $s['modeLabel'] . ( $s['length'] ? ', ' . $s['length'] . ' length' : '' ) );
		$row( 'search' === $s['mode'] ? 'Question or topic' : 'Passage', $s['label'] );
		if ( ! empty( $s['looked'] ) ) {
			$row( 'Passages it looked in', implode( '; ', wp_list_pluck( $s['looked'], 'label' ) ) );
		}
		$row( 'Where', $where ? $where : '(not recorded)' );
		$row( 'Outcome', 'done' === $s['status'] ? 'Completed' : ( 'error' === $s['status'] ? 'Failed: ' . $s['error'] : 'Still being written' ) );
		$row( 'AI model', $s['model'] );
		$row( 'AI cost', 'US$' . number_format( $s['cost'], 4 ) );
		$row( 'In the student’s list', $s['hidden'] ? 'No: they removed it on ' . WWBS_Activity::when( $s['hidden'] ) . ' (kept here)' : 'Yes' );
		echo '</tbody></table>';
		if ( $s['flags'] ) {
			echo '<h3>What the checks flagged</h3><ul style="list-style:disc;margin-left:20px">';
			foreach ( $s['flags'] as $fl ) {
				echo '<li>' . esc_html( ( 'quote' === $fl['kind'] ? 'Quotation marks removed (wording not found in the sources): ' : ( 'word' === $fl['kind'] ? 'Word not found in the sources: ' : '' ) ) . $fl['text'] ) . '</li>';
			}
			echo '</ul>';
		}
		echo '<h3>What the AI wrote</h3><div class="wwbs-step">' . self::plain( $s['md'] ) . '</div>';   // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in plain()
		echo '<h3>The sources it was given (' . count( $s['sources'] ) . ')</h3>';
		foreach ( $s['sources'] as $i => $x ) {
			echo '<details class="wwbs-step" style="padding:8px 14px;margin:6px 0"><summary><strong>S' . ( (int) $i + 1 ) . '</strong> ' . esc_html( ( 'Tyndale House Publishers' === $x['author'] ? $x['work'] : $x['author'] . ', ' . $x['work'] ) . ( $x['year'] ? ' (' . $x['year'] . ')' : '' ) . ( $x['section'] ? ': ' . $x['section'] : '' ) ) . '</summary>' . self::plain( $x['text'] ) . '</details>';   // phpcs:ignore WordPress.Security.EscapeOutput
		}
		if ( $s['thread'] ) {
			echo '<h3>Follow-up questions and answers</h3>';
			foreach ( $s['thread'] as $t ) {
				echo 'user' === $t['role'] ? '<p><strong>Student asked:</strong> ' . esc_html( $t['content'] ) . '</p>' : '<div class="wwbs-step"><p><strong>AI answered:</strong></p>' . self::plain( $t['content'] ) . '</div>';   // phpcs:ignore WordPress.Security.EscapeOutput
			}
		}
	}

	private static function tab_records() {
		$view = isset( $_GET['study'] ) ? (int) $_GET['study'] : 0;   // phpcs:ignore WordPress.Security.NonceVerification
		if ( $view ) {
			self::record_study( $view );
			return;
		}
		$s     = wwbs_settings();
		$f     = self::filters();
		$page  = max( 1, isset( $_GET['paged'] ) ? (int) $_GET['paged'] : 1 );   // phpcs:ignore WordPress.Security.NonceVerification
		$per   = 50;
		$total = WWBS_Activity::count( $f );
		$rows  = WWBS_Activity::rows( $f, $per, ( $page - 1 ) * $per );
		$query = array_filter( array_merge( array( 'tab' => 'records' ), $f ) );
		echo '<h2>Student records</h2>';
		echo '<p class="wwbs-lead">Everything each logged-in student does here is recorded with the date and time: chapters read, commentaries looked at and opened, searches, every study and AI search (in full, with the sources the AI was given and what the checks flagged), and every follow-up question and answer.</p>';
		echo '<ul style="list-style:disc;margin-left:20px;max-width:760px"><li>Records are only ever added. Nothing here can be edited, and the plugin never deletes them.</li><li>If a student removes a study from their own list, it is hidden from them but kept here.</li><li>Updating the plugin keeps the records. Deleting the plugin keeps them too (they stay in the site’s database); they are part of your site’s backups.</li><li>Times are set by the server, shown in the site’s time zone (' . esc_html( wp_timezone_string() ) . ').</li></ul>';

		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" style="margin:16px 0;display:flex;flex-wrap:wrap;gap:8px;align-items:end"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '"><input type="hidden" name="tab" value="records">';
		echo '<label>Student<br><select name="user"><option value="">Everyone</option>';
		foreach ( WWBS_Activity::people() as $id => $name ) {
			echo '<option value="' . (int) $id . '" ' . selected( (int) $f['user'], (int) $id, false ) . '>' . esc_html( $name ) . '</option>';
		}
		echo '</select></label><label>Action<br><select name="kind"><option value="">Everything</option>';
		foreach ( WWBS_Activity::KINDS as $k => $name ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $f['kind'], $k, false ) . '>' . esc_html( $name ) . '</option>';
		}
		echo '</select></label>';
		if ( WWBS_Access::learndash() ) {
			echo '<label>Course<br><select name="course"><option value="">Any</option>';
			foreach ( get_posts( array( 'post_type' => 'sfwd-courses', 'numberposts' => 300, 'orderby' => 'title', 'order' => 'ASC', 'post_status' => 'any' ) ) as $c ) {
				echo '<option value="' . (int) $c->ID . '" ' . selected( (int) $f['course'], (int) $c->ID, false ) . '>' . esc_html( $c->post_title ) . '</option>';
			}
			echo '</select></label>';
		}
		echo '<label>From<br><input type="date" name="from" value="' . esc_attr( $f['from'] ) . '"></label><label>To<br><input type="date" name="to" value="' . esc_attr( $f['to'] ) . '"></label>';
		echo '<button type="submit" class="button">Show</button> <a class="button button-primary" href="' . esc_url( wp_nonce_url( add_query_arg( array_merge( array( 'action' => 'wwbs_export' ), array_filter( $f ) ), admin_url( 'admin-post.php' ) ), 'wwbs_export' ) ) . '">Download these as a spreadsheet (CSV)</a></form>';

		echo '<p><strong>' . esc_html( number_format_i18n( $total ) ) . '</strong> record' . ( 1 === $total ? '' : 's' ) . ( array_filter( $f ) ? ' match' . ( 1 === $total ? 'es' : '' ) : ' in all' ) . '.</p>';
		echo '<table class="widefat striped"><thead><tr><th style="width:70px">No.</th><th style="width:150px">When</th><th>Student</th><th>Action</th><th>Description</th><th>Details</th><th>Where</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$study = (int) $r['study_id'] ? ' <a href="' . esc_url( self::url( array( 'tab' => 'records', 'study' => (int) $r['study_id'] ) ) ) . '">View in full</a>' : '';
			echo '<tr><td>' . (int) $r['id'] . '</td><td>' . esc_html( WWBS_Activity::when( $r['at'] ) ) . '</td><td><a href="' . esc_url( self::url( array( 'tab' => 'records', 'user' => (int) $r['user_id'] ) ) ) . '">' . esc_html( $r['user_name'] ? $r['user_name'] : $r['user_login'] ) . '</a></td><td>' . esc_html( WWBS_Activity::KINDS[ $r['kind'] ] ) . '</td><td>' . esc_html( $r['label'] ) . $study . '</td><td>' . esc_html( WWBS_Activity::describe( $r ) ) . '</td><td>' . esc_html( WWBS_Activity::where_label( $r ) ) . '</td></tr>';   // phpcs:ignore WordPress.Security.EscapeOutput
		}
		if ( ! $rows ) {
			echo '<tr><td colspan="7">Nothing recorded' . ( array_filter( $f ) ? ' for that choice' : ' yet. Records begin from version 0.5.0; studies written before it are still in My studies for each student' ) . '.</td></tr>';
		}
		echo '</tbody></table>';
		$pages = (int) ceil( $total / $per );
		if ( $pages > 1 ) {
			echo '<p class="tablenav-pages" style="margin:12px 0">';
			if ( $page > 1 ) {
				echo '<a class="button" href="' . esc_url( self::url( array_merge( $query, array( 'paged' => $page - 1 ) ) ) ) . '">← Newer</a> ';
			}
			echo ' Page ' . (int) $page . ' of ' . (int) $pages . ' ';
			if ( $page < $pages ) {
				echo '<a class="button" href="' . esc_url( self::url( array_merge( $query, array( 'paged' => $page + 1 ) ) ) ) . '">Older →</a>';
			}
			echo '</p>';
		}

		echo '<h3 style="margin-top:28px">Telling students</h3>';
		self::form_open( 'records' );
		echo '<p><label for="wwbs-notice">This line is shown to students under the Bible and studies, so they know a record is kept. Leave it empty to show nothing.</label></p><p><input type="text" id="wwbs-notice" name="record_notice" class="large-text" maxlength="300" value="' . esc_attr( $s['record_notice'] ) . '"></p>';
		self::form_close();
	}
}
