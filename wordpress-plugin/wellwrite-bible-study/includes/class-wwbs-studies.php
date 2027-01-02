<?php
/**
 * Writing a study, the conversation about it, and each student's saved studies.
 *
 * A study is written in four steps: find what the commentaries say on the passage (several works together), ask
 * the AI to write only from those extracts, check what it wrote against them, and save it with its sources so
 * every claim can be traced. Students can open only their own studies. The site's
 * administrators can read all of them in the Student records tab (see WWBS_Activity).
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

	/** A study as an administrator sees it in the record: anyone's, and whether or not the student has hidden it. */
	public static function for_record( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ), ARRAY_A );
		if ( ! $row ) {
			return null;
		}
		$s = self::shape( $row );
		return array_merge( $s, array( 'user_id' => (int) $row['user_id'], 'model' => $row['model'], 'cost' => (float) $row['cost'], 'hidden' => $row['hidden'], 'post_id' => (int) $row['post_id'], 'course_id' => (int) $row['course_id'], 'created' => $row['created'] ) );
	}

	/** The study this person has being written right now (begun in the last fifteen minutes), or null: { id, label, mode }. */
	public static function writing( $user_id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, label, mode, created FROM ' . self::table() . " WHERE user_id = %d AND status = 'writing' ORDER BY id DESC LIMIT 1", $user_id ), ARRAY_A );
		if ( ! $row || strtotime( $row['created'] . ' UTC' ) < time() - 15 * MINUTE_IN_SECONDS ) {
			return null;
		}
		return array( 'id' => (int) $row['id'], 'label' => $row['label'], 'mode' => $row['mode'] );
	}

	/**
	 * Telling the student what is happening, and keeping it with the study so it can be shown again if they leave the
	 * page and come back. Returns a function: $tell( 'what is happening now', $sources or null ).
	 */
	private static function teller( $id, $emit, $already = array() ) {
		$state = array( 'phases' => $already, 'sources' => array() );
		return function ( $phase, $sources = null ) use ( &$state, $id, $emit ) {
			global $wpdb;
			if ( is_array( $sources ) ) {
				$state['sources'] = array();
				foreach ( $sources as $x ) {
					$state['sources'][] = array( 'author' => $x['author'], 'work' => $x['work'], 'section' => $x['section'], 'why' => isset( $x['why'] ) ? $x['why'] : '' );
				}
				$emit( 'sources', $state['sources'] );
			}
			if ( '' !== (string) $phase ) {
				$state['phases'][] = $phase;
				$emit( 'phase', $phase );
			}
			$wpdb->update( self::table(), array( 'progress' => wp_json_encode( $state ) ), array( 'id' => $id ) );
		};
	}

	/** The works a list of sources comes from, for the record: "Alexander Maclaren, Expositions of Holy Scripture". */
	private static function work_names( $sources ) {
		$out = array();
		foreach ( $sources as $x ) {
			$out[] = 'Tyndale House Publishers' === $x['author'] ? $x['work'] : $x['author'] . ', ' . $x['work'];
		}
		return array_values( array_unique( $out ) );
	}

	/** A saved study as the page shows it, or null if it isn't this person's (or they have removed it from their list). */
	public static function get( $id, $user_id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d AND user_id = %d AND hidden IS NULL', $id, $user_id ), ARRAY_A );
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
			'progress'    => 'writing' === $row['status'] ? self::json( isset( $row['progress'] ) ? $row['progress'] : '', array( 'phases' => array(), 'sources' => array() ) ) : null,
			'began'       => strtotime( $row['created'] . ' UTC' ),
			'barclay'     => count( $ref ) >= 2 ? WWBS_Refs::barclay_link( $ref ) : null,
		);
	}

	/** This person's studies, newest first, without their text. */
	public static function history( $user_id ) {
		global $wpdb;
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT id, created, label, mode, title FROM ' . self::table() . " WHERE user_id = %d AND status = 'done' AND hidden IS NULL ORDER BY id DESC LIMIT 200", $user_id ), ARRAY_A );
		$modes = WWBS_Prompts::modes();
		$out   = array();
		foreach ( (array) $rows as $r ) {
			$out[] = array( 'id' => (int) $r['id'], 'at' => gmdate( 'c', strtotime( $r['created'] . ' UTC' ) ), 'label' => $r['label'], 'title' => $r['title'], 'modeLabel' => 'search' === $r['mode'] ? 'AI search' : ( isset( $modes[ $r['mode'] ] ) ? $modes[ $r['mode'] ]['label'] : '' ) );
		}
		return $out;
	}

	/**
	 * A student removing a study from their list. It is hidden from them, not erased: the study and the record of it
	 * stay for the training provider.
	 */
	public static function forget( $id, $user_id ) {
		global $wpdb;
		$h = self::get( $id, $user_id );
		if ( ! $h ) {
			return false;
		}
		$wpdb->update( self::table(), array( 'hidden' => self::now() ), array( 'id' => (int) $id, 'user_id' => (int) $user_id ) );
		WWBS_Activity::log( 'removed', ( $h['title'] ? $h['title'] . ' · ' : '' ) . $h['label'], array( 'kind' => $h['modeLabel'] ), $id );
		return true;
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
		$place = WWBS_Activity::place();
		$wpdb->insert(
			self::table(),
			array( 'user_id' => $user_id, 'created' => self::now(), 'status' => 'writing', 'ref' => wp_json_encode( $p['ref'] ), 'label' => $p['label'], 'mode' => $mode, 'length' => $length, 'topic' => '', 'title' => '', 'model' => '', 'md' => '', 'passage' => $p['passageText'], 'sources' => '[]', 'flags' => '[]', 'thread' => '[]', 'error' => '', 'progress' => '', 'post_id' => $place['post_id'], 'course_id' => $place['course_id'] )
		);
		$id = (int) $wpdb->insert_id;
		$emit( 'start', array( 'id' => $id ) );
		$tell = self::teller( $id, $emit );
		$what = $modes[ $mode ]['label'] . ' on ' . $p['label'];
		$fail = function ( $message ) use ( $wpdb, $id, $spend, $emit, $what, $mode, $modes ) {
			$wpdb->update( self::table(), array( 'status' => 'error', 'error' => $message ), array( 'id' => $id ) );
			WWBS_Activity::log( 'failed', $what, array( 'kind' => $modes[ $mode ]['label'], 'error' => $message ), $id );
			WWBS_Access::refund( $spend );
			$emit( 'error', array( 'message' => $message ) );
		};

		$tell( "Searching the library for what the commentaries say on {$p['label']}" );
		$sources = WWBS_Retrieve::sources( array( 'ref' => $p['ref'], 'passageText' => $p['passageText'], 'mode' => $mode, 'length' => $length ) );
		$tell(
			$sources
				? 'Found ' . count( $sources ) . ' extract' . ( 1 === count( $sources ) ? '' : 's' ) . ' from ' . count( self::work_names( $sources ) ) . ' work' . ( 1 === count( self::work_names( $sources ) ) ? '' : 's' ) . ' (listed below)'
				: "No commentary in the library covers {$p['label']}, so the study will keep to the Bible text",
			$sources
		);
		$tell( 'The AI is reading ' . ( $sources ? 'them' : 'the passage' ) . ' and thinking the study through (the longest step)' );
		$written = '';
		$phase   = '';
		$saved   = time();
		$res     = WWBS_OpenRouter::chat(
			array(
				'messages'    => WWBS_Prompts::study_messages( array( 'ref' => $p['label'], 'passageText' => $p['passageText'], 'translation' => $p['translation'], 'mode' => $mode, 'length' => $length ), $sources ),
				'maxTokens'   => $lengths[ $length ]['maxTokens'],
				'temperature' => 0.5,
				'reasoning'   => WWBS_Prompts::THINKING,
				'onBeat'      => function () use ( $emit ) { $emit( 'beat', null ); },
				'onDelta'     => function ( $piece ) use ( $emit, $tell, $wpdb, $id, &$written, &$phase, &$saved ) {
					$written .= $piece;
					if ( preg_match_all( '/^##\s+(.+)\n/m', $written, $h ) ) {   // the part being written now
						$now = 'Writing “' . trim( end( $h[1] ) ) . '”';
						if ( $now !== $phase ) {
							$phase = $now;
							$tell( $now );
						}
					}
					$emit( 'delta', $piece );
					if ( time() - $saved >= 4 ) {   // keep what is written so far, so it shows if the student comes back to the page
						$saved = time();
						$wpdb->update( self::table(), array( 'md' => $written ), array( 'id' => $id ) );
					}
				},
			)
		);
		if ( is_wp_error( $res ) ) {
			return $fail( $res->get_error_message() );
		}
		if ( '' === trim( $res['text'] ) ) {
			return $fail( 'The AI returned nothing. Please try again.' );
		}
		$tell( 'Checking every quotation, and Greek and Hebrew word, against the sources' );
		$v     = WWBS_Verify::check( $res['text'], $sources, $p['passageText'] );
		$md    = $v['md'];
		$flags = $v['flags'];
		$cost  = $res['usage']['cost'];
		if ( $res['cut'] ) {
			$flags[] = array( 'kind' => 'cut', 'text' => 'The AI stopped before it finished, so the end is missing. Try again, or choose a shorter length.' );
		}
		if ( $v['questionProblems'] ) {   // once, ask for questions that keep the rules
			$tell( 'Rewording the reflection questions so they stay open' );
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
		WWBS_Activity::log( 'study', $what, array( 'kind' => $modes[ $mode ]['label'], 'length' => $length, 'works' => self::work_names( $sources ), 'extracts' => count( $sources ), 'flags' => count( $flags ), 'model' => (string) $res['model'], 'title' => $title ), $id );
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
		$said   = array( 'Working out where in the Bible to look' );
		$emit( 'phase', $said[0] );
		$where  = self::where( $question );
		$looked = array_map( array( 'WWBS_Refs', 'label' ), $where['refs'] );
		$said[] = $looked
			? 'Searching the library for commentary on ' . implode( ', ', $looked ) . ( $where['words'] ? ', and for the words “' . implode( '”, “', $where['words'] ) . '”' : '' )
			: 'Searching the library for the words of your question';
		$emit( 'phase', $said[1] );
		$sources = WWBS_Retrieve::for_question( $question, 24000, $where['refs'], $where['words'] );
		if ( ! $sources ) {
			WWBS_Activity::log( 'ai_search', $question, array( 'found' => 0, 'looked' => $looked, 'error' => 'Nothing in the library matched, so the AI was not asked.' ) );
			return $emit( 'error', array( 'message' => 'Nothing in the library matches that, so there is nothing for the AI to answer from. Try other words, or choose a Bible passage and study that.' ) );
		}
		$spend = WWBS_Access::spend( $user_id, 'study' );
		if ( is_wp_error( $spend ) ) {
			return $emit( 'error', array( 'message' => $spend->get_error_message() ) );
		}
		$label = mb_strlen( $question ) > 110 ? mb_substr( $question, 0, 107 ) . '…' : $question;
		$place = WWBS_Activity::place();
		$wpdb->insert(
			self::table(),
			array( 'user_id' => $user_id, 'created' => self::now(), 'status' => 'writing', 'ref' => '[]', 'label' => $label, 'mode' => 'search', 'length' => '', 'topic' => mb_substr( $question, 0, 300 ), 'title' => '', 'model' => '', 'md' => '', 'passage' => wp_json_encode( $where['refs'] ), 'sources' => '[]', 'flags' => '[]', 'thread' => '[]', 'error' => '', 'progress' => '', 'post_id' => $place['post_id'], 'course_id' => $place['course_id'] )
		);
		$id = (int) $wpdb->insert_id;
		$emit( 'start', array( 'id' => $id ) );
		$tell = self::teller( $id, $emit, $said );
		$tell( 'Found ' . count( $sources ) . ' extract' . ( 1 === count( $sources ) ? '' : 's' ) . ' from ' . count( self::work_names( $sources ) ) . ' work' . ( 1 === count( self::work_names( $sources ) ) ? '' : 's' ) . ' (listed below)', $sources );
		$tell( 'The AI is reading them and thinking your question through (the longest step)' );
		$written = '';
		$saved   = time();
		$begun   = false;
		$res = WWBS_OpenRouter::chat(
			array(
				'messages'    => WWBS_Prompts::search_messages( $question, $sources ),
				'maxTokens'   => 12000,
				'temperature' => 0.4,
				'reasoning'   => WWBS_Prompts::THINKING,
				'onBeat'      => function () use ( $emit ) { $emit( 'beat', null ); },
				'onDelta'     => function ( $piece ) use ( $emit, $tell, $wpdb, $id, &$written, &$saved, &$begun ) {
					$written .= $piece;
					if ( ! $begun ) {
						$begun = true;
						$tell( 'Writing the answer' );
					}
					$emit( 'delta', $piece );
					if ( time() - $saved >= 4 ) {
						$saved = time();
						$wpdb->update( self::table(), array( 'md' => $written ), array( 'id' => $id ) );
					}
				},
			)
		);
		if ( is_wp_error( $res ) || '' === trim( $res['text'] ) ) {
			$message = is_wp_error( $res ) ? $res->get_error_message() : 'The AI returned nothing. Please try again.';
			$wpdb->update( self::table(), array( 'status' => 'error', 'error' => $message ), array( 'id' => $id ) );
			WWBS_Activity::log( 'failed', $question, array( 'kind' => 'AI search', 'error' => $message ), $id );
			WWBS_Access::refund( $spend );
			return $emit( 'error', array( 'message' => $message ) );
		}
		$tell( 'Checking every quotation against the sources' );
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
		WWBS_Activity::log( 'ai_search', $question, array( 'found' => count( $sources ), 'looked' => $looked, 'works' => self::work_names( $sources ), 'flags' => count( $flags ), 'model' => (string) $res['model'], 'title' => $title ), $id );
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
		$emit( 'phase', 'Searching the library for what bears on your question' );
		$sources = 'search' === $h['mode']
			? WWBS_Retrieve::for_question( $h['label'] . ' ' . $question, 16000, array_map( function ( $x ) { return $x['ref']; }, $h['looked'] ) )
			: WWBS_Retrieve::sources( array( 'ref' => $h['ref'], 'passageText' => $h['passageText'], 'question' => $question, 'mode' => $h['mode'], 'length' => 'short' ) );
		$emit( 'phase', $sources ? 'The AI is reading ' . count( $sources ) . ' extract' . ( 1 === count( $sources ) ? '' : 's' ) . ' from ' . self::works_in( $sources ) . ' and thinking it through' : 'The AI is thinking it through' );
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
			$message = is_wp_error( $res ) ? $res->get_error_message() : 'The AI returned nothing. Please try again.';
			WWBS_Activity::log( 'failed', $question, array( 'kind' => 'Follow-up question on ' . $h['label'], 'error' => $message ), $id );
			return $emit( 'error', array( 'message' => $message ) );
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
		WWBS_Activity::log( 'question', $question, array( 'kind' => 'On ' . $h['label'], 'works' => self::work_names( $sources ), 'flags' => count( $flags ), 'model' => (string) $res['model'] ), $id );
		$emit( 'done', array( 'answer' => $answer, 'left' => WWBS_Access::left( $user_id ) ) );
	}
}
