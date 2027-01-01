<?php
/**
 * Deleting the plugin removes what it added: its tables (the library index, saved studies, the usage record),
 * its settings and keys, and the library's text files. Deactivating keeps everything.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;
foreach ( array( 'passages', 'refs', 'terms', 'studies', 'usage' ) as $wwbs_t ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'wwbs_' . $wwbs_t );   // phpcs:ignore WordPress.DB
}
foreach ( array( 'wwbs_settings', 'wwbs_packs', 'wwbs_import', 'wwbs_db_version', 'wwbs_openrouter_key', 'wwbs_apibible_key', 'wwbs_access_set' ) as $wwbs_o ) {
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
