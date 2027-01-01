<?php
/**
 * OpenRouter: one key, many AI models (https://openrouter.ai). The site's key lives on the server only (in
 * wp-config.php as WWBS_OPENROUTER_KEY, or saved in Settings); it is never sent to a student's browser.
 * Requests ask OpenRouter to use only hosts that don't keep or train on what's sent, unless that's turned off.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WWBS_OpenRouter {
	const BASE          = 'https://openrouter.ai/api/v1';
	const DEFAULT_MODEL = '~deepseek/deepseek-flash-latest';
	const MODEL_RE      = '/^~?[a-z0-9][\w.-]*\/[\w.:~-]{1,80}$/i';

	public static function models() {
		return array(
			array( 'id' => '~deepseek/deepseek-flash-latest', 'name' => 'DeepSeek Flash (newest)', 'note' => 'Open model. About 1–2¢ a study.' ),
			array( 'id' => 'z-ai/glm-5.2', 'name' => 'GLM 5.2', 'note' => 'Open model. A few cents a study.' ),
			array( 'id' => 'anthropic/claude-sonnet-5.5', 'name' => 'Claude Sonnet 5.5', 'note' => 'Strongest writing. About 10¢ a study.' ),
		);
	}

	public static function key() {
		if ( defined( 'WWBS_OPENROUTER_KEY' ) && WWBS_OPENROUTER_KEY ) {
			return (string) WWBS_OPENROUTER_KEY;
		}
		return (string) get_option( 'wwbs_openrouter_key', '' );
	}
	public static function has_key() {
		return '' !== self::key();
	}
	private static function base() {
		return untrailingslashit( defined( 'WWBS_OPENROUTER_BASE' ) ? WWBS_OPENROUTER_BASE : self::BASE );
	}
	private static function headers( $key ) {
		return array(
			'Authorization' => 'Bearer ' . $key,
			'Content-Type'  => 'application/json',
			'HTTP-Referer'  => home_url(),
			'X-Title'       => 'WellWrite Bible Study',
		);
	}

	/** A plain message for what went wrong. Students see these, so they don't mention keys or accounts in detail. */
	private static function explain( $status, $body ) {
		$said = '';
		if ( is_array( $body ) && isset( $body['error'] ) ) {
			$said = is_array( $body['error'] ) ? ( isset( $body['error']['message'] ) ? (string) $body['error']['message'] : '' ) : (string) $body['error'];
		}
		if ( 401 === $status ) {
			return new WP_Error( 'wwbs_key', 'The AI service didn’t accept this site’s key. Please tell the site’s administrator.' );
		}
		if ( 402 === $status ) {
			return new WP_Error( 'wwbs_credit', 'The AI service is out of credit. Please tell the site’s administrator.' );
		}
		if ( 429 === $status ) {
			return new WP_Error( 'wwbs_rate', 'The AI service is busy. Wait a minute and try again.' );
		}
		if ( 404 === $status && preg_match( '/data policy|endpoints found/i', $said ) ) {
			return new WP_Error( 'wwbs_privacy', 'No host for the chosen AI model meets the privacy setting. Please tell the site’s administrator.' );
		}
		return new WP_Error( 'wwbs_http', 'The AI service couldn’t answer (' . $status . ( $said ? ': ' . mb_substr( $said, 0, 160 ) : '' ) . ').' );
	}

	/** Does this key work? Returns what OpenRouter says about it ({ label, limit, usage }) or a WP_Error. */
	public static function key_info( $key ) {
		$res = wp_remote_get( self::base() . '/key', array( 'timeout' => 20, 'headers' => self::headers( $key ) ) );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'wwbs_offline', 'Couldn’t reach OpenRouter (' . $res->get_error_message() . ').' );
		}
		$code = wp_remote_retrieve_response_code( $res );
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 401 === $code ) {
			return new WP_Error( 'wwbs_key', 'OpenRouter didn’t accept that key. Check it was copied whole and hasn’t been deleted at openrouter.ai.' );
		}
		if ( $code < 200 || $code > 299 ) {
			return self::explain( $code, $body );
		}
		$d = isset( $body['data'] ) && is_array( $body['data'] ) ? $body['data'] : array();
		return array( 'label' => isset( $d['label'] ) ? (string) $d['label'] : '', 'limit' => isset( $d['limit'] ) ? $d['limit'] : null, 'usage' => isset( $d['usage'] ) ? (float) $d['usage'] : 0 );
	}

	/** Where an administrator signs in and authorises this site (OAuth with PKCE): only the secret's SHA-256 goes along. */
	public static function auth_url( $callback, $verifier, $state ) {
		$challenge = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' );
		$site      = wp_parse_url( home_url(), PHP_URL_HOST );
		return add_query_arg(
			array(
				'callback_url'          => rawurlencode( $callback ),
				'code_challenge'        => $challenge,
				'code_challenge_method' => 'S256',
				'state'                 => $state,
				'key_label'             => rawurlencode( 'Bible Study on ' . $site ),
			),
			defined( 'WWBS_OPENROUTER_AUTH' ) ? WWBS_OPENROUTER_AUTH : 'https://openrouter.ai/auth'
		);
	}

	/** Swap the code OpenRouter sent back, and the secret kept here, for a key. Returns the key or a WP_Error. */
	public static function exchange( $code, $verifier ) {
		$res = wp_remote_post(
			self::base() . '/auth/keys',
			array( 'timeout' => 30, 'headers' => array( 'Content-Type' => 'application/json' ), 'body' => wp_json_encode( array( 'code' => $code, 'code_verifier' => $verifier, 'code_challenge_method' => 'S256' ) ) )
		);
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'wwbs_offline', 'Couldn’t reach OpenRouter to finish connecting (' . $res->get_error_message() . '). Press Connect to try again.' );
		}
		$code_http = wp_remote_retrieve_response_code( $res );
		$j         = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( $code_http < 200 || $code_http > 299 || ! is_array( $j ) || empty( $j['key'] ) || ! is_string( $j['key'] ) ) {
			$said = is_array( $j ) && isset( $j['error'] ) ? ( is_array( $j['error'] ) && isset( $j['error']['message'] ) ? (string) $j['error']['message'] : ( is_string( $j['error'] ) ? $j['error'] : '' ) ) : '';
			return new WP_Error( 'wwbs_connect', 'OpenRouter didn’t complete the connection' . ( $said ? ' (' . mb_substr( $said, 0, 120 ) . ')' : '' ) . '. Press Connect to try again.' );
		}
		return $j['key'];
	}

	/** What OpenRouter says about the connected key ({ label, limit, usage }), remembered for ten minutes; or a WP_Error. */
	public static function account() {
		$cached = get_transient( 'wwbs_or_info' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$info = self::key_info( self::key() );
		if ( ! is_wp_error( $info ) ) {
			set_transient( 'wwbs_or_info', $info, 10 * MINUTE_IN_SECONDS );
		}
		return $info;
	}

	private static function usage_of( $u ) {
		$u = is_array( $u ) ? $u : array();
		return array( 'prompt' => isset( $u['prompt_tokens'] ) ? (int) $u['prompt_tokens'] : 0, 'completion' => isset( $u['completion_tokens'] ) ? (int) $u['completion_tokens'] : 0, 'cost' => isset( $u['cost'] ) ? (float) $u['cost'] : 0 );
	}

	/**
	 * One chat request.
	 * $a: [ messages, maxTokens, temperature, reasoning ('low'|'high'|''), onDelta: fn(text piece), onBeat: fn() ]
	 * With onDelta the answer streams (onBeat is called whenever anything arrives, to keep the student's connection alive).
	 * Returns [ text, model, usage: [ prompt, completion, cost ], cut ] or a WP_Error. cut is true when the answer
	 * stopped early (the word allowance ran out, or the stream ended without OpenRouter's closing "[DONE]").
	 */
	public static function chat( $a ) {
		$key = self::key();
		if ( '' === $key ) {
			return new WP_Error( 'wwbs_nokey', 'AI studies aren’t set up on this site yet. Please tell the site’s administrator.' );
		}
		$s      = wwbs_settings();
		$model  = preg_match( self::MODEL_RE, (string) $s['model'] ) ? $s['model'] : self::DEFAULT_MODEL;
		$stream = isset( $a['onDelta'] ) && is_callable( $a['onDelta'] ) && function_exists( 'curl_init' );
		$body   = array(
			'model'       => $model,
			'messages'    => $a['messages'],
			'max_tokens'  => isset( $a['maxTokens'] ) ? (int) $a['maxTokens'] : 3000,
			'temperature' => isset( $a['temperature'] ) ? (float) $a['temperature'] : 0.5,
			'stream'      => $stream,
			'usage'       => array( 'include' => true ),
		);
		$effort = isset( $a['reasoning'] ) ? $a['reasoning'] : 'low';
		if ( $effort ) {
			$body['reasoning'] = array( 'effort' => $effort, 'exclude' => true );
		}
		if ( ! empty( $s['private_hosts'] ) ) {
			$body['provider'] = array( 'data_collection' => 'deny' );
		}
		$url = self::base() . '/chat/completions';

		if ( ! $stream ) {
			$res = wp_remote_post( $url, array( 'timeout' => 300, 'headers' => self::headers( $key ), 'body' => wp_json_encode( $body ) ) );
			if ( is_wp_error( $res ) ) {
				return new WP_Error( 'wwbs_offline', 'Couldn’t reach the AI service. Try again in a moment.' );
			}
			$code = wp_remote_retrieve_response_code( $res );
			$j    = json_decode( wp_remote_retrieve_body( $res ), true );
			if ( $code < 200 || $code > 299 ) {
				return self::explain( $code, $j );
			}
			if ( ! is_array( $j ) || isset( $j['error'] ) ) {
				return self::explain( isset( $j['error']['code'] ) ? (int) $j['error']['code'] : 500, $j );
			}
			$c0   = isset( $j['choices'][0] ) ? $j['choices'][0] : array();
			$text = isset( $c0['message']['content'] ) ? (string) $c0['message']['content'] : '';
			if ( isset( $a['onDelta'] ) && is_callable( $a['onDelta'] ) && '' !== $text ) {
				call_user_func( $a['onDelta'], $text );
			}
			return array( 'text' => $text, 'model' => isset( $j['model'] ) ? $j['model'] : $model, 'usage' => self::usage_of( isset( $j['usage'] ) ? $j['usage'] : null ), 'cut' => isset( $c0['finish_reason'] ) && 'length' === $c0['finish_reason'] );
		}

		// Server-sent events: lines "data: {...}", comments ": OPENROUTER PROCESSING", and "data: [DONE]".
		$st      = array( 'text' => '', 'usage' => self::usage_of( null ), 'model' => $model, 'buf' => '', 'finish' => null, 'done' => false, 'raw' => '', 'err' => null );
		$on_beat = isset( $a['onBeat'] ) && is_callable( $a['onBeat'] ) ? $a['onBeat'] : null;
		$line    = function ( $l ) use ( &$st, $a ) {
			if ( 0 !== strpos( $l, 'data:' ) ) {
				return;
			}
			$data = trim( substr( $l, 5 ) );
			if ( '[DONE]' === $data ) {
				$st['done'] = true;
				return;
			}
			$j = '' === $data ? null : json_decode( $data, true );
			if ( ! is_array( $j ) ) {
				return;
			}
			if ( isset( $j['error'] ) ) {
				$st['err'] = $j;
				return;
			}
			if ( isset( $j['model'] ) ) {
				$st['model'] = $j['model'];
			}
			$c0 = isset( $j['choices'][0] ) ? $j['choices'][0] : array();
			if ( isset( $c0['delta']['content'] ) && '' !== $c0['delta']['content'] ) {
				$st['text'] .= $c0['delta']['content'];
				call_user_func( $a['onDelta'], $c0['delta']['content'] );
			}
			if ( ! empty( $c0['finish_reason'] ) ) {
				$st['finish'] = $c0['finish_reason'];
			}
			if ( isset( $j['usage'] ) ) {
				$st['usage'] = self::usage_of( $j['usage'] );
			}
		};
		$hdrs = array();
		foreach ( self::headers( $key ) as $k => $v ) {
			$hdrs[] = "$k: $v";
		}
		$ch = curl_init( $url );
		curl_setopt_array(
			$ch,
			array(
				CURLOPT_POST           => true,
				CURLOPT_HTTPHEADER     => $hdrs,
				CURLOPT_POSTFIELDS     => wp_json_encode( $body ),
				CURLOPT_CONNECTTIMEOUT => 20,
				CURLOPT_TIMEOUT        => 600,
				CURLOPT_WRITEFUNCTION  => function ( $ch, $data ) use ( &$st, $line, $on_beat ) {
					if ( curl_getinfo( $ch, CURLINFO_HTTP_CODE ) >= 400 ) {
						$st['raw'] .= $data;
						return strlen( $data );
					}
					$st['buf'] .= $data;
					while ( false !== ( $nl = strpos( $st['buf'], "\n" ) ) ) {
						$l         = rtrim( substr( $st['buf'], 0, $nl ), "\r" );
						$st['buf'] = substr( $st['buf'], $nl + 1 );
						$line( $l );
					}
					if ( $on_beat ) {
						call_user_func( $on_beat );
					}
					return strlen( $data );
				},
			)
		);
		$ok   = curl_exec( $ch );
		$code = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
		curl_close( $ch );
		if ( $code >= 400 ) {
			return self::explain( $code, json_decode( $st['raw'], true ) );
		}
		if ( $st['err'] ) {
			return self::explain( isset( $st['err']['error']['code'] ) ? (int) $st['err']['error']['code'] : 500, $st['err'] );
		}
		if ( false === $ok && '' === $st['text'] ) {
			return new WP_Error( 'wwbs_offline', 'Couldn’t reach the AI service. Try again in a moment.' );
		}
		if ( '' !== trim( $st['buf'] ) ) {
			$line( trim( $st['buf'] ) );
		}
		return array( 'text' => $st['text'], 'model' => $st['model'], 'usage' => $st['usage'], 'cut' => 'length' === $st['finish'] || ! $st['done'] );
	}
}
