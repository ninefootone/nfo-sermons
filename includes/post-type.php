<?php
/**
 * The nfo_sermon post type.
 *
 * The listing (archive) and single slugs come from Sermons → Settings.
 */

defined( 'ABSPATH' ) || exit;

const NFO_SERMON_POST_TYPE = 'nfo_sermon';

function nfo_sermons_register_post_type() {
	$labels = array(
		'name'                  => __( 'Sermons', 'nfo-sermons' ),
		'singular_name'         => __( 'Sermon', 'nfo-sermons' ),
		'add_new'               => __( 'Add New Sermon', 'nfo-sermons' ),
		'add_new_item'          => __( 'Add New Sermon', 'nfo-sermons' ),
		'edit_item'             => __( 'Edit Sermon', 'nfo-sermons' ),
		'new_item'              => __( 'New Sermon', 'nfo-sermons' ),
		'view_item'             => __( 'View Sermon', 'nfo-sermons' ),
		'view_items'            => __( 'View Sermons', 'nfo-sermons' ),
		'search_items'          => __( 'Search Sermons', 'nfo-sermons' ),
		'not_found'             => __( 'No sermons found.', 'nfo-sermons' ),
		'not_found_in_trash'    => __( 'No sermons found in Trash.', 'nfo-sermons' ),
		'all_items'             => __( 'All Sermons', 'nfo-sermons' ),
		'archives'              => __( 'Sermon Archive', 'nfo-sermons' ),
		'featured_image'        => __( 'Sermon artwork', 'nfo-sermons' ),
		'set_featured_image'    => __( 'Set sermon artwork', 'nfo-sermons' ),
		'remove_featured_image' => __( 'Remove sermon artwork', 'nfo-sermons' ),
		'use_featured_image'    => __( 'Use as sermon artwork', 'nfo-sermons' ),
		'menu_name'             => __( 'Sermons', 'nfo-sermons' ),
	);

	register_post_type(
		NFO_SERMON_POST_TYPE,
		array(
			'labels'       => $labels,
			'public'       => true,
			'show_in_rest' => true,
			'menu_icon'    => 'dashicons-microphone',
			'menu_position'=> 5,
			// No 'editor': WordPress then uses the classic edit screen.
			// 'custom-fields' is needed for the registered meta to appear in
			// the REST API; its meta box is removed below.
			'supports'     => array( 'title', 'thumbnail', 'excerpt', 'custom-fields' ),
			'has_archive'  => nfo_sermons_setting( 'slug_archive' ),
			'rewrite'      => array(
				'slug'       => nfo_sermons_setting( 'slug_single' ),
				'with_front' => false,
			),
		)
	);
}
// Priority 1, after the taxonomies (0): their URL rules then come first, so
// a nested base like talks/church/arborfield isn't mistaken for a sermon
// when the single sermon slug is also "talks".
add_action( 'init', 'nfo_sermons_register_post_type', 1 );

/**
 * Remove the raw Custom Fields box (fields are edited through ACF) and
 * relabel the excerpt box as a plain "Description (optional)".
 */
function nfo_sermons_excerpt_box() {
	remove_meta_box( 'postcustom', NFO_SERMON_POST_TYPE, 'normal' );
	remove_meta_box( 'postexcerpt', NFO_SERMON_POST_TYPE, 'normal' );
	add_meta_box(
		'postexcerpt',
		__( 'Description (optional)', 'nfo-sermons' ),
		'nfo_sermons_excerpt_box_html',
		NFO_SERMON_POST_TYPE,
		'normal',
		'high'
	);
}
add_action( 'add_meta_boxes_' . NFO_SERMON_POST_TYPE, 'nfo_sermons_excerpt_box' );

function nfo_sermons_excerpt_box_html( $post ) {
	printf(
		'<label class="screen-reader-text" for="excerpt">%1$s</label><textarea rows="4" cols="40" name="excerpt" id="excerpt" style="width:100%%">%2$s</textarea>',
		esc_html__( 'Description', 'nfo-sermons' ),
		esc_textarea( $post->post_excerpt )
	);
}
