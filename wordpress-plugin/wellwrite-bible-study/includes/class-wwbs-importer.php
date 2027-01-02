<?php
/**
 * Loading the library into this site, a small step at a time so no single request runs long on shared hosting.
 * The packs are the WellWrite app's own (GitHub release "library-v1"): each file arrives gzipped, is checked against
 * its SHA-256, and is unpacked into a waiting folder; the pack replaces the old one only when everything is in.
 *
 * WWBS_Importer::start( [pack ids] ) then WWBS_Importer::step() until it reports done. The Settings page does this
 * from the browser; `wp wwbs library` does it from the command line.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WWBS_Importer {
	const RELEASE = 'https://github.com/chrisgribbs/Diary/releases/download/library-v1';
	const PACK_RE = '/^[a-z][a-z0-9-]{1,30}$/';
	const FILES   = array( 'manifest.json', 'meta.json', 'keys.json', 'text.bin' );
	const ROWS    = 1500;   // passages loaded per step
	const TERMS   = 4000;   // keywords loaded per step

	public static function release() {
		return untrailingslashit( defined( 'WWBS_LIBRARY_RELEASE' ) ? WWBS_LIBRARY_RELEASE : self::RELEASE );
	}

	/** What the release offers: [ { id, name, about, files: [ { name, size, sha256 } ] } ], or a WP_Error. */
	public static function offer() {
		$res = wp_remote_get( self::release() . '/library.json', array( 'timeout' => 30, 'user-agent' => 'WellWrite (WordPress)' ) );
		$j   = is_wp_error( $res ) ? null : json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $j ) || empty( $j['packs'] ) ) {
			return new WP_Error( 'wwbs_library', 'Couldn’t reach the WellWrite library. Check the site can connect to github.com and try again.' );
		}
		$out = array();
		foreach ( $j['packs'] as $p ) {
			if ( ! empty( $p['id'] ) && preg_match( self::PACK_RE, $p['id'] ) && 'classics' !== $p['id'] ) {
				$out[] = $p;
			}
		}
		return $out;
	}

	private static function state() {
		$s = get_option( 'wwbs_import', array() );
		return is_array( $s ) ? $s : array();
	}
	private static function save( $s ) {
		update_option( 'wwbs_import', $s, false );
	}
	public static function running() {
		$s = self::state();
		return ! empty( $s['queue'] );
	}
	public static function cancel() {
		$s = self::state();
		if ( ! empty( $s['pack'] ) ) {
			self::rmdir( self::tmp( $s['pack'] ) );
		}
		delete_option( 'wwbs_import' );
	}

	/** Begin: the packs named (or all on offer), after the built-in classics. */
	public static function start( $ids = array() ) {
		$offer = self::offer();
		if ( is_wp_error( $offer ) ) {
			return $offer;
		}
		$files = array();
		$names = array();
		foreach ( $offer as $p ) {
			if ( $ids && ! in_array( $p['id'], $ids, true ) ) {
				continue;
			}
			$by = array();
			foreach ( (array) $p['files'] as $f ) {
				$by[ $f['name'] ] = array( 'size' => (int) $f['size'], 'sha256' => isset( $f['sha256'] ) ? (string) $f['sha256'] : '' );
			}
			foreach ( self::FILES as $need ) {
				if ( ! isset( $by[ $need ] ) ) {
					return new WP_Error( 'wwbs_library', 'The library pack “' . $p['id'] . '” is missing a file.' );
				}
			}
			$files[ $p['id'] ] = $by;
			$names[ $p['id'] ] = isset( $p['name'] ) ? (string) $p['name'] : $p['id'];
		}
		if ( ! $files ) {
			return new WP_Error( 'wwbs_library', 'None of those packs is in the library.' );
		}
		if ( ! wp_mkdir_p( self::guard_dir() ) ) {
			return new WP_Error( 'wwbs_library', 'The uploads folder can’t be written to, so the library can’t be stored.' );
		}
		$queue = array_keys( $files );
		array_unshift( $queue, 'classics' );
		self::save( array( 'queue' => $queue, 'all' => count( $queue ), 'files' => $files, 'names' => $names, 'pack' => '', 'stage' => '', 'pos' => 0 ) );
		return true;
	}

	/** The library folder, with files that stop it being listed or fetched directly. */
	private static function guard_dir() {
		$dir = WWBS_Library::dir();
		if ( wp_mkdir_p( $dir ) ) {
			if ( ! file_exists( "$dir/index.php" ) ) {
				@file_put_contents( "$dir/index.php", "<?php\n// Silence is golden.\n" );
			}
			if ( ! file_exists( "$dir/.htaccess" ) ) {
				@file_put_contents( "$dir/.htaccess", "Require all denied\n" );
			}
		}
		return $dir;
	}
	private static function tmp( $pack ) {
		return WWBS_Library::dir() . '/.tmp-' . $pack;
	}
	private static function rmdir( $dir ) {
		if ( ! is_dir( $dir ) || false === strpos( $dir, 'wwbs-library' ) ) {
			return;
		}
		foreach ( (array) glob( $dir . '/*' ) as $f ) {
			@unlink( $f );
		}
		@rmdir( $dir );
	}

	/** Do the next piece of work. Returns { done, message, at, of } or a WP_Error (which also stops the run). */
	public static function step() {
		$s = self::state();
		if ( empty( $s['queue'] ) ) {
			return array( 'done' => true, 'message' => 'The library is ready.', 'at' => 1, 'of' => 1 );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 );
		}
		if ( '' === $s['pack'] ) {
			$s['pack']  = $s['queue'][0];
			$s['stage'] = 'classics' === $s['pack'] ? 'classics' : 'download';
			$s['pos']   = 0;
		}
		$pack = $s['pack'];
		$name = isset( $s['names'][ $pack ] ) ? $s['names'][ $pack ] : 'Classics of Christian formation';
		$r    = call_user_func_array( array( __CLASS__, 'stage_' . $s['stage'] ), array( &$s ) );
		if ( is_wp_error( $r ) ) {
			self::cancel();
			return $r;
		}
		if ( 'next' === $s['stage'] ) {
			array_shift( $s['queue'] );
			$s['pack'] = '';
		}
		self::save( $s );
		WWBS_Library::forget_cache();
		if ( empty( $s['queue'] ) ) {
			delete_option( 'wwbs_import' );
			return array( 'done' => true, 'message' => 'The library is ready.', 'at' => $s['all'], 'of' => $s['all'] );
		}
		return array( 'done' => false, 'message' => "$name: $r", 'at' => $s['all'] - count( $s['queue'] ), 'of' => $s['all'] );
	}

	private static function wipe( $pack ) {
		global $wpdb;
		foreach ( array( 'passages', 'refs', 'terms' ) as $t ) {
			$wpdb->delete( WWBS_Library::table( $t ), array( 'pack' => $pack ) );
		}
		$packs = get_option( 'wwbs_packs', array() );
		if ( is_array( $packs ) && isset( $packs[ $pack ] ) ) {
			unset( $packs[ $pack ] );
			update_option( 'wwbs_packs', $packs, false );
		}
	}

	/** Many rows in few questions to the database. $rows: lists of values; $format: e.g. "(%s,%d,%s)". */
	private static function insert( $table, $columns, $format, $rows ) {
		global $wpdb;
		foreach ( array_chunk( $rows, 200 ) as $chunk ) {
			$args = array();
			foreach ( $chunk as $row ) {
				foreach ( $row as $v ) {
					$args[] = $v;
				}
			}
			$sql = 'INSERT INTO ' . WWBS_Library::table( $table ) . " ($columns) VALUES " . implode( ',', array_fill( 0, count( $chunk ), $format ) );
			if ( false === $wpdb->query( $wpdb->prepare( $sql, $args ) ) ) {   // phpcs:ignore WordPress.DB.PreparedSQL
				return new WP_Error( 'wwbs_library', 'The database refused part of the library: ' . $wpdb->last_error );
			}
		}
		return true;
	}

	/** The 147 classics that ship with the plugin, as a small pack of their own. */
	private static function stage_classics( &$s ) {
		$j = json_decode( (string) @file_get_contents( WWBS_DIR . 'data/classics.json' ), true );
		if ( ! is_array( $j ) || empty( $j['items'] ) ) {
			$s['stage'] = 'next';
			return 'not included in this copy of the plugin';
		}
		self::wipe( 'classics' );
		$dir = WWBS_Library::dir() . '/classics';
		wp_mkdir_p( $dir );
		$text    = '';
		$rows    = array();
		$sources = array();
		$terms   = array();
		foreach ( $j['items'] as $i => $it ) {
			$work = preg_replace( '/\s*\(.*$/', '', isset( $it['source'] ) ? (string) $it['source'] : '' );
			$work = '' !== $work ? $work : $it['author'];
			$src  = 'classic-' . substr( sha1( $it['author'] . '|' . $work ), 0, 8 );
			if ( ! isset( $sources[ $src ] ) ) {
				$sources[ $src ] = array( 'author' => $it['author'], 'work' => $work, 'year' => 0, 'licence' => 'public-domain', 'credit' => isset( $it['source'] ) ? $it['source'] : '', 'url' => '', 'caveat' => '' );
			}
			$themes = isset( $it['themes'] ) ? (array) $it['themes'] : array();
			$rows[] = array( 'classics', $i, $src, 'contemplative', implode( ', ', $themes ), '', strlen( $text ), strlen( $it['text'] ) );
			$text  .= $it['text'];
			foreach ( array_unique( WWBS_Text::tokenize( $it['text'] . ' ' . implode( ' ', $themes ) ) ) as $t ) {
				$terms[ $t ][] = $i;
			}
		}
		if ( false === @file_put_contents( "$dir/text.bin", $text ) ) {
			return new WP_Error( 'wwbs_library', 'The uploads folder can’t be written to, so the library can’t be stored.' );
		}
		$r = self::insert( 'passages', 'pack,idx,src,cat,section,url,off,len', '(%s,%d,%s,%s,%s,%s,%d,%d)', $rows );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$trows = array();
		foreach ( $terms as $t => $ids ) {
			$trows[] = array( 'classics', substr( $t, 0, 40 ), implode( ',', $ids ) );
		}
		$r = self::insert( 'terms', 'pack,term,ids', '(%s,%s,%s)', $trows );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$packs             = get_option( 'wwbs_packs', array() );
		$packs             = is_array( $packs ) ? $packs : array();
		$packs['classics'] = array( 'name' => 'Classics of Christian formation', 'about' => 'Short passages from Augustine, Julian of Norwich, Thomas à Kempis, Brother Lawrence and others, in public-domain translations.', 'version' => isset( $j['version'] ) ? $j['version'] : 1, 'count' => count( $rows ), 'sources' => $sources );
		update_option( 'wwbs_packs', $packs, false );
		$s['stage'] = 'next';
		return 'loaded';
	}

	/** One file of the pack: fetched, checked, unpacked. */
	private static function stage_download( &$s ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$pack = $s['pack'];
		$name = self::FILES[ $s['pos'] ];
		$tmp  = self::tmp( $pack );
		if ( 0 === $s['pos'] ) {
			self::rmdir( $tmp );
		}
		if ( ! wp_mkdir_p( $tmp ) ) {
			return new WP_Error( 'wwbs_library', 'The uploads folder can’t be written to, so the library can’t be stored.' );
		}
		$gz = download_url( self::release() . "/$pack-$name.gz", 300 );
		if ( is_wp_error( $gz ) ) {
			return new WP_Error( 'wwbs_library', 'A library download stopped (' . $gz->get_error_message() . '). Try again.' );
		}
		$want = $s['files'][ $pack ][ $name ]['sha256'];
		if ( $want && hash_file( 'sha256', $gz ) !== $want ) {
			@unlink( $gz );
			return new WP_Error( 'wwbs_library', 'A library file arrived damaged. Try again.' );
		}
		$in  = gzopen( $gz, 'rb' );
		$out = fopen( "$tmp/$name", 'wb' );
		if ( ! $in || ! $out ) {
			@unlink( $gz );
			return new WP_Error( 'wwbs_library', 'A library file couldn’t be unpacked.' );
		}
		while ( ! gzeof( $in ) ) {
			fwrite( $out, gzread( $in, 1048576 ) );
		}
		gzclose( $in );
		fclose( $out );
		@unlink( $gz );
		$s['pos']++;
		if ( $s['pos'] >= count( self::FILES ) ) {
			$m = json_decode( (string) file_get_contents( "$tmp/manifest.json" ), true );
			if ( ! is_array( $m ) || ! isset( $m['id'] ) || $m['id'] !== $pack ) {
				return new WP_Error( 'wwbs_library', 'The pack didn’t match what was expected.' );
			}
			self::wipe( $pack );
			$s['stage'] = 'meta';
			$s['pos']   = 0;
		}
		return 'downloading (' . $s['pos'] . ' of ' . count( self::FILES ) . ' files)';
	}

	/** The passages and the verses each discusses. meta.json rows: [srcId, category, refs, offset, length, section, url]. */
	private static function stage_meta( &$s ) {
		$pack = $s['pack'];
		$meta = json_decode( (string) file_get_contents( self::tmp( $pack ) . '/meta.json' ), true );
		if ( ! is_array( $meta ) ) {
			return new WP_Error( 'wwbs_library', 'A library file couldn’t be read.' );
		}
		$fix  = json_decode( (string) @file_get_contents( WWBS_DIR . 'data/corrections.json' ), true );
		$fix  = isset( $fix[ $pack ] ) ? $fix[ $pack ] : array();
		$rows = array();
		$refs = array();
		$end  = min( count( $meta ), $s['pos'] + self::ROWS );
		for ( $i = $s['pos']; $i < $end; $i++ ) {
			$m      = $meta[ $i ];
			$rows[] = array( $pack, $i, substr( (string) $m[0], 0, 64 ), substr( (string) $m[1], 0, 20 ), (string) ( isset( $m[5] ) ? $m[5] : '' ), substr( (string) ( isset( $m[6] ) ? $m[6] : '' ), 0, 500 ), (int) $m[3], (int) $m[4] );
			foreach ( (array) $m[2] as $ref ) {
				if ( ! is_array( $ref ) || count( $ref ) < 2 ) {
					continue;
				}
				$r      = WWBS_Refs::norm( $ref );
				if ( ! isset( $fix[ $i ] ) ) {   // a misread reference that is put right below, in stage_finish
					$r = WWBS_Refs::inside( $r );
				}
				if ( ! $r ) {
					continue;
				}
				$refs[] = array( $pack, $i, $r[0], $r[1], $r[2], $r[3], $r[4], WWBS_Refs::lo( $r ), WWBS_Refs::hi( $r ) );
			}
		}
		$r = self::insert( 'passages', 'pack,idx,src,cat,section,url,off,len', '(%s,%d,%s,%s,%s,%s,%d,%d)', $rows );
		if ( ! is_wp_error( $r ) && $refs ) {
			$r = self::insert( 'refs', 'pack,idx,book,c1,v1,c2,v2,lo,hi', '(%s,%d,%d,%d,%d,%d,%d,%d,%d)', $refs );
		}
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$s['pos'] = $end;
		$total    = count( $meta );
		if ( $end >= $total ) {
			$s['stage'] = 'keys';
			$s['pos']   = 0;
			$s['count'] = $total;
		}
		return "loading passages ($end of $total)";
	}

	/** The keyword index. keys.json: { n, terms: { term: [passage numbers] } }. */
	private static function stage_keys( &$s ) {
		$pack = $s['pack'];
		$keys = json_decode( (string) file_get_contents( self::tmp( $pack ) . '/keys.json' ), true );
		if ( ! is_array( $keys ) || ! isset( $keys['terms'] ) ) {
			return new WP_Error( 'wwbs_library', 'A library file couldn’t be read.' );
		}
		$total = count( $keys['terms'] );
		$rows  = array();
		foreach ( array_slice( $keys['terms'], $s['pos'], self::TERMS, true ) as $term => $ids ) {
			$term = (string) $term;   // PHP turns a term like "144" into a number; the index is all words, but be safe
			if ( '' !== $term && strlen( $term ) <= 40 && $ids ) {
				$rows[] = array( $pack, $term, implode( ',', array_map( 'intval', (array) $ids ) ) );
			}
		}
		unset( $keys );
		$r = self::insert( 'terms', 'pack,term,ids', '(%s,%s,%s)', $rows );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$s['pos'] += self::TERMS;
		$msg       = 'loading the keyword index (' . min( $s['pos'], $total ) . " of $total words)";
		if ( $s['pos'] >= $total ) {
			$s['stage'] = 'finish';
			$s['pos']   = 0;
		}
		return $msg;
	}

	/** Everything is in: put the text where the library reads it and record the pack. */
	private static function stage_finish( &$s ) {
		$pack = $s['pack'];
		$tmp  = self::tmp( $pack );
		$m    = json_decode( (string) file_get_contents( "$tmp/manifest.json" ), true );
		$dir  = WWBS_Library::dir() . "/$pack";
		WWBS_Library::forget_cache();
		wp_mkdir_p( $dir );
		@unlink( "$dir/text.bin" );
		if ( ! @rename( "$tmp/text.bin", "$dir/text.bin" ) ) {
			return new WP_Error( 'wwbs_library', 'The library’s text couldn’t be moved into place.' );
		}
		self::rmdir( $tmp );
		$sources = array();
		foreach ( (array) ( isset( $m['sources'] ) ? $m['sources'] : array() ) as $id => $src ) {
			$sources[ (string) $id ] = array(
				'author'  => isset( $src['author'] ) ? (string) $src['author'] : '',
				'work'    => isset( $src['work'] ) ? (string) $src['work'] : '',
				'year'    => isset( $src['year'] ) ? (int) $src['year'] : 0,
				'licence' => isset( $src['licence'] ) ? (string) $src['licence'] : '',
				'credit'  => isset( $src['credit'] ) ? (string) $src['credit'] : '',
				'url'     => isset( $src['url'] ) ? (string) $src['url'] : '',
				'caveat'  => isset( $src['caveat'] ) ? (string) $src['caveat'] : '',
			);
		}
		$packs          = get_option( 'wwbs_packs', array() );
		$packs          = is_array( $packs ) ? $packs : array();
		$packs[ $pack ] = array( 'name' => isset( $m['name'] ) ? (string) $m['name'] : $pack, 'about' => isset( $m['about'] ) ? (string) $m['about'] : '', 'version' => isset( $m['version'] ) ? $m['version'] : 1, 'count' => (int) $s['count'], 'sources' => $sources );
		update_option( 'wwbs_packs', $packs, false );
		WWBS_Library::correct( $pack );
		$s['stage'] = 'next';
		return 'ready';
	}

	/** Take a pack out again. */
	public static function remove( $pack ) {
		if ( ! preg_match( self::PACK_RE, $pack ) ) {
			return;
		}
		WWBS_Library::forget_cache();
		self::wipe( $pack );
		self::rmdir( WWBS_Library::dir() . "/$pack" );
		WWBS_Library::forget_cache();
	}
}
