<?php
/**
 * [nfo_sermon_audio] — an audio player for the current sermon.
 *
 * Core, not Elementor: it works in an Elementor Shortcode widget (single
 * template or Loop Item), a Gutenberg Shortcode block, or a PHP template.
 * Uses WordPress's own audio player.
 *
 * Attributes:
 *   slot     audio (default) | audio_2 | audio_3 | audio_4
 *   preload  none (default; nothing downloads until Play) | metadata | auto
 *   id       a sermon ID, if not the current one
 */

defined( 'ABSPATH' ) || exit;

/**
 * URL of an audio slot: the uploaded file, else the URL field.
 */
function nfo_sermons_audio_url( $post_id, $slot = 'audio' ) {
	if ( 'audio' === $slot ) {
		$id_key  = 'nfo_sermon_audio_id';
		$url_key = 'nfo_sermon_audiourl';
	} elseif ( preg_match( '/^audio_([234])$/', $slot, $m ) ) {
		$id_key  = "nfo_sermon_audio_{$m[1]}_id";
		$url_key = "nfo_sermon_audio_{$m[1]}_url";
	} else {
		return '';
	}

	$attachment = (int) get_post_meta( $post_id, $id_key, true );
	$url        = $attachment ? wp_get_attachment_url( $attachment ) : '';
	return $url ? $url : (string) get_post_meta( $post_id, $url_key, true );
}

function nfo_sermons_audio_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'slot'    => 'audio',
			'preload' => 'none',
			'id'      => 0,
		),
		$atts,
		'nfo_sermon_audio'
	);

	$post_id = $atts['id'] ? (int) $atts['id'] : get_the_ID();
	if ( ! $post_id || NFO_SERMON_POST_TYPE !== get_post_type( $post_id ) ) {
		return '';
	}

	$url = nfo_sermons_audio_url( $post_id, sanitize_key( $atts['slot'] ) );
	if ( '' === $url ) {
		return ''; // No audio: output nothing, so display conditions and layouts stay clean.
	}

	$preload = in_array( $atts['preload'], array( 'none', 'metadata', 'auto' ), true ) ? $atts['preload'] : 'none';

	// wp_audio_shortcode only plays types it knows; most sermon files are mp3/m4a.
	$player = wp_audio_shortcode(
		array(
			'src'     => esc_url_raw( $url ),
			'preload' => $preload,
		)
	);
	nfo_sermons_audio_responsive_css();
	nfo_sermons_enqueue_front();
	return '<div class="nfo-sermon-audio">' . $player . '</div>';
}

/**
 * WordPress's player fixes its width in pixels when the page loads, so it
 * can overflow a narrow column or phone screen. Make it fit its container,
 * and drop the volume slider on very small screens (phones use their own
 * volume buttons). Added once, to the player's own stylesheet.
 */
function nfo_sermons_audio_responsive_css() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	wp_add_inline_style(
		'wp-mediaelement',
		'.nfo-sermon-audio{max-width:100%;min-width:0}'
		. '.nfo-sermon-audio .mejs-container,.nfo-sermon-audio audio{width:100%!important;max-width:100%}'
		. '@media (max-width:480px){.nfo-sermon-audio .mejs-horizontal-volume-slider{display:none}}'
	);
}
add_shortcode( 'nfo_sermon_audio', 'nfo_sermons_audio_shortcode' );
