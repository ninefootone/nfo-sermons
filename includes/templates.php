<?php
/**
 * Built-in page templates: the single sermon, the sermon listing and its
 * church, series, speaker, book, service and topic pages.
 *
 * Plain PHP: no Elementor needed. Fonts and colours come from the theme;
 * the plugin only adds layout (assets/front.css) and, with Settings →
 * Base styles on, a light look (assets/front-theme.css).
 *
 * Who wins, most important first:
 *   1. Elementor Pro Theme Builder: an Archive/Single template whose
 *      conditions match this page. We step aside when Elementor has one
 *      (nfo_sermons_elementor_has_location), so the theme's file can
 *      call elementor_theme_do_location().
 *   2. The theme's own file: single-nfo_sermon.php, archive-nfo_sermon.php, taxonomy-series.php,
 *      … or nfo-sermons/archive.php in the (child) theme, which replaces
 *      the plugin's templates/archive.php (copy it there to change it).
 *   3. This plugin's templates/.
 * Settings → Built-in templates off: WordPress and the theme decide.
 *
 * Block themes (Twenty Twenty-Four etc.) are left alone: their pages are
 * built from blocks, and a PHP template would lose the header and footer.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Is the page a sermon listing the built-in archive template should draw?
 */
function nfo_sermons_template_is_archive() {
	return is_post_type_archive( NFO_SERMON_POST_TYPE ) || is_tax( array_keys( nfo_sermons_taxonomy_definitions() ) );
}

/**
 * A plugin template file, or the theme's copy in nfo-sermons/.
 */
function nfo_sermons_locate_template( $name ) {
	$theme = locate_template( array( 'nfo-sermons/' . $name ) );
	return $theme ? $theme : NFO_SERMONS_DIR . 'templates/' . $name;
}

/**
 * Does an Elementor Pro Theme Builder template match this page?
 *
 * With themes that support Elementor locations (Hello Elementor and most
 * Elementor-friendly themes), Elementor doesn't swap the template file: it
 * waits for the theme's single.php / archive.php to call
 * elementor_theme_do_location(). Our template files don't, so we must
 * stand aside whenever Elementor has a matching template.
 *
 * @param string $location 'single' or 'archive'.
 */
function nfo_sermons_elementor_has_location( $location ) {
	if ( ! class_exists( '\ElementorPro\Modules\ThemeBuilder\Module' ) ) {
		return false;
	}
	try {
		$manager = \ElementorPro\Modules\ThemeBuilder\Module::instance()->get_conditions_manager();
		return (bool) $manager->get_documents_for_location( $location );
	} catch ( \Throwable $e ) {
		return false;
	}
}

function nfo_sermons_template_include( $template ) {
	if ( '1' !== nfo_sermons_setting( 'templates' ) || ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) ) {
		return $template;
	}
	if ( ( is_singular( NFO_SERMON_POST_TYPE ) && nfo_sermons_elementor_has_location( 'single' ) )
		|| ( nfo_sermons_template_is_archive() && nfo_sermons_elementor_has_location( 'archive' ) ) ) {
		return $template;
	}
	if ( is_singular( NFO_SERMON_POST_TYPE ) ) {
		if ( locate_template( array( 'single-' . NFO_SERMON_POST_TYPE . '.php' ) ) ) {
			return $template;
		}
		nfo_sermons_enqueue_front();
		return nfo_sermons_locate_template( 'single.php' );
	}
	if ( ! nfo_sermons_template_is_archive() ) {
		return $template;
	}

	// The theme has a file made for this page: leave it.
	$specific = array( 'archive-' . NFO_SERMON_POST_TYPE . '.php' );
	if ( is_tax() ) {
		$term       = get_queried_object();
		$specific[] = 'taxonomy-' . $term->taxonomy . '-' . $term->slug . '.php';
		$specific[] = 'taxonomy-' . $term->taxonomy . '.php';
	}
	if ( locate_template( $specific ) ) {
		return $template;
	}

	nfo_sermons_enqueue_front();
	return nfo_sermons_locate_template( 'archive.php' );
}
add_filter( 'template_include', 'nfo_sermons_template_include', 10 );

/**
 * Load a template part with variables, e.g.
 * nfo_sermons_template_part( 'sermon-card', array( 'heading_tag' => 'h2' ) ).
 */
function nfo_sermons_template_part( $name, array $args = array() ) {
	$file = nfo_sermons_locate_template( 'parts/' . sanitize_file_name( $name ) . '.php' );
	if ( is_readable( $file ) ) {
		( static function () use ( $file, $args ) {
			extract( $args, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract
			include $file;
		} )();
	}
}

/**
 * Stored text for output: decode entities once ("&amp;" → "&"), then the
 * caller escapes once. Stops "&amp;amp;".
 */
function nfo_sermons_plain( $text ) {
	return html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}

/**
 * The listing's name, e.g. "Talks" (Settings → Listing title), else
 * the post type's name.
 */
function nfo_sermons_listing_title() {
	$title = trim( (string) nfo_sermons_setting( 'archive_title' ) );
	return '' !== $title ? $title : (string) get_post_type_object( NFO_SERMON_POST_TYPE )->labels->name;
}

/**
 * Title and subtitle at the top of a listing page.
 *
 *   Main listing:  Listing title / Listing subtitle (default: site name)
 *   Church and speaker pages:  Listing title / church or speaker name
 *   Other pages:   term name / its kind (Series, Bible Book…)
 *
 * Change with the nfo_sermons/archive_heading filter.
 *
 * @return array{title: string, subtitle: string}
 */
function nfo_sermons_archive_heading() {
	$term = nfo_sermons_filter_context()['term'];
	if ( ! $term ) {
		$subtitle = trim( (string) nfo_sermons_setting( 'archive_subtitle' ) );
		$heading  = array(
			'title'    => nfo_sermons_listing_title(),
			'subtitle' => '' !== $subtitle ? $subtitle : nfo_sermons_plain( get_bloginfo( 'name' ) ),
		);
	} elseif ( in_array( $term->taxonomy, array( 'nfo_church', 'nfo_speaker' ), true ) ) {
		$heading = array(
			'title'    => nfo_sermons_listing_title(),
			'subtitle' => nfo_sermons_plain( $term->name ),
		);
	} else {
		$defs    = nfo_sermons_taxonomy_definitions();
		$heading = array(
			'title'    => nfo_sermons_plain( $term->name ),
			'subtitle' => $defs[ $term->taxonomy ][1] ?? '',
		);
	}
	return apply_filters( 'nfo_sermons/archive_heading', $heading, $term );
}

/**
 * The featured (latest) sermons block's query, or null when it doesn't
 * show: page 2 onwards, while filtering, or where Settings → "Featured
 * block shows on" leaves this page out.
 */
function nfo_sermons_template_featured_query() {
	if ( nfo_sermons_filter_active() || max( 1, (int) get_query_var( 'paged' ) ) > 1 || ! nfo_sermons_featured_shows_here() ) {
		return null;
	}
	$ids = nfo_sermons_featured_ids();
	if ( ! $ids ) {
		return null;
	}
	return new WP_Query(
		array(
			'post_type'           => NFO_SERMON_POST_TYPE,
			'post__in'            => $ids,
			'orderby'             => 'post__in',
			'posts_per_page'      => count( $ids ),
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
		)
	);
}

/**
 * The main list: this page's sermons, filtered, without the featured ones
 * (left out on every page, so page 2 doesn't repeat page 1).
 *
 * Its own query rather than WordPress's main one, so that an Elementor
 * template using "Current Query" on the same page still lists everything.
 */
function nfo_sermons_template_list_query() {
	$args   = array(
		'post_type'           => NFO_SERMON_POST_TYPE,
		'post_status'         => 'publish',
		'posts_per_page'      => (int) get_option( 'posts_per_page' ),
		'paged'               => max( 1, (int) get_query_var( 'paged' ) ),
		'orderby'             => 'date',
		'order'               => 'DESC',
		'ignore_sticky_posts' => true,
	);
	$clause = nfo_sermons_archive_clause();
	if ( $clause ) {
		$args['tax_query'] = array( $clause ); // phpcs:ignore WordPress.DB.SlowDBQuery
	}
	$args = nfo_sermons_filter_query_args( $args );
	if ( ! nfo_sermons_filter_active() && nfo_sermons_featured_shows_here() ) {
		$featured = nfo_sermons_featured_ids();
		if ( $featured ) {
			$args['post__not_in'] = $featured;
		}
	}
	return new WP_Query( apply_filters( 'nfo_sermons/list_query_args', $args ) );
}

/**
 * Names of a sermon's terms in one taxonomy, plain text (not escaped).
 *
 * @return string[]
 */
function nfo_sermons_term_names( $post_id, $taxonomy ) {
	if ( ! taxonomy_exists( $taxonomy ) ) {
		return array();
	}
	$terms = get_the_terms( $post_id, $taxonomy );
	if ( ! $terms || is_wp_error( $terms ) ) {
		return array();
	}
	return array_map( static fn( $t ) => nfo_sermons_plain( $t->name ), $terms );
}

/**
 * Page links for a list query, with the theme's usual pagination classes.
 * Filter choices in the address are kept.
 */
function nfo_sermons_template_pagination( WP_Query $query ) {
	if ( $query->max_num_pages < 2 ) {
		return '';
	}
	$links = paginate_links(
		array(
			'total'     => (int) $query->max_num_pages,
			'current'   => max( 1, (int) get_query_var( 'paged' ) ),
			'mid_size'  => 1,
			'prev_text' => __( 'Newer', 'nfo-sermons' ),
			'next_text' => __( 'Older', 'nfo-sermons' ),
		)
	);
	if ( ! $links ) {
		return '';
	}
	return '<nav class="navigation pagination nfo-pagination" aria-label="' . esc_attr__( 'More sermons', 'nfo-sermons' ) . '"><div class="nav-links">' . $links . '</div></nav>';
}

/**
 * A sermon's terms in one taxonomy as links to their pages (escaped HTML).
 *
 * @return string[]
 */
function nfo_sermons_term_links( $post_id, $taxonomy, $class = '' ) {
	if ( ! taxonomy_exists( $taxonomy ) ) {
		return array();
	}
	$terms = get_the_terms( $post_id, $taxonomy );
	if ( ! $terms || is_wp_error( $terms ) ) {
		return array();
	}
	$links = array();
	foreach ( $terms as $term ) {
		$url     = get_term_link( $term );
		$name    = esc_html( nfo_sermons_plain( $term->name ) );
		$attr    = '' !== $class ? ' class="' . esc_attr( $class ) . '"' : '';
		$links[] = is_wp_error( $url ) ? '<span' . $attr . '>' . $name . '</span>' : '<a' . $attr . ' href="' . esc_url( $url ) . '">' . $name . '</a>';
	}
	return $links;
}

/**
 * The meta line under a sermon title: church pills, speakers, service,
 * each linking to its page. The page's own church is left out on a
 * church page. Escaped HTML, or '' when there is nothing.
 */
function nfo_sermons_meta_line( $post_id, $page_term = null ) {
	$on_church = $page_term instanceof WP_Term && 'nfo_church' === $page_term->taxonomy;
	$parts     = array();
	if ( '1' === nfo_sermons_setting( 'multi_church' ) && ! $on_church ) {
		$parts = array_merge( $parts, nfo_sermons_term_links( $post_id, 'nfo_church', 'nfo-pill nfo-card-church' ) );
	}
	$speakers = nfo_sermons_term_links( $post_id, 'nfo_speaker' );
	if ( $speakers ) {
		$parts[] = '<span class="nfo-card-speaker">' . implode( ', ', $speakers ) . '</span>';
	}
	$services = '1' === nfo_sermons_setting( 'service_enabled' ) ? nfo_sermons_term_links( $post_id, 'nfo_service' ) : array();
	if ( $services ) {
		$parts[] = '<span class="nfo-card-service">' . implode( ', ', $services ) . '</span>';
	}
	return $parts ? '<div class="nfo-card-meta">' . implode( ' ', $parts ) . '</div>' : '';
}

/**
 * "Series: Mark's Gospel" (linked), left out on that series' own page.
 * Escaped HTML, or ''.
 */
function nfo_sermons_series_line( $post_id, $page_term = null ) {
	if ( $page_term instanceof WP_Term && 'series' === $page_term->taxonomy ) {
		return '';
	}
	$links = nfo_sermons_term_links( $post_id, 'series' );
	if ( ! $links ) {
		return '';
	}
	return '<p class="nfo-card-series"><span class="nfo-card-label">' . esc_html__( 'Series:', 'nfo-sermons' ) . '</span> ' . implode( ', ', $links ) . '</p>';
}

/**
 * The main listing's title everywhere WordPress gives it (browser tab,
 * Elementor's Archive Title, Yoast): Settings → Listing title, e.g.
 * "Talks", instead of the post type's name.
 */
add_filter(
	'post_type_archive_title',
	static function ( $title, $post_type ) {
		return NFO_SERMON_POST_TYPE === $post_type ? nfo_sermons_listing_title() : $title;
	},
	10,
	2
);

/**
 * No "Archives:" in front of the main listing's title. WordPress adds it in
 * get_the_archive_title(), which Yoast's %%archive_title%% and some theme
 * headings use.
 */
add_filter(
	'get_the_archive_title_prefix',
	static function ( $prefix ) {
		return is_post_type_archive( NFO_SERMON_POST_TYPE ) ? '' : $prefix;
	}
);
