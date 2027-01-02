<?php
/**
 * Deleting the plugin removes the library (its index tables and text files), the settings and the keys.
 *
 * It does NOT remove what students did: the tables wwbs_studies (every study and AI search in full), wwbs_activity
 * (the record of each action) and wwbs_usage stay in the database, because a training provider may be required to
 * keep them. To erase them as well, a database administrator drops those three tables by hand.
 * Deactivating keeps everything.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;
foreach ( array( 'passages', 'refs', 'terms' ) as $wwbs_t ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'wwbs_' . $wwbs_t );   // phpcs:ignore WordPress.DB
}
foreach ( array( 'wwbs_settings', 'wwbs_packs', 'wwbs_import', 'wwbs_db_version', 'wwbs_openrouter_key', 'wwbs_apibible_key', 'wwbs_access_set', 'wwbs_corrected' ) as $wwbs_o ) {
	delete_option( $wwbs_o );
}
delete_site_transient( 'wwbs_update_feed' );
$wwbs_up  = wp_upload_dir();
$wwbs_dir = trailingslashit( $wwbs_up['basedir'] ) . 'wwbs-library';
if ( is_dir( $wwbs_dir ) ) {
	foreach ( (array) glob( $wwbs_dir . '/{,.}[!.]*', GLOB_BRACE ) as $wwbs_sub ) {
		if ( is_dir( $wwbs_sub ) ) {
			foreach ( (array) glob( $wwbs_sub . '/*' ) as $wwbs_f ) {
				@unlink( $wwbs_f );
			}
			@rmdir( $wwbs_sub );
		} else {
			@unlink( $wwbs_sub );
		}
	}
	@rmdir( $wwbs_dir );
}
