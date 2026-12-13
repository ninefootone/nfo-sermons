<?php
/**
 * The "featured" (latest) sermons of a page, for any template.
 *
 * Used by the built-in templates and by the Elementor query IDs
 * nfo_featured / nfo_main, so both agree on which sermons are featured.
 * Nothing here needs Elementor.
 */

defined( 'ABSPATH' ) || exit;

/**
 * On a church/speaker/series/etc. archive, a tax_query clause for that
 * term. Null elsewhere. Uses the page captured on 'wp' (filter.php),
 * which page builders can't swap.
 */
function nfo_sermons_archive_clause() {
	$term = nfo_sermons_filter_context()['term'];
	if ( $term instanceof WP_Term && array_key_exists( $term->taxonomy, nfo_sermons_taxonomy_definitions() ) ) {
		return array( 'taxonomy' => $term->taxonomy, 'terms' => (int) $term->term_id, 'include_children' => false );
	}
	return null;
}

/**
 * IDs of the featured (latest) sermons in the current context.
 *
 * Careful: Elementor fires "elementor/query/{id}" from a pre_get_posts
 * hook that stays attached while its widget query runs, so the WP_Query
 * below would fire elementor/query/nfo_main again, which calls this
 * function again, forever (that was the 0.7.x critical error). The
 * lookup query is marked so our query hooks ignore it, and a guard stops
 * any re-entry.
 */
function nfo_sermons_featured_ids() {
	static $ids     = null;
	static $running = false;
	if ( null !== $ids ) {
		return $ids;
	}
	if ( $running ) {
		return array();
	}
	$count = (int) nfo_sermons_setting( 'featured_count' );
	if ( $count < 1 ) {
		return $ids = array();
	}

	$running = true;
	$args    = array(
		'post_type'           => NFO_SERMON_POST_TYPE,
		'post_status'         => 'publish',
		'posts_per_page'      => $count,
		'orderby'             => 'date',
		'order'               => 'DESC',
		'nfo_newest_first'    => true,
		'nfo_featured_lookup' => true,
		'fields'              => 'ids',
		'no_found_rows'       => true,
		'ignore_sticky_posts' => true,
	);
	$clause = nfo_sermons_archive_clause();
	if ( $clause ) {
		$args['tax_query'] = array( $clause ); // phpcs:ignore WordPress.DB.SlowDBQuery
	}
	// Elementor can still change a query run while its widget is rendering
	// (it gave this lookup 6 posts instead of 1), so trim to the count.
	$ids     = array_slice( array_map( 'intval', ( new WP_Query( $args ) )->posts ), 0, $count );
	$running = false;
	return $ids;
}

/**
 * Work the featured IDs out once per page, after the main query and before
 * any page builder renders, so no widget's query hooks can touch the
 * lookup. Priority 20: after filter.php captures the page (10).
 */
add_action(
	'wp',
	static function () {
		if ( ! is_admin() ) {
			nfo_sermons_featured_ids();
		}
	},
	20
);

/**
 * Does the featured block show on this page (Settings → "Featured block
 * shows on")? Where it doesn't, the main list must not leave those
 * sermons out, or they would be on neither list.
 */
function nfo_sermons_featured_shows_here() {
	$where = (string) nfo_sermons_setting( 'featured_pages' );
	if ( 'all' === $where || '' === $where ) {
		return true;
	}
	$context = nfo_sermons_filter_context();
	if ( ! $context['listing'] ) {
		return true; // An ordinary page with these loops: treat as main.
	}
	if ( ! $context['term'] ) {
		return true; // The main listing.
	}
	return 'main_church' === $where && 'nfo_church' === $context['term']->taxonomy;
}
