<?php
$cases = json_decode( $args[0], true ); $out = array();
foreach ( $cases as $c ) {
	$r = WWBS_Refs::parse( $c[0] ); $p = WWBS_Bible::passage( $r );
	$list = WWBS_Retrieve::sources( array( 'ref' => $r, 'passageText' => $p['passageText'], 'question' => isset( $c[3] ) ? $c[3] : '', 'mode' => $c[1], 'length' => $c[2] ) );
	$out[] = array( 'label' => $p['label'], 'len' => strlen( $p['passageText'] ), 'ids' => array_column( $list, 'id' ), 'byRef' => count( WWBS_Library::by_ref( $r, 80 ) ) );
}
echo wp_json_encode( $out );
