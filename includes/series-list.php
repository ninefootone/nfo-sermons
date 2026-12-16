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

/**
 * The series to feature: of the series ticked "Feature on the series
 * list", the most recently preached; if none are ticked, the latest series.
 *
 * @param WP_Term|int|null $church See nfo_sermons_series_list_args().
 */
function nfo_sermons_featured_series_id( $church = null ) {
	$ids = get_terms(
		nfo_sermons_series_list_args(
			$church,
			array(
				'number'     => 1,
				'fields'     => 'ids',
				'hide_empty' => false, // A ticked series is shown even before its first talk.
				'meta_key'   => 'nfo_series_featured', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		)
	);
	if ( ! is_wp_error( $ids ) && $ids ) {
		return (int) $ids[0];
	}
	return nfo_sermons_latest_series_id( $church );
}

/* ------------------------------------------------------------------------
 * Filtering: ?series_q= (name) and ?series_book= (Bible book slug)
 * --------------------------------------------------------------------- */

/**
 * The series list filter values from the address, cleaned.
 *
 * @return array{q:string,book:string}
 */
function nfo_sermons_series_filter_values() {
	// phpcs:disable WordPress.Security.NonceVerification -- read-only GET filter.
	return array(
		'q'    => isset( $_GET['series_q'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['series_q'] ) ) ) : '',
		'book' => isset( $_GET['series_book'] ) ? sanitize_title( wp_unslash( $_GET['series_book'] ) ) : '',
	);
	// phpcs:enable
}

/**
 * Series that cover a Bible book: chosen by hand on the series screen, or
 * containing a talk on that book (so older series with no books set are
 * still found).
 *
 * @return int[]
 */
function nfo_sermons_series_ids_for_book( $book_slug ) {
	$book = taxonomy_exists( 'nfo_book' ) ? get_term_by( 'slug', $book_slug, 'nfo_book' ) : false;
	if ( ! $book ) {
		return array();
	}
	$ids = get_terms( array( 'taxonomy' => 'series', 'hide_empty' => false, 'fields' => 'ids', 'meta_key' => 'nfo_series_book_id', 'meta_value' => (string) $book->term_id ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
	$ids = is_wp_error( $ids ) ? array() : $ids;

	$talks = get_posts(
		array(
			'post_type'      => NFO_SERMON_POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'tax_query'      => array( array( 'taxonomy' => 'nfo_book', 'terms' => (int) $book->term_id, 'include_children' => false ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	if ( $talks ) {
		$from_talks = wp_get_object_terms( $talks, 'series', array( 'fields' => 'ids' ) );
		$ids        = array_merge( $ids, is_wp_error( $from_talks ) ? array() : $from_talks );
	}
	return array_values( array_unique( array_map( 'intval', $ids ) ) );
}

/**
 * Bible books offered in the series filter: books of any talk that is in a
 * series, plus books chosen on a series. Bible order.
 *
 * @return WP_Term[]
 */
function nfo_sermons_series_filter_books() {
	if ( ! taxonomy_exists( 'nfo_book' ) ) {
		return array();
	}
	$books = get_terms( array( 'taxonomy' => 'nfo_book', 'hide_empty' => false, 'meta_key' => 'nfo_book_number', 'orderby' => 'meta_value_num', 'order' => 'ASC' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
	if ( is_wp_error( $books ) ) {
		return array();
	}
	$key = 'nfo_series_books_' . md5( (string) get_option( 'nfo_sermons_filter_version', '' ) );
	$ids = get_transient( $key );
	if ( ! is_array( $ids ) ) {
		global $wpdb;
		// Books chosen on a series.
		$ids = array_map( 'intval', $wpdb->get_col( "SELECT DISTINCT meta_value FROM {$wpdb->termmeta} WHERE meta_key = 'nfo_series_book_id'" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		// Books of published talks that are in any series.
		$ids = array_merge(
			$ids,
			array_map(
				'intval',
				$wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$wpdb->prepare(
						"SELECT DISTINCT bt.term_id
						FROM {$wpdb->term_relationships} br
						INNER JOIN {$wpdb->term_taxonomy} bt ON bt.term_taxonomy_id = br.term_taxonomy_id AND bt.taxonomy = 'nfo_book'
						INNER JOIN {$wpdb->posts} p ON p.ID = br.object_id AND p.post_type = %s AND p.post_status = 'publish'
						WHERE EXISTS (
							SELECT 1 FROM {$wpdb->term_relationships} sr
							INNER JOIN {$wpdb->term_taxonomy} st ON st.term_taxonomy_id = sr.term_taxonomy_id AND st.taxonomy = 'series'
							WHERE sr.object_id = br.object_id
						)",
						NFO_SERMON_POST_TYPE
					)
				)
			)
		);
		$ids = array_values( array_unique( $ids ) );
		set_transient( $key, $ids, DAY_IN_SECONDS );
	}
	return array_values( array_filter( $books, static fn( $b ) => in_array( (int) $b->term_id, $ids, true ) ) );
}

/* ------------------------------------------------------------------------
 * The term being drawn inside [nfo_series_list]
 * --------------------------------------------------------------------- */

function nfo_sermons_current_list_term( $set = null ) {
	static $term = null;
	if ( func_num_args() ) {
		$term = $set instanceof WP_Term ? $set : null;
	}
	return $term;
}

/* ------------------------------------------------------------------------
 * [nfo_series_list]
 * --------------------------------------------------------------------- */

/**
 * An Elementor template given by ID, slug or exact title ("1337",
 * "series-card", "Series card"), so shortcodes survive templates being
 * imported into another site. 0 if it isn't an Elementor template here.
 */
function nfo_sermons_elementor_template_id( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value || '0' === $value ) {
		return 0;
	}
	if ( ctype_digit( $value ) ) {
		return 'elementor_library' === get_post_type( (int) $value ) && 'publish' === get_post_status( (int) $value ) ? (int) $value : 0;
	}
	$found = get_posts(
		array(
			'post_type'        => 'elementor_library',
			'post_status'      => 'publish',
			'name'             => sanitize_title( $value ),
			'posts_per_page'   => 1,
			'fields'           => 'ids',
			'suppress_filters' => true,
		)
	);
	if ( ! $found ) {
		$by_title = get_posts(
			array(
				'post_type'        => 'elementor_library',
				'post_status'      => 'publish',
				'title'            => $value,
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'suppress_filters' => true,
			)
		);
		$found = $by_title;
	}
	return $found ? (int) $found[0] : 0;
}

/**
 * One series card. With an Elementor template ID, that template is drawn
 * with this series as "the current series" (the plugin's dynamic tags read
 * it). Otherwise a plain card: image, name, Bible books.
 */
function nfo_sermons_series_card( WP_Term $series, $template_id = 0 ) {
	static $drawing = array(); // Guard: a template that contains this list mustn't draw itself forever.
	if ( $template_id && class_exists( '\Elementor\Plugin' ) && empty( $drawing[ $template_id ] ) ) {
		$drawing[ $template_id ] = true;
		nfo_sermons_current_list_term( $series );
		$html = \Elementor\Plugin::instance()->frontend->get_builder_content_for_display( (int) $template_id, true );
		nfo_sermons_current_list_term( null );
		unset( $drawing[ $template_id ] );
		return '<div class="nfo-series-item">' . $html . '</div>';
	}

	$url   = get_term_link( $series );
	$url   = is_wp_error( $url ) ? '' : $url;
	$image = (int) get_term_meta( $series->term_id, 'nfo_series_image', true );
	$books = nfo_sermons_series_books_html( $series->term_id );
	$html  = '<article class="nfo-series-item nfo-series-card">';
	if ( $image ) {
		$html .= '<a class="nfo-series-card-image" href="' . esc_url( $url ) . '">' . wp_get_attachment_image( $image, 'medium_large' ) . '</a>';
	}
	$html .= '<h3 class="nfo-series-card-title"><a href="' . esc_url( $url ) . '">' . esc_html( html_entity_decode( $series->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) . '</a></h3>';
	if ( '' !== $books ) {
		$html .= '<p class="nfo-series-card-books">' . $books . '</p>';
	}
	$html .= '</article>';

	/**
	 * Filters the plain series card (used when no template is given).
	 */
	return apply_filters( 'nfo_sermons_series_card_html', $html, $series );
}

/**
 * [nfo_series_list]
 *
 *   template=""           Elementor template for each card (Loop Item): its ID, slug or
 *                         title. A slug or title still works after the template is
 *                         imported into another site, where its ID changes.
 *   featured="yes"        featured series on top (hidden while filtering): a series
 *                         ID, else the ticked "Feature" series most recently
 *                         preached, else the latest series. "no" = one grid.
 *   featured_template=""  Elementor template for it, ID, slug or title (default: template)
 *   per_page="12"
 *   filter="yes"          "no" turns the filter off (small sites)
 *   filter_fields="search,book"
 *   church=""             church slug, to list only its series (+ all-church ones)
 *   columns="3"           grid columns on wide screens
 */
function nfo_sermons_series_list_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'template'          => 0,
			'featured'          => 'yes',
			'featured_template' => 0,
			'per_page'          => 12,
			'filter'            => 'yes',
			'filter_fields'     => 'search,book',
			'church'            => '',
			'columns'           => 3,
			'search_label'      => __( 'Search series', 'nfo-sermons' ),
			'search_placeholder' => __( 'Series title…', 'nfo-sermons' ),
			'book_label'        => __( 'Bible book', 'nfo-sermons' ),
			'reset'             => __( 'Reset', 'nfo-sermons' ),
			'empty'             => __( 'No series found.', 'nfo-sermons' ),
		),
		$atts,
		'nfo_series_list'
	);
	nfo_sermons_enqueue_front();

	$church = null;
	if ( '' !== $atts['church'] && taxonomy_exists( 'nfo_church' ) ) {
		$church = get_term_by( 'slug', sanitize_title( $atts['church'] ), 'nfo_church' ) ?: null;
	}

	$values    = nfo_sermons_series_filter_values();
	$filtering = '' !== $values['q'] || '' !== $values['book'];
	$per_page  = max( 1, (int) $atts['per_page'] );
	// phpcs:ignore WordPress.Security.NonceVerification -- read-only.
	$page     = isset( $_GET['series_page'] ) ? max( 1, (int) $_GET['series_page'] ) : 1;
	$template = nfo_sermons_elementor_template_id( $atts['template'] );
	$html     = '<div class="nfo-series-list" style="--nfo-columns:' . max( 1, (int) $atts['columns'] ) . '">';

	// Filter form.
	if ( 'no' !== strtolower( (string) $atts['filter'] ) ) {
		$fields = array_map( 'trim', explode( ',', strtolower( (string) $atts['filter_fields'] ) ) );
		$base   = remove_query_arg( array( 'series_q', 'series_book', 'series_page' ) );
		wp_enqueue_script( 'nfo-sermons-filter', plugins_url( 'assets/filter.js', NFO_SERMONS_FILE ), array(), NFO_SERMONS_VERSION, true );
		$html .= '<form class="nfo-filter nfo-series-filter" method="get" action="' . esc_url( $base ) . '" role="search">';
		if ( in_array( 'search', $fields, true ) ) {
			$html .= '<div class="nfo-filter-field nfo-filter-search"><label for="nfo-series-q">' . esc_html( $atts['search_label'] ) . '</label>'
				. '<input type="search" id="nfo-series-q" name="series_q" value="' . esc_attr( $values['q'] ) . '" placeholder="' . esc_attr( $atts['search_placeholder'] ) . '"></div>';
		}
		$books = in_array( 'book', $fields, true ) ? nfo_sermons_series_filter_books() : array();
		if ( $books ) { // No books chosen on any series yet: no empty dropdown.
			$html .= '<div class="nfo-filter-field nfo-filter-book"><label for="nfo-series-book">' . esc_html( $atts['book_label'] ) . '</label><select id="nfo-series-book" name="series_book"><option value="">' . esc_html__( 'All', 'nfo-sermons' ) . '</option>';
			foreach ( $books as $book ) {
				$html .= '<option value="' . esc_attr( $book->slug ) . '"' . selected( $values['book'], $book->slug, false ) . '>' . esc_html( $book->name ) . '</option>';
			}
			$html .= '</select></div>';
		}
		$html .= '<div class="nfo-filter-actions"><button type="submit" class="nfo-filter-submit">' . esc_html__( 'Filter', 'nfo-sermons' ) . '</button>';
		if ( $filtering ) {
			$html .= ' <a class="nfo-filter-clear nfo-filter-reset" href="' . esc_url( $base ) . '">' . esc_html( $atts['reset'] ) . '</a>';
		}
		$html .= '</div></form>';
	}

	// Query.
	$extra = array();
	if ( '' !== $values['q'] ) {
		$extra['name__like'] = $values['q'];
	}
	if ( '' !== $values['book'] ) {
		$extra['include'] = nfo_sermons_series_ids_for_book( $values['book'] ) ?: array( PHP_INT_MAX ); // No match = nothing.
	}

	$featured_id = 0;
	if ( ! $filtering && 'no' !== strtolower( (string) $atts['featured'] ) ) {
		$featured_id = ctype_digit( (string) $atts['featured'] ) ? (int) $atts['featured'] : nfo_sermons_featured_series_id( $church );
		if ( $featured_id ) {
			$extra['exclude'] = array( $featured_id );
		}
	}

	$all   = get_terms( nfo_sermons_series_list_args( $church, $extra + array( 'fields' => 'ids' ) ) );
	$total = is_wp_error( $all ) ? 0 : count( array_unique( $all ) );
	$terms = get_terms( nfo_sermons_series_list_args( $church, $extra + array( 'number' => $per_page, 'offset' => ( $page - 1 ) * $per_page ) ) );
	$terms = is_wp_error( $terms ) ? array() : $terms;

	if ( $featured_id && 1 === $page ) {
		$featured = get_term( $featured_id, 'series' );
		if ( $featured instanceof WP_Term ) {
			$html .= '<div class="nfo-series-featured">' . nfo_sermons_series_card( $featured, nfo_sermons_elementor_template_id( $atts['featured_template'] ) ?: $template ) . '</div>';
		}
	}

	if ( $terms ) {
		$html .= '<div class="nfo-series-grid">';
		foreach ( $terms as $term ) {
			$html .= nfo_sermons_series_card( $term, $template );
		}
		$html .= '</div>';
	} elseif ( $filtering || ! $featured_id ) {
		$html .= '<p class="nfo-series-empty">' . esc_html( $atts['empty'] ) . '</p>';
	}

	// Pagination.
	$pages = (int) ceil( $total / $per_page );
	if ( $pages > 1 ) {
		$links = paginate_links(
			array(
				'base'      => add_query_arg( 'series_page', '%#%' ),
				'format'    => '',
				'current'   => $page,
				'total'     => $pages,
				'prev_text' => __( 'Previous', 'nfo-sermons' ),
				'next_text' => __( 'Next', 'nfo-sermons' ),
			)
		);
		$html .= '<nav class="nfo-series-pagination" aria-label="' . esc_attr__( 'Series pages', 'nfo-sermons' ) . '">' . $links . '</nav>';
	}

	return $html . '</div>';
}
add_shortcode( 'nfo_series_list', 'nfo_sermons_series_list_shortcode' );
