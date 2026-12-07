<?php
/**
 * Shared setup for the WP-CLI smoke tests. Each test runs in its own process.
 */

function taxonomy_tidy_test_admin() {
	$admin_ids = get_users(
		array(
			'role'   => 'administrator',
			'number' => 1,
			'fields' => 'ID',
		)
	);
	if ( empty( $admin_ids ) ) {
		throw new RuntimeException( 'No administrator user is available for the test.' );
	}
	wp_set_current_user( (int) $admin_ids[0] );
	return (int) $admin_ids[0];
}

function taxonomy_tidy_test_tables() {
	global $wpdb;
	$tables = array();
	foreach ( array( 'batches', 'operations', 'relationships', 'routes' ) as $suffix ) {
		$tables[ $suffix ] = $wpdb->prefix . 'taxonomy_tidy_' . $suffix;
	}
	return $tables;
}
