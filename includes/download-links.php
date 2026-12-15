<?php
/**
 * Download links on the site's own address.
 *
 * With the "Download links" setting on "This site", a download link reads
 * e.g. https://example.org/talks/genesis-3/download/audio/ and redirects
 * (302) to the file, wherever it is (this site, R2 via the Worker, or an
 * audio URL). The file and its name are unchanged, and a download through
 * the Worker is still counted. Only links are affected: the player and the
 * podcast use the file's own address, so they don't wait on WordPress.
 *
 * Slots in the address: audio, audio-2…audio-4, download-1…download-4.
 */

defined( 'ABSPATH' ) || exit;

const NFO_SERMONS_DOWNLOAD_RULES = '1'; // Bump when the rule below changes.

function nfo_sermons_download_rules() {
	add_rewrite_tag( '%nfo_download%', '([a-z0-9-]+)' );
	$base = preg_quote( trim( (string) nfo_sermons_setting( 'slug_single' ), '/' ), '#' );
	add_rewrite_rule( '^' . $base . '/([^/]+)/download/([a-z0-9-]+)/?$', 'index.php?' . NFO_SERMON_POST_TYPE . '=$matches[1]&nfo_download=$matches[2]', 'top' );

	if ( get_option( 'nfo_sermons_download_rules' ) !== NFO_SERMONS_DOWNLOAD_RULES ) {
		update_option( 'nfo_sermons_download_rules', NFO_SERMONS_DOWNLOAD_RULES, true );
		update_option( 'nfo_sermons_flush_rewrites', '1', true ); // Flushed later in this request.
	}
}
add_action( 'init', 'nfo_sermons_download_rules', 20 );

/** "audio-2" / "audio_2" → "audio_2"; '' if not a slot. */
function nfo_sermons_download_slot( $slot ) {
	$slot = str_replace( '-', '_', strtolower( (string) $slot ) );
	return preg_match( '/^(audio|audio_[234]|download_[1-4])$/', $slot ) ? $slot : '';
}

/** The file's own address for a slot ('' if the sermon has none). */
function nfo_sermons_slot_file_url( $post_id, $slot ) {
	if ( preg_match( '/^download_([1-4])$/', $slot, $m ) ) {
		return nfo_sermons_download_url( $post_id, (int) $m[1] );
	}
	return nfo_sermons_audio_url( $post_id, $slot );
}

/**
 * The link to use for downloading a slot: the site address when that
 * setting is on and the sermon is published, else the file's own address.
 */
function nfo_sermons_download_link( $post_id, $slot ) {
	$slot = nfo_sermons_download_slot( $slot );
	$file = $slot ? nfo_sermons_slot_file_url( $post_id, $slot ) : '';
	if ( '' === $file || 'site' !== nfo_sermons_setting( 'download_links' ) || 'publish' !== get_post_status( $post_id ) ) {
		return $file;
	}
	$permalink = get_permalink( $post_id );
	if ( ! $permalink ) {
		return $file;
	}
	$part = str_replace( '_', '-', $slot );
	if ( false !== strpos( $permalink, '?' ) || ! get_option( 'permalink_structure' ) ) {
		return add_query_arg( 'nfo_download', $part, $permalink );
	}
	return trailingslashit( $permalink ) . 'download/' . $part . '/';
}

/** Send a download address on to the file. Early, so maintenance modes don't catch it. */
function nfo_sermons_download_redirect() {
	$slot = nfo_sermons_download_slot( get_query_var( 'nfo_download' ) );
	if ( '' === (string) get_query_var( 'nfo_download' ) ) {
		return;
	}
	$post = get_queried_object();
	$ok   = $slot && $post instanceof WP_Post && NFO_SERMON_POST_TYPE === $post->post_type
		&& ( 'publish' === $post->post_status || current_user_can( 'read_post', $post->ID ) );
	$file = $ok ? nfo_sermons_slot_file_url( $post->ID, $slot ) : '';

	if ( '' === $file ) {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		return;
	}

	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	nocache_headers();
	header( 'X-LiteSpeed-Cache-Control: no-cache' );
	header( 'X-Robots-Tag: noindex' );
	wp_redirect( $file, 302, 'nfo-sermons' ); // phpcs:ignore WordPress.Security.SafeRedirect -- the file may be on another host (R2).
	exit;
}
add_action( 'template_redirect', 'nfo_sermons_download_redirect', 0 );
