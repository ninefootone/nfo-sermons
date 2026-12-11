<?php
/**
 * Series ↔ church rules, shared by the edit screen and the importer.
 *
 * A series belongs to one or more churches: term meta nfo_church_id, one
 * row per church. No rows = all churches. Same-name series are allowed
 * (one "Advent" per church); their slugs are "name-churchslug".
 */

defined( 'ABSPATH' ) || exit;

/**
 * @return int[] Church term IDs the series belongs to (empty = all churches).
 */
function nfo_sermons_series_churches( $series_id ) {
	return array_values( array_filter( array_map( 'intval', get_term_meta( $series_id, 'nfo_church_id' ) ) ) );
}

/**
 * Replace a series' churches.
 */
function nfo_sermons_set_series_churches( $series_id, array $church_ids ) {
	delete_term_meta( $series_id, 'nfo_church_id' );
	foreach ( array_unique( array_filter( array_map( 'intval', $church_ids ) ) ) as $church_id ) {
		add_term_meta( $series_id, 'nfo_church_id', (string) $church_id );
	}
}

/**
 * "Advent — Northside" / "Advent — all churches" (plain text, not escaped).
 */
function nfo_sermons_series_label( WP_Term $series ) {
	$name = html_entity_decode( $series->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	if ( ! taxonomy_exists( 'nfo_church' ) || '1' !== nfo_sermons_setting( 'multi_church' ) ) {
		return $name;
	}
	$churches = array();
	foreach ( nfo_sermons_series_churches( $series->term_id ) as $church_id ) {
		$church = get_term( $church_id, 'nfo_church' );
		if ( $church && ! is_wp_error( $church ) ) {
			$churches[] = html_entity_decode( $church->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
	}
	return $name . ' — ' . ( $churches ? implode( ', ', $churches ) : __( 'all churches', 'nfo-sermons' ) );
}

/**
 * Find a series by name for the given churches: one that belongs to any of
 * them, else one that belongs to all churches. 0 if none.
 */
function nfo_sermons_find_series( $name, array $church_ids ) {
	$church_ids = array_filter( array_map( 'intval', $church_ids ) );
	$candidates = get_terms( array( 'taxonomy' => 'series', 'name' => $name, 'hide_empty' => false ) );
	$fallback   = 0;

	foreach ( is_wp_error( $candidates ) ? array() : $candidates as $term ) {
		$owners = nfo_sermons_series_churches( $term->term_id );
		if ( ! $owners ) {
			$fallback = $fallback ?: (int) $term->term_id;
			continue;
		}
		if ( ! $church_ids || array_intersect( $owners, $church_ids ) ) {
			return (int) $term->term_id;
		}
	}
	return $fallback;
}

/**
 * Slug for a new series: "name-firstchurchslug" when it has churches.
 */
function nfo_sermons_new_series_slug( $name, array $church_ids ) {
	$slug       = sanitize_title( $name );
	$church_ids = array_filter( array_map( 'intval', $church_ids ) );
	if ( $church_ids ) {
		$church = get_term( reset( $church_ids ), 'nfo_church' );
		if ( $church && ! is_wp_error( $church ) ) {
			$slug .= '-' . $church->slug;
		}
	}
	return $slug;
}

/**
 * Find or create a series for the given churches.
 *
 * @return int|WP_Error Term ID.
 */
function nfo_sermons_get_or_create_series( $name, array $church_ids ) {
	$found = nfo_sermons_find_series( $name, $church_ids );
	if ( $found ) {
		return $found;
	}
	$base   = nfo_sermons_new_series_slug( $name, $church_ids );
	$slug   = $base;
	$suffix = 2;
	while ( get_term_by( 'slug', $slug, 'series' ) ) {
		$slug = $base . '-' . $suffix++; // Same name and first church, different church set.
	}
	$result = wp_insert_term( $name, 'series', array( 'slug' => $slug ) );
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	nfo_sermons_set_series_churches( (int) $result['term_id'], $church_ids );
	return (int) $result['term_id'];
}

/**
 * Churches that may be picked on the edit screen: not archived, unless
 * this sermon already has them.
 *
 * @return WP_Term[]
 */
function nfo_sermons_pickable_churches( array $keep_ids = array() ) {
	if ( ! taxonomy_exists( 'nfo_church' ) ) {
		return array();
	}
	$churches = get_terms( array( 'taxonomy' => 'nfo_church', 'hide_empty' => false, 'orderby' => 'name' ) );
	return array_values(
		array_filter(
			is_wp_error( $churches ) ? array() : $churches,
			static fn( $c ) => '1' !== get_term_meta( $c->term_id, 'nfo_church_archived', true ) || in_array( (int) $c->term_id, $keep_ids, true )
		)
	);
}
