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

/**
 * A series' Bible books, chosen by hand on the series screen (never worked
 * out from its talks), in Bible order.
 *
 * @return WP_Term[]
 */
function nfo_sermons_series_books( $series_id ) {
	if ( ! taxonomy_exists( 'nfo_book' ) ) {
		return array();
	}
	$books = array();
	foreach ( get_term_meta( (int) $series_id, 'nfo_series_book_id' ) as $book_id ) {
		$book = get_term( (int) $book_id, 'nfo_book' );
		if ( $book && ! is_wp_error( $book ) ) {
			$books[ $book->term_id ] = $book;
		}
	}
	$books = array_values( $books );
	usort( $books, static fn( $a, $b ) => (int) get_term_meta( $a->term_id, 'nfo_book_number', true ) <=> (int) get_term_meta( $b->term_id, 'nfo_book_number', true ) );
	return $books;
}

/**
 * Replace a series' Bible books (one meta row per book).
 */
function nfo_sermons_set_series_books( $series_id, array $book_ids ) {
	delete_term_meta( $series_id, 'nfo_series_book_id' );
	foreach ( array_unique( array_filter( array_map( 'intval', $book_ids ) ) ) as $book_id ) {
		add_term_meta( $series_id, 'nfo_series_book_id', (string) $book_id );
	}
}

/**
 * The series' books as escaped HTML: "Romans, Galatians", plain or linked
 * to each book's archive. '' when none are set.
 */
function nfo_sermons_series_books_html( $series_id, $link = false, $separator = ', ' ) {
	$parts = array();
	foreach ( nfo_sermons_series_books( $series_id ) as $book ) {
		$name = esc_html( html_entity_decode( $book->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( $link ) {
			$url  = get_term_link( $book );
			$name = is_wp_error( $url ) ? $name : '<a href="' . esc_url( $url ) . '">' . $name . '</a>';
		}
		$parts[] = $name;
	}
	return implode( esc_html( $separator ), $parts );
}
