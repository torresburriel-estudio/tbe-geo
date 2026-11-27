<?php
/**
 * Removes the table, the settings and the server rules of the plugin.
 *
 * @package TBE_GEO
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}tbe_geo_hits" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange

$tbe_geo_htaccess = ABSPATH . '.htaccess';
if ( file_exists( $tbe_geo_htaccess ) && is_writable( $tbe_geo_htaccess ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
	$tbe_geo_text  = (string) file_get_contents( $tbe_geo_htaccess ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	$tbe_geo_clean = preg_replace( "/# BEGIN TBE GEO\n.*?# END TBE GEO\n*/s", '', $tbe_geo_text );
	if ( $tbe_geo_clean !== $tbe_geo_text ) {
		file_put_contents( $tbe_geo_htaccess, $tbe_geo_clean ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}
}

delete_option( 'tbe_geo_settings' );
delete_option( 'tbe_geo_db_version' );
wp_clear_scheduled_hook( 'tbe_geo_purge' );
