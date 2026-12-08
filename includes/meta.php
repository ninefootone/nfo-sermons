<?php
/**
 * Registers every field from fields.php as post meta / term meta.
 *
 * Values are always plain strings (IDs and numbers as digit strings, true
 * as "1"), never serialized arrays, so Elementor, Dynamic.ooo, Gutenberg
 * and plain PHP can all read them. An empty field is stored as "".
 */

defined( 'ABSPATH' ) || exit;

/**
 * Clean a value for its field type. Empty stays "".
 *
 * @param mixed  $value
 * @param string $type
 * @return string
 */
function nfo_sermons_sanitize_value( $value, $type ) {
	if ( is_array( $value ) || is_object( $value ) ) {
		return '';
	}
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return '';
	}

	switch ( $type ) {
		case 'id':
		case 'int':
			if ( ! ctype_digit( $value ) ) {
				return '';
			}
			$value = ltrim( $value, '0' );
			return '' === $value ? '0' : $value;

		case 'bool':
			return in_array( strtolower( $value ), array( '1', 'true', 'yes', 'on' ), true ) ? '1' : '0';

		case 'date': // Ymd, e.g. 20261129. Also accepts 2026-11-29.
			$digits = str_replace( '-', '', $value );
			if ( ! preg_match( '/^\d{8}$/', $digits ) ) {
				return '';
			}
			return checkdate( (int) substr( $digits, 4, 2 ), (int) substr( $digits, 6, 2 ), (int) substr( $digits, 0, 4 ) ) ? $digits : '';

		case 'time': // HH:MM, 24h. Also accepts H:MM and HH:MM:SS.
			if ( ! preg_match( '/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $value, $m ) || (int) $m[1] > 23 || (int) $m[2] > 59 ) {
				return '';
			}
			return sprintf( '%02d:%02d', $m[1], $m[2] );

		case 'url':
			return esc_url_raw( $value );

		case 'textarea':
			return sanitize_textarea_field( $value );

		case 'text':
		default:
			return sanitize_text_field( $value );
	}
}

/**
 * REST schema type for a field type. Everything is a string in the
 * database; REST reports it as a string too so "" round-trips.
 */
function nfo_sermons_meta_args( array $field, $is_post ) {
	$type = $field['type'];

	return array(
		'type'              => 'string',
		'description'       => $field['label'],
		'single'            => empty( $field['multiple'] ),
		'default'           => '',
		'show_in_rest'      => true,
		'sanitize_callback' => static function ( $value ) use ( $type ) {
			return nfo_sermons_sanitize_value( $value, $type );
		},
		'auth_callback'     => static function ( $allowed, $meta_key, $object_id ) use ( $is_post ) {
			return $is_post
				? current_user_can( 'edit_post', $object_id )
				: current_user_can( 'edit_term', $object_id );
		},
	);
}

function nfo_sermons_register_meta() {
	foreach ( nfo_sermons_post_fields() as $key => $field ) {
		register_post_meta( NFO_SERMON_POST_TYPE, $key, nfo_sermons_meta_args( $field, true ) );
	}

	foreach ( nfo_sermons_term_fields() as $taxonomy => $fields ) {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			continue; // e.g. Services switched off.
		}
		foreach ( $fields as $key => $field ) {
			register_term_meta( $taxonomy, $key, nfo_sermons_meta_args( $field, false ) );
		}
	}
}
// After the taxonomies (priority 10) so taxonomy_exists() is accurate.
add_action( 'init', 'nfo_sermons_register_meta', 20 );
