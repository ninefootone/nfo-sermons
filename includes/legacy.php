<?php
/**
 * Old addresses from the old ninefootone sermon plugin (1.4.x), for sites
 * converted with `wp nfo-sermons legacy-convert`.
 *
 * 1. /sermon-media/2026/12/name.podcast.mp3 (also .player. and .download.)
 *    The old plugin linked every audio file, and every podcast episode,
 *    through these made-up addresses and redirected them to the file. They
 *    now go (302) to the file's current address: this site's uploads, or R2
 *    once it has been sent there. Always on; it only answers that path.
 *
 * 2. /wp-content/uploads/… for a file that is no longer on this server
 *    (sent to R2 and the server copy removed) goes (301) to its R2 address,
 *    so shared and bookmarked links keep working. Always on.
 *
 * 3. Old listing links such as /resources/?series=genesis or ?speaker=…
 *    go (301) to the series or speaker page, or the listing with the new
 *    filter's parameters. Only on the pages named in Settings → "Old sermon
 *    plugin pages".
 *
 * Changes nothing in the database.
 */

defined( 'ABSPATH' ) || exit;

/** Request path without the query, decoded, no leading/trailing slash. */
function nfo_sermons_legacy_request_path() {
	if ( empty( $_SERVER['REQUEST_URI'] ) ) {
		return '';
	}
	$path = (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only compared and looked up.
	// A site installed in a sub-folder: make the path relative to it.
	$home = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	$path = trim( rawurldecode( $path ), '/' );
	if ( '' !== $home && 0 === strpos( $path . '/', $home . '/' ) ) {
		$path = trim( substr( $path, strlen( $home ) ), '/' );
	}
	return $path;
}

/**
 * Attachment ID for an uploads-relative path such as 2026/12/name.mp3:
 * its current path, or the name it had before nfo-sermons renamed it.
 */
function nfo_sermons_legacy_attachment_for( $rel ) {
	global $wpdb;
	$rel = ltrim( (string) $rel, '/' );
	if ( '' === $rel ) {
		return 0;
	}
	$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s LIMIT 1", $rel ) );
	if ( $id ) {
		return $id;
	}
	// Renamed by "Tidy file names": the old name is kept in nfo_original_file.
	$dir  = dirname( $rel );
	$base = wp_basename( $rel );
	$ids  = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'nfo_original_file' AND meta_value = %s", $base ) );
	foreach ( $ids as $candidate ) {
		$file = (string) get_post_meta( (int) $candidate, '_wp_attached_file', true );
		if ( '.' === $dir || dirname( $file ) === $dir ) {
			return (int) $candidate;
		}
	}
	return 0;
}

/** Redirect and stop. */
function nfo_sermons_legacy_go( $url, $status ) {
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	nocache_headers();
	header( 'X-LiteSpeed-Cache-Control: no-cache' );
	header( 'X-Robots-Tag: noindex' );
	wp_redirect( $url, $status, 'nfo-sermons' ); // phpcs:ignore WordPress.Security.SafeRedirect -- the file may be on R2.
	exit;
}

/* ------------------------------------------------------------------------
 * 1. /sermon-media/… → the file
 * --------------------------------------------------------------------- */

/**
 * The file's current address for an old /sermon-media/ path, or ''.
 * $path is e.g. "sermon-media/2026/12/Luke-5_17-26-audio.podcast.m4a".
 */
function nfo_sermons_legacy_media_target( $path ) {
	if ( ! preg_match( '~^sermon-media/(.+?)(?:\.(?:podcast|player|download))?\.([a-z0-9]{2,5})$~i', $path, $m ) ) {
		return '';
	}
	$rel = $m[1] . '.' . strtolower( $m[2] );
	// The old plugin stripped this multisite folder from its links.
	$rel = str_replace( 'sites/6/', '', $rel );

	$attachment = nfo_sermons_legacy_attachment_for( $rel );
	if ( $attachment ) {
		$url = wp_get_attachment_url( $attachment ); // R2 address once it's there (includes/r2.php).
		if ( $url ) {
			return $url;
		}
	}

	// Not in the media library: the sermon whose old audio field named it.
	global $wpdb;
	$post_id = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT pm.post_id FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			 WHERE p.post_type = %s AND p.post_status = 'publish' AND pm.meta_key LIKE %s AND pm.meta_value LIKE %s LIMIT 1",
			NFO_SERMON_POST_TYPE,
			$wpdb->esc_like( 'nfo_sermon_audio_file' ) . '%',
			'%/' . $wpdb->esc_like( $rel )
		)
	);
	return $post_id && function_exists( 'nfo_sermons_audio_url' ) ? nfo_sermons_audio_url( $post_id ) : '';
}

add_action(
	'parse_request',
	static function () {
		$path = nfo_sermons_legacy_request_path();
		if ( 0 !== strpos( $path, 'sermon-media/' ) ) {
			return;
		}
		$url = nfo_sermons_legacy_media_target( $path );
		if ( '' !== $url ) {
			// 302 like the old plugin: the file moves again when it goes to R2.
			nfo_sermons_legacy_go( $url, 302 );
		}
	},
	0 // Before maintenance-mode plugins, like the podcast feed.
);

/* ------------------------------------------------------------------------
 * 2. Uploads file no longer on the server → R2
 * --------------------------------------------------------------------- */

add_action(
	'parse_request',
	static function () {
		$dir     = wp_get_upload_dir();
		$uploads = trim( (string) wp_parse_url( $dir['baseurl'], PHP_URL_PATH ), '/' );
		$home    = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( '' !== $home && 0 === strpos( $uploads . '/', $home . '/' ) ) {
			$uploads = trim( substr( $uploads, strlen( $home ) ), '/' );
		}
		$path = nfo_sermons_legacy_request_path();
		if ( '' === $uploads || 0 !== strpos( $path, $uploads . '/' ) ) {
			return;
		}
		$rel = substr( $path, strlen( $uploads ) + 1 );
		// The web server only hands a request to WordPress when the file
		// isn't there; check anyway, so a real file is never redirected.
		if ( '' === $rel || false !== strpos( $rel, '..' ) || file_exists( $dir['basedir'] . '/' . $rel ) ) {
			return;
		}
		$attachment = nfo_sermons_legacy_attachment_for( $rel );
		if ( ! $attachment ) {
			return;
		}
		$url = (string) wp_get_attachment_url( $attachment );
		// Only when it now lives somewhere else; never loop back to the same address.
		if ( '' !== $url && trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' ) !== trim( $home . '/' . $path, '/' ) ) {
			nfo_sermons_legacy_go( $url, 301 );
		}
	},
	0
);

/* ------------------------------------------------------------------------
 * 3. Old listing links → series, speaker, topic or the new filter
 * --------------------------------------------------------------------- */

/** The old listing pages from Settings, as paths without slashes. */
function nfo_sermons_legacy_paths() {
	$paths = array();
	foreach ( explode( ',', (string) nfo_sermons_setting( 'legacy_paths' ) ) as $p ) {
		$p = trim( (string) wp_parse_url( trim( $p ), PHP_URL_PATH ), '/ ' );
		if ( '' !== $p ) {
			$paths[] = strtolower( $p );
		}
	}
	return $paths;
}

/** A speaker term from an old ?speaker= value (a name turned into a slug). */
function nfo_sermons_legacy_speaker( $value ) {
	$value = sanitize_title( $value );
	$map   = (array) get_option( 'nfo_sermons_legacy_speakers', array() );
	if ( isset( $map[ $value ] ) ) {
		$term = get_term( (int) $map[ $value ], 'nfo_speaker' );
		if ( $term && ! is_wp_error( $term ) ) {
			return $term;
		}
	}
	$term = get_term_by( 'slug', $value, 'nfo_speaker' );
	return $term ? $term : null;
}

/** A Bible book term from an old ?biblebook= value (1-66, or a name). */
function nfo_sermons_legacy_book( $value ) {
	if ( ctype_digit( (string) $value ) ) {
		$terms = get_terms(
			array(
				'taxonomy'   => 'nfo_book',
				'hide_empty' => false,
				'number'     => 1,
				'meta_key'   => 'nfo_book_number', // phpcs:ignore WordPress.DB.SlowDBQuery -- 66 terms.
				'meta_value' => (string) (int) $value, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		return $terms && ! is_wp_error( $terms ) ? $terms[0] : null;
	}
	$term = get_term_by( 'slug', sanitize_title( $value ), 'nfo_book' );
	return $term ? $term : null;
}

/**
 * Where an old listing request should go, or '' to leave it alone.
 * $get is the query string as an array.
 */
function nfo_sermons_legacy_listing_target( array $get, $is_archive ) {
	$get   = array_map( static function ( $v ) { return is_string( $v ) ? trim( wp_unslash( $v ) ) : ''; }, $get );
	$terms = array(); // Filter parameter => slug.
	$q     = '';
	$moved = false;   // Something only the old plugin used.

	if ( '' !== ( $get['series'] ?? '' ) && taxonomy_exists( 'series' ) ) {
		$term = get_term_by( 'slug', sanitize_title( $get['series'] ), 'series' );
		if ( $term ) {
			$terms['sermon_series'] = $term;
		}
		$moved = true;
	}
	if ( '' !== ( $get['speaker'] ?? '' ) && taxonomy_exists( 'nfo_speaker' ) ) {
		$term = nfo_sermons_legacy_speaker( $get['speaker'] );
		if ( $term ) {
			$terms['speaker'] = $term;
			// The new filter uses ?speaker= too: on the listing, a speaker
			// slug that already exists needs no redirect.
			if ( ! $is_archive || sanitize_title( $get['speaker'] ) !== $term->slug ) {
				$moved = true;
			}
		} else {
			$moved = true;
		}
	}
	if ( '' !== ( $get['biblebook'] ?? '' ) && taxonomy_exists( 'nfo_book' ) ) {
		$term = nfo_sermons_legacy_book( $get['biblebook'] );
		if ( $term ) {
			$terms['book'] = $term;
		}
		$moved = true;
	}
	foreach ( array( 'tag', 'tags' ) as $key ) {
		if ( '' !== ( $get[ $key ] ?? '' ) && taxonomy_exists( 'nfo_tags' ) ) {
			$term = get_term_by( 'slug', sanitize_title( $get[ $key ] ), 'nfo_tags' );
			if ( $term ) {
				$terms['topic'] = $term;
			}
			$moved = true;
		}
	}
	foreach ( array( 'search', 'q' ) as $key ) {
		if ( '' !== ( $get[ $key ] ?? '' ) ) {
			$q = sanitize_text_field( $get[ $key ] );
			if ( 'search' === $key || ! $is_archive ) {
				$moved = true;
			}
		}
	}

	if ( ! $moved ) {
		return '';
	}

	// One series / speaker / book / topic and nothing else: its own page.
	if ( 1 === count( $terms ) && '' === $q ) {
		$link = get_term_link( reset( $terms ) );
		return is_wp_error( $link ) ? '' : $link;
	}

	$archive = get_post_type_archive_link( NFO_SERMON_POST_TYPE );
	if ( ! $archive ) {
		return '';
	}
	$args = array();
	foreach ( $terms as $param => $term ) {
		if ( 'topic' !== $param ) { // The filter has no topic dropdown.
			$args[ $param ] = $term->slug;
		}
	}
	if ( '' !== $q ) {
		$args[ NFO_SERMONS_FILTER_SEARCH ] = $q;
	}
	return add_query_arg( array_map( 'rawurlencode', $args ), $archive );
}

add_action(
	'template_redirect',
	static function () {
		if ( empty( $_GET ) || is_admin() ) { // phpcs:ignore WordPress.Security.NonceVerification -- read-only redirect.
			return;
		}
		$paths = nfo_sermons_legacy_paths();
		if ( ! $paths || ! in_array( strtolower( nfo_sermons_legacy_request_path() ), $paths, true ) ) {
			return;
		}
		$url = nfo_sermons_legacy_listing_target( $_GET, is_post_type_archive( NFO_SERMON_POST_TYPE ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' !== $url ) {
			nfo_sermons_legacy_go( $url, 301 );
		}
	},
	1
);
