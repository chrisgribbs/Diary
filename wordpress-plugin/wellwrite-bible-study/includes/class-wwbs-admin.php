<?php
/**
 * The "Bible Study" panel in the WordPress dashboard (its own item in the side menu): the library, connecting
 * OpenRouter for the AI, the model, who may use it, daily allowances and the monthly budget, and extra Bible versions.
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
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( WWBS_DIR . 'wellwrite-bible-study.php' ), array( __CLASS__, 'link' ) );
	}

	public static function menu() {
		add_menu_page( 'Bible Study', 'Bible Study', 'manage_options', self::PAGE, array( __CLASS__, 'page' ), 'dashicons-book-alt', 58 );
	}
	/** The panel's address, with anything extra for the query string. */
	public static function url( $more = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $more ), admin_url( 'admin.php' ) );
	}
	public static function link( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">Settings</a>' );
		return $links;
	}

	/** Go back to the panel, showing what happened. */
	private static function back( $text = '', $type = 'success' ) {
		if ( '' !== $text ) {
			self::notice( $text, $type );
		}
		set_transient( 'settings_errors', self::$notes, 30 );
		wp_safe_redirect( self::url( array( 'settings-updated' => 1 ) ) );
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

	public static function save() {
		if ( ! isset( $_POST['wwbs_save'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'wwbs_settings' );
		$in = wp_unslash( $_POST );
		$s  = wwbs_settings();

		// The AI key: checked with OpenRouter before it's kept. Leaving the box empty keeps the one already saved.
		$key = isset( $in['openrouter_key'] ) ? trim( (string) $in['openrouter_key'] ) : '';
		if ( ! empty( $in['openrouter_forget'] ) ) {
			delete_option( 'wwbs_openrouter_key' );
			self::notice( 'The OpenRouter key was removed.' );
		} elseif ( '' !== $key ) {
			$info = preg_match( '/^sk-or-[\w-]{10,200}$/', $key ) ? WWBS_OpenRouter::key_info( $key ) : new WP_Error( 'wwbs_key', 'That doesn’t look like an OpenRouter key (they start “sk-or-”).' );
			if ( is_wp_error( $info ) ) {
				self::notice( $info->get_error_message(), 'error' );
			} else {
				update_option( 'wwbs_openrouter_key', $key, false );
				delete_transient( 'wwbs_or_info' );
				self::notice( 'OpenRouter accepted the key' . ( $info['label'] ? ' (' . $info['label'] . ')' : '' ) . '.' );
			}
		}
		$model      = isset( $in['model_other'] ) && '' !== trim( (string) $in['model_other'] ) ? trim( (string) $in['model_other'] ) : ( isset( $in['model'] ) ? (string) $in['model'] : '' );
		$s['model'] = preg_match( WWBS_OpenRouter::MODEL_RE, $model ) ? $model : WWBS_OpenRouter::DEFAULT_MODEL;
		$s['private_hosts'] = empty( $in['private_hosts'] ) ? 0 : 1;

		$access      = isset( $in['access'] ) ? (string) $in['access'] : 'any';
		$s['access'] = in_array( $access, array( 'any', 'learndash', 'courses' ), true ) ? $access : 'any';
		$s['courses'] = isset( $in['courses'] ) ? array_values( array_filter( array_map( 'intval', (array) $in['courses'] ) ) ) : array();

		$s['studies_a_day']  = max( 0, min( 100, (int) ( isset( $in['studies_a_day'] ) ? $in['studies_a_day'] : 5 ) ) );
		$s['asks_a_day']     = max( 0, min( 500, (int) ( isset( $in['asks_a_day'] ) ? $in['asks_a_day'] : 20 ) ) );
		$s['monthly_budget'] = max( 0, round( (float) ( isset( $in['monthly_budget'] ) ? $in['monthly_budget'] : 20 ), 2 ) );

		// API.Bible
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
				self::notice( 'API.Bible accepted the key. Now choose the versions to offer, below.' );
			}
		}
		if ( isset( $in['apibible_shown'] ) && WWBS_ApiBible::has_key() ) {
			$list  = WWBS_ApiBible::available();
			$picks = isset( $in['apibible'] ) ? array_map( 'strval', (array) $in['apibible'] ) : array();
			if ( ! is_wp_error( $list ) ) {
				$s['apibible'] = array_values( array_filter( $list, function ( $v ) use ( $picks ) { return in_array( $v['id'], $picks, true ); } ) );
			}
		}
		update_option( 'wwbs_settings', $s, false );
		self::notice( 'Settings saved.' );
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

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s        = wwbs_settings();
		$month    = WWBS_Access::month();
		$packs    = WWBS_Library::installed();
		$has_key  = WWBS_OpenRouter::has_key();
		$in_conf  = defined( 'WWBS_OPENROUTER_KEY' ) && WWBS_OPENROUTER_KEY;
		$or_info  = $has_key ? WWBS_OpenRouter::account() : null;
		$ready    = $has_key && WWBS_Library::has_packs();
		$known    = wp_list_pluck( WWBS_OpenRouter::models(), 'id' );
		$ld       = WWBS_Access::learndash();
		$courses  = $ld ? get_posts( array( 'post_type' => 'sfwd-courses', 'numberposts' => 300, 'orderby' => 'title', 'order' => 'ASC', 'post_status' => 'publish' ) ) : array();
		$ab_key   = WWBS_ApiBible::has_key();
		$ab_list  = $ab_key ? WWBS_ApiBible::available() : array();
		$ab_picks = wp_list_pluck( (array) $s['apibible'], 'id' );
		?>
		<div class="wrap">
			<h1>Bible Study</h1>
			<?php settings_errors( 'wwbs' ); ?>
			<div class="card" style="max-width:900px;margin-bottom:20px">
				<h2 style="margin-top:0"><?php echo $ready ? 'Ready for students' : 'Getting set up'; ?></h2>
				<p style="margin:4px 0"><?php echo WWBS_Library::has_packs() ? '✅ The library is installed.' : '⬜ <strong>1.</strong> Install the library (below).'; ?></p>
				<p style="margin:4px 0"><?php echo $has_key ? '✅ OpenRouter is connected.' : '⬜ <strong>2.</strong> Connect to OpenRouter (below), so studies can be written.'; ?></p>
				<p style="margin:4px 0">📄 <?php echo $ready ? '' : '<strong>3.</strong> '; ?>Put <code>[wellwrite_bible_study]</code> on a page or in a LearnDash lesson.</p>
				<p style="margin:4px 0">This month: <strong>US$<?php echo esc_html( number_format( $month['usd'], 2 ) ); ?></strong> of AI over <?php echo esc_html( number_format_i18n( $month['requests'] ) ); ?> requests<?php echo (float) $s['monthly_budget'] > 0 ? ', of a US$' . esc_html( number_format( (float) $s['monthly_budget'], 2 ) ) . ' budget' : ''; ?>.</p>
			</div>
			<p>Add Bible study to any page, LearnDash lesson or topic with the shortcode <code>[wellwrite_bible_study]</code>. To open at a passage: <code>[wellwrite_bible_study passage="John 15"]</code>. Only logged-in students see it.</p>

			<h2>The library</h2>
			<p>The commentaries and study guides students read, and the only material the AI may draw on. They are free to use: public-domain works, and Tyndale’s Open Study Notes and Open Bible Dictionary (CC BY-SA 4.0). About 130 MB once unpacked.</p>
			<?php if ( $packs ) : ?>
				<table class="widefat striped" style="max-width:900px">
					<thead><tr><th>Collection</th><th>Works</th><th>Passages</th><th></th></tr></thead>
					<tbody>
					<?php foreach ( $packs as $p ) : ?>
						<tr>
							<td><strong><?php echo esc_html( $p['name'] ); ?></strong></td>
							<td><?php echo esc_html( count( $p['works'] ) > 4 ? implode( '; ', array_slice( $p['works'], 0, 4 ) ) . '; and ' . ( count( $p['works'] ) - 4 ) . ' more' : implode( '; ', $p['works'] ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $p['passages'] ) ); ?></td>
							<td><?php if ( 'classics' !== $p['id'] ) : ?><button type="button" class="button-link wwbs-remove" data-pack="<?php echo esc_attr( $p['id'] ); ?>">Remove</button><?php endif; ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php else : ?>
				<p><strong>The library isn’t installed yet.</strong> Students can read the Bible, but there are no commentaries and no studies until it is.</p>
			<?php endif; ?>
			<p>
				<button type="button" class="button button-primary" id="wwbs-install"><?php echo $packs ? 'Update the library' : 'Install the library'; ?></button>
				<span id="wwbs-progress" style="margin-left:10px" role="status"></span>
			</p>

			<form method="post" action="">
				<?php wp_nonce_field( 'wwbs_settings' ); ?>

				<h2>AI studies</h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">OpenRouter</th>
						<td>
							<?php if ( $in_conf ) : ?>
								<p>Connected with the key set in <code>wp-config.php</code> (<code>WWBS_OPENROUTER_KEY</code>).</p>
							<?php elseif ( $has_key ) : ?>
								<p><strong>✅ Connected</strong><?php echo is_array( $or_info ) && $or_info['label'] ? ' (key ' . esc_html( $or_info['label'] ) . ')' : ''; ?>.
								<?php if ( is_array( $or_info ) ) : ?>
									Used so far on this key: US$<?php echo esc_html( number_format( $or_info['usage'], 2 ) ); ?><?php echo null !== $or_info['limit'] ? ' of a US$' . esc_html( number_format( (float) $or_info['limit'], 2 ) ) . ' limit' : ' (no spending limit set on it)'; ?>.
								<?php elseif ( is_wp_error( $or_info ) ) : ?>
									<br><span style="color:#b32d2e"><?php echo esc_html( $or_info->get_error_message() ); ?></span>
								<?php endif; ?></p>
								<p>
									<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wwbs_or_connect' ), 'wwbs_or_connect' ) ); ?>">Connect again</a>
									<a class="button-link" style="margin-left:12px;color:#b32d2e" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wwbs_or_disconnect' ), 'wwbs_or_disconnect' ) ); ?>">Disconnect</a>
								</p>
							<?php else : ?>
								<p><a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wwbs_or_connect' ), 'wwbs_or_connect' ) ); ?>">Connect to OpenRouter</a></p>
								<p class="description">You’ll go to openrouter.ai, log in, and press Authorize; then you come straight back here. Nothing to copy or paste.</p>
							<?php endif; ?>
							<?php if ( ! $in_conf ) : ?>
								<p class="description">The connection stays on this server and is never sent to a student’s browser. Studies are paid for from your OpenRouter credit; the monthly budget below caps what this site will spend.</p>
								<details style="margin-top:8px"><summary>Or paste an OpenRouter key instead</summary>
									<p><input type="password" id="wwbs-or" name="openrouter_key" class="regular-text" autocomplete="off" aria-label="OpenRouter key" placeholder="sk-or-v1-…"> <span class="description">then Save changes.</span></p>
								</details>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row">AI model</th>
						<td>
							<?php foreach ( WWBS_OpenRouter::models() as $m ) : ?>
								<label style="display:block;margin-bottom:4px"><input type="radio" name="model" value="<?php echo esc_attr( $m['id'] ); ?>" <?php checked( $s['model'], $m['id'] ); ?>> <?php echo esc_html( $m['name'] ); ?> <span class="description"><?php echo esc_html( $m['note'] ); ?></span></label>
							<?php endforeach; ?>
							<label>Another OpenRouter model: <input type="text" name="model_other" class="regular-text" value="<?php echo esc_attr( in_array( $s['model'], $known, true ) ? '' : $s['model'] ); ?>" placeholder="maker/model-name"></label>
						</td>
					</tr>
					<tr>
						<th scope="row">Privacy</th>
						<td><label><input type="checkbox" name="private_hosts" value="1" <?php checked( ! empty( $s['private_hosts'] ) ); ?>> Only use AI hosts that don’t keep or train on what is sent</label>
						<p class="description">What is sent: the Bible passage (World English Bible), extracts from the library, and a student’s follow-up question. Never their name or email.</p></td>
					</tr>
					<tr>
						<th scope="row">Each student, each day</th>
						<td>
							<label><input type="number" name="studies_a_day" min="0" max="100" class="small-text" value="<?php echo esc_attr( $s['studies_a_day'] ); ?>"> studies</label> &nbsp;
							<label><input type="number" name="asks_a_day" min="0" max="500" class="small-text" value="<?php echo esc_attr( $s['asks_a_day'] ); ?>"> follow-up questions</label>
							<p class="description">Reading the Bible and the commentaries is never limited. Administrators have no daily limit.</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="wwbs-budget">Monthly budget</label></th>
						<td>US$ <input type="number" id="wwbs-budget" name="monthly_budget" min="0" step="0.5" class="small-text" value="<?php echo esc_attr( $s['monthly_budget'] ); ?>">
						<p class="description">When this month’s AI cost reaches this, studies pause until next month (0 = no cap). So far this month: <strong>US$<?php echo esc_html( number_format( $month['usd'], 2 ) ); ?></strong> over <?php echo esc_html( number_format_i18n( $month['requests'] ) ); ?> requests.</p></td>
					</tr>
				</table>

				<h2>Who can use it</h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">Students</th>
						<td>
							<label style="display:block;margin-bottom:4px"><input type="radio" name="access" value="any" <?php checked( $s['access'], 'any' ); ?>> Anyone logged in to this site</label>
							<label style="display:block;margin-bottom:4px"><input type="radio" name="access" value="learndash" <?php checked( $s['access'], 'learndash' ); ?> <?php disabled( ! $ld ); ?>> Anyone enrolled in a LearnDash course</label>
							<label style="display:block;margin-bottom:4px"><input type="radio" name="access" value="courses" <?php checked( $s['access'], 'courses' ); ?> <?php disabled( ! $ld ); ?>> Only students enrolled in these courses:</label>
							<?php if ( ! $ld ) : ?>
								<p class="description">LearnDash isn’t active on this site, so the course options are switched off.</p>
							<?php else : ?>
								<div style="max-height:220px;overflow:auto;border:1px solid #c3c4c7;padding:8px 12px;max-width:520px;background:#fff">
								<?php foreach ( $courses as $c ) : ?>
									<label style="display:block"><input type="checkbox" name="courses[]" value="<?php echo esc_attr( $c->ID ); ?>" <?php checked( in_array( $c->ID, array_map( 'intval', (array) $s['courses'] ), true ) ); ?>> <?php echo esc_html( $c->post_title ); ?></label>
								<?php endforeach; ?>
								<?php if ( ! $courses ) : ?><em>No published courses yet.</em><?php endif; ?>
								</div>
							<?php endif; ?>
							<p class="description">Administrators can always use it. A lesson’s own LearnDash access rules also apply to the page the shortcode is on.</p>
						</td>
					</tr>
				</table>

				<h2>More Bible versions</h2>
				<p>The World English Bible and the King James Version are built in. More versions can come from <a href="https://api.bible" target="_blank" rel="noopener">API.Bible</a> with a key registered for this site. Their free plan is for non-commercial sites and has a monthly allowance; some versions need their publisher’s approval. Studies always quote the World English Bible, so no copyrighted Bible text is sent to the AI.</p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="wwbs-ab">API.Bible key</label></th>
						<td>
							<?php if ( defined( 'WWBS_APIBIBLE_KEY' ) && WWBS_APIBIBLE_KEY ) : ?>
								<p>Set in <code>wp-config.php</code> (<code>WWBS_APIBIBLE_KEY</code>).</p>
							<?php else : ?>
								<input type="password" id="wwbs-ab" name="apibible_key" class="regular-text" autocomplete="off" placeholder="<?php echo $ab_key ? 'A key is saved. Paste a new one to replace it.' : ''; ?>">
								<?php if ( $ab_key ) : ?><label style="margin-left:10px"><input type="checkbox" name="apibible_forget" value="1"> Remove the saved key</label><?php endif; ?>
							<?php endif; ?>
						</td>
					</tr>
					<?php if ( $ab_key ) : ?>
					<tr>
						<th scope="row">Versions to offer</th>
						<td>
							<input type="hidden" name="apibible_shown" value="1">
							<?php if ( is_wp_error( $ab_list ) ) : ?>
								<p><?php echo esc_html( $ab_list->get_error_message() ); ?></p>
							<?php else : ?>
								<div style="max-height:260px;overflow:auto;border:1px solid #c3c4c7;padding:8px 12px;max-width:520px;background:#fff">
								<?php foreach ( $ab_list as $v ) : ?>
									<label style="display:block"><input type="checkbox" name="apibible[]" value="<?php echo esc_attr( $v['id'] ); ?>" <?php checked( in_array( $v['id'], $ab_picks, true ) ); ?>> <?php echo esc_html( $v['name'] . ( $v['abbr'] ? ' (' . $v['abbr'] . ')' : '' ) ); ?></label>
								<?php endforeach; ?>
								</div>
							<?php endif; ?>
						</td>
					</tr>
					<?php endif; ?>
				</table>
				<p class="submit"><button type="submit" name="wwbs_save" value="1" class="button button-primary">Save changes</button></p>
			</form>
		</div>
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
					if (!j || !j.success) { out.textContent = (j && j.data && j.data.message) || 'Something went wrong. Try again.'; btn.disabled = false; return; }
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
}
