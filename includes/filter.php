<?php
/**
 * Front-end filtering: [nfo_sermon_filter] and the query it drives.
 *
 * The form reloads the current sermon page with the choices in the address
 * (?church=northside&speaker=jane-smith&q=grace), so filtered views can be
 * shared and Back works. The page's own list (Elementor "Current Query",
 * the default templates, or the nfo_featured / nfo_main query IDs) is
 * narrowed to match. Nothing here needs Elementor.
 *
 * Parameter names avoid WordPress's own query vars (e.g. "series" or "s"
 * would turn the page into a series archive or a search page).
 *
 * Each dropdown only offers choices that still have talks given the
 * visitor's other choices (pick a series and the speaker list shrinks to
 * that series' speakers, and so on for church, series, speaker and book).
 *
 * Search covers the title, description, both passages and the names of the
 * sermon's speakers, series, topics, churches and Bible books. Every word
 * must match somewhere.
 *
 * Filtered pages are noindex: hundreds of combinations would otherwise be
 * offered to search engines.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Address parameter => taxonomy, in form order.
 *
 * @return array<string, string>
 */
function nfo_sermons_filter_params() {
	$params = array(
		'church'        => 'nfo_church',
		'sermon_series' => 'series',
		'speaker'       => 'nfo_speaker',
		'book'          => 'nfo_book',
	);
	return array_filter( $params, 'taxonomy_exists' );
}

const NFO_SERMONS_FILTER_SEARCH = 'q';

/**
 * The visitor's current choices, cleaned. Empty values left out.
 *
 * @return array<string, string> parameter => slug (or search text for 'q')
 */
function nfo_sermons_filter_values() {
	static $values = null;
	if ( null !== $values ) {
		return $values;
	}
	$values = array();
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only GET filter.
	foreach ( array_keys( nfo_sermons_filter_params() ) as $param ) {
		if ( isset( $_GET[ $param ] ) && is_string( $_GET[ $param ] ) ) {
			$slug = sanitize_title( wp_unslash( $_GET[ $param ] ) );
			if ( '' !== $slug ) {
				$values[ $param ] = $slug;
			}
		}
	}
	if ( isset( $_GET[ NFO_SERMONS_FILTER_SEARCH ] ) && is_string( $_GET[ NFO_SERMONS_FILTER_SEARCH ] ) ) {
		$q = trim( sanitize_text_field( wp_unslash( $_GET[ NFO_SERMONS_FILTER_SEARCH ] ) ) );
		if ( '' !== $q ) {
			$values[ NFO_SERMONS_FILTER_SEARCH ] = mb_substr( $q, 0, 100 );
		}
	}
	// phpcs:enable
	return $values;
}

function nfo_sermons_filter_active() {
	return (bool) nfo_sermons_filter_values();
}

/**
 * Add the visitor's choices to WP_Query arguments.
 */
function nfo_sermons_filter_query_args( array $args ) {
	$values = nfo_sermons_filter_values();
	if ( ! $values ) {
		return $args;
	}
	$tax_query = isset( $args['tax_query'] ) && is_array( $args['tax_query'] ) ? $args['tax_query'] : array();
	foreach ( nfo_sermons_filter_params() as $param => $taxonomy ) {
		if ( isset( $values[ $param ] ) ) {
			$tax_query[] = array( 'taxonomy' => $taxonomy, 'field' => 'slug', 'terms' => $values[ $param ], 'include_children' => false );
		}
	}
	if ( $tax_query ) {
		$args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery
	}
	if ( isset( $values[ NFO_SERMONS_FILTER_SEARCH ] ) ) {
		$args['nfo_search'] = $values[ NFO_SERMONS_FILTER_SEARCH ];
	}
	return $args;
}

/**
 * Narrow a sermon query to the visitor's choices.
 */
function nfo_sermons_filter_apply( WP_Query $query ) {
	if ( ! nfo_sermons_filter_active() ) {
		return;
	}
	$tax_query = $query->get( 'tax_query' );
	$args      = nfo_sermons_filter_query_args( array( 'tax_query' => is_array( $tax_query ) ? $tax_query : array() ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
	foreach ( $args as $key => $value ) {
		$query->set( $key, $value );
	}
}

/**
 * Is this the main query of a sermon listing page (the archive, or one of
 * our taxonomy archives)?
 */
function nfo_sermons_is_listing_query( WP_Query $query ) {
	return ! is_admin() && $query->is_main_query()
		&& ( $query->is_post_type_archive( NFO_SERMON_POST_TYPE ) || $query->is_tax( array_keys( nfo_sermons_taxonomy_definitions() ) ) );
}

add_action(
	'pre_get_posts',
	static function ( WP_Query $query ) {
		if ( nfo_sermons_is_listing_query( $query ) ) {
			nfo_sermons_filter_apply( $query );
		}
	},
	15
);

/**
 * The text search, as SQL. Each word must appear in the title, the
 * description, a passage, or a speaker/series/topic/church/book name.
 */
function nfo_sermons_filter_search_where( $where, WP_Query $query ) {
	$search = (string) $query->get( 'nfo_search' );
	if ( '' === $search ) {
		return $where;
	}
	global $wpdb;
	// At most 100 characters and 8 words of 2+ characters: each word costs four LIKE subqueries.
	$search = function_exists( 'mb_substr' ) ? mb_substr( $search, 0, 100 ) : substr( $search, 0, 100 );
	$words  = array_filter(
		preg_split( '/\s+/', $search ),
		static function ( $w ) {
			return ( function_exists( 'mb_strlen' ) ? mb_strlen( $w ) : strlen( $w ) ) >= 2;
		}
	);
	$words  = array_slice( array_values( $words ), 0, 8 );
	if ( ! $words ) {
		return $where;
	}
	$taxes = array_keys( nfo_sermons_taxonomy_definitions() );
	$taxes = "'" . implode( "','", array_map( 'esc_sql', $taxes ) ) . "'";

	foreach ( $words as $word ) {
		$like   = '%' . $wpdb->esc_like( $word ) . '%';
		$where .= $wpdb->prepare(
			" AND ( {$wpdb->posts}.post_title LIKE %s
				OR {$wpdb->posts}.post_excerpt LIKE %s
				OR {$wpdb->posts}.ID IN ( SELECT pm.post_id FROM {$wpdb->postmeta} pm WHERE pm.meta_key IN ( 'nfo_sermon_passage', 'nfo_sermon_passage_alt' ) AND pm.meta_value LIKE %s )
				OR {$wpdb->posts}.ID IN ( SELECT tr.object_id FROM {$wpdb->term_relationships} tr
					INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
					INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
					WHERE tt.taxonomy IN ( {$taxes} ) AND t.name LIKE %s ) )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names and escaped taxonomy keys.
			$like,
			$like,
			$like,
			$like
		);
	}
	return $where;
}
add_filter( 'posts_where', 'nfo_sermons_filter_search_where', 10, 2 );

/**
 * body class "nfo-filtered" while any filter is on, e.g. to hide a
 * "Latest talk" block: .nfo-filtered .my-featured { display: none; }
 */
add_filter(
	'body_class',
	static function ( $classes ) {
		if ( nfo_sermons_filter_active() ) {
			$classes[] = 'nfo-filtered';
		}
		return $classes;
	}
);

/* ------------------------------------------------------------------------
 * Noindex filtered pages
 * --------------------------------------------------------------------- */

function nfo_sermons_filter_is_filtered_listing() {
	global $wp_the_query;
	return nfo_sermons_filter_active() && $wp_the_query instanceof WP_Query && nfo_sermons_is_listing_query( $wp_the_query );
}

add_filter(
	'wp_robots',
	static function ( $robots ) {
		if ( nfo_sermons_filter_is_filtered_listing() ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
			unset( $robots['index'] );
		}
		return $robots;
	}
);

// Yoast prints its own robots tag.
add_filter(
	'wpseo_robots',
	static function ( $robots ) {
		return nfo_sermons_filter_is_filtered_listing() ? 'noindex, follow' : $robots;
	}
);

/* ------------------------------------------------------------------------
 * The page the form is on
 * --------------------------------------------------------------------- */

/**
 * What the visitor's page is, captured on 'wp' (before any page builder
 * renders): the archive term, if any, and the address to send the form to.
 *
 * @return array{term: ?WP_Term, url: string, listing: bool}
 */
function nfo_sermons_filter_context() {
	static $context = null;
	if ( null !== $context ) {
		return $context;
	}
	global $wp_the_query, $wp;
	$term    = null;
	$listing = $wp_the_query instanceof WP_Query && nfo_sermons_is_listing_query( $wp_the_query );
	if ( $listing ) {
		$object = $wp_the_query->get_queried_object();
		if ( $object instanceof WP_Term ) {
			$term = $object;
		}
	}
	if ( $term ) {
		$url = get_term_link( $term );
	} elseif ( $listing ) {
		$url = get_post_type_archive_link( NFO_SERMON_POST_TYPE );
	} else {
		// Anywhere else (e.g. a page with an nfo_main Loop Grid): this page,
		// without /page/N.
		$path = preg_replace( '#/page/\d+/?$#', '', (string) ( $wp->request ?? '' ) );
		$url  = home_url( user_trailingslashit( $path ) );
	}
	$context = array(
		'term'    => $term,
		'url'     => is_wp_error( $url ) ? home_url( '/' ) : $url,
		'listing' => $listing,
	);
	return $context;
}
add_action(
	'wp',
	static function () {
		if ( ! is_admin() ) {
			nfo_sermons_filter_context();
		}
	}
);

/* ------------------------------------------------------------------------
 * Dropdown options: only terms with published sermons in this context
 * --------------------------------------------------------------------- */

/**
 * Bumped whenever sermons or their terms change, so cached options go stale.
 */
function nfo_sermons_filter_bump() {
	update_option( 'nfo_sermons_filter_version', (string) microtime( true ), false );
}
add_action( 'save_post_' . NFO_SERMON_POST_TYPE, 'nfo_sermons_filter_bump' );
add_action( 'deleted_post', 'nfo_sermons_filter_bump' );
add_action( 'set_object_terms', 'nfo_sermons_filter_bump' );
add_action( 'edited_term', 'nfo_sermons_filter_bump' );
add_action( 'delete_term', 'nfo_sermons_filter_bump' );

/**
 * Term IDs of $taxonomy used by published sermons in the current archive,
 * narrowed by the visitor's other choices.
 *
 * $others holds the active choices for the OTHER fields (parameter => slug,
 * plus 'q' for the search). A field's own choice is never in it, so a
 * dropdown always offers the alternatives to what is picked now.
 *
 * Unnarrowed lists are cached for a day (one per archive, a few in all).
 * Narrowed lists are worked out per request and not stored: the number of
 * combinations is open-ended and crawlers would fill the options table.
 *
 * @param array<string, string> $others
 * @return int[]
 */
function nfo_sermons_filter_option_ids( $taxonomy, ?WP_Term $context_term, array $others = array() ) {
	$key = 'nfo_filter_' . md5( $taxonomy . '|' . ( $context_term ? $context_term->term_id : 0 ) . '|' . get_option( 'nfo_sermons_filter_version', '' ) );
	if ( ! $others ) {
		$cache = get_transient( $key );
		if ( is_array( $cache ) ) {
			return $cache;
		}
	}

	$args = array(
		'post_type'              => NFO_SERMON_POST_TYPE,
		'post_status'            => 'publish',
		'posts_per_page'         => -1,
		'fields'                 => 'ids',
		'no_found_rows'          => true,
		'update_post_meta_cache' => false,
		'update_post_term_cache' => false,
		'orderby'                => 'ID',
		'nfo_featured_lookup'    => true, // Keep Elementor query hooks out.
		'suppress_filters'       => false, // Lets the text search (posts_where) run.
	);
	$tax_query = array();
	if ( $context_term ) {
		$tax_query[] = array( 'taxonomy' => $context_term->taxonomy, 'terms' => (int) $context_term->term_id, 'include_children' => false );
	}
	foreach ( nfo_sermons_filter_params() as $param => $tax ) {
		if ( isset( $others[ $param ] ) ) {
			$tax_query[] = array( 'taxonomy' => $tax, 'field' => 'slug', 'terms' => $others[ $param ], 'include_children' => false );
		}
	}
	if ( $tax_query ) {
		$args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery
	}
	if ( isset( $others[ NFO_SERMONS_FILTER_SEARCH ] ) ) {
		$args['nfo_search'] = $others[ NFO_SERMONS_FILTER_SEARCH ];
	}

	$posts = ( new WP_Query( $args ) )->posts;
	$ids   = $posts ? wp_get_object_terms( $posts, $taxonomy, array( 'fields' => 'ids' ) ) : array();
	$ids   = is_wp_error( $ids ) ? array() : array_values( array_unique( array_map( 'intval', $ids ) ) );
	if ( ! $others ) {
		set_transient( $key, $ids, DAY_IN_SECONDS );
	}
	return $ids;
}

/**
 * Terms for a dropdown, sorted (books in Bible order, the rest by name).
 *
 * @param int[] $ids
 * @return WP_Term[]
 */
function nfo_sermons_filter_terms( $taxonomy, array $ids ) {
	if ( ! $ids ) {
		return array();
	}
	$args = array( 'taxonomy' => $taxonomy, 'include' => $ids, 'hide_empty' => false, 'orderby' => 'name' );
	if ( 'nfo_book' === $taxonomy ) {
		$args['meta_key'] = 'nfo_book_number'; // phpcs:ignore WordPress.DB.SlowDBQuery
		$args['orderby']  = 'meta_value_num';
	}
	$terms = get_terms( $args );
	return is_wp_error( $terms ) ? array() : $terms;
}

/**
 * Terms of $taxonomy used by published sermons in the current archive.
 * Kept for anything calling it directly; the form uses the narrowed lists.
 *
 * @return WP_Term[]
 */
function nfo_sermons_filter_options( $taxonomy, ?WP_Term $context_term ) {
	return nfo_sermons_filter_terms( $taxonomy, nfo_sermons_filter_option_ids( $taxonomy, $context_term ) );
}

/* ------------------------------------------------------------------------
 * [nfo_sermon_filter]
 * --------------------------------------------------------------------- */

/**
 * Attributes:
 *   fields  search,church,series,speaker,book (default: all, in this order)
 *   labels  1 (default) shows a label above each field; 0 hides them
 *           (still read by screen readers)
 *   button  text of the Filter button (default "Filter")
 *   reset   text of the link that clears every choice (default "Reset");
 *           shown only while something is filtered
 *   toggle  collapse the form behind a button on smaller screens:
 *           "yes" (below 1025px, Elementor's tablet size) or a width in
 *           pixels, e.g. toggle="768". Default: off.
 *   heading  a heading above the form, e.g. heading="Search". With toggle,
 *           on smaller screens it becomes the button that opens the form,
 *           with an arrow beside it.
 *   heading_tag  h2-h6, p or div (default h3)
 *   toggle_label  the small-screen button's text when there is no heading
 *           (default "Filter talks"; not shown on larger screens)
 *   action  where the results show. Default: this page (its Loop Grid, or
 *           the listing/series page it is on). "listing" sends visitors to
 *           the main sermon listing instead, e.g. from a landing page that
 *           only shows the latest sermon; a path such as "/sermons/" or a
 *           full address on this site also works.
 *   show_button  "yes" keeps the Filter button. By default it is hidden
 *           when JavaScript runs, because dropdowns apply at once and
 *           search applies on Enter; without JavaScript it always shows.
 */
/**
 * The form's target for the shortcode's action attribute: '' = $default,
 * "listing" = the main sermon listing, else a path or address on this site.
 */
function nfo_sermons_filter_action_url( $action, $default ) {
	$action = trim( $action );
	if ( '' === $action ) {
		return $default;
	}
	if ( 'listing' === strtolower( $action ) ) {
		$url = get_post_type_archive_link( NFO_SERMON_POST_TYPE );
		return $url ? $url : $default;
	}
	if ( '/' === substr( $action, 0, 1 ) && '//' !== substr( $action, 0, 2 ) ) {
		return home_url( $action );
	}
	// Only this site: a form that sends visitors elsewhere is never wanted here.
	return wp_parse_url( $action, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) ? $action : $default;
}

function nfo_sermons_filter_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'fields'       => 'search,church,series,speaker,book',
			'labels'       => '1',
			'button'       => __( 'Filter', 'nfo-sermons' ),
			'reset'        => __( 'Reset', 'nfo-sermons' ),
			'toggle'       => '',
			'toggle_label' => __( 'Filter talks', 'nfo-sermons' ),
			'heading'      => '',
			'heading_tag'  => 'h3',
			'show_button'  => '',
			'action'       => '',
		),
		$atts,
		'nfo_sermon_filter'
	);

	$context = nfo_sermons_filter_context();
	$values  = nfo_sermons_filter_values();
	$params  = nfo_sermons_filter_params();
	$aliases = array( 'church' => 'church', 'series' => 'sermon_series', 'speaker' => 'speaker', 'book' => 'book', 'search' => NFO_SERMONS_FILTER_SEARCH );
	$labels  = array(
		'church'        => array( __( 'Church', 'nfo-sermons' ), __( 'All churches', 'nfo-sermons' ) ),
		'sermon_series' => array( __( 'Series', 'nfo-sermons' ), __( 'All series', 'nfo-sermons' ) ),
		'speaker'       => array( __( 'Speaker', 'nfo-sermons' ), __( 'All speakers', 'nfo-sermons' ) ),
		'book'          => array( __( 'Bible book', 'nfo-sermons' ), __( 'All books', 'nfo-sermons' ) ),
	);
	$show_labels = '0' !== (string) $atts['labels'];
	$multi       = '1' === nfo_sermons_setting( 'multi_church' );

	static $instance = 0;
	++$instance;
	$prefix = 'nfo-filter-' . $instance . '-';

	nfo_sermons_enqueue_front();
	wp_enqueue_script( 'nfo-sermons-filter', plugins_url( 'assets/filter.js', NFO_SERMONS_FILE ), array(), NFO_SERMONS_VERSION, true );

	ob_start();
	$toggle  = strtolower( trim( (string) $atts['toggle'] ) );
	$below   = 'yes' === $toggle || '1' === $toggle ? 1025 : (int) $toggle;
	$heading = trim( (string) $atts['heading'] );
	$tag     = in_array( strtolower( (string) $atts['heading_tag'] ), array( 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div' ), true ) ? strtolower( (string) $atts['heading_tag'] ) : 'h3';
	$wrap_id = $prefix . 'wrap';
	$form_id = $prefix . 'form';

	if ( $below > 0 ) {
		// Below the width the heading becomes a button with an arrow and
		// the form is collapsed. It starts open while a filter is on, so
		// visitors can see what's applied.
		printf(
			'<style>@media (max-width:%1$dpx){'
			. '#%2$s .nfo-filter-heading{display:block}'
			. '#%2$s .nfo-filter-toggle{cursor:pointer}'
			. '#%2$s .nfo-filter-arrow,#%2$s .nfo-filter-count{display:inline-block}'
			. '#%2$s:not(.is-open) .nfo-filter{display:none}'
			. '}</style>',
			(int) $below - 1,
			esc_attr( $wrap_id )
		);
	}
	if ( $below > 0 || '' !== $heading ) {
		$classes = 'nfo-filter-wrap' . ( $values ? ' is-open' : '' ) . ( $below > 0 && '' === $heading ? ' nfo-filter-heading-small-only' : '' );
		echo '<div class="' . esc_attr( $classes ) . '" id="' . esc_attr( $wrap_id ) . '"' . ( $below > 0 ? ' data-below="' . (int) $below . '"' : '' ) . '>';
		echo '<' . $tag . ' class="nfo-filter-heading">'; // phpcs:ignore WordPress.Security.EscapeOutput -- whitelisted tag.
		if ( $below > 0 ) {
			echo '<button type="button" class="nfo-filter-toggle" aria-controls="' . esc_attr( $form_id ) . '" aria-expanded="' . ( $values ? 'true' : 'false' ) . '">';
			echo '<span class="nfo-filter-toggle-label">' . esc_html( '' !== $heading ? $heading : $atts['toggle_label'] ) . '</span>';
			if ( $values ) {
				echo '<span class="nfo-filter-count">(' . (int) count( $values ) . ')</span>';
			}
			echo '<span class="nfo-filter-arrow" aria-hidden="true"></span></button>';
		} else {
			echo esc_html( $heading );
		}
		echo '</' . $tag . '>'; // phpcs:ignore WordPress.Security.EscapeOutput -- whitelisted tag.
	}
	$form_class = 'nfo-filter' . ( in_array( strtolower( (string) $atts['show_button'] ), array( 'yes', '1' ), true ) ? ' nfo-filter-keep-button' : '' );
	$action = nfo_sermons_filter_action_url( (string) $atts['action'], $context['url'] );
	echo '<form class="' . esc_attr( $form_class ) . '" method="get" action="' . esc_url( $action ) . '" role="search" id="' . esc_attr( $form_id ) . '">';

	foreach ( array_map( 'trim', explode( ',', strtolower( (string) $atts['fields'] ) ) ) as $field ) {
		$param = $aliases[ $field ] ?? '';
		if ( '' === $param ) {
			continue;
		}

		if ( NFO_SERMONS_FILTER_SEARCH === $param ) {
			$id = $prefix . 'q';
			echo '<div class="nfo-filter-field nfo-filter-search">';
			echo '<label for="' . esc_attr( $id ) . '"' . ( $show_labels ? '' : ' class="screen-reader-text"' ) . '>' . esc_html__( 'Search', 'nfo-sermons' ) . '</label>';
			echo '<input type="search" id="' . esc_attr( $id ) . '" name="' . esc_attr( NFO_SERMONS_FILTER_SEARCH ) . '" value="' . esc_attr( $values[ NFO_SERMONS_FILTER_SEARCH ] ?? '' ) . '" placeholder="' . esc_attr__( 'Title, passage, speaker…', 'nfo-sermons' ) . '">';
			echo '</div>';
			continue;
		}

		$taxonomy = $params[ $param ] ?? '';
		if ( '' === $taxonomy || ( 'nfo_church' === $taxonomy && ! $multi ) ) {
			continue;
		}
		// On this taxonomy's own archive the choice is already made.
		if ( $context['term'] && $context['term']->taxonomy === $taxonomy ) {
			continue;
		}
		// Whether the field shows at all depends on the whole archive, so
		// fields don't come and go as the visitor picks things.
		$all_ids = nfo_sermons_filter_option_ids( $taxonomy, $context['term'] );
		if ( count( $all_ids ) < 2 && ! isset( $values[ $param ] ) ) {
			continue; // Nothing to choose between.
		}
		// The options themselves only offer what still has talks, given the
		// visitor's other choices (e.g. only this series' speakers).
		$others = $values;
		unset( $others[ $param ] );
		$ids = $others ? nfo_sermons_filter_option_ids( $taxonomy, $context['term'], $others ) : $all_ids;
		$terms = nfo_sermons_filter_terms( $taxonomy, $ids );
		// Keep the current choice listed even if the others rule it out
		// (e.g. after a search), so it shows as picked and can be cleared.
		if ( isset( $values[ $param ] ) && ! in_array( $values[ $param ], wp_list_pluck( $terms, 'slug' ), true ) ) {
			$current = get_term_by( 'slug', $values[ $param ], $taxonomy );
			if ( $current instanceof WP_Term ) {
				$terms[] = $current;
			}
		}

		$id       = $prefix . $param;
		$selected = $values[ $param ] ?? '';
		$label_series = 'series' === $taxonomy && ! ( $context['term'] && 'nfo_church' === $context['term']->taxonomy );

		echo '<div class="nfo-filter-field nfo-filter-' . esc_attr( $field ) . '">';
		echo '<label for="' . esc_attr( $id ) . '"' . ( $show_labels ? '' : ' class="screen-reader-text"' ) . '>' . esc_html( $labels[ $param ][0] ) . '</label>';
		echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $param ) . '">';
		echo '<option value="">' . esc_html( $labels[ $param ][1] ) . '</option>';
		foreach ( $terms as $term ) {
			$name = $label_series ? nfo_sermons_series_label( $term ) : html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			echo '<option value="' . esc_attr( $term->slug ) . '"' . selected( $selected, $term->slug, false ) . '>' . esc_html( $name ) . '</option>';
		}
		echo '</select></div>';
	}

	echo '<div class="nfo-filter-actions">';
	echo '<button type="submit" class="nfo-filter-submit">' . esc_html( $atts['button'] ) . '</button>';
	if ( $values ) {
		echo ' <a class="nfo-filter-clear nfo-filter-reset" href="' . esc_url( $context['url'] ) . '">' . esc_html( $atts['reset'] ) . '</a>';
	}
	echo '</div></form>';
	if ( $below > 0 || '' !== $heading ) {
		echo '</div>';
	}

	return ob_get_clean();
}
add_shortcode( 'nfo_sermon_filter', 'nfo_sermons_filter_shortcode' );
