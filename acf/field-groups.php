<?php
/**
 * ACF field groups, in code. ACF is only the edit screen: every field
 * writes to the plugin's own registered meta key (fields.php), so the data
 * stays readable with ACF switched off.
 *
 * Taxonomy pickers are not here yet: series/speaker/church/service still
 * use WordPress's own checkbox boxes. The type-ahead and "pick church
 * first" pickers are a later step.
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

/**
 * "Show when this field has a value" (either of two fields).
 */
function nfo_sermons_acf_shown_if_filled( ...$meta_keys ) {
	return array_map(
		static fn( $k ) => array( array( 'field' => nfo_sermons_acf_key( $k ), 'operator' => '!=empty' ) ),
		$meta_keys
	);
}

function nfo_sermons_acf_tab( $key, $label ) {
	return array( 'key' => 'field_nfo_tab_' . $key, 'label' => $label, 'name' => '', 'type' => 'tab', 'placement' => 'top' );
}

function nfo_sermons_register_acf_groups() {
	if ( ! function_exists( 'acf_add_local_field_group' ) ) {
		return;
	}

	$f      = nfo_sermons_post_fields();
	$fields = array();

	// Main tab.
	$fields[] = nfo_sermons_acf_tab( 'main', __( 'Sermon', 'nfo-sermons' ) );
	$fields[] = nfo_sermons_acf_field( 'nfo_sermon_date', $f['nfo_sermon_date'], array( 'required' => 1, 'wrapper' => array( 'width' => 50 ) ) );
	$fields[] = nfo_sermons_acf_field(
		'nfo_sermon_time',
		$f['nfo_sermon_time'],
		array(
			'wrapper'      => array( 'width' => 50 ),
			'instructions' => __( 'Leave blank to use the service\'s usual time.', 'nfo-sermons' ),
		)
	);
	$fields[] = nfo_sermons_acf_field( 'nfo_sermon_passage', $f['nfo_sermon_passage'], array( 'wrapper' => array( 'width' => 50 ), 'placeholder' => 'Romans 8:18-25; Revelation 21:1-4' ) );
	$fields[] = nfo_sermons_acf_field( 'nfo_sermon_passage_alt', $f['nfo_sermon_passage_alt'], array( 'wrapper' => array( 'width' => 50 ) ) );
	$fields[] = nfo_sermons_acf_field( 'nfo_sermon_videourl', $f['nfo_sermon_videourl'], array( 'placeholder' => 'https://www.youtube.com/watch?v=…' ) );

	// Audio tab.
	$fields[] = nfo_sermons_acf_tab( 'audio', __( 'Audio', 'nfo-sermons' ) );
	$fields[] = nfo_sermons_acf_field( 'nfo_sermon_audio_id', $f['nfo_sermon_audio_id'], array( 'mime_types' => 'mp3,m4a' ) );
	if ( '1' === nfo_sermons_setting( 'show_audio_url' ) ) {
		$fields[] = nfo_sermons_acf_field( 'nfo_sermon_audiourl', $f['nfo_sermon_audiourl'] );
	}
	for ( $i = 2; $i <= 4; $i++ ) {
		$prev_id  = 2 === $i ? 'nfo_sermon_audio_id' : 'nfo_sermon_audio_' . ( $i - 1 ) . '_id';
		$prev_url = 2 === $i ? 'nfo_sermon_audiourl' : 'nfo_sermon_audio_' . ( $i - 1 ) . '_url';
		$logic    = nfo_sermons_acf_shown_if_filled( $prev_id, $prev_url );
		foreach ( array( 'label', 'id', 'url' ) as $part ) {
			$key      = "nfo_sermon_audio_{$i}_{$part}";
			$fields[] = nfo_sermons_acf_field( $key, $f[ $key ], array( 'conditional_logic' => $logic, 'wrapper' => array( 'width' => 'label' === $part ? 100 : 50 ) ) );
		}
	}
	$fields[] = nfo_sermons_acf_field( 'nfo_sermon_exclude_podcast', $f['nfo_sermon_exclude_podcast'] );

	// Downloads tab.
	$fields[] = nfo_sermons_acf_tab( 'downloads', __( 'Downloads', 'nfo-sermons' ) );
	for ( $i = 1; $i <= 4; $i++ ) {
		$logic = 1 === $i ? 0 : nfo_sermons_acf_shown_if_filled( 'nfo_sermon_download_' . ( $i - 1 ) . '_id', 'nfo_sermon_download_' . ( $i - 1 ) . '_url' );
		foreach ( array( 'label', 'id', 'url' ) as $part ) {
			$key   = "nfo_sermon_download_{$i}_{$part}";
			$extra = array( 'conditional_logic' => $logic, 'wrapper' => array( 'width' => 'label' === $part ? 100 : 50 ) );
			if ( 'label' === $part ) {
				// Shows the site default; left blank, the default is used.
				$extra['placeholder'] = nfo_sermons_setting( "download_{$i}_label" );
			}
			$fields[] = nfo_sermons_acf_field( $key, $f[ $key ], $extra );
		}
	}

	acf_add_local_field_group(
		array(
			'key'                   => 'group_nfo_sermon',
			'title'                 => __( 'Sermon details', 'nfo-sermons' ),
			'fields'                => $fields,
			'location'              => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => NFO_SERMON_POST_TYPE ) ) ),
			'position'              => 'acf_after_title',
			'style'                 => 'default',
			'label_placement'       => 'top',
			'instruction_placement' => 'label',
			'show_in_rest'          => 0,
		)
	);

	// Term fields. Series → churches is not here: it is stored one row per
	// church, which an ACF field can't do; it comes with the church rules.
	$term_groups = array(
		'series'      => array( 'nfo_series_image' => array( 'type' => 'image' ) ),
		'nfo_speaker' => array( 'nfo_speaker_photo' => array( 'type' => 'image' ), 'nfo_speaker_role' => array() ),
		'nfo_church'  => array( 'nfo_church_archived' => array( 'instructions' => __( 'Hides this church from the sermon edit screen and front-end filters. Its sermons and church page stay.', 'nfo-sermons' ) ) ),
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
