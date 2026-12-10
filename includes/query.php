<?php
/**
 * Sermon order on the front end.
 *
 * Because the post date is always the sermon date + time (save.php), the
 * order is built from post_date alone: no meta joins, so a sermon with a
 * missing meta row can never drop out of a list.
 *
 *   ORDER BY DATE(post_date) <day order>, TIME(post_date) <same-day order>
 *
 * - Main listing and church/speaker/book/service/topic archives: newest day first.
 * - A series (its archive, or any query filtered to one series): the
 *   "Inside a series" setting (default oldest first).
 * - Same day: the "Sermons on the same day" setting (default earliest first).
 * - Any other sermon query sorted by date (Elementor Loop Grid, Gutenberg
 *   Query Loop): newest first, or oldest first if it asks for ASC.
 * - A query sorted by anything else (title, random, a meta field) is left alone.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Is this a front-end query for sermons only?
 */
function nfo_sermons_is_sermon_query( WP_Query $query ) {
	$post_type = $query->get( 'post_type' );

	if ( NFO_SERMON_POST_TYPE === $post_type || array( NFO_SERMON_POST_TYPE ) === $post_type ) {
		return true;
	}

	// Taxonomy archives of our own taxonomies (post_type is empty there).
	if ( $query->is_main_query() && $query->is_tax( array_keys( nfo_sermons_taxonomy_definitions() ) ) ) {
		return true;
	}

	return false;
}

/**
 * The single series a query is filtered to, or 0.
 */
function nfo_sermons_query_series( WP_Query $query ) {
	if ( $query->is_main_query() && $query->is_tax( 'series' ) ) {
		return 1;
	}
	$tax_query = (array) $query->get( 'tax_query' );
	foreach ( $tax_query as $clause ) {
		if ( is_array( $clause ) && ( $clause['taxonomy'] ?? '' ) === 'series' && 1 === count( (array) ( $clause['terms'] ?? array() ) ) ) {
			return 1;
		}
	}
	return '' !== (string) $query->get( 'series' ) && false === strpos( (string) $query->get( 'series' ), ',' ) ? 1 : 0;
}

function nfo_sermons_pre_get_posts( WP_Query $query ) {
	if ( is_admin() || ! nfo_sermons_is_sermon_query( $query ) ) {
		return;
	}

	$orderby = $query->get( 'orderby' );
	if ( ! in_array( $orderby, array( '', 'date', 'post_date' ), true ) ) {
		return; // Explicitly sorted by something else.
	}

	$is_listing = $query->is_main_query() && ( $query->is_post_type_archive( NFO_SERMON_POST_TYPE ) || $query->is_tax() );

	if ( $query->get( 'nfo_newest_first' ) ) {
		$day_order = 'DESC'; // "Latest sermon" queries, even inside a series.
	} elseif ( nfo_sermons_query_series( $query ) ) {
		$day_order = nfo_sermons_setting( 'series_order' );
	} elseif ( $is_listing ) {
		$day_order = 'DESC';
	} else {
		$day_order = 'ASC' === strtoupper( (string) $query->get( 'order' ) ) ? 'ASC' : 'DESC';
	}

	$query->set( 'nfo_day_order', $day_order );
	$query->set( 'nfo_time_order', nfo_sermons_setting( 'same_day_order' ) );
}
add_action( 'pre_get_posts', 'nfo_sermons_pre_get_posts', 20 );

function nfo_sermons_posts_orderby( $orderby, WP_Query $query ) {
	$day  = $query->get( 'nfo_day_order' );
	$time = $query->get( 'nfo_time_order' );
	if ( ! $day || ! $time ) {
		return $orderby;
	}

	global $wpdb;
	$day  = 'ASC' === $day ? 'ASC' : 'DESC';
	$time = 'DESC' === $time ? 'DESC' : 'ASC';

	return "DATE({$wpdb->posts}.post_date) {$day}, TIME({$wpdb->posts}.post_date) {$time}, {$wpdb->posts}.ID {$day}";
}
add_filter( 'posts_orderby', 'nfo_sermons_posts_orderby', 20, 2 );
