<?php
/**
 * Writing a study, the conversation about it, and each student's saved studies.
 *
 * A study is written in four steps: find what the commentaries say on the passage (several works together), ask
 * the AI to write only from those extracts, check what it wrote against them, and save it with its sources so
 * every claim can be traced. Studies belong to the student who wrote them; nobody else can open them.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WWBS_Studies {
	private static function table() {
		return WWBS_Library::table( 'studies' );
	}
	private static function now() {
		return current_time( 'mysql', true );
	}
	private static function json( $s, $default = array() ) {
		$j = json_decode( (string) $s, true );
		return is_array( $j ) ? $j : $default;
	}

	/** A saved study as the page shows it, or null if it isn't this person's. */
	public static function get( $id, $user_id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d AND user_id = %d', $id, $user_id ), ARRAY_A );
		if ( ! $row ) {
			return null;
		}
		// Still "writing" long after it began: the request died. Say so rather than leave it spinning.
		if ( 'writing' === $row['status'] && strtotime( $row['created'] . ' UTC' ) < time() - 15 * MINUTE_IN_SECONDS ) {
			$wpdb->update( self::table(), array( 'status' => 'error', 'error' => 'The study didn’t finish. Please try again.' ), array( 'id' => $id ) );
			$row['status'] = 'error';
			$row['error']  = 'The study didn’t finish. Please try again.';
		}
		return self::shape( $row );
	}

	private static function shape( $row ) {
		$modes = WWBS_Prompts::modes();
		$ref    = self::json( $row['ref'] );
		$search = 'search' === $row['mode'];
		$looked = array();
		foreach ( $search ? self::json( $row['passage'] ) : array() as $r ) {
			$r = WWBS_Refs::clean( $r );
			if ( $r ) {
				$looked[] = array( 'ref' => $r, 'label' => WWBS_Refs::label( $r ) );
			}
		}
		return array(
			'id'          => (int) $row['id'],
			'at'          => gmdate( 'c', strtotime( $row['created'] . ' UTC' ) ),
			'status'      => $row['status'],
			'error'       => $row['error'],
			'ref'         => $ref,
			'label'       => $row['label'],
			'mode'        => $row['mode'],
			'modeLabel'   => 'search' === $row['mode'] ? 'AI search' : ( isset( $modes[ $row['mode'] ] ) ? $modes[ $row['mode'] ]['label'] : '' ),
			'length'      => $row['length'],
			'title'       => $row['title'],
			'md'          => $row['md'],
			'passageText' => $search ? '' : $row['passage'],
			'looked'      => $looked,   // for an AI search: the passages it looked in, [ { ref, label } ]
			'translation' => 'World English Bible',
			'sources'     => self::json( $row['sources'] ),
			'flags'       => self::json( $row['flags'] ),
			'thread'      => self::json( $row['thread'] ),
			'barclay'     => count( $ref ) >= 2 ? WWBS_Refs::barclay_link( $ref ) : null,
		);
	}

	/** This person's studies, newest first, without their text. */
	public static function history( $user_id ) {
		global $wpdb;
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT id, created, label, mode, title FROM ' . self::table() . " WHERE user_id = %d AND status = 'done' ORDER BY id DESC LIMIT 200", $user_id ), ARRAY_A );
		$modes = WWBS_Prompts::modes();
		$out   = array();
		foreach ( (array) $rows as $r ) {
			$out[] = array( 'id' => (int) $r['id'], 'at' => gmdate( 'c', strtotime( $r['created'] . ' UTC' ) ), 'label' => $r['label'], 'title' => $r['title'], 'modeLabel' => 'search' === $r['mode'] ? 'AI search' : ( isset( $modes[ $r['mode'] ] ) ? $modes[ $r['mode'] ]['label'] : '' ) );
		}
		return $out;
	}

	public static function forget( $id, $user_id ) {
		global $wpdb;
		return (bool) $wpdb->delete( self::table(), array( 'id' => (int) $id, 'user_id' => (int) $user_id ) );
	}

	private static function source_list( $sources ) {
		$out = array();
		foreach ( $sources as $x ) {
			$out[] = array( 'id' => $x['id'], 'author' => $x['author'], 'work' => $x['work'], 'year' => $x['year'], 'section' => $x['section'], 'licence' => $x['licence'], 'credit' => $x['credit'], 'url' => $x['url'], 'text' => $x['text'], 'caveat' => isset( $x['caveat'] ) ? $x['caveat'] : '', 'why' => isset( $x['why'] ) ? $x['why'] : '' );
		}
		return $out;
	}

	/** "Maclaren, Edersheim and Vincent", "…and 3 more": whose words are being read. */
	private static function works_in( $list ) {
		$w = array();
		foreach ( $list as $x ) {
			$w[] = 'Tyndale House Publishers' === $x['author'] ? $x['work'] : preg_replace( '/\s*\(ed\.\)/', '', $x['author'] );
		}
		$w = array_values( array_unique( $w ) );
		if ( count( $w ) <= 3 ) {
			return preg_replace( '/, ([^,]*)$/', ' and $1', implode( ', ', $w ) );
		}
		return implode( ', ', array_slice( $w, 0, 3 ) ) . ' and ' . ( count( $w ) - 3 ) . ' more';
	}

	/**
	 * Write a study. $req: [ ref (stored form, already cleaned), mode, length ].
	 * $emit( event, data ) tells the page what's happening: 'start' { id }, 'phase' text, 'delta' text piece,
	 * 'beat' (nothing new, still working), then 'done' (the study) or 'error' { message }.
	 */
	public static function generate( $user_id, $req, $emit ) {
		global $wpdb;
		$modes   = WWBS_Prompts::modes();
		$lengths = WWBS_Prompts::lengths();
		$mode    = isset( $modes[ $req['mode'] ] ) ? $req['mode'] : 'teaching';
		$length  = isset( $lengths[ $req['length'] ] ) ? $req['length'] : 'standard';
		$p       = WWBS_Bible::passage( $req['ref'] );
		if ( '' === $p['passageText'] ) {
			return $emit( 'error', array( 'message' => 'That passage couldn’t be found in the World English Bible.' ) );
		}
		if ( ! WWBS_OpenRouter::has_key() ) {
			return $emit( 'error', array( 'message' => 'AI studies aren’t set up on this site yet. Please tell the site’s administrator.' ) );
		}
		$spend = WWBS_Access::spend( $user_id, 'study' );
		if ( is_wp_error( $spend ) ) {
			return $emit( 'error', array( 'message' => $spend->get_error_message() ) );
		}
		$wpdb->insert(
			self::table(),
			array( 'user_id' => $user_id, 'created' => self::now(), 'status' => 'writing', 'ref' => wp_json_encode( $p['ref'] ), 'label' => $p['label'], 'mode' => $mode, 'length' => $length, 'topic' => '', 'title' => '', 'model' => '', 'md' => '', 'passage' => $p['passageText'], 'sources' => '[]', 'flags' => '[]', 'thread' => '[]', 'error' => '' )
		);
		$id = (int) $wpdb->insert_id;
		$emit( 'start', array( 'id' => $id ) );
		$fail = function ( $message ) use ( $wpdb, $id, $spend, $emit ) {
			$wpdb->update( self::table(), array( 'status' => 'error', 'error' => $message ), array( 'id' => $id ) );
			WWBS_Access::refund( $spend );
			$emit( 'error', array( 'message' => $message ) );
		};

		$emit( 'phase', "Looking through the library for what the commentaries say on {$p['label']}…" );
		$sources = WWBS_Retrieve::sources( array( 'ref' => $p['ref'], 'passageText' => $p['passageText'], 'mode' => $mode, 'length' => $length ) );
		$emit(
			'phase',
			$sources
				? 'Reading ' . count( $sources ) . ' extract' . ( 1 === count( $sources ) ? '' : 's' ) . ' from ' . self::works_in( $sources ) . ', and thinking the study through…'
				: "No commentary in the library covers {$p['label']}, so the study keeps to the text. Thinking it through…"
		);
		$written = '';
		$phase   = '';
		$res     = WWBS_OpenRouter::chat(
			array(
				'messages'    => WWBS_Prompts::study_messages( array( 'ref' => $p['label'], 'passageText' => $p['passageText'], 'translation' => $p['translation'], 'mode' => $mode, 'length' => $length ), $sources ),
				'maxTokens'   => $lengths[ $length ]['maxTokens'],
				'temperature' => 0.5,
				'reasoning'   => WWBS_Prompts::THINKING,
				'onBeat'      => function () use ( $emit ) { $emit( 'beat', null ); },
				'onDelta'     => function ( $piece ) use ( $emit, &$written, &$phase ) {
					$written .= $piece;
					if ( preg_match_all( '/^##\s+(.+)\n/m', $written, $h ) ) {   // the part being written now
						$now = 'Writing “' . trim( end( $h[1] ) ) . '”…';
						if ( $now !== $phase ) {
							$phase = $now;
							$emit( 'phase', $now );
						}
					}
					$emit( 'delta', $piece );
				},
			)
		);
		if ( is_wp_error( $res ) ) {
			return $fail( $res->get_error_message() );
		}
		if ( '' === trim( $res['text'] ) ) {
			return $fail( 'The AI returned nothing. Please try again.' );
		}
		$emit( 'phase', 'Checking quotations, and Greek and Hebrew words, against the sources…' );
		$v     = WWBS_Verify::check( $res['text'], $sources, $p['passageText'] );
		$md    = $v['md'];
		$flags = $v['flags'];
		$cost  = $res['usage']['cost'];
		if ( $res['cut'] ) {
			$flags[] = array( 'kind' => 'cut', 'text' => 'The AI stopped before it finished, so the end is missing. Try again, or choose a shorter length.' );
		}
		if ( $v['questionProblems'] ) {   // once, ask for questions that keep the rules
			$emit( 'phase', 'Rewording the reflection questions so they stay open…' );
			$fix = WWBS_OpenRouter::chat( array( 'messages' => WWBS_Prompts::question_fix_messages( $p['label'], $p['passageText'], WWBS_Verify::questions_of( $md ), $v['questionProblems'] ), 'maxTokens' => 1500, 'temperature' => 0.5 ) );
			if ( ! is_wp_error( $fix ) ) {
				$cost  += $fix['usage']['cost'];
				$better = array();
				foreach ( explode( "\n", $fix['text'] ) as $l ) {
					if ( preg_match( '/^\s*\d+[.)]\s+(.+)$/u', $l, $m ) ) {
						$better[] = trim( $m[1] );
					}
				}
				$good = count( array_filter( $better, function ( $q ) { return ! WWBS_Verify::question_problems( $q ); } ) );
				if ( count( $better ) >= 2 && $good >= count( $better ) - 1 ) {
					$md = WWBS_Verify::replace_questions( $md, $better );
				}
			}
		}
		$title = preg_match( '/^#\s+(.+)$/m', $md, $m ) ? trim( $m[1] ) : $p['label'];
		$wpdb->update(
			self::table(),
			array( 'status' => 'done', 'title' => mb_substr( $title, 0, 200 ), 'model' => substr( (string) $res['model'], 0, 120 ), 'cost' => $cost, 'md' => $md, 'sources' => wp_json_encode( self::source_list( $sources ) ), 'flags' => wp_json_encode( $flags ) ),
			array( 'id' => $id )
		);
		WWBS_Access::settle( $spend, $cost );
		$emit( 'done', array( 'study' => self::get( $id, $user_id ), 'left' => WWBS_Access::left( $user_id ) ) );
	}

	/**
	 * "AI search": a question or topic, answered by the AI from the library passages that match it and nothing else.
	 * If nothing in the library matches, the AI isn't asked at all (and nothing is taken from the day's allowance).
	 * The answer is kept with the student's studies, so it can be reopened and followed up. Events as in generate().
	 */
	public static function search( $user_id, $question, $emit ) {
		global $wpdb;
		$question = trim( preg_replace( '/\s+/u', ' ', mb_substr( (string) $question, 0, 600 ) ) );
		if ( mb_strlen( $question ) < 3 ) {
			return $emit( 'error', array( 'message' => 'Type a question or a topic first.' ) );
		}
		if ( ! WWBS_OpenRouter::has_key() ) {
			return $emit( 'error', array( 'message' => 'AI isn’t set up on this site yet. Please tell the site’s administrator.' ) );
		}
		$emit( 'phase', 'Working out where in the Bible to look…' );
		$where   = self::where( $question );
		$emit( 'phase', $where['refs'] ? 'Searching the library on ' . implode( ', ', array_map( array( 'WWBS_Refs', 'label' ), $where['refs'] ) ) . '…' : 'Searching the library…' );
		$sources = WWBS_Retrieve::for_question( $question, 24000, $where['refs'], $where['words'] );
		if ( ! $sources ) {
			return $emit( 'error', array( 'message' => 'Nothing in the library matches that, so there is nothing for the AI to answer from. Try other words, or choose a Bible passage and study that.' ) );
		}
		$spend = WWBS_Access::spend( $user_id, 'study' );
		if ( is_wp_error( $spend ) ) {
			return $emit( 'error', array( 'message' => $spend->get_error_message() ) );
		}
		$label = mb_strlen( $question ) > 110 ? mb_substr( $question, 0, 107 ) . '…' : $question;
		$wpdb->insert(
			self::table(),
			array( 'user_id' => $user_id, 'created' => self::now(), 'status' => 'writing', 'ref' => '[]', 'label' => $label, 'mode' => 'search', 'length' => '', 'topic' => mb_substr( $question, 0, 300 ), 'title' => '', 'model' => '', 'md' => '', 'passage' => wp_json_encode( $where['refs'] ), 'sources' => '[]', 'flags' => '[]', 'thread' => '[]', 'error' => '' )
		);
		$id = (int) $wpdb->insert_id;
		$emit( 'start', array( 'id' => $id ) );
		$emit( 'phase', 'Reading ' . count( $sources ) . ' extract' . ( 1 === count( $sources ) ? '' : 's' ) . ' from ' . self::works_in( $sources ) . ', and thinking it through…' );
		$res = WWBS_OpenRouter::chat(
			array(
				'messages'    => WWBS_Prompts::search_messages( $question, $sources ),
				'maxTokens'   => 12000,
				'temperature' => 0.4,
				'reasoning'   => WWBS_Prompts::THINKING,
				'onBeat'      => function () use ( $emit ) { $emit( 'beat', null ); },
				'onDelta'     => function ( $piece ) use ( $emit ) { $emit( 'delta', $piece ); },
			)
		);
		if ( is_wp_error( $res ) || '' === trim( $res['text'] ) ) {
			$message = is_wp_error( $res ) ? $res->get_error_message() : 'The AI returned nothing. Please try again.';
			$wpdb->update( self::table(), array( 'status' => 'error', 'error' => $message ), array( 'id' => $id ) );
			WWBS_Access::refund( $spend );
			return $emit( 'error', array( 'message' => $message ) );
		}
		$emit( 'phase', 'Checking quotations against the sources…' );
		$v     = WWBS_Verify::check( $res['text'], $sources, '', false );
		$flags = $v['flags'];
		if ( $res['cut'] ) {
			$flags[] = array( 'kind' => 'cut', 'text' => 'The AI stopped before it finished, so the end is missing. Try again.' );
		}
		$title = preg_match( '/^#\s+(.+)$/m', $v['md'], $m ) ? trim( $m[1] ) : $label;
		$wpdb->update(
			self::table(),
			array( 'status' => 'done', 'title' => mb_substr( $title, 0, 200 ), 'model' => substr( (string) $res['model'], 0, 120 ), 'cost' => $res['usage']['cost'] + $where['cost'], 'md' => $v['md'], 'sources' => wp_json_encode( self::source_list( $sources ) ), 'flags' => wp_json_encode( $flags ) ),
			array( 'id' => $id )
		);
		WWBS_Access::settle( $spend, $res['usage']['cost'] + $where['cost'] );
		$emit( 'done', array( 'study' => self::get( $id, $user_id ), 'left' => WWBS_Access::left( $user_id ) ) );
	}

	/**
	 * Where to look for a question: [ refs (real passages, stored form), words, cost ]. The AI suggests; every
	 * reference is checked to exist, and anything else it says is ignored. If it can't be asked, the search goes on
	 * by the question's own words.
	 */
	private static function where( $question ) {
		$out = array( 'refs' => array(), 'words' => array(), 'cost' => 0 );
		$res = WWBS_OpenRouter::chat( array( 'messages' => WWBS_Prompts::find_messages( $question ), 'maxTokens' => 2000, 'temperature' => 0 ) );
		if ( is_wp_error( $res ) ) {
			return $out;
		}
		$out['cost'] = $res['usage']['cost'];
		$j           = preg_match( '/\{.*\}/s', $res['text'], $m ) ? json_decode( $m[0], true ) : null;
		if ( ! is_array( $j ) ) {
			return $out;
		}
		foreach ( array_slice( isset( $j['passages'] ) && is_array( $j['passages'] ) ? $j['passages'] : array(), 0, 4 ) as $t ) {
			$r = is_string( $t ) ? WWBS_Refs::clean( WWBS_Refs::parse( $t ) ) : null;
			if ( $r && '' !== WWBS_Bible::passage( $r )['passageText'] ) {
				$out['refs'][] = $r;
			}
		}
		foreach ( array_slice( isset( $j['words'] ) && is_array( $j['words'] ) ? $j['words'] : array(), 0, 6 ) as $w ) {
			if ( is_string( $w ) && preg_match( '/^[A-Za-z-]{3,30}$/', $w ) ) {
				$out['words'][] = $w;
			}
		}
		return $out;
	}

	/** A follow-up question about a study: fresh sources for the question, the same rules and checks, kept with the study. */
	public static function ask( $user_id, $id, $question, $emit ) {
		global $wpdb;
		$question = trim( mb_substr( (string) $question, 0, 1500 ) );
		if ( '' === $question ) {
			return $emit( 'error', array( 'message' => 'Write a question first.' ) );
		}
		$h = self::get( $id, $user_id );
		if ( ! $h || 'done' !== $h['status'] ) {
			return $emit( 'error', array( 'message' => 'That study couldn’t be found.' ) );
		}
		$spend = WWBS_Access::spend( $user_id, 'ask' );
		if ( is_wp_error( $spend ) ) {
			return $emit( 'error', array( 'message' => $spend->get_error_message() ) );
		}
		$emit( 'phase', 'Looking through the library for what bears on your question…' );
		$sources = 'search' === $h['mode']
			? WWBS_Retrieve::for_question( $h['label'] . ' ' . $question, 16000, array_map( function ( $x ) { return $x['ref']; }, $h['looked'] ) )
			: WWBS_Retrieve::sources( array( 'ref' => $h['ref'], 'passageText' => $h['passageText'], 'question' => $question, 'mode' => $h['mode'], 'length' => 'short' ) );
		$emit( 'phase', $sources ? 'Reading ' . count( $sources ) . ' extract' . ( 1 === count( $sources ) ? '' : 's' ) . ' from ' . self::works_in( $sources ) . '…' : 'Thinking…' );
		$res = WWBS_OpenRouter::chat(
			array(
				'messages'    => WWBS_Prompts::ask_messages( array( 'ref' => $h['label'], 'passageText' => $h['passageText'], 'mode' => $h['mode'] ), $h['thread'], $question, $sources ),
				'maxTokens'   => 12000,
				'temperature' => 0.4,
				'reasoning'   => WWBS_Prompts::THINKING,
				'onBeat'      => function () use ( $emit ) { $emit( 'beat', null ); },
				'onDelta'     => function ( $piece ) use ( $emit ) { $emit( 'delta', $piece ); },
			)
		);
		if ( is_wp_error( $res ) || '' === trim( $res['text'] ) ) {
			WWBS_Access::refund( $spend );
			return $emit( 'error', array( 'message' => is_wp_error( $res ) ? $res->get_error_message() : 'The AI returned nothing. Please try again.' ) );
		}
		$v     = WWBS_Verify::check( $res['text'], $sources, $h['passageText'], false );
		$flags = $v['flags'];
		if ( $res['cut'] ) {
			$flags[] = array( 'kind' => 'cut', 'text' => 'The AI stopped before it finished, so the end is missing. Ask again.' );
		}
		$answer   = array( 'role' => 'assistant', 'content' => $v['md'], 'flags' => $flags, 'sources' => self::source_list( $sources ) );
		$thread   = $h['thread'];
		$thread[] = array( 'role' => 'user', 'content' => $question );
		$thread[] = $answer;
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET thread = %s, cost = cost + %f WHERE id = %d AND user_id = %d', wp_json_encode( $thread ), $res['usage']['cost'], $id, $user_id ) );
		WWBS_Access::settle( $spend, $res['usage']['cost'] );
		$emit( 'done', array( 'answer' => $answer, 'left' => WWBS_Access::left( $user_id ) ) );
	}
}
