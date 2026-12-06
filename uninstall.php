<?php
/**
 * AIKellogg Certificate ID & QR Verifier for LearnDash: removes its setting and the user data it keeps when it is deleted.
 * Photos learners uploaded stay in the Media Library (they're the site's files).
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'cp_ld_bypass_photo' );
delete_metadata( 'user', 0, '_cp_ld_photo_id', '', true );
delete_metadata( 'user', 0, '_cp_ld_photo_log', '', true );
delete_transient( 'cp_ld_upload_page' );

// The certificate store: its settings always; the saved certificates only if the admin chose that (Advanced).
$cp_ld_store = get_option( 'cp_ld_store_settings', array() );
if ( is_array( $cp_ld_store ) && ! empty( $cp_ld_store['delete_on_uninstall'] ) ) {
	global $wpdb;
	$cp_ld_up  = wp_upload_dir( null, false );
	$cp_ld_dir = trailingslashit( $cp_ld_up['basedir'] ) . 'aikellogg-certificates/';
	foreach ( is_dir( $cp_ld_dir ) ? (array) scandir( $cp_ld_dir ) : array() as $cp_ld_file ) {
		if ( is_file( $cp_ld_dir . $cp_ld_file ) ) {
			wp_delete_file( $cp_ld_dir . $cp_ld_file );
		}
	}
	if ( is_dir( $cp_ld_dir ) ) {
		rmdir( $cp_ld_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- the plugin's own, now empty, folder.
	}
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'cp_ld_certificates' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange -- the plugin's own table.
	delete_option( 'cp_ld_store_db_version' );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key LIKE %s', $wpdb->usermeta, $wpdb->esc_like( 'cp_ld_store_earned_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own keys.
}
delete_option( 'cp_ld_store_settings' );
