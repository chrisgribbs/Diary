<?php
/**
 * Checks on references and on what the Commentaries tab lists, on a site with the library installed:
 *   wp eval-file wordpress-plugin/tests/commentary.php
 */
$bad = 0;
$ok  = function ( $what, $true ) use ( &$bad ) {
	if ( ! $true ) {
		$bad++;
	}
	echo ( $true ? 'ok    ' : 'FAIL  ' ) . $what . "\n";
};
wp_set_current_user( get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0]->ID );
$list = function ( $text ) {
	$r   = WWBS_Refs::parse( $text );
	$req = new WP_REST_Request( 'GET', '/wwbs/v1/commentary' );
	foreach ( array( 'b' => $r[0], 'c' => $r[1], 'v1' => $r[2], 'v2' => $r[4] ) as $k => $v ) {
		$req->set_param( $k, $v );
	}
	return rest_do_request( $req )->get_data()['items'];
};
$near = function ( $items ) { return array_values( array_filter( $items, function ( $i ) { return ! $i['wide']; } ) ); };
$has  = function ( $items, $re ) { foreach ( $items as $i ) { if ( preg_match( $re, $i['section'] ) ) { return true; } } return false; };

$ok( 'John 10 has 42 verses', 42 === WWBS_Refs::last_verse( 42, 10 ) );
$ok( 'John 10:99 is refused', null === WWBS_Refs::parse( 'John 10:99' ) );
$ok( 'John 10:19-80 ends at 42', array( 42, 10, 19, 10, 42 ) === WWBS_Refs::parse( 'John 10:19-80' ) );
$ok( 'John 3:16-4:2 is kept', array( 42, 3, 16, 4, 2 ) === WWBS_Refs::parse( 'John 3:16–4:2' ) );
$ok( 'Jude 5, Psalm 119:176, 3 John 15', WWBS_Refs::parse( 'Jude 5' ) && WWBS_Refs::parse( 'Ps 119:176' ) && WWBS_Refs::parse( '3 John 15' ) );
$ok( 'a whole chapter still opens', array( 18, 23, 0, 23, 0 ) === WWBS_Refs::parse( 'Psalm 23' ) );
$req = new WP_REST_Request( 'GET', '/wwbs/v1/ref' );
$req->set_param( 'text', 'John 10:99' );
$ok( 'and says why', false !== strpos( rest_do_request( $req )->get_data()['message'], 'John 10 has 42 verses' ) );

$m = $list( 'Mark 10:46-52' );
$ok( 'Mark 10:46-52: nothing headed Divorce (Mark 10)', ! $has( $m, '/Divorce \(Mark 10\)/' ) );
$ok( 'Mark 10:46-52: Chadwick on these verses is found', $has( $near( $m ), '/Chadwick: Mark 10:4[16]–52/' ) );
$ok( 'Mark 10:46-52: the introduction to Mark is listed as wider', ! $has( $near( $m ), '/Introduction/' ) && $has( $m, '/Introduction to Mark/' ) );
$j = $list( 'John 10:30' );
$ok( 'John 10:30: Meyer is on 10:19-30', $has( $near( $j ), '/John 10:19–30/' ) && ! $has( $j, '/19–80/' ) );
$w = $list( 'Mark 10' );
$ok( 'Mark 10 as a whole has commentary on it', count( $near( $w ) ) > 20 );
$ids = wp_list_pluck( $m, 'id' );
$ok( 'nothing is listed twice', count( $ids ) === count( array_unique( $ids ) ) );

global $wpdb;
$out = 0;
foreach ( $wpdb->get_results( 'SELECT DISTINCT book, c1, v1, c2, v2 FROM ' . WWBS_Library::table( 'refs' ), ARRAY_N ) as $r ) {
	$r = array_map( 'intval', $r );
	if ( WWBS_Refs::inside( $r ) !== $r ) {
		$out++;
	}
}
$ok( "no reference in the library is outside the Bible ($out)", 0 === $out );
// As after an update from 0.5.0: one old heading back in place, then corrected again.
$wpdb->update( WWBS_Library::table( 'passages' ), array( 'section' => 'Our Assurance of Safe-Keeping (John 10:19–80)' ), array( 'pack' => 'devotional', 'idx' => 877 ) );
$ok( 'a library installed earlier is corrected, once', 1 === WWBS_Library::correct() && 0 === WWBS_Library::correct() );
$v = wp_list_pluck( WWBS_Bible::versions(), 'name' );
$ok( 'each Bible version is offered once', count( $v ) === count( array_unique( $v ) ) );
foreach ( array( $m, $j ) as $l ) {
	foreach ( $l as $i ) {
		echo ( $i['wide'] ? '   wider ' : '   verses' ) . ' ' . $i['author'] . ' | ' . $i['section'] . "\n";
	}
	echo "\n";
}
echo $bad ? "$bad failed\n" : "all passed\n";
