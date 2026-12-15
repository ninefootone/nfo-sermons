<?php
/**
 * ACF field groups, in code, for the term screens only (series image,
 * speaker photo/role, church archived, service time). Every field writes to
 * the plugin's own registered meta key (fields.php).
 *
 * The sermon edit screen does not use ACF: admin/edit-screen.php draws it.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Turn one fields.php entry into an ACF field array.
 */
function nfo_sermons_acf_field( $meta_key, array $field, array $extra = array() ) {
	$acf = array(
		'key'   => nfo_sermons_acf_key( $meta_key ),
		'name'  => $meta_key,
		'label' => $field['label'],
	);

	switch ( $field['type'] ) {
		case 'date':
			$acf += array( 'type' => 'date_picker', 'display_format' => 'j F Y', 'return_format' => 'Ymd', 'first_day' => 1 );
			break;
		case 'time':
			$acf += array( 'type' => 'time_picker', 'display_format' => 'H:i', 'return_format' => 'H:i' );
			break;
		case 'url':
			$acf += array( 'type' => 'url' );
			break;
		case 'bool':
			$acf += array( 'type' => 'true_false', 'ui' => 1 );
			break;
		case 'id':
			$acf += array( 'type' => 'file', 'return_format' => 'id', 'library' => 'all' );
			break;
		case 'textarea':
			$acf += array( 'type' => 'textarea', 'rows' => 3, 'new_lines' => '' );
			break;
		default:
			$acf += array( 'type' => 'text' );
	}

	return array_merge( $acf, $extra );
}

function nfo_sermons_register_acf_groups() {
	if ( ! function_exists( 'acf_add_local_field_group' ) ) {
		return;
	}

	// Term fields. Series → churches is not here: it is stored one row per
	// church, which an ACF field can't do; it comes with the church rules.
	$term_groups = array(
		'series'      => array(
			'nfo_series_image'       => array( 'type' => 'image', 'instructions' => __( 'The series graphic, usually with the title on it.', 'nfo-sermons' ) ),
			'nfo_series_image_plain' => array( 'type' => 'image', 'instructions' => __( 'Optional. The same artwork without text, for use as a background.', 'nfo-sermons' ) ),
		),
		'nfo_speaker' => array( 'nfo_speaker_photo' => array( 'type' => 'image' ), 'nfo_speaker_role' => array() ),
		'nfo_church'  => array(
			'nfo_church_archived'     => array( 'instructions' => __( 'Hides this church from the sermon edit screen and front-end filters. Its sermons and church page stay.', 'nfo-sermons' ) ),
			'nfo_podcast_title'       => array( 'instructions' => __( 'This church\'s own podcast feed. Blank: the site podcast title plus the church name.', 'nfo-sermons' ) ),
			'nfo_podcast_description' => array( 'type' => 'textarea', 'rows' => 3, 'instructions' => __( 'Blank: the site podcast description.', 'nfo-sermons' ) ),
			'nfo_podcast_artwork'     => array( 'type' => 'image', 'instructions' => __( 'Square, 1400–3000px. Blank: the site podcast artwork.', 'nfo-sermons' ) ),
			'nfo_podcast_author'      => array( 'instructions' => __( 'Blank: the site podcast author.', 'nfo-sermons' ) ),
			'nfo_podcast_email'       => array( 'type' => 'email', 'instructions' => __( 'For Apple to confirm ownership of this church\'s feed. Blank: the site podcast email.', 'nfo-sermons' ) ),
			'nfo_podcast_language'    => array( 'instructions' => __( 'e.g. en-gb. Blank: the site podcast language.', 'nfo-sermons' ) ),
		),
		'nfo_service' => array( 'nfo_service_time' => array( 'instructions' => __( 'Used as the sermon time when a sermon has none.', 'nfo-sermons' ) ) ),
	);
	$term_fields = nfo_sermons_term_fields();

	foreach ( $term_groups as $taxonomy => $keys ) {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			continue;
		}
		$group_fields = array();
		foreach ( $keys as $key => $extra ) {
			$acf = nfo_sermons_acf_field( $key, $term_fields[ $taxonomy ][ $key ], $extra );
			if ( 'image' === ( $extra['type'] ?? '' ) ) {
				$acf['return_format'] = 'id';
				$acf['preview_size']  = 'thumbnail';
				$acf['library']       = 'all';
			}
			$group_fields[] = $acf;
		}
		acf_add_local_field_group(
			array(
				'key'      => 'group_nfo_term_' . $taxonomy,
				'title'    => __( 'Details', 'nfo-sermons' ),
				'fields'   => $group_fields,
				'location' => array( array( array( 'param' => 'taxonomy', 'operator' => '==', 'value' => $taxonomy ) ) ),
			)
		);
	}
}
add_action( 'acf/init', 'nfo_sermons_register_acf_groups' );
