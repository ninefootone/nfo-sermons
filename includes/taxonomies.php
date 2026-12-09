<?php
/**
 * Sermon taxonomies.
 *
 * Every taxonomy is registered as hierarchical so the classic edit screen
 * shows a checkbox list. The non-hierarchical "tag" box splits on commas,
 * which breaks names like "Mark: Who do you say I am, then?". Nothing uses
 * parent terms. ACF type-ahead pickers replace these boxes in step 6.
 *
 * Keys are fixed. Slugs come from Sermons → Settings.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Taxonomy definitions: key => [ default slug, singular, plural ].
 *
 * @return array<string, array{0:string,1:string,2:string}>
 */
function nfo_sermons_taxonomy_definitions() {
	$taxonomies = array(
		'series'      => array( nfo_sermons_setting( 'slug_series' ), __( 'Series', 'nfo-sermons' ), __( 'Series', 'nfo-sermons' ) ),
		'nfo_speaker' => array( nfo_sermons_setting( 'slug_speaker' ), __( 'Speaker', 'nfo-sermons' ), __( 'Speakers', 'nfo-sermons' ) ),
		'nfo_church'  => array( nfo_sermons_setting( 'slug_church' ), __( 'Church', 'nfo-sermons' ), __( 'Churches', 'nfo-sermons' ) ),
		'nfo_book'    => array( nfo_sermons_setting( 'slug_book' ), __( 'Bible Book', 'nfo-sermons' ), __( 'Bible Books', 'nfo-sermons' ) ),
		'nfo_service' => array( nfo_sermons_setting( 'slug_service' ), __( 'Service', 'nfo-sermons' ), __( 'Services', 'nfo-sermons' ) ),
		'nfo_tags'    => array( nfo_sermons_setting( 'slug_topic' ), __( 'Topic', 'nfo-sermons' ), __( 'Topics', 'nfo-sermons' ) ),
	);

	// The service module can be switched off. Its terms stay in the database.
	if ( '1' !== nfo_sermons_setting( 'service_enabled' ) ) {
		unset( $taxonomies['nfo_service'] );
	}

	return $taxonomies;
}

function nfo_sermons_register_taxonomies() {
	foreach ( nfo_sermons_taxonomy_definitions() as $key => $def ) {
		list( $slug, $singular, $plural ) = $def;

		// One-church sites: churches stay registered (data and URLs kept)
		// but disappear from the admin.
		$show_ui = 'nfo_church' !== $key || '1' === nfo_sermons_setting( 'multi_church' );

		register_taxonomy(
			$key,
			NFO_SERMON_POST_TYPE,
			array(
				'labels'            => array(
					'name'          => $plural,
					'singular_name' => $singular,
					'menu_name'     => $plural,
					/* translators: %s: taxonomy name, plural */
					'all_items'     => sprintf( __( 'All %s', 'nfo-sermons' ), $plural ),
					/* translators: %s: taxonomy name, singular */
					'edit_item'     => sprintf( __( 'Edit %s', 'nfo-sermons' ), $singular ),
					/* translators: %s: taxonomy name, singular */
					'add_new_item'  => sprintf( __( 'Add New %s', 'nfo-sermons' ), $singular ),
					/* translators: %s: taxonomy name, plural */
					'search_items'  => sprintf( __( 'Search %s', 'nfo-sermons' ), $plural ),
					/* translators: %s: taxonomy name, plural */
					'not_found'     => sprintf( __( 'No %s found.', 'nfo-sermons' ), strtolower( $plural ) ),
				),
				'public'            => true,
				'hierarchical'      => true,
				'show_in_rest'      => true,
				// Keep the order terms were given in (first speaker = primary).
				'sort'              => 'nfo_speaker' === $key,
				'args'              => 'nfo_speaker' === $key ? array( 'orderby' => 'term_order' ) : array(),
				'show_ui'           => $show_ui,
				'show_admin_column' => $show_ui,
				'rewrite'           => array(
					'slug'         => $slug,
					'with_front'   => false,
					'hierarchical' => false,
				),
			)
		);
	}
}
// Priority 0: ACF builds its field groups on init priority 5 and needs the
// taxonomies to exist by then.
add_action( 'init', 'nfo_sermons_register_taxonomies', 0 );

/**
 * Hide the "Parent" dropdown on the term screens: these taxonomies are only
 * hierarchical for the checkbox UI.
 */
function nfo_sermons_hide_term_parent() {
	$screen = get_current_screen();
	if ( $screen && in_array( $screen->taxonomy, array_keys( nfo_sermons_taxonomy_definitions() ), true ) ) {
		echo '<style>.term-parent-wrap{display:none}</style>';
	}
}
add_action( 'admin_head-edit-tags.php', 'nfo_sermons_hide_term_parent' );
add_action( 'admin_head-term.php', 'nfo_sermons_hide_term_parent' );

/**
 * Same-name series are allowed (one "Advent" per church). WordPress refuses
 * a second term with the same name and parent in a hierarchical taxonomy;
 * this lifts that for series only. Slugs still have to be unique, so the
 * importer and church rules give them "name-churchslug" slugs.
 */
function nfo_sermons_allow_duplicate_series( $duplicate_term, $term, $taxonomy ) {
	return 'series' === $taxonomy ? null : $duplicate_term;
}
add_filter( 'wp_insert_term_duplicate_term_check', 'nfo_sermons_allow_duplicate_series', 10, 3 );
