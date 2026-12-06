<?php
/**
 * Seed realistic demo terms and posts for the WordPress.org listing screenshots.
 * Idempotent: removes its own previous demo content first.
 */

if ( ! \TaxonomyTidy\Schema::is_ready() ) {
	\TaxonomyTidy\Schema::install();
}

$admin = get_user_by( 'login', 'admin' );
if ( $admin ) {
	wp_set_current_user( (int) $admin->ID );
}

update_option( 'blogname', 'Northwind Studio' );
update_option( 'blogdescription', 'Ideas, releases, and field notes' );

global $wpdb;

foreach ( array( 'relationships', 'routes', 'operations', 'batches' ) as $suffix ) {
	$table = $wpdb->prefix . 'taxonomy_tidy_' . $suffix;
	$wpdb->query( "DELETE FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed table name built from the site prefix.
}

$previous_posts = get_posts(
	array(
		'post_type'      => 'post',
		'post_status'    => 'any',
		'numberposts'    => -1,
		'fields'         => 'ids',
		'meta_key'       => '_taxonomy_tidy_demo', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Demo cleanup only.
		'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Demo cleanup only.
	)
);
foreach ( $previous_posts as $post_id ) {
	wp_delete_post( (int) $post_id, true );
}

$demo_terms = array(
	'category' => array( 'Newsletter', 'News letter', 'Product Updates', 'Product-Updates', 'Draft Ideas', 'Archive 2021', 'Speaker Notes' ),
	'post_tag' => array( 'WordPress', 'Word Press', 'SEO', 'S.E.O.', 'Legacy' ),
);
foreach ( $demo_terms as $taxonomy => $names ) {
	foreach ( $names as $name ) {
		while ( $term = get_term_by( 'name', $name, $taxonomy ) ) {
			wp_delete_term( (int) $term->term_id, $taxonomy );
		}
	}
}

// Remove any terms a failed test run may have left behind.
foreach ( array( 'category', 'post_tag' ) as $taxonomy ) {
	$existing_terms = get_terms(
		array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'fields'     => 'all',
		)
	);
	if ( is_wp_error( $existing_terms ) ) {
		continue;
	}
	foreach ( $existing_terms as $existing_term ) {
		if ( 0 === strpos( $existing_term->name, 'TT ' ) || 0 === strpos( $existing_term->name, 'TT-' ) ) {
			wp_delete_term( (int) $existing_term->term_id, $taxonomy );
		}
	}
}

$titles = array(
	'How we plan a product launch',
	'Writing release notes people read',
	'A calmer approach to changelogs',
	'What we learned from our first beta',
	'Designing a settings screen',
	'Keeping a plugin small',
	'Testing a WordPress upgrade',
	'Notes from a support week',
	'Shipping a bug fix in public',
	'Why we write down rollback steps',
	'A checklist for bulk edits',
	'Reading a term report',
);

$post_ids = array();
foreach ( $titles as $index => $title ) {
	$post_id = wp_insert_post(
		array(
			'post_title'   => $title,
			'post_content' => 'Demo content for the Taxonomy Tidy screenshots.',
			'post_status'  => 'publish',
			'post_type'    => 'post',
		),
		true
	);
	if ( is_wp_error( $post_id ) ) {
		throw new RuntimeException( $post_id->get_error_message() );
	}
	$post_ids[] = (int) $post_id;
	update_post_meta( (int) $post_id, '_taxonomy_tidy_demo', '1' );
}

$terms = array();
foreach ( array(
	'Newsletter'      => array( 'category', 4 ),
	'News letter'     => array( 'category', 2 ),
	'Product Updates' => array( 'category', 5 ),
	'Product-Updates' => array( 'category', 1 ),
	'Draft Ideas'     => array( 'category', 0 ),
	'Archive 2021'    => array( 'category', 0 ),
	'Speaker Notes'   => array( 'category', 0 ),
	'WordPress'       => array( 'post_tag', 6 ),
	'Word Press'      => array( 'post_tag', 2 ),
	'SEO'             => array( 'post_tag', 4 ),
	'S.E.O.'          => array( 'post_tag', 1 ),
	'Legacy'          => array( 'post_tag', 0 ),
) as $name => $config ) {
	$term = wp_insert_term( $name, $config[0] );
	if ( is_wp_error( $term ) ) {
		throw new RuntimeException( $term->get_error_message() . " ({$config[0]}: {$name})" );
	}
	$terms[ $name ] = array(
		'id'       => (int) $term['term_id'],
		'tt_id'    => (int) $term['term_taxonomy_id'],
		'taxonomy' => $config[0],
		'count'    => (int) $config[1],
	);
}

$cursor = 0;
foreach ( $terms as $term ) {
	for ( $i = 0; $i < $term['count']; $i++ ) {
		$post_id = $post_ids[ $cursor % count( $post_ids ) ];
		wp_set_object_terms( $post_id, array( $term['id'] ), $term['taxonomy'], true );
		$cursor++;
	}
}

$category_tt_ids = array();
$tag_tt_ids      = array();
foreach ( $terms as $term ) {
	if ( 'category' === $term['taxonomy'] ) {
		$category_tt_ids[] = $term['tt_id'];
	} else {
		$tag_tt_ids[] = $term['tt_id'];
	}
}
wp_update_term_count_now( $category_tt_ids, 'category' );
wp_update_term_count_now( $tag_tt_ids, 'post_tag' );

echo 'Demo data ready: ' . count( $post_ids ) . " posts, " . count( $terms ) . " terms\n";
