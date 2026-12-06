<?php
/**
 * Check saved route records, capability gates, default-term protection,
 * rename and bulk-delete round trips, and the export contract.
 */

use TaxonomyTidy\Audit;
use TaxonomyTidy\Routes;
use TaxonomyTidy\Scanner;
use TaxonomyTidy\Taxonomy_Service;

$taxonomy      = 'category';
$created_terms = array();
$post_id       = 0;
$subscriber_id = 0;

function taxonomy_tidy_flow_assert( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

function taxonomy_tidy_flow_error( $value ) {
	return is_wp_error( $value ) ? $value->get_error_code() : '';
}

function taxonomy_tidy_flow_table( $suffix ) {
	global $wpdb;
	return $wpdb->prefix . 'taxonomy_tidy_' . $suffix;
}

if ( ! \TaxonomyTidy\Schema::is_ready() ) {
	\TaxonomyTidy\Schema::install();
}

try {
	$admin_ids = get_users(
		array(
			'role'   => 'administrator',
			'number' => 1,
			'fields' => 'ID',
		)
	);
	if ( empty( $admin_ids ) ) {
		throw new RuntimeException( 'No administrator user is available for the route check.' );
	}
	$admin_id = (int) $admin_ids[0];
	wp_set_current_user( $admin_id );

	$suffix = wp_generate_password( 8, false, false );
	global $wpdb;

	$normalize = new ReflectionMethod( 'TaxonomyTidy\\Routes', 'normalize_path' );
	$normalize->setAccessible( true );
	taxonomy_tidy_flow_assert( '/tag/hello' === $normalize->invoke( null, '/tag/hello/' ), 'Trailing slash was not normalized.' );
	taxonomy_tidy_flow_assert( '/tag/hello' === $normalize->invoke( null, '/tag/hello/?utm_source=news&fbclid=1' ), 'Tracking parameters were not removed.' );
	taxonomy_tidy_flow_assert( '/tag/hello?a=1&b=2' === $normalize->invoke( null, '/tag/hello/?b=2&a=1' ), 'Query parameters were not sorted.' );
	taxonomy_tidy_flow_assert( '/tag/%2F' === $normalize->invoke( null, '/tag/%2f' ), 'Percent escapes were not normalized.' );

	$source = wp_insert_term( 'TT Route Source ' . $suffix, $taxonomy );
	$target = wp_insert_term( 'TT Route Target ' . $suffix, $taxonomy );
	if ( is_wp_error( $source ) || is_wp_error( $target ) ) {
		throw new RuntimeException( 'Could not create the route terms.' );
	}
	$source_id = (int) $source['term_id'];
	$target_id = (int) $target['term_id'];
	$created_terms[] = $source_id;
	$created_terms[] = $target_id;

	$inserted = wp_insert_post(
		array(
			'post_title'  => 'Taxonomy Tidy route smoke ' . $suffix,
			'post_status' => 'publish',
			'post_type'   => 'post',
		),
		true
	);
	if ( is_wp_error( $inserted ) ) {
		throw new RuntimeException( $inserted->get_error_message() );
	}
	$post_id = (int) $inserted;
	wp_set_object_terms( $post_id, array( $source_id ), $taxonomy, false );

	$preview = Audit::preview( 'merge', $taxonomy, $source_id, $target_id, '', '', array( 'create_redirects' => true, 'include_objects' => false ) );
	if ( is_wp_error( $preview ) ) {
		throw new RuntimeException( $preview->get_error_message() );
	}
	$applied = Audit::apply_batch( array( $preview ) );
	if ( is_wp_error( $applied ) ) {
		throw new RuntimeException( 'Merge apply failed: ' . $applied->get_error_message() );
	}
	$operation = $wpdb->get_row( $wpdb->prepare( 'SELECT id FROM %i WHERE batch_id = %d', taxonomy_tidy_flow_table( 'operations' ), (int) $applied['batch_id'] ) );
	taxonomy_tidy_flow_assert( $operation, 'The merge did not write an operation row.' );
	$route = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE operation_id = %d', taxonomy_tidy_flow_table( 'routes' ), (int) $operation->id ) );
	taxonomy_tidy_flow_assert( $route && 'redirect' === $route->rule_type, 'The merge did not save a redirect rule.' );
	taxonomy_tidy_flow_assert( (int) $route->target_term_id === $target_id, 'The redirect rule points at the wrong term.' );
	$rolled = Audit::rollback_batch( (int) $applied['batch_id'] );
	taxonomy_tidy_flow_assert( ! is_wp_error( $rolled ), 'Merge rollback failed: ' . ( is_wp_error( $rolled ) ? $rolled->get_error_message() : '' ) );
	$route = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE operation_id = %d', taxonomy_tidy_flow_table( 'routes' ), (int) $operation->id ) );
	taxonomy_tidy_flow_assert( null === $route, 'Rollback did not remove the redirect rule.' );

	$gone_term = wp_insert_term( 'TT Gone ' . $suffix, $taxonomy );
	if ( is_wp_error( $gone_term ) ) {
		throw new RuntimeException( $gone_term->get_error_message() );
	}
	$gone_id         = (int) $gone_term['term_id'];
	$created_terms[] = $gone_id;
	$gone_preview    = Audit::preview( 'delete', $taxonomy, $gone_id, 0, '', '', array( 'include_objects' => false ) );
	if ( is_wp_error( $gone_preview ) ) {
		throw new RuntimeException( $gone_preview->get_error_message() );
	}
	$gone_applied = Audit::apply_batch( array( $gone_preview ) );
	if ( is_wp_error( $gone_applied ) ) {
		throw new RuntimeException( 'Delete apply failed: ' . $gone_applied->get_error_message() );
	}
	$gone_operation = $wpdb->get_row( $wpdb->prepare( 'SELECT id FROM %i WHERE batch_id = %d', taxonomy_tidy_flow_table( 'operations' ), (int) $gone_applied['batch_id'] ) );
	$gone_route     = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE operation_id = %d', taxonomy_tidy_flow_table( 'routes' ), (int) $gone_operation->id ) );
	taxonomy_tidy_flow_assert( $gone_route && 'gone' === $gone_route->rule_type, 'Removing an empty term did not save a Gone rule.' );
	$gone_rolled = Audit::rollback_batch( (int) $gone_applied['batch_id'] );
	taxonomy_tidy_flow_assert( ! is_wp_error( $gone_rolled ), 'Delete rollback failed.' );
	taxonomy_tidy_flow_assert( term_exists( $gone_id, $taxonomy ), 'Delete rollback did not restore the empty term.' );
	$gone_route = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE operation_id = %d', taxonomy_tidy_flow_table( 'routes' ), (int) $gone_operation->id ) );
	taxonomy_tidy_flow_assert( null === $gone_route, 'Delete rollback did not remove the Gone rule.' );

	$default_term = (int) get_option( 'default_category' );
	taxonomy_tidy_flow_assert( 'taxonomy_tidy_default_term' === taxonomy_tidy_flow_error( Audit::preview( 'delete', $taxonomy, $default_term ) ), 'The default category can be removed.' );
	taxonomy_tidy_flow_assert( 'taxonomy_tidy_default_term' === taxonomy_tidy_flow_error( Audit::preview( 'merge', $taxonomy, $default_term, $target_id ) ), 'The default category can be merged away.' );

	$subscriber_id = wp_insert_user(
		array(
			'user_login' => 'tt_sub_' . $suffix,
			'user_pass'  => wp_generate_password( 20, true, true ),
			'role'       => 'subscriber',
		)
	);
	if ( is_wp_error( $subscriber_id ) ) {
		throw new RuntimeException( $subscriber_id->get_error_message() );
	}
	wp_set_current_user( (int) $subscriber_id );
	taxonomy_tidy_flow_assert( 'taxonomy_tidy_forbidden' === taxonomy_tidy_flow_error( Audit::preview( 'merge', $taxonomy, $source_id, $target_id ) ), 'A subscriber could preview a merge.' );
	taxonomy_tidy_flow_assert( 'taxonomy_tidy_forbidden' === taxonomy_tidy_flow_error( Scanner::scan_taxonomy( $taxonomy ) ), 'A subscriber could scan a taxonomy.' );
	taxonomy_tidy_flow_assert( array() === Taxonomy_Service::get_available(), 'A subscriber was offered taxonomies.' );
	wp_set_current_user( $admin_id );

	$rename_term = wp_insert_term( 'TT Rename ' . $suffix, $taxonomy );
	if ( is_wp_error( $rename_term ) ) {
		throw new RuntimeException( $rename_term->get_error_message() );
	}
	$rename_id       = (int) $rename_term['term_id'];
	$created_terms[] = $rename_id;
	$renamed         = Audit::rename( $taxonomy, $rename_id, 'TT Renamed ' . $suffix, 'tt-renamed-' . strtolower( $suffix ) );
	if ( is_wp_error( $renamed ) ) {
		throw new RuntimeException( 'Rename failed: ' . $renamed->get_error_message() );
	}
	$renamed_term = get_term( $rename_id, $taxonomy );
	taxonomy_tidy_flow_assert( $renamed_term->name === 'TT Renamed ' . $suffix, 'Rename did not change the name.' );
	taxonomy_tidy_flow_assert( $renamed_term->slug === 'tt-renamed-' . strtolower( $suffix ), 'Rename did not change the slug.' );
	$rename_rolled = Audit::rollback_batch( (int) $renamed['batch_id'] );
	taxonomy_tidy_flow_assert( ! is_wp_error( $rename_rolled ), 'Rename rollback failed.' );
	$restored_rename = get_term( $rename_id, $taxonomy );
	taxonomy_tidy_flow_assert( $restored_rename->name === 'TT Rename ' . $suffix, 'Rename rollback did not restore the name.' );

	$empty_a = wp_insert_term( 'TT Bulk Empty A ' . $suffix, $taxonomy );
	$empty_b = wp_insert_term( 'TT Bulk Empty B ' . $suffix, $taxonomy );
	if ( is_wp_error( $empty_a ) || is_wp_error( $empty_b ) ) {
		throw new RuntimeException( 'Could not create the bulk empty terms.' );
	}
	$empty_a_id      = (int) $empty_a['term_id'];
	$empty_b_id      = (int) $empty_b['term_id'];
	$created_terms[] = $empty_a_id;
	$created_terms[] = $empty_b_id;
	$preview_a       = Audit::preview( 'delete', $taxonomy, $empty_a_id, 0, '', '', array( 'include_objects' => false ) );
	$preview_b       = Audit::preview( 'delete', $taxonomy, $empty_b_id, 0, '', '', array( 'include_objects' => false ) );
	if ( is_wp_error( $preview_a ) || is_wp_error( $preview_b ) ) {
		throw new RuntimeException( 'Could not preview the bulk removal.' );
	}
	$bulk_deleted = Audit::apply_batch( array( $preview_a, $preview_b ) );
	if ( is_wp_error( $bulk_deleted ) ) {
		throw new RuntimeException( 'Bulk delete failed: ' . $bulk_deleted->get_error_message() );
	}
	taxonomy_tidy_flow_assert( ! term_exists( $empty_a_id, $taxonomy ) && ! term_exists( $empty_b_id, $taxonomy ), 'Bulk delete left a term behind.' );
	$bulk_rolled = Audit::rollback_batch( (int) $bulk_deleted['batch_id'] );
	taxonomy_tidy_flow_assert( ! is_wp_error( $bulk_rolled ), 'Bulk delete rollback failed.' );
	taxonomy_tidy_flow_assert( term_exists( $empty_a_id, $taxonomy ) && term_exists( $empty_b_id, $taxonomy ), 'Bulk rollback did not restore both terms.' );

	$page = Audit::export_page( 0, 3 );
	taxonomy_tidy_flow_assert( isset( $page['rows'], $page['next'] ) && is_array( $page['rows'] ), 'The export page shape is wrong.' );
	if ( ! empty( $page['rows'] ) ) {
		$keys     = array_keys( $page['rows'][0] );
		$expected = array( 'action', 'affected_objects', 'batch_id', 'created_at_utc', 'new_archive_url', 'old_archive_url', 'source_before', 'source_term_id', 'status', 'target_name', 'target_term_id', 'taxonomy' );
		sort( $keys );
		sort( $expected );
		taxonomy_tidy_flow_assert( $keys === $expected, 'The export columns changed: ' . implode( ', ', $keys ) );
		taxonomy_tidy_flow_assert( ! array_key_exists( 'snapshot', $page['rows'][0] ), 'The export leaked a rollback snapshot.' );
	}
	$first_page = Audit::export_page( 0, 1 );
	if ( ! empty( $first_page['next'] ) ) {
		$second_page = Audit::export_page( (int) $first_page['next'], 1 );
		if ( ! empty( $second_page['rows'] ) ) {
			taxonomy_tidy_flow_assert( $second_page['rows'][0]['batch_id'] !== $first_page['rows'][0]['batch_id'], 'Export pagination repeated a batch.' );
		}
	}

	echo "Routes, capabilities, and export smoke check: PASS\n";
} finally {
	if ( $subscriber_id && ! is_wp_error( $subscriber_id ) ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( (int) $subscriber_id );
	}
	if ( $post_id ) {
		wp_delete_post( $post_id, true );
	}
	foreach ( array_unique( $created_terms ) as $term_id ) {
		if ( $term_id && term_exists( $term_id, $taxonomy ) ) {
			wp_delete_term( $term_id, $taxonomy );
		}
	}
}
