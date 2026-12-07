<?php
/**
 * Uninstalling without the opt-in must keep the audit tables and settings.
 */

define( 'WP_UNINSTALL_PLUGIN', true );

require_once __DIR__ . '/helpers.php';

if ( ! \TaxonomyTidy\Schema::is_ready() ) {
	\TaxonomyTidy\Schema::install();
}
update_option( 'taxonomy_tidy_settings', array( 'delete_data_on_uninstall' => false ), false );
delete_transient( 'taxonomy_tidy_schema_retry' );

global $wpdb;
foreach ( taxonomy_tidy_test_tables() as $table ) {
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
		throw new RuntimeException( "Audit table missing before uninstall: {$table}" );
	}
}

require dirname( __DIR__ ) . '/uninstall.php';

foreach ( taxonomy_tidy_test_tables() as $table ) {
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
		throw new RuntimeException( "Default uninstall removed the audit table: {$table}" );
	}
}
if ( false === get_option( 'taxonomy_tidy_schema_version' ) ) {
	throw new RuntimeException( 'Default uninstall removed the schema version option.' );
}
if ( ! is_array( get_option( 'taxonomy_tidy_settings' ) ) ) {
	throw new RuntimeException( 'Default uninstall removed the plugin settings.' );
}

echo "Default uninstall preserves data: PASS\n";
