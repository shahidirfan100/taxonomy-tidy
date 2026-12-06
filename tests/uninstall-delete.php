<?php
/**
 * Uninstalling after the administrator opts in must remove the plugin tables and options.
 */

define( 'WP_UNINSTALL_PLUGIN', true );

function taxonomy_tidy_uninstall_tables() {
	global $wpdb;
	$tables = array();
	foreach ( array( 'batches', 'operations', 'relationships', 'routes' ) as $suffix ) {
		$tables[ $suffix ] = $wpdb->prefix . 'taxonomy_tidy_' . $suffix;
	}
	return $tables;
}

if ( ! \TaxonomyTidy\Schema::is_ready() ) {
	\TaxonomyTidy\Schema::install();
}
update_option( 'taxonomy_tidy_settings', array( 'delete_data_on_uninstall' => true ), false );
update_option( 'taxonomy_tidy_schema_version', \TaxonomyTidy\Schema::VERSION, false );
delete_transient( 'taxonomy_tidy_schema_retry' );

global $wpdb;
foreach ( taxonomy_tidy_uninstall_tables() as $table ) {
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
		throw new RuntimeException( "Audit table missing before opt-in uninstall: {$table}" );
	}
}

require dirname( __DIR__ ) . '/uninstall.php';

foreach ( taxonomy_tidy_uninstall_tables() as $table ) {
	if ( null !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
		throw new RuntimeException( "Opt-in uninstall left the audit table: {$table}" );
	}
}
if ( false !== get_option( 'taxonomy_tidy_schema_version' ) ) {
	throw new RuntimeException( 'Opt-in uninstall left the schema version option.' );
}
if ( false !== get_option( 'taxonomy_tidy_settings' ) ) {
	throw new RuntimeException( 'Opt-in uninstall left the plugin settings.' );
}

echo "Opt-in uninstall removes data: PASS\n";
