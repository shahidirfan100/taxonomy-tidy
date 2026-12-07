<?php
/**
 * Smoke-check scan detection, a reviewed merge, rollback, and the workload guard.
 */

require_once __DIR__ . '/helpers.php';

$taxonomy = 'category';
$source_id = 0;
$target_id = 0;
$empty_id  = 0;
$post_id   = 0;

if ( ! \TaxonomyTidy\Schema::is_ready() ) {
	\TaxonomyTidy\Schema::install();
}

function taxonomy_tidy_smoke_zero_limit() {
	return 0;
}

try {
	taxonomy_tidy_test_admin();

	$suffix = wp_generate_password( 8, false, false );

	$source = wp_insert_term( 'TT-Duplicate ' . $suffix, $taxonomy );
	if ( is_wp_error( $source ) ) {
		throw new RuntimeException( $source->get_error_message() );
	}
	$source_id    = (int) $source['term_id'];
	$source_tt_id = (int) $source['term_taxonomy_id'];

	$target = wp_insert_term( 'TT Duplicate ' . $suffix, $taxonomy );
	if ( is_wp_error( $target ) ) {
		throw new RuntimeException( $target->get_error_message() );
	}
	$target_id = (int) $target['term_id'];

	$empty = wp_insert_term( 'TT Empty ' . $suffix, $taxonomy );
	if ( is_wp_error( $empty ) ) {
		throw new RuntimeException( $empty->get_error_message() );
	}
	$empty_id = (int) $empty['term_id'];

	$inserted_post = wp_insert_post(
		array(
			'post_title'  => 'Taxonomy Tidy flow smoke ' . $suffix,
			'post_status' => 'publish',
			'post_type'   => 'post',
		),
		true
	);
	if ( is_wp_error( $inserted_post ) ) {
		throw new RuntimeException( $inserted_post->get_error_message() );
	}
	$post_id = (int) $inserted_post;
	wp_set_object_terms( $post_id, array( $source_id ), $taxonomy, false );

	$scan = \TaxonomyTidy\Scanner::scan_taxonomy( $taxonomy );
	if ( is_wp_error( $scan ) ) {
		throw new RuntimeException( $scan->get_error_message() );
	}
	$grouped = false;
	foreach ( $scan['groups'] as $group ) {
		$group_ids = array_map( 'intval', wp_list_pluck( $group['members'], 'term_id' ) );
		if ( in_array( $source_id, $group_ids, true ) && in_array( $target_id, $group_ids, true ) ) {
			$grouped = true;
			break;
		}
	}
	if ( ! $grouped ) {
		throw new RuntimeException( 'The scan did not group the formatting variants.' );
	}
	$empty_listed = false;
	foreach ( $scan['empty'] as $empty_term ) {
		if ( (int) $empty_term->term_id === $empty_id ) {
			$empty_listed = true;
			break;
		}
	}
	if ( ! $empty_listed ) {
		throw new RuntimeException( 'The scan did not list the empty term.' );
	}

	$preview = \TaxonomyTidy\Audit::preview( 'merge', $taxonomy, $source_id, $target_id, '', '', array( 'include_objects' => false ) );
	if ( is_wp_error( $preview ) ) {
		throw new RuntimeException( $preview->get_error_message() );
	}
	$single_preview = \TaxonomyTidy\Audit::preview( 'merge', $taxonomy, $source_id, $target_id );
	if ( is_wp_error( $single_preview ) ) {
		throw new RuntimeException( $single_preview->get_error_message() );
	}
	if ( ! empty( $preview['objects'] ) ) {
		throw new RuntimeException( 'Bulk preview unexpectedly included affected objects.' );
	}
	if ( empty( $single_preview['objects'] ) ) {
		throw new RuntimeException( 'Single preview did not include its affected object sample.' );
	}
	if ( \TaxonomyTidy\Audit::impact_fingerprint( $preview ) !== \TaxonomyTidy\Audit::impact_fingerprint( $single_preview ) ) {
		throw new RuntimeException( 'Omitting object samples changed the impact fingerprint.' );
	}
	$applied = \TaxonomyTidy\Audit::apply_batch( array( $preview ) );
	if ( is_wp_error( $applied ) ) {
		throw new RuntimeException( 'Batch apply failed: ' . $applied->get_error_message() );
	}
	if ( term_exists( $source_id, $taxonomy ) ) {
		throw new RuntimeException( 'The source term still exists after the merge.' );
	}
	$assigned = wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) );
	if ( is_wp_error( $assigned ) || ! in_array( $target_id, array_map( 'intval', $assigned ), true ) ) {
		throw new RuntimeException( 'The merged object is not assigned to the canonical term.' );
	}
	global $wpdb;
	$batch_summary = $wpdb->get_var( $wpdb->prepare( 'SELECT summary FROM %i WHERE id = %d', $wpdb->prefix . 'taxonomy_tidy_batches', (int) $applied['batch_id'] ) );
	$batch_summary = json_decode( (string) $batch_summary, true );
	if ( ! is_array( $batch_summary ) || 'merge' !== $batch_summary['action'] || 'TT-Duplicate ' . $suffix !== $batch_summary['source_name'] ) {
		throw new RuntimeException( 'A single-term batch did not record the merged term name in its summary.' );
	}

	$rolled_back = \TaxonomyTidy\Audit::rollback_batch( (int) $applied['batch_id'] );
	if ( is_wp_error( $rolled_back ) ) {
		throw new RuntimeException( 'Rollback failed: ' . $rolled_back->get_error_message() );
	}
	$restored = get_term( $source_id, $taxonomy );
	if ( ! $restored || is_wp_error( $restored ) || (int) $restored->term_taxonomy_id !== $source_tt_id ) {
		throw new RuntimeException( 'Rollback did not restore the source term with its original IDs.' );
	}
	$assigned = wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) );
	if ( is_wp_error( $assigned ) || ! in_array( $source_id, array_map( 'intval', $assigned ), true ) ) {
		throw new RuntimeException( 'Rollback did not restore the original object assignment.' );
	}

	add_filter( 'taxonomy_tidy_max_batch_assignments', 'taxonomy_tidy_smoke_zero_limit' );
	$guarded = \TaxonomyTidy\Audit::merge( $taxonomy, $source_id, $target_id );
	remove_filter( 'taxonomy_tidy_max_batch_assignments', 'taxonomy_tidy_smoke_zero_limit' );
	if ( ! is_wp_error( $guarded ) || 'taxonomy_tidy_batch_too_large' !== $guarded->get_error_code() ) {
		throw new RuntimeException( 'The workload guard did not block an oversized merge.' );
	}
	if ( ! term_exists( $source_id, $taxonomy ) ) {
		throw new RuntimeException( 'The workload guard changed the term before rejecting the change.' );
	}

	echo "Taxonomy flow smoke check: PASS\n";
} finally {
	if ( $post_id ) {
		wp_delete_post( $post_id, true );
	}
	foreach ( array( $source_id, $target_id, $empty_id ) as $term_id ) {
		if ( $term_id && term_exists( $term_id, $taxonomy ) ) {
			wp_delete_term( $term_id, $taxonomy );
		}
	}
}
