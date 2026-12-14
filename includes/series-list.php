<?php
/**
 * The list of all series: one query, shared by the default series list
 * template and the Elementor taxonomy Loop Grids.
 *
 * Order: newest first by the date of each series' latest talk
 * (term meta latest_sermon_date, Ymd). Series with no talks yet have no
 * date and go last. With a church, only that church's series plus
 * series that belong to all churches (no church set).
 */

defined( 'ABSPATH' ) || exit;

/**
 * get_terms() arguments for the series list.
 *
 * @param WP_Term|int|null $church        Church term (or ID) to scope to; null = all churches.
 * @param array            $args          Extra get_terms() args (number, offset, exclude, hide_empty, ...).
 * @return array
 */
function nfo_sermons_series_list_args( $church = null, array $args = array() ) {
	$query = array(
		'taxonomy'   => 'series',
		'hide_empty' => true, // A series with no published talks isn't listed unless asked for.
		'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery
			'relation'    => 'AND',
			'nfo_latest'  => array(
				'relation' => 'OR',
				'nfo_latest_date' => array( 'key' => 'latest_sermon_date', 'compare' => 'EXISTS', 'type' => 'CHAR' ),
				array( 'key' => 'latest_sermon_date', 'compare' => 'NOT EXISTS' ),
			),
		),
		// DESC puts "" and missing dates last.
		'orderby'    => 'nfo_latest_date',
		'order'      => 'DESC',
	);

	$church_id = $church instanceof WP_Term ? (int) $church->term_id : (int) $church;
	if ( $church_id && taxonomy_exists( 'nfo_church' ) ) {
		$query['meta_query']['nfo_church'] = array(
			'relation' => 'OR',
			array( 'key' => 'nfo_church_id', 'value' => (string) $church_id ),
			array( 'key' => 'nfo_church_id', 'compare' => 'NOT EXISTS' ),
		);
	}

	/**
	 * Filters the series list query.
	 *
	 * @param array    $query     get_terms() args.
	 * @param int      $church_id 0 = all churches.
	 */
	return apply_filters( 'nfo_sermons_series_list_args', array_merge( $query, $args ), $church_id );
}

/**
 * The series to feature at the top of the list: the one with the newest
 * talk. 0 if there is none.
 *
 * @param WP_Term|int|null $church See nfo_sermons_series_list_args().
 */
function nfo_sermons_latest_series_id( $church = null ) {
	$ids = get_terms( nfo_sermons_series_list_args( $church, array( 'number' => 1, 'fields' => 'ids' ) ) );
	return ( is_wp_error( $ids ) || ! $ids ) ? 0 : (int) $ids[0];
}
