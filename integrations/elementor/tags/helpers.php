<?php
/**
 * Shared helpers for the Sermons dynamic tags.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Safe text for output: decode stored entities once ("&amp;" → "&"), then
 * escape once. This is what stops "&amp;amp;" on screen.
 */
function nfo_sermons_el_text( $value ) {
	return esc_html( html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
}

/**
 * Ymd → formatted date in the site's language and time zone.
 */
function nfo_sermons_el_date( $ymd, $format ) {
	if ( ! preg_match( '/^\d{8}$/', (string) $ymd ) ) {
		return '';
	}
	$date = DateTime::createFromFormat( 'Ymd H:i', $ymd . ' 12:00', wp_timezone() );
	return $date ? wp_date( $format ?: get_option( 'date_format' ), $date->getTimestamp() ) : '';
}

/**
 * Seconds → "1:02:03" or "42:05".
 */
function nfo_sermons_el_duration( $seconds ) {
	$seconds = (int) $seconds;
	if ( $seconds <= 0 ) {
		return '';
	}
	$h = intdiv( $seconds, 3600 );
	$m = intdiv( $seconds % 3600, 60 );
	$s = $seconds % 60;
	return $h ? sprintf( '%d:%02d:%02d', $h, $m, $s ) : sprintf( '%d:%02d', $m, $s );
}

/**
 * URL for a file slot: the uploaded file if there is one, else the URL field.
 */
function nfo_sermons_el_file_url( $post_id, $id_key, $url_key ) {
	$id = (int) get_post_meta( $post_id, $id_key, true );
	if ( $id ) {
		$url = wp_get_attachment_url( $id );
		if ( $url ) {
			return $url;
		}
	}
	return $url_key ? (string) get_post_meta( $post_id, $url_key, true ) : '';
}

/**
 * Meta keys for a file slot name used in the tag controls.
 *
 * @return array{0:string,1:string,2:string} id key, url key, label key ('' if none).
 */
function nfo_sermons_el_slot_keys( $slot ) {
	if ( 'audio' === $slot ) {
		return array( 'nfo_sermon_audio_id', 'nfo_sermon_audiourl', '' );
	}
	if ( preg_match( '/^(audio|download)_(\d)$/', $slot, $m ) ) {
		return array( "nfo_sermon_{$m[1]}_{$m[2]}_id", "nfo_sermon_{$m[1]}_{$m[2]}_url", "nfo_sermon_{$m[1]}_{$m[2]}_label" );
	}
	return array( '', '', '' );
}

/**
 * Select options for file slots.
 */
function nfo_sermons_el_slot_options() {
	$options = array( 'audio' => __( 'Main audio', 'nfo-sermons' ) );
	for ( $i = 2; $i <= 4; $i++ ) {
		/* translators: %d: slot number */
		$options[ "audio_$i" ] = sprintf( __( 'Audio %d', 'nfo-sermons' ), $i );
	}
	for ( $i = 1; $i <= 4; $i++ ) {
		/* translators: %d: slot number */
		$options[ "download_$i" ] = sprintf( __( 'Download %d', 'nfo-sermons' ), $i );
	}
	return $options;
}

/**
 * Taxonomy select options (only those registered on this site).
 */
function nfo_sermons_el_taxonomy_options() {
	$options = array();
	foreach ( nfo_sermons_taxonomy_definitions() as $key => $def ) {
		$options[ $key ] = $def[2];
	}
	return $options;
}

/**
 * A sermon's terms in a taxonomy, in their saved order (first speaker = primary).
 *
 * @return WP_Term[]
 */
function nfo_sermons_el_terms( $post_id, $taxonomy ) {
	if ( ! taxonomy_exists( $taxonomy ) ) {
		return array();
	}
	$terms = get_the_terms( $post_id, $taxonomy );
	return is_array( $terms ) ? array_values( $terms ) : array();
}

/**
 * The term a term tag is about: the archive being viewed, or the current
 * item in an Elementor taxonomy Loop Grid (Elementor sets the queried
 * object per item there).
 */
function nfo_sermons_el_current_term() {
	// Inside [nfo_series_list]: the series being drawn.
	$term = nfo_sermons_current_list_term() ?: nfo_sermons_page_object();
	// In the Elementor editor (e.g. designing a series card) there is no
	// series yet: preview with the latest one so the tags show something.
	if ( ! $term instanceof WP_Term && class_exists( '\Elementor\Plugin' ) ) {
		$elementor = \Elementor\Plugin::instance();
		if ( ( $elementor->editor && $elementor->editor->is_edit_mode() ) || ( $elementor->preview && $elementor->preview->is_preview_mode() ) ) {
			$latest = nfo_sermons_latest_series_id();
			$term   = $latest ? get_term( $latest, 'series' ) : null;
		}
	}
	$term = apply_filters( 'nfo_sermons_elementor_current_term', $term );
	return $term instanceof WP_Term ? $term : null;
}
