<?php
/**
 * The study library: public-domain commentaries and spiritual classics, and Tyndale's openly licensed (CC BY-SA)
 * study notes and Bible dictionary. The same packs the WellWrite app downloads, loaded into this site:
 *
 *   {prefix}wwbs_passages   one row per passage: which work, what kind, where its words are in the pack's text file
 *   {prefix}wwbs_refs       the verses each passage discusses (how commentaries are found for a passage)
 *   {prefix}wwbs_terms      each pack's keyword index: a word and the passages it is most telling for
 *   uploads/wwbs-library/<pack>/text.bin   the passages' words, read only when needed
 *   option wwbs_packs       each pack's name and its sources (author, work, year, licence, credit, caveat)
 * The students' tables are made here too: wwbs_studies (every study and AI search, in full), wwbs_usage (the daily
 * allowance and cost) and wwbs_activity (the record of what each student did; see WWBS_Activity).
 *
 * A port of the app's src/study/library.js; the scoring is the same so studies choose the same sources.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WWBS_Library {
	private static $packs = null;
	private static $files = array();

	// Works read from scans of printed books, where a few words may have been misread.
	const SCANNED = array( 'meyer', 'hastings', 'edersheim' );

	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'wwbs_' . $name;
	}

	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		$p = self::table( 'passages' );
		$r = self::table( 'refs' );
		$t = self::table( 'terms' );
		$s = self::table( 'studies' );
		$u = self::table( 'usage' );
		$a = self::table( 'activity' );
		dbDelta( "CREATE TABLE $p (
			pack varchar(32) NOT NULL,
			idx int(11) NOT NULL,
			src varchar(64) NOT NULL DEFAULT '',
			cat varchar(20) NOT NULL DEFAULT '',
			section text NOT NULL,
			url varchar(500) NOT NULL DEFAULT '',
			off bigint(20) NOT NULL DEFAULT 0,
			len int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY  (pack,idx)
		) $c;" );
		dbDelta( "CREATE TABLE $r (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			pack varchar(32) NOT NULL,
			idx int(11) NOT NULL,
			book smallint(6) NOT NULL,
			c1 smallint(6) NOT NULL,
			v1 smallint(6) NOT NULL,
			c2 smallint(6) NOT NULL,
			v2 smallint(6) NOT NULL,
			lo int(11) NOT NULL,
			hi int(11) NOT NULL,
			PRIMARY KEY  (id),
			KEY book_lo (book,lo),
			KEY pack (pack)
		) $c;" );
		dbDelta( "CREATE TABLE $t (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			pack varchar(32) NOT NULL,
			term varchar(40) NOT NULL,
			ids longtext NOT NULL,
			PRIMARY KEY  (id),
			KEY term (term),
			KEY pack (pack)
		) $c;" );
		dbDelta( "CREATE TABLE $s (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			user_id bigint(20) NOT NULL,
			created datetime NOT NULL,
			status varchar(10) NOT NULL DEFAULT 'writing',
			ref varchar(60) NOT NULL DEFAULT '',
			label varchar(120) NOT NULL DEFAULT '',
			mode varchar(20) NOT NULL DEFAULT '',
			length varchar(20) NOT NULL DEFAULT '',
			topic varchar(300) NOT NULL DEFAULT '',
			title varchar(200) NOT NULL DEFAULT '',
			model varchar(120) NOT NULL DEFAULT '',
			cost decimal(10,6) NOT NULL DEFAULT 0,
			md longtext NOT NULL,
			passage longtext NOT NULL,
			sources longtext NOT NULL,
			flags longtext NOT NULL,
			thread longtext NOT NULL,
			error text NOT NULL,
			progress longtext,
			hidden datetime DEFAULT NULL,
			post_id bigint(20) NOT NULL DEFAULT 0,
			course_id bigint(20) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY user_id (user_id,created)
		) $c;" );
		dbDelta( "CREATE TABLE $a (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			user_id bigint(20) NOT NULL,
			user_login varchar(60) NOT NULL DEFAULT '',
			user_name varchar(250) NOT NULL DEFAULT '',
			at datetime NOT NULL,
			kind varchar(20) NOT NULL,
			label varchar(255) NOT NULL DEFAULT '',
			detail longtext,
			study_id bigint(20) NOT NULL DEFAULT 0,
			post_id bigint(20) NOT NULL DEFAULT 0,
			course_id bigint(20) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY user_at (user_id,at),
			KEY at (at)
		) $c;" );
		dbDelta( "CREATE TABLE $u (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			user_id bigint(20) NOT NULL,
			day date NOT NULL,
			kind varchar(10) NOT NULL,
			cost decimal(10,6) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY user_day (user_id,day),
			KEY day (day)
		) $c;" );
		update_option( 'wwbs_db_version', WWBS_DB_VERSION );
	}

	/**
	 * Put right the references known to be misread in the library (data/corrections.json, made by the app's
	 * scripts/library/corrections.js). Each entry is used only if the passage still has the faulty heading, so this can
	 * be run again safely. Returns how many headings it changed. Called after a pack is loaded, and once after the plugin is updated.
	 */
	public static function correct( $only = '' ) {
		global $wpdb;
		$all = json_decode( (string) @file_get_contents( WWBS_DIR . 'data/corrections.json' ), true );
		$n   = 0;
		foreach ( is_array( $all ) ? $all : array() as $pack => $list ) {
			if ( ( '' !== $only && $only !== $pack ) || ! $list ) {
				continue;
			}
			$now = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT idx, section FROM ' . self::table( 'passages' ) . ' WHERE pack = %s AND idx IN (' . implode( ',', array_map( 'intval', array_keys( $list ) ) ) . ')', $pack ), ARRAY_A ) as $row ) {   // phpcs:ignore WordPress.DB.PreparedSQL
				$now[ (int) $row['idx'] ] = $row['section'];
			}
			foreach ( $list as $i => $fix ) {
				if ( ! isset( $now[ $i ] ) || $now[ $i ] !== $fix['was'] ) {
					continue;
				}
				$wpdb->delete( self::table( 'refs' ), array( 'pack' => $pack, 'idx' => (int) $i ) );
				foreach ( $fix['refs'] as $r ) {
					$r = WWBS_Refs::norm( $r );
					$wpdb->insert( self::table( 'refs' ), array( 'pack' => $pack, 'idx' => (int) $i, 'book' => $r[0], 'c1' => $r[1], 'v1' => $r[2], 'c2' => $r[3], 'v2' => $r[4], 'lo' => WWBS_Refs::lo( $r ), 'hi' => WWBS_Refs::hi( $r ) ) );
				}
				if ( $fix['section'] !== $fix['was'] ) {
					$wpdb->update( self::table( 'passages' ), array( 'section' => $fix['section'] ), array( 'pack' => $pack, 'idx' => (int) $i ) );
					$n++;
				}
			}
		}
		return $n;
	}

	/** A scanned page's words, with words split at a line's end and sentences split at a page's end joined again. */
	private static function tidy( $t ) {
		$t = preg_replace( '/(?<=[a-z]{2})- (?=[a-z]{2})(?!(?:and|or|to|nor|but|as|in|of|the)\b)/', '', $t );
		$t = preg_replace( '/(?<=[a-z,;])[ \t]*\n\n(?=[a-z])/', ' ', $t );
		return preg_replace( '/\bete\./', 'etc.', $t );
	}

	/** Where the packs' text files live (not for visitors: the folder refuses direct requests where the server allows). */
	public static function dir() {
		$up = wp_upload_dir();
		return trailingslashit( $up['basedir'] ) . 'wwbs-library';
	}

	/** The installed packs: id → { name, about, version, count, sources: { srcId: { author, work, year, licence, credit, url, caveat } } }. */
	public static function packs() {
		if ( null === self::$packs ) {
			$p           = get_option( 'wwbs_packs', array() );
			self::$packs = is_array( $p ) ? $p : array();
		}
		return self::$packs;
	}
	public static function forget_cache() {
		self::$packs = null;
		foreach ( self::$files as $f ) {
			if ( $f ) {
				fclose( $f );
			}
		}
		self::$files = array();
	}

	/** Is there more than the built-in classics? */
	public static function has_packs() {
		$p = self::packs();
		unset( $p['classics'] );
		return ! empty( $p );
	}

	public static function installed() {
		$out = array();
		foreach ( self::packs() as $id => $p ) {
			$works = array();
			foreach ( (array) $p['sources'] as $s ) {
				$works[] = trim( $s['author'] . ', ' . $s['work'], ', ' );
			}
			$out[] = array( 'id' => $id, 'name' => $p['name'], 'about' => isset( $p['about'] ) ? $p['about'] : '', 'passages' => (int) $p['count'], 'works' => $works );
		}
		return $out;
	}

	private static function text( $pack, $off, $len ) {
		if ( $len <= 0 || ! preg_match( '/^[a-z][a-z0-9-]{1,30}$/', $pack ) ) {
			return '';
		}
		if ( ! array_key_exists( $pack, self::$files ) ) {
			self::$files[ $pack ] = @fopen( self::dir() . "/$pack/text.bin", 'rb' );
		}
		$f = self::$files[ $pack ];
		if ( ! $f ) {
			return '';
		}
		fseek( $f, $off );
		$s = fread( $f, $len );
		return false === $s ? '' : $s;
	}

	/** One passage, ready to show or send: { id, pack, src, author, work, year, section, category, text, licence, credit, url, caveat }. */
	public static function passage( $pack, $idx ) {
		global $wpdb;
		$packs = self::packs();
		if ( ! isset( $packs[ $pack ] ) ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table( 'passages' ) . ' WHERE pack = %s AND idx = %d', $pack, $idx ), ARRAY_A );
		if ( ! $row ) {
			return null;
		}
		return self::shape( $row, self::text( $pack, (int) $row['off'], (int) $row['len'] ) );
	}

	private static function shape( $row, $text ) {
		$packs = self::packs();
		$s     = isset( $packs[ $row['pack'] ]['sources'][ $row['src'] ] ) ? $packs[ $row['pack'] ]['sources'][ $row['src'] ] : array();
		$g     = function ( $k ) use ( $s ) { return isset( $s[ $k ] ) ? $s[ $k ] : ''; };
		return array(
			'id'       => $row['pack'] . ':' . (int) $row['idx'],
			'pack'     => $row['pack'],
			'src'      => $row['src'],
			'author'   => (string) $g( 'author' ),
			'work'     => (string) $g( 'work' ),
			'year'     => (int) $g( 'year' ),
			'section'  => (string) $row['section'],
			'category' => $row['cat'],
			'text'     => in_array( $row['src'], self::SCANNED, true ) ? self::tidy( $text ) : $text,
			'scanned'  => in_array( $row['src'], self::SCANNED, true ),
			'licence'  => (string) $g( 'licence' ),
			'credit'   => (string) $g( 'credit' ),
			'url'      => $row['url'] ? $row['url'] : (string) $g( 'url' ),
			'caveat'   => (string) $g( 'caveat' ),
		);
	}

	public static function by_id( $id ) {
		return preg_match( '/^([a-z][a-z0-9-]*):(\d+)$/', (string) $id, $m ) ? self::passage( $m[1], (int) $m[2] ) : null;
	}

	/**
	 * Passages tagged with verses in the passage being studied, closest first: [ { pack, i, score, src, cat, wide } ].
	 * 'wide' marks one that is about a whole chapter or more, of which the passage being studied is only a part.
	 */
	public static function by_ref( $passage, $limit = 60, $per_work = 8 ) {
		global $wpdb;
		$q    = WWBS_Refs::norm( $passage );
		$few  = $q[2] && $q[1] === $q[3];   // some verses of a chapter, rather than the whole of it
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT r.pack, r.idx, r.c1, r.v1, r.c2, r.v2, p.src, p.cat FROM ' . self::table( 'refs' ) . ' r JOIN ' . self::table( 'passages' ) . ' p ON p.pack = r.pack AND p.idx = r.idx WHERE r.book = %d AND r.lo <= %d AND r.hi >= %d',
				$q[0],
				WWBS_Refs::hi( $q ),
				WWBS_Refs::lo( $q )
			),
			ARRAY_A
		);
		$best = array();
		foreach ( (array) $rows as $row ) {
			$ref   = array( $q[0], (int) $row['c1'], (int) $row['v1'], (int) $row['c2'], (int) $row['v2'] );
			$score = WWBS_Refs::closeness( $ref, $q );
			$span  = $ref[1] === $ref[3] && ! $ref[2] ? WWBS_Refs::last_verse( $q[0], $ref[1] ) : WWBS_Refs::span( $ref );
			$wide  = $few ? ( ! $ref[2] || $ref[1] !== $ref[3] || $span > max( 30, 3 * WWBS_Refs::span( $q ) ) ) : $ref[3] - $ref[1] > 1;
			$k     = $row['pack'] . ':' . $row['idx'];
			if ( $score > 0 && ( ! isset( $best[ $k ] ) || $score > $best[ $k ]['score'] ) ) {
				$best[ $k ] = array( 'pack' => $row['pack'], 'i' => (int) $row['idx'], 'score' => $score, 'src' => $row['src'], 'cat' => $row['cat'], 'wide' => $wide );
			}
		}
		$out = array_values( $best );
		usort(
			$out,
			function ( $a, $b ) {
				if ( $a['score'] !== $b['score'] ) {
					return $b['score'] > $a['score'] ? 1 : -1;
				}
				return $a['i'] === $b['i'] ? strcmp( $a['pack'], $b['pack'] ) : $a['i'] - $b['i'];
			}
		);
		// A long text cut into many passages mustn't crowd out the others.
		$per  = array();
		$kept = array();
		foreach ( $out as $h ) {
			$k = $h['pack'] . $h['src'];
			$n = isset( $per[ $k ] ) ? $per[ $k ] : 0;
			$per[ $k ] = $n + 1;
			if ( $n < $per_work ) {
				$kept[] = $h;
				if ( count( $kept ) >= $limit ) {
					break;
				}
			}
		}
		return $kept;
	}

	/**
	 * Passages sharing the most telling words with the text (each word weighted by how rare it is):
	 * [ { pack, i, score, hits, src, cat } ]. $focus is for a short question or topic rather than a passage.
	 */
	public static function by_words( $text, $limit = 60, $focus = false ) {
		global $wpdb;
		$q = array_slice( array_values( array_unique( WWBS_Text::tokenize( $text ) ) ), 0, 400 );
		if ( $focus ) {   // a question, not a passage: its little words ("what does … mean") say nothing about the subject
			$q = array_values( array_diff( $q, array( 'mean', 'meaning', 'bible', 'scripture', 'say', 'tell', 'explain', 'teach', 'verse', 'passage', 'about', 'christian' ) ) );
		}
		if ( ! $q ) {
			return array();
		}
		$packs  = self::packs();
		$marks  = implode( ',', array_fill( 0, count( $q ), '%s' ) );
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT pack, term, ids FROM ' . self::table( 'terms' ) . " WHERE term IN ($marks)", $q ), ARRAY_A );   // phpcs:ignore WordPress.DB.PreparedSQL
		$scores = array();
		$hits   = array();
		$spread = array();   // how many passages each word is telling for, across the whole library
		$with   = array();   // the passages each word is telling for
		foreach ( (array) $rows as $row ) {
			if ( ! isset( $packs[ $row['pack'] ] ) || '' === $row['ids'] ) {
				continue;
			}
			$list = explode( ',', $row['ids'] );
			$idf  = log( 1 + max( 1, (int) $packs[ $row['pack'] ]['count'] ) / count( $list ) );
			$spread[ $row['term'] ] = ( isset( $spread[ $row['term'] ] ) ? $spread[ $row['term'] ] : 0 ) + count( $list );
			foreach ( $list as $i ) {
				$k            = $row['pack'] . ':' . $i;
				$scores[ $k ] = ( isset( $scores[ $k ] ) ? $scores[ $k ] : 0 ) + $idf;
				$hits[ $k ]   = ( isset( $hits[ $k ] ) ? $hits[ $k ] : 0 ) + 1;
				if ( $focus ) {
					$with[ $row['term'] ][ $k ] = 1;
				}
			}
		}
		// For a question, the rarest of its words is its subject ("abide" in "abide in Christ"): keep to passages that
		// have it, so common words don't pull in passages about something else. (Unless hardly any passage has it.)
		if ( $focus && count( $spread ) > 1 ) {
			asort( $spread );
			$rarest = key( $spread );
			if ( count( $with[ $rarest ] ) >= 3 ) {
				$scores = array_intersect_key( $scores, $with[ $rarest ] );
			}
		}
		arsort( $scores );
		$top = array_slice( $scores, 0, $limit, true );
		if ( ! $top ) {
			return array();
		}
		// The kind and work of each of the best, in one question to the database.
		$where = array();
		$args  = array();
		foreach ( array_keys( $top ) as $k ) {
			list( $pack, $i ) = explode( ':', $k );
			$where[]          = '(pack = %s AND idx = %d)';
			$args[]           = $pack;
			$args[]           = (int) $i;
		}
		$meta = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT pack, idx, src, cat FROM ' . self::table( 'passages' ) . ' WHERE ' . implode( ' OR ', $where ), $args ), ARRAY_A ) as $m ) {   // phpcs:ignore WordPress.DB.PreparedSQL
			$meta[ $m['pack'] . ':' . $m['idx'] ] = $m;
		}
		$out = array();
		foreach ( $top as $k => $s ) {
			if ( ! isset( $meta[ $k ] ) ) {
				continue;
			}
			list( $pack, $i ) = explode( ':', $k );
			$out[]            = array( 'pack' => $pack, 'i' => (int) $i, 'score' => $s, 'hits' => $hits[ $k ], 'src' => $meta[ $k ]['src'], 'cat' => $meta[ $k ]['cat'] );
		}
		return $out;
	}

	/** Several passages at once (for lists): hits from by_ref or by_words → shaped passages with text, in the same order. */
	public static function passages( $hits ) {
		$out = array();
		foreach ( $hits as $h ) {
			$p = self::passage( $h['pack'], $h['i'] );
			if ( $p ) {
				$p['score'] = round( $h['score'], 4 );
				$out[]      = $p;
			}
		}
		return $out;
	}
}
