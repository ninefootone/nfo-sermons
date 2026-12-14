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

/**
 * URL of a download slot (1-4): the uploaded file, else the URL field.
 */
function nfo_sermons_download_url( $post_id, $i ) {
	$attachment = (int) get_post_meta( $post_id, "nfo_sermon_download_{$i}_id", true );
	$url        = $attachment ? wp_get_attachment_url( $attachment ) : '';
	return $url ? $url : (string) get_post_meta( $post_id, "nfo_sermon_download_{$i}_url", true );
}

/**
 * [nfo_sermon_downloads] — a list of the sermon's files, only the ones it
 * actually has, so a loop item never shows empty links.
 *
 * Attributes:
 *   show         which, in order (default "audio,audio_extra,downloads"):
 *                  audio        the main audio file
 *                  audio_extra  extra audio files 2-4
 *                  downloads    downloads 1-4
 *   audio_label  text for the main audio link (default "Audio")
 *   heading      small label above the links, e.g. "Downloads" (default none;
 *                not shown when there is nothing to download)
 *   icon         yes (default): headphones for audio, a page for documents
 *                arrow: a download arrow for everything | no: none
 *   layout       list (default, one per line) | inline (side by side)
 *   separator    text between items when inline, e.g. "|" (default none:
 *                a separator looks wrong once items wrap onto two lines)
 *   id           a sermon ID, if not the current one
 *
 * Markup: ul.nfo-downloads.nfo-downloads-{list|inline}
 *   > li.nfo-download.nfo-download-{audio|audio-2|download-1…}.nfo-download-type-{audio|doc} > a
 *   (inline: span.nfo-download-sep between items)
 */
function nfo_sermons_downloads_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'show'        => 'audio,audio_extra,downloads',
			'audio_label' => __( 'Audio', 'nfo-sermons' ),
			'heading'     => '',
			'icon'        => 'yes',
			'layout'      => 'list',
			'separator'   => '',
			'id'          => 0,
		),
		$atts,
		'nfo_sermon_downloads'
	);

	$post_id = $atts['id'] ? (int) $atts['id'] : get_the_ID();
	if ( ! $post_id || NFO_SERMON_POST_TYPE !== get_post_type( $post_id ) ) {
		return '';
	}

	$items = array();
	foreach ( array_map( 'trim', explode( ',', strtolower( (string) $atts['show'] ) ) ) as $group ) {
		if ( 'audio' === $group ) {
			$items[] = array( 'audio', nfo_sermons_audio_url( $post_id, 'audio' ), $atts['audio_label'], 'audio' );
		} elseif ( 'audio_extra' === $group ) {
			for ( $i = 2; $i <= 4; $i++ ) {
				$label   = (string) get_post_meta( $post_id, "nfo_sermon_audio_{$i}_label", true );
				/* translators: %d: audio slot number */
				$items[] = array( "audio-{$i}", nfo_sermons_audio_url( $post_id, "audio_{$i}" ), '' !== $label ? $label : sprintf( __( 'Audio %d', 'nfo-sermons' ), $i ), 'audio' );
			}
		} elseif ( 'downloads' === $group ) {
			for ( $i = 1; $i <= 4; $i++ ) {
				$items[] = array( "download-{$i}", nfo_sermons_download_url( $post_id, $i ), nfo_sermons_download_label( $post_id, $i ), 'doc' );
			}
		}
	}
	$items = array_filter( $items, static fn( $item ) => '' !== $item[1] );
	if ( ! $items ) {
		return ''; // Nothing to download: no empty list.
	}

	nfo_sermons_enqueue_front();
	$icon   = strtolower( (string) $atts['icon'] );
	$inline = 'inline' === strtolower( (string) $atts['layout'] );
	$class  = 'nfo-downloads nfo-downloads-' . ( $inline ? 'inline' : 'list' );
	if ( 'no' !== $icon ) {
		$class .= ' nfo-downloads-icons' . ( 'arrow' === $icon ? ' nfo-downloads-arrow' : '' );
	}
	$html = '';
	if ( '' !== (string) $atts['heading'] ) {
		$html .= '<p class="nfo-downloads-heading">' . esc_html( $atts['heading'] ) . '</p>';
	}
	$html .= '<ul class="' . esc_attr( $class ) . '">';
	$first = true;
	foreach ( $items as $item ) {
		list( $key, $url, $label, $type ) = $item;
		$html .= '<li class="nfo-download nfo-download-' . esc_attr( $key ) . ' nfo-download-type-' . esc_attr( $type ) . '">';
		if ( $inline && ! $first && '' !== (string) $atts['separator'] ) {
			$html .= '<span class="nfo-download-sep" aria-hidden="true">' . esc_html( $atts['separator'] ) . '</span>';
		}
		$html .= '<a href="' . esc_url( $url ) . '" download>' . esc_html( html_entity_decode( $label, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) . '</a></li>';
		$first = false;
	}
	return $html . '</ul>';
}
add_shortcode( 'nfo_sermon_downloads', 'nfo_sermons_downloads_shortcode' );

/**
 * [nfo_series_books] – the Bible books set on a series, e.g. "Romans, Galatians".
 * Nothing when none are set, so a wrapper heading can be left out.
 *
 *   link="no|yes"   link each book to its archive (default no)
 *   separator=", "
 *   id=""           series term ID; default the series being viewed
 */
function nfo_sermons_series_books_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'link'      => 'no',
			'separator' => ', ',
			'id'        => 0,
		),
		$atts,
		'nfo_series_books'
	);

	$series_id = (int) $atts['id'];
	if ( ! $series_id ) {
		$term      = get_queried_object();
		$series_id = ( $term instanceof WP_Term && 'series' === $term->taxonomy ) ? (int) $term->term_id : 0;
	}
	if ( ! $series_id ) {
		return '';
	}
	$html = nfo_sermons_series_books_html( $series_id, 'yes' === strtolower( (string) $atts['link'] ), (string) $atts['separator'] );
	return '' === $html ? '' : '<span class="nfo-series-books">' . $html . '</span>';
}
add_shortcode( 'nfo_series_books', 'nfo_sermons_series_books_shortcode' );
