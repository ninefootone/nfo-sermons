<?php
/**
 * Podcast feeds.
 *
 *   /feed/podcast/                    every church
 *   /feed/podcast-church/{church}/    one church (multi-church sites)
 *
 * The same addresses as the church-podcast plugin, so sites moving from it
 * keep their subscribers. Only a sermon's FIRST audio goes in, and sermons
 * ticked "Leave out of the podcast" are left out.
 *
 * Episode IDs (<guid>) never change: the meta nfo_podcast_guid, either kept
 * from an old system (so apps don't list episodes twice) or made the first
 * time the sermon goes into a feed.
 */

defined( 'ABSPATH' ) || exit;

const NFO_SERMONS_PODCAST_RULES = '1'; // Bump when the rewrite rules below change.

function nfo_sermons_podcast_enabled() {
	return '1' === nfo_sermons_setting( 'podcast_enabled' );
}

/* ------------------------------------------------------------------------
 * Addresses
 * --------------------------------------------------------------------- */

add_action(
	'init',
	static function () {
		if ( ! nfo_sermons_podcast_enabled() ) {
			return;
		}
		add_feed( 'podcast', 'nfo_sermons_podcast_render' );
		add_rewrite_tag( '%nfo_podcast_church%', '([^/]+)' );
		add_rewrite_rule( '^feed/podcast-church/([^/]+)/?$', 'index.php?feed=podcast&nfo_podcast_church=$matches[1]', 'top' );

		if ( get_option( 'nfo_sermons_podcast_rules' ) !== NFO_SERMONS_PODCAST_RULES ) {
			update_option( 'nfo_sermons_podcast_rules', NFO_SERMONS_PODCAST_RULES, true );
			update_option( 'nfo_sermons_flush_rewrites', '1', true ); // Flushed later in this request (init 999).
		}
	},
	20
);

function nfo_sermons_podcast_url( $church = null ) {
	if ( $church instanceof WP_Term ) {
		return home_url( user_trailingslashit( 'feed/podcast-church/' . $church->slug ) );
	}
	return home_url( user_trailingslashit( 'feed/podcast' ) );
}

/*
 * Sent early, at template_redirect priority 1: a "coming soon" or
 * maintenance mode (Elementor's, for one) would otherwise replace the feed
 * with its holding page, which podcast apps can't read. The feed only lists
 * published sermons, so it is safe to serve while the site is hidden.
 * Opt out: add_filter( 'nfo_sermons_podcast_bypass_maintenance', '__return_false' ).
 */
add_action(
	'template_redirect',
	static function () {
		if ( is_feed( 'podcast' ) && nfo_sermons_podcast_enabled() && apply_filters( 'nfo_sermons_podcast_bypass_maintenance', true ) ) {
			nfo_sermons_podcast_render();
			exit;
		}
	},
	1
);

/**
 * WordPress sends application/octet-stream for feed types it doesn't know,
 * which makes browsers download the feed. Browsers get text/xml so the
 * feed shows on screen; podcast apps get application/rss+xml.
 */
function nfo_sermons_podcast_content_type() {
	$accept = isset( $_SERVER['HTTP_ACCEPT'] ) ? (string) wp_unslash( $_SERVER['HTTP_ACCEPT'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared only.
	return false !== strpos( $accept, 'text/html' ) ? 'text/xml' : 'application/rss+xml';
}
add_filter(
	'feed_content_type',
	static function ( $type, $feed ) {
		return 'podcast' === $feed ? nfo_sermons_podcast_content_type() : $type;
	},
	10,
	2
);

/* ------------------------------------------------------------------------
 * Old feed address → new feed (switching from another system)
 * --------------------------------------------------------------------- */

/**
 * True when this request is for the old feed address in the settings: the
 * same path, and every query value the old address has.
 */
function nfo_sermons_podcast_is_old_address( $request_uri ) {
	$old = trim( (string) nfo_sermons_setting( 'podcast_old_url' ) );
	if ( '' === $old ) {
		return false;
	}
	$old_parts = wp_parse_url( $old );
	$req_parts = wp_parse_url( $request_uri );
	$old_path  = untrailingslashit( strtolower( $old_parts['path'] ?? '' ) );
	$req_path  = untrailingslashit( strtolower( $req_parts['path'] ?? '' ) );
	if ( '' === $old_path || $old_path !== $req_path ) {
		return false;
	}
	parse_str( html_entity_decode( $old_parts['query'] ?? '' ), $want );
	parse_str( $req_parts['query'] ?? '', $have );
	foreach ( $want as $key => $value ) {
		if ( ! isset( $have[ $key ] ) || (string) $have[ $key ] !== (string) $value ) {
			return false;
		}
	}
	return true;
}

add_action(
	'parse_request',
	static function () {
		if ( ! nfo_sermons_podcast_enabled() || empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		if ( nfo_sermons_podcast_is_old_address( wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared only.
			wp_redirect( nfo_sermons_podcast_url(), 301, 'NFO Sermons' ); // phpcs:ignore WordPress.Security.SafeRedirect -- our own feed.
			exit;
		}
	},
	0
);

/* ------------------------------------------------------------------------
 * Channel settings: the church's own (term meta) over the site's
 * --------------------------------------------------------------------- */

/**
 * @return array{title:string,description:string,author:string,email:string,artwork:string,category:string,subcategory:string,language:string,link:string}
 */
function nfo_sermons_podcast_channel( $church = null ) {
	$site_title = (string) nfo_sermons_setting( 'podcast_title' );
	$channel    = array(
		'title'       => '' !== $site_title ? $site_title : html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ),
		'description' => (string) nfo_sermons_setting( 'podcast_description' ),
		'author'      => (string) nfo_sermons_setting( 'podcast_author' ),
		'email'       => (string) nfo_sermons_setting( 'podcast_email' ),
		'artwork'     => (int) nfo_sermons_setting( 'podcast_artwork' ),
		'category'    => 'Religion & Spirituality',
		'subcategory' => (string) nfo_sermons_setting( 'podcast_subcategory' ),
		'language'    => (string) nfo_sermons_setting( 'podcast_language' ),
		'link'        => (string) get_post_type_archive_link( NFO_SERMON_POST_TYPE ),
	);

	if ( $church instanceof WP_Term ) {
		$title = (string) get_term_meta( $church->term_id, 'nfo_podcast_title', true );
		$desc  = (string) get_term_meta( $church->term_id, 'nfo_podcast_description', true );
		$art   = (int) get_term_meta( $church->term_id, 'nfo_podcast_artwork', true );
		foreach ( array( 'author', 'email', 'language' ) as $field ) {
			$own = trim( (string) get_term_meta( $church->term_id, 'nfo_podcast_' . $field, true ) );
			if ( '' !== $own ) {
				$channel[ $field ] = $own;
			}
		}
		$channel['title']       = '' !== $title ? $title : $channel['title'] . ' – ' . html_entity_decode( $church->name, ENT_QUOTES, 'UTF-8' );
		$channel['description'] = '' !== $desc ? $desc : $channel['description'];
		$channel['artwork']     = $art ? $art : $channel['artwork'];
		$link                   = get_term_link( $church );
		$channel['link']        = is_wp_error( $link ) ? $channel['link'] : $link;
	}

	if ( '' === $channel['description'] ) {
		$channel['description'] = $channel['title'];
	}
	if ( '' === $channel['author'] ) {
		$channel['author'] = html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );
	}
	$channel['artwork'] = $channel['artwork'] ? (string) wp_get_attachment_image_url( $channel['artwork'], 'full' ) : '';

	return apply_filters( 'nfo_sermons_podcast_channel', $channel, $church );
}

/* ------------------------------------------------------------------------
 * Episodes
 * --------------------------------------------------------------------- */

/**
 * The fixed episode ID for a sermon.
 */
function nfo_sermons_podcast_guid( WP_Post $post ) {
	$kept = (string) get_post_meta( $post->ID, 'nfo_podcast_guid', true );
	if ( '' === $kept ) {
		// Made once and stored, so it never changes: not the web address
		// (slugs change) and not WordPress's own GUID (it holds the domain,
		// which changes when a dev site goes live or moves to https).
		$kept = 'urn:uuid:' . wp_generate_uuid4();
		update_post_meta( $post->ID, 'nfo_podcast_guid', $kept );
	}
	return $kept;
}

/**
 * MIME type from the file's extension; most sermons are MP3.
 */
function nfo_sermons_podcast_mime( $url ) {
	$type = wp_check_filetype( (string) wp_parse_url( $url, PHP_URL_PATH ) );
	return ( $type['type'] && 0 === strpos( $type['type'], 'audio/' ) ) ? $type['type'] : 'audio/mpeg';
}

/**
 * Sermon IDs for a feed, newest first.
 *
 * @return int[]
 */
function nfo_sermons_podcast_post_ids( $church = null ) {
	$limit = (int) nfo_sermons_setting( 'podcast_limit' );
	$args  = array(
		'post_type'        => NFO_SERMON_POST_TYPE,
		'post_status'      => 'publish',
		'posts_per_page'   => $limit > 0 ? $limit : -1,
		'orderby'          => 'date',
		'order'            => 'DESC',
		'fields'           => 'ids',
		'no_found_rows'    => true,
		'suppress_filters' => true,
		'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery
			'relation' => 'AND',
			array(
				'relation' => 'OR',
				array( 'key' => 'nfo_sermon_exclude_podcast', 'compare' => 'NOT EXISTS' ),
				array( 'key' => 'nfo_sermon_exclude_podcast', 'value' => '1', 'compare' => '!=' ),
			),
			array(
				'relation' => 'OR',
				array( 'key' => 'nfo_sermon_audio_id', 'value' => array( '', '0' ), 'compare' => 'NOT IN' ),
				array( 'key' => 'nfo_sermon_audiourl', 'value' => '', 'compare' => '!=' ),
			),
		),
	);
	if ( $church instanceof WP_Term ) {
		$args['tax_query'] = array( array( 'taxonomy' => 'nfo_church', 'terms' => (int) $church->term_id, 'include_children' => false ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
	}
	return array_map( 'intval', get_posts( apply_filters( 'nfo_sermons_podcast_query_args', $args, $church ) ) );
}

/**
 * One episode's values, or null when it has no first audio.
 */
function nfo_sermons_podcast_item( $post_id ) {
	$post = get_post( $post_id );
	$url  = $post ? nfo_sermons_audio_url( $post_id, 'audio' ) : '';
	if ( ! $post || '' === $url ) {
		return null;
	}
	$speakers = get_the_terms( $post_id, 'nfo_speaker' );
	$speakers = ( $speakers && ! is_wp_error( $speakers ) ) ? wp_list_pluck( $speakers, 'name' ) : array();
	$speakers = array_map( static fn( $n ) => html_entity_decode( $n, ENT_QUOTES, 'UTF-8' ), $speakers );
	$passage  = trim( implode( '; ', array_filter( array( (string) get_post_meta( $post_id, 'nfo_sermon_passage', true ), (string) get_post_meta( $post_id, 'nfo_sermon_passage_alt', true ) ) ) ) );
	$series   = get_the_terms( $post_id, 'series' );
	$series   = ( $series && ! is_wp_error( $series ) ) ? html_entity_decode( $series[0]->name, ENT_QUOTES, 'UTF-8' ) : '';
	$summary  = implode( ' – ', array_filter( array( implode( ', ', $speakers ), $passage, $series ) ) );
	$excerpt  = trim( (string) $post->post_excerpt );
	$title    = html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );

	return apply_filters(
		'nfo_sermons_podcast_item',
		array(
			'title'       => $title,
			'link'        => get_permalink( $post ),
			'guid'        => nfo_sermons_podcast_guid( $post ),
			'date'        => get_post_time( 'r', true, $post ),
			'description' => '' !== $excerpt ? $excerpt : ( '' !== $summary ? $summary : $title ),
			'subtitle'    => $summary,
			'author'      => implode( ', ', $speakers ),
			'url'         => $url,
			'bytes'       => (int) get_post_meta( $post_id, 'nfo_sermon_audio_bytes', true ),
			'type'        => nfo_sermons_podcast_mime( $url ),
			'duration'    => (int) get_post_meta( $post_id, 'nfo_sermon_audio_duration', true ),
			'transcript'  => nfo_sermons_transcript_url( $post_id ),
			'transcript_type' => nfo_sermons_transcript_type( $post_id ),
		),
		$post
	);
}

/* ------------------------------------------------------------------------
 * The feed
 * --------------------------------------------------------------------- */

function nfo_sermons_podcast_xml_text( $text ) {
	return htmlspecialchars( wp_strip_all_tags( (string) $text ), ENT_XML1 | ENT_QUOTES, 'UTF-8' );
}

function nfo_sermons_podcast_xml_url( $url ) {
	return htmlspecialchars( esc_url_raw( (string) $url ), ENT_XML1 | ENT_QUOTES, 'UTF-8' );
}

/**
 * The whole feed XML.
 */
function nfo_sermons_podcast_build( $church = null ) {
	$c   = nfo_sermons_podcast_channel( $church );
	$x   = 'nfo_sermons_podcast_xml_text';
	$u   = 'nfo_sermons_podcast_xml_url';
	$out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
	$out .= '<rss version="2.0" xmlns:itunes="http://www.itunes.com/dtds/podcast-1.0.dtd" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:podcast="https://podcastindex.org/namespace/1.0">' . "\n<channel>\n";
	$out .= '<title>' . $x( $c['title'] ) . "</title>\n";
	$out .= '<link>' . $u( $c['link'] ) . "</link>\n";
	$out .= '<atom:link href="' . $u( nfo_sermons_podcast_url( $church ) ) . '" rel="self" type="application/rss+xml"/>' . "\n";
	$out .= '<description>' . $x( $c['description'] ) . "</description>\n";
	$out .= '<language>' . $x( $c['language'] ) . "</language>\n";
	$out .= '<itunes:author>' . $x( $c['author'] ) . "</itunes:author>\n";
	$out .= '<itunes:summary>' . $x( $c['description'] ) . "</itunes:summary>\n";
	$out .= "<itunes:type>episodic</itunes:type>\n<itunes:explicit>false</itunes:explicit>\n";
	$out .= '<itunes:category text="' . $x( $c['category'] ) . '">' . ( '' !== $c['subcategory'] ? '<itunes:category text="' . $x( $c['subcategory'] ) . '"/>' : '' ) . "</itunes:category>\n";
	if ( '' !== $c['email'] ) {
		$out .= '<itunes:owner><itunes:name>' . $x( $c['author'] ) . '</itunes:name><itunes:email>' . $x( $c['email'] ) . "</itunes:email></itunes:owner>\n";
	}
	if ( '' !== $c['artwork'] ) {
		$out .= '<itunes:image href="' . $u( $c['artwork'] ) . '"/>' . "\n";
		$out .= '<image><url>' . $u( $c['artwork'] ) . '</url><title>' . $x( $c['title'] ) . '</title><link>' . $u( $c['link'] ) . "</link></image>\n";
	}

	foreach ( nfo_sermons_podcast_post_ids( $church ) as $post_id ) {
		$i = nfo_sermons_podcast_item( $post_id );
		if ( ! $i ) {
			continue;
		}
		$out .= "<item>\n";
		$out .= '<title>' . $x( $i['title'] ) . "</title>\n";
		$out .= '<link>' . $u( $i['link'] ) . "</link>\n";
		$out .= '<guid isPermaLink="false">' . $x( $i['guid'] ) . "</guid>\n";
		$out .= '<pubDate>' . $x( $i['date'] ) . "</pubDate>\n";
		$out .= '<description>' . $x( $i['description'] ) . "</description>\n";
		$out .= '<content:encoded><![CDATA[' . str_replace( ']]>', ']]]]><![CDATA[>', wpautop( esc_html( $i['description'] ) ) ) . "]]></content:encoded>\n";
		$out .= '<enclosure url="' . $u( $i['url'] ) . '" length="' . (int) $i['bytes'] . '" type="' . $x( $i['type'] ) . '"/>' . "\n";
		if ( '' !== $i['author'] ) {
			$out .= '<itunes:author>' . $x( $i['author'] ) . "</itunes:author>\n";
		}
		if ( '' !== $i['subtitle'] ) {
			$out .= '<itunes:subtitle>' . $x( $i['subtitle'] ) . "</itunes:subtitle>\n";
		}
		if ( $i['duration'] > 0 ) {
			$out .= '<itunes:duration>' . (int) $i['duration'] . "</itunes:duration>\n";
		}
		if ( ! empty( $i['transcript'] ) ) {
			// Apple Podcasts and Podcasting 2.0 apps read this; a VTT is marked as captions.
			$out .= '<podcast:transcript url="' . $u( $i['transcript'] ) . '" type="' . $x( $i['transcript_type'] ) . '" language="' . $x( $c['language'] ) . '"' . ( 'text/vtt' === $i['transcript_type'] ? ' rel="captions"' : '' ) . "/>\n";
		}
		$out .= "<itunes:episodeType>full</itunes:episodeType>\n<itunes:explicit>false</itunes:explicit>\n";
		$out .= "</item>\n";
	}

	return $out . "</channel>\n</rss>\n";
}

/**
 * Cache key: changes whenever sermons, their terms, the settings or the
 * church's podcast fields change.
 */
function nfo_sermons_podcast_cache_key( $church = null ) {
	$parts = array( get_option( 'nfo_sermons_filter_version', '' ), wp_json_encode( get_option( NFO_SERMONS_OPTION ) ), NFO_SERMONS_VERSION );
	if ( $church instanceof WP_Term ) {
		$parts[] = $church->term_id . wp_json_encode( get_term_meta( $church->term_id ) );
	}
	return 'nfo_podcast_' . md5( implode( '|', $parts ) );
}

function nfo_sermons_podcast_render() {
	$church = null;
	$slug   = (string) get_query_var( 'nfo_podcast_church' );
	if ( '' !== $slug ) {
		$church = taxonomy_exists( 'nfo_church' ) ? get_term_by( 'slug', sanitize_title( $slug ), 'nfo_church' ) : false;
		if ( ! $church ) {
			status_header( 404 );
			nocache_headers();
			exit;
		}
	}

	$key = nfo_sermons_podcast_cache_key( $church );
	$xml = get_transient( $key );
	if ( ! is_string( $xml ) ) {
		$xml = nfo_sermons_podcast_build( $church );
		set_transient( $key, $xml, (int) apply_filters( 'nfo_sermons_podcast_cache_ttl', HOUR_IN_SECONDS ) );
	}

	// Podcast apps poll often: let them skip the download when nothing changed.
	$etag = '"' . md5( $xml ) . '"';
	header( 'Content-Type: ' . nfo_sermons_podcast_content_type() . '; charset=UTF-8' );
	header( 'ETag: ' . $etag );
	header( 'Vary: Accept' );
	// The feed has its own cache (above), cleared when sermons change; a page
	// cache (LiteSpeed and others) would keep serving an old copy.
	header( 'Cache-Control: no-cache' );
	header( 'X-LiteSpeed-Cache-Control: no-cache' );
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	header( 'X-Robots-Tag: noindex, follow' );
	if ( isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) && trim( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) === $etag ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared only.
		status_header( 304 );
		exit;
	}
	echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts above.
}

/* ------------------------------------------------------------------------
 * Feed links in the page head, so browsers and apps can find them
 * --------------------------------------------------------------------- */

add_action(
	'wp_head',
	static function () {
		if ( ! nfo_sermons_podcast_enabled() || ! ( is_post_type_archive( NFO_SERMON_POST_TYPE ) || is_singular( NFO_SERMON_POST_TYPE ) || is_tax( 'nfo_church' ) ) ) {
			return;
		}
		$church = is_tax( 'nfo_church' ) ? get_queried_object() : null;
		$c      = nfo_sermons_podcast_channel( $church );
		printf( '<link rel="alternate" type="application/rss+xml" title="%s" href="%s">' . "\n", esc_attr( $c['title'] ), esc_url( nfo_sermons_podcast_url( $church ) ) );
	}
);

/* ------------------------------------------------------------------------
 * Settings → Podcast: each church's feed, editable in the same place.
 * The values are the church's term meta, the same fields as on the
 * church's own edit screen, so either place can be used.
 * --------------------------------------------------------------------- */

/**
 * Per-church podcast fields: meta key => [ label, type, help ].
 */
function nfo_sermons_podcast_church_fields() {
	return array(
		'nfo_podcast_title'       => array( __( 'Title', 'nfo-sermons' ), 'text', __( 'Blank: the podcast title above plus the church name.', 'nfo-sermons' ) ),
		'nfo_podcast_description' => array( __( 'Description', 'nfo-sermons' ), 'textarea', __( 'Blank: the description above.', 'nfo-sermons' ) ),
		'nfo_podcast_artwork'     => array( __( 'Artwork', 'nfo-sermons' ), 'image', __( 'Square, 1400–3000px. Blank: the artwork above.', 'nfo-sermons' ) ),
		'nfo_podcast_author'      => array( __( 'Author', 'nfo-sermons' ), 'text', __( 'Blank: the author above.', 'nfo-sermons' ) ),
		'nfo_podcast_email'       => array( __( 'Contact email', 'nfo-sermons' ), 'email', __( 'Blank: the email above.', 'nfo-sermons' ) ),
		'nfo_podcast_language'    => array( __( 'Language', 'nfo-sermons' ), 'text', __( 'Blank: the language above.', 'nfo-sermons' ) ),
	);
}

function nfo_sermons_podcast_church_settings() {
	if ( ! taxonomy_exists( 'nfo_church' ) || '1' !== nfo_sermons_setting( 'multi_church' ) ) {
		return;
	}
	$churches = get_terms( array( 'taxonomy' => 'nfo_church', 'hide_empty' => false ) );
	if ( is_wp_error( $churches ) || ! $churches ) {
		return;
	}
	echo '<h3>' . esc_html__( 'Church feeds', 'nfo-sermons' ) . '</h3>';
	echo '<p>' . esc_html__( 'Each church has its own feed. Anything left blank uses the podcast settings above. These are the same fields as on each church\'s edit screen.', 'nfo-sermons' ) . '</p>';
	echo '<input type="hidden" name="nfo_church_podcast_present" value="1">';
	foreach ( $churches as $church ) {
		$name = html_entity_decode( $church->name, ENT_QUOTES, 'UTF-8' );
		$url  = nfo_sermons_podcast_url( $church );
		echo '<details class="nfo-church-podcast"><summary><strong>' . esc_html( $name ) . '</strong> — <code>' . esc_html( $url ) . '</code></summary>';
		echo '<table class="form-table" role="presentation">';
		foreach ( nfo_sermons_podcast_church_fields() as $key => $def ) {
			list( $label, $type, $help ) = $def;
			$value = (string) get_term_meta( $church->term_id, $key, true );
			$id    = 'nfo-church-' . $church->term_id . '-' . $key;
			$field = sprintf( 'nfo_church_podcast[%d][%s]', $church->term_id, $key );
			echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
			if ( 'textarea' === $type ) {
				echo '<textarea class="large-text" rows="3" id="' . esc_attr( $id ) . '" name="' . esc_attr( $field ) . '">' . esc_textarea( $value ) . '</textarea>';
			} elseif ( 'image' === $type ) {
				echo '<div class="nfo-image-field"><input type="hidden" id="' . esc_attr( $id ) . '" name="' . esc_attr( $field ) . '" value="' . esc_attr( $value ) . '">';
				echo '<div class="nfo-image-preview">' . ( $value ? wp_get_attachment_image( (int) $value, 'thumbnail' ) : '' ) . '</div>';
				echo '<button type="button" class="button nfo-image-choose">' . esc_html__( 'Choose image', 'nfo-sermons' ) . '</button> ';
				echo '<button type="button" class="button-link nfo-image-remove">' . esc_html__( 'Remove', 'nfo-sermons' ) . '</button></div>';
			} else {
				echo '<input type="' . ( 'email' === $type ? 'email' : 'text' ) . '" class="regular-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $field ) . '" value="' . esc_attr( $value ) . '">';
			}
			echo '<p class="description">' . esc_html( $help ) . '</p></td></tr>';
		}
		echo '</table>';
		$edit = get_edit_term_link( $church->term_id, 'nfo_church' );
		if ( $edit ) {
			echo '<p><a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit this church', 'nfo-sermons' ) . '</a></p>';
		}
		echo '</details>';
	}
	echo '<style>.nfo-church-podcast{margin:0 0 8px;padding:8px 12px;background:#fff;border:1px solid #dcdcde;border-radius:4px}.nfo-church-podcast summary{cursor:pointer}.nfo-church-podcast .form-table{margin-top:4px}</style>';
}

/**
 * Save the church feed fields when the settings page is saved. Runs before
 * options.php saves the settings themselves, with the same nonce check.
 */
add_action(
	'admin_init',
	static function () {
		if ( empty( $_POST['nfo_church_podcast_present'] ) || 'nfo_sermons' !== sanitize_key( wp_unslash( $_POST['option_page'] ?? '' ) ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) || ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'nfo_sermons-options' ) ) {
			return;
		}
		$input  = isset( $_POST['nfo_church_podcast'] ) ? (array) wp_unslash( $_POST['nfo_church_podcast'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitised per field below.
		$fields = nfo_sermons_podcast_church_fields();
		foreach ( $input as $term_id => $values ) {
			$term_id = (int) $term_id;
			if ( ! $term_id || ! get_term( $term_id, 'nfo_church' ) ) {
				continue;
			}
			foreach ( $fields as $key => $def ) {
				if ( ! isset( $values[ $key ] ) ) {
					continue;
				}
				$raw = (string) $values[ $key ];
				switch ( $def[1] ) {
					case 'textarea':
						$value = sanitize_textarea_field( $raw );
						break;
					case 'image':
						$value = ctype_digit( $raw ) ? $raw : '';
						break;
					case 'email':
						$value = sanitize_email( $raw );
						break;
					default:
						$value = sanitize_text_field( $raw );
				}
				update_term_meta( $term_id, $key, $value );
				update_term_meta( $term_id, '_' . $key, nfo_sermons_acf_key( $key ) );
			}
		}
	},
	1
);
