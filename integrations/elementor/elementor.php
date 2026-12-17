<?php
/**
 * Elementor Pro integration. Loaded only when Elementor Pro is active
 * (see nfo-sermons.php). Nothing in the core depends on this folder.
 *
 * - Query IDs for Loop Grid / Posts widgets: nfo_featured, nfo_main.
 * - A "Sermons" dynamic tag group whose tags return plain, display-ready
 *   strings (dates as words, URLs not IDs, "&" not "&amp;").
 */

defined( 'ABSPATH' ) || exit;

/* ------------------------------------------------------------------------
 * Query IDs
 * --------------------------------------------------------------------- */

/**
 * What the visitor's page is about (a term, a post type, a post), read from
 * the main request. Not get_queried_object(): while Elementor renders a
 * template it can swap the global query for one about the template itself
 * (Elementor's switch_to_post / switch_to_query), so get_queried_object()
 * there no longer means the page being viewed. $wp_the_query is never
 * swapped.
 */
function nfo_sermons_page_object() {
	global $wp_the_query;
	return $wp_the_query instanceof WP_Query ? $wp_the_query->get_queried_object() : get_queried_object();
}

/**
 * On a church/speaker/series/etc. archive, a tax_query clause for that
 * term, so featured/main queries stay inside it and one template works on
 * every archive. Null elsewhere.
 */
function nfo_sermons_elementor_archive_clause() {
	$term = nfo_sermons_page_object();
	if ( $term instanceof WP_Term && array_key_exists( $term->taxonomy, nfo_sermons_taxonomy_definitions() ) ) {
		return array( 'taxonomy' => $term->taxonomy, 'terms' => (int) $term->term_id, 'include_children' => false );
	}
	return null;
}

function nfo_sermons_elementor_scope_to_archive( WP_Query $query ) {
	$clause = nfo_sermons_elementor_archive_clause();
	if ( $clause ) {
		$tax_query   = (array) $query->get( 'tax_query' );
		$tax_query[] = $clause;
		$query->set( 'tax_query', $tax_query );
	}
}

/* nfo_sermons_featured_ids() and nfo_sermons_featured_shows_here() are in
   includes/featured.php: the built-in templates use them too. */

/**
 * nfo_featured: the latest N sermons (N = Settings → Featured sermons).
 */
add_action(
	'elementor/query/nfo_featured',
	static function ( WP_Query $query ) {
		if ( $query->get( 'nfo_featured_lookup' ) ) {
			return;
		}
		$query->set( 'post_type', NFO_SERMON_POST_TYPE );
		$query->set( 'posts_per_page', max( 1, (int) nfo_sermons_setting( 'featured_count' ) ) );
		$query->set( 'orderby', 'date' );
		$query->set( 'order', 'DESC' );
		$query->set( 'nfo_newest_first', true );
		$query->set( 'paged', 1 );
		$query->set( 'offset', 0 );
		nfo_sermons_elementor_scope_to_archive( $query );
		// Not filtered: featured always means "the latest". While a filter
		// is on, the body has the class nfo-filtered so the featured block
		// can be hidden with CSS.
	}
);

/**
 * nfo_main: every other sermon. The featured ones are left out on every
 * page, not just page 1: leaving them out only on page 1 would make page 2
 * repeat the last N sermons of page 1.
 */
add_action(
	'elementor/query/nfo_main',
	static function ( WP_Query $query ) {
		if ( $query->get( 'nfo_featured_lookup' ) ) {
			return;
		}
		$query->set( 'post_type', NFO_SERMON_POST_TYPE );
		nfo_sermons_elementor_scope_to_archive( $query );
		nfo_sermons_filter_apply( $query );
		// While filtering, show every match: the featured block is usually
		// hidden then, and the latest sermon may be one of the matches.
		$exclude = nfo_sermons_filter_active() || ! nfo_sermons_featured_shows_here() ? array() : nfo_sermons_featured_ids();
		if ( $exclude ) {
			$query->set( 'post__not_in', array_merge( (array) $query->get( 'post__not_in' ), $exclude ) );
		}
	}
);

/* ------------------------------------------------------------------------
 * Dynamic tags
 * --------------------------------------------------------------------- */

add_action(
	'elementor/dynamic_tags/register',
	static function ( $manager ) {
		require_once __DIR__ . '/tags/helpers.php';
		require_once __DIR__ . '/tags/class-sermon-field.php';
		require_once __DIR__ . '/tags/class-sermon-terms.php';
		require_once __DIR__ . '/tags/class-sermon-link.php';
		require_once __DIR__ . '/tags/class-sermon-image.php';
		require_once __DIR__ . '/tags/class-term-field.php';

		$manager->register_group( 'nfo-sermons', array( 'title' => __( 'Sermons', 'nfo-sermons' ) ) );
		$manager->register( new NFO_Sermons_Tag_Sermon_Field() );
		$manager->register( new NFO_Sermons_Tag_Sermon_Terms() );
		$manager->register( new NFO_Sermons_Tag_Sermon_Link() );
		$manager->register( new NFO_Sermons_Tag_Sermon_Image() );
		$manager->register( new NFO_Sermons_Tag_Term_Field() );
	}
);

/* ------------------------------------------------------------------------
 * Widgets
 * --------------------------------------------------------------------- */

add_action(
	'elementor/widgets/register',
	static function ( $widgets ) {
		require_once __DIR__ . '/widgets/class-audio-player.php';
		$widgets->register( new NFO_Sermons_Widget_Audio_Player() );
		require_once __DIR__ . '/widgets/class-transcript.php';
		$widgets->register( new NFO_Sermons_Widget_Transcript() );
	}
);

// The widget's style/script are declared as dependencies, so register them early.
add_action(
	'wp_enqueue_scripts',
	static function () {
		wp_register_style( 'nfo-sermons-player', plugins_url( 'assets/player.css', NFO_SERMONS_FILE ), array(), NFO_SERMONS_VERSION );
		wp_register_script( 'nfo-sermons-player', plugins_url( 'assets/player.js', NFO_SERMONS_FILE ), array(), NFO_SERMONS_VERSION, true );
	},
	5
);
