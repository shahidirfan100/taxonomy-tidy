<?php
/**
 * Render every admin screen and assert hostile term data stays escaped and no
 * plugin PHP diagnostic is printed.
 */

use TaxonomyTidy\Admin;
use TaxonomyTidy\Audit;
use TaxonomyTidy\Scanner;

$taxonomy  = 'category';
$source_id = 0;
$target_id = 0;
$hostile   = 0;
$transients = array();

ini_set( 'display_errors', '1' );
error_reporting( E_ALL );

function taxonomy_tidy_screens_assert_clean( $html, $screen ) {
	if ( preg_match( '/\b(Warning|Notice|Deprecated|Fatal error):[^\n]*taxonomy-tidy\//i', $html, $hit ) ) {
		throw new RuntimeException( "PHP diagnostic while rendering {$screen}: " . trim( $hit[0] ) );
	}
}

function taxonomy_tidy_screens_expect( $html, $needle, $screen ) {
	if ( false === strpos( $html, $needle ) ) {
		throw new RuntimeException( "{$screen} did not render: {$needle}" );
	}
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
		throw new RuntimeException( 'No administrator user is available for the screen check.' );
	}
	wp_set_current_user( (int) $admin_ids[0] );

	$suffix = wp_generate_password( 8, false, false );

	$source = wp_insert_term( 'TT Screen ' . $suffix, $taxonomy );
	if ( is_wp_error( $source ) ) {
		throw new RuntimeException( $source->get_error_message() );
	}
	$source_id = (int) $source['term_id'];

	$target = wp_insert_term( 'TT-Screen ' . $suffix, $taxonomy );
	if ( is_wp_error( $target ) ) {
		throw new RuntimeException( $target->get_error_message() );
	}
	$target_id = (int) $target['term_id'];

	$hostile_term = wp_insert_term( 'TT Hostile ' . $suffix, $taxonomy );
	if ( is_wp_error( $hostile_term ) ) {
		throw new RuntimeException( $hostile_term->get_error_message() );
	}
	$hostile = (int) $hostile_term['term_id'];

	global $wpdb;
	$wpdb->update( $wpdb->terms, array( 'name' => '<img src=x onerror=alert(1)>' ), array( 'term_id' => $hostile ) );
	clean_term_cache( array( $hostile ), $taxonomy );

	$_GET  = array();
	$_POST = array();

	ob_start();
	Admin::instance()->render_settings();
	$settings_html = ob_get_clean();
	taxonomy_tidy_screens_expect( $settings_html, 'Site-local preferences', 'Settings' );
	taxonomy_tidy_screens_assert_clean( $settings_html, 'Settings' );

	ob_start();
	Admin::instance()->render_activity();
	$activity_html = ob_get_clean();
	taxonomy_tidy_screens_expect( $activity_html, 'Activity and restore points', 'Activity' );
	taxonomy_tidy_screens_assert_clean( $activity_html, 'Activity' );

	$scan = Scanner::scan_taxonomy( $taxonomy );
	if ( is_wp_error( $scan ) ) {
		throw new RuntimeException( $scan->get_error_message() );
	}
	$scan_token                  = 'tt-screen-scan-' . $suffix;
	$transients['scan']          = 'taxonomy_tidy_scan_' . $scan_token;
	set_transient( $transients['scan'], array( 'user_id' => get_current_user_id(), 'report' => array( $taxonomy => $scan ) ), 10 * MINUTE_IN_SECONDS );
	$_GET = array( 'scan' => $scan_token );

	ob_start();
	Admin::instance()->render_dashboard();
	$dashboard_html = ob_get_clean();
	taxonomy_tidy_screens_expect( $dashboard_html, 'Duplicate groups', 'Dashboard scan' );
	taxonomy_tidy_screens_expect( $dashboard_html, 'Empty terms', 'Dashboard scan' );
	taxonomy_tidy_screens_assert_clean( $dashboard_html, 'Dashboard scan' );
	if ( false !== strpos( $dashboard_html, '<img src=x onerror' ) ) {
		throw new RuntimeException( 'A hostile term name was rendered as raw HTML.' );
	}
	if ( false === strpos( $dashboard_html, '&lt;img src=x onerror' ) ) {
		throw new RuntimeException( 'The hostile term name was not found in escaped form; the escaping check is not exercised.' );
	}

	$preview = Audit::preview( 'merge', $taxonomy, $source_id, $target_id, '', '', array( 'create_redirects' => true ) );
	if ( is_wp_error( $preview ) ) {
		throw new RuntimeException( $preview->get_error_message() );
	}
	$preview_token                = 'tt-screen-preview-' . $suffix;
	$transients['preview']        = 'taxonomy_tidy_preview_' . $preview_token;
	set_transient(
		$transients['preview'],
		array(
			'user_id'          => get_current_user_id(),
			'action'           => 'merge',
			'taxonomy'         => $taxonomy,
			'source_id'        => $source_id,
			'target_id'        => $target_id,
			'new_name'         => '',
			'new_slug'         => '',
			'create_redirects' => true,
			'fingerprint'      => Audit::impact_fingerprint( $preview ),
		),
		10 * MINUTE_IN_SECONDS
	);
	$_GET = array( 'view' => 'preview', 'token' => $preview_token );

	ob_start();
	Admin::instance()->render_dashboard();
	$preview_html = ob_get_clean();
	taxonomy_tidy_screens_expect( $preview_html, 'Review the impact before applying', 'Merge preview' );
	taxonomy_tidy_screens_assert_clean( $preview_html, 'Merge preview' );

	$bulk_preview = Audit::preview( 'merge', $taxonomy, $source_id, $target_id, '', '', array( 'include_objects' => false, 'create_redirects' => false ) );
	if ( is_wp_error( $bulk_preview ) ) {
		throw new RuntimeException( $bulk_preview->get_error_message() );
	}
	$bulk_token           = 'tt-screen-bulk-' . $suffix;
	$transients['bulk']   = 'taxonomy_tidy_bulk_preview_' . $bulk_token;
	set_transient(
		$transients['bulk'],
		array(
			'user_id'  => get_current_user_id(),
			'mode'     => 'merge',
			'taxonomy' => $taxonomy,
			'items'    => array(
				array(
					'action'           => 'merge',
					'taxonomy'         => $taxonomy,
					'source_id'        => $source_id,
					'target_id'        => $target_id,
					'create_redirects' => false,
					'fingerprint'      => Audit::impact_fingerprint( $bulk_preview ),
				),
			),
		),
		10 * MINUTE_IN_SECONDS
	);
	$_GET = array( 'view' => 'bulk-preview', 'token' => $bulk_token );

	ob_start();
	Admin::instance()->render_dashboard();
	$bulk_html = ob_get_clean();
	taxonomy_tidy_screens_expect( $bulk_html, 'Review the full batch before applying', 'Bulk preview' );
	taxonomy_tidy_screens_assert_clean( $bulk_html, 'Bulk preview' );

	echo "Admin screens smoke check: PASS\n";
} finally {
	$_GET  = array();
	$_POST = array();
	foreach ( $transients as $name ) {
		delete_transient( $name );
	}
	foreach ( array( $source_id, $target_id, $hostile ) as $term_id ) {
		if ( $term_id && term_exists( $term_id, $taxonomy ) ) {
			wp_delete_term( $term_id, $taxonomy );
		}
	}
}
