<?php
/**
 * Sermon transcripts.
 *
 * A transcript is a file in the media library: a WebVTT file (.vtt, timed,
 * preferred) or plain text (.txt). The sermon only keeps its attachment ID
 * (nfo_sermon_transcript_id) or a URL (nfo_sermon_transcript_url), so the
 * sermon's own meta stays small: WordPress loads every meta row of a post
 * when any one is read, and the podcast feed reads every sermon.
 *
 * The plain text is worked out from the file when the sermon is saved and
 * kept as the attachment's post_content (its "Description" in the media
 * library), so the site can show it without fetching the file again. A hash
 * of the file (attachment meta nfo_transcript_hash) means it is only worked
 * out again when the file changes.
 *
 * Transcript files are not sent to R2: they are small, and the site reads
 * them itself.
 */

defined( 'ABSPATH' ) || exit;

const NFO_SERMONS_TRANSCRIPT_MAX_BYTES = 5242880; // 5 MB: far more than any sermon needs.

/**
 * The transcript attachment ID of a sermon (0 if none).
 */
function nfo_sermons_transcript_id( $post_id ) {
	$id = (int) get_post_meta( $post_id, 'nfo_sermon_transcript_id', true );
	return ( $id > 0 && 'attachment' === get_post_type( $id ) ) ? $id : 0;
}

/**
 * The transcript file's address ('' if none): the uploaded file, else the URL field.
 */
function nfo_sermons_transcript_url( $post_id ) {
	$id = nfo_sermons_transcript_id( $post_id );
	if ( $id ) {
		return (string) wp_get_attachment_url( $id );
	}
	return (string) get_post_meta( $post_id, 'nfo_sermon_transcript_url', true );
}

/**
 * The transcript's MIME type for the podcast feed: text/vtt, text/plain, or
 * '' if there's no transcript.
 */
function nfo_sermons_transcript_type( $post_id ) {
	$url = nfo_sermons_transcript_url( $post_id );
	if ( '' === $url ) {
		return '';
	}
	$ext = strtolower( pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
	return 'vtt' === $ext ? 'text/vtt' : 'text/plain';
}

/**
 * The transcript as plain text ('' if none, or not worked out yet).
 * Paragraphs are separated by a blank line.
 */
function nfo_sermons_transcript_text( $post_id ) {
	$id = nfo_sermons_transcript_id( $post_id );
	return $id ? (string) get_post_field( 'post_content', $id, 'raw' ) : '';
}

/**
 * Read a transcript attachment's file: the local copy, else its address.
 * Returns '' if it can't be read.
 */
function nfo_sermons_transcript_read_file( $attachment_id ) {
	$file = get_attached_file( $attachment_id );
	if ( $file && is_readable( $file ) ) {
		if ( filesize( $file ) > NFO_SERMONS_TRANSCRIPT_MAX_BYTES ) {
			return '';
		}
		return (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	$url = wp_get_attachment_url( $attachment_id );
	if ( ! $url ) {
		return '';
	}
	$response = wp_safe_remote_get(
		$url,
		array(
			'timeout'             => 15,
			'limit_response_size' => NFO_SERMONS_TRANSCRIPT_MAX_BYTES,
		)
	);
	if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
		return '';
	}
	return (string) wp_remote_retrieve_body( $response );
}

/**
 * Turn a WebVTT file into plain text paragraphs.
 *
 * Drops the header, NOTE / STYLE / REGION blocks, cue numbers, timings and
 * tags (<v Speaker>, <c>, <00:01:02.000>), and lines repeated from the cue
 * before (some caption tools roll text up). Machine transcripts have no
 * paragraphs, so a new one starts at a pause of 2 seconds or more after a
 * sentence ends, or at the first sentence end once a paragraph is long.
 */
function nfo_sermons_vtt_to_text( $vtt ) {
	$vtt    = str_replace( array( "\r\n", "\r" ), "\n", preg_replace( '/^\xEF\xBB\xBF/', '', (string) $vtt ) );
	$blocks = preg_split( "/\n{2,}/", trim( $vtt ) );

	$paragraphs = array();
	$current    = '';
	$last_end   = null;
	$last_line  = '';

	foreach ( $blocks as $block ) {
		$lines = explode( "\n", trim( $block ) );
		$timing_at = null;
		foreach ( $lines as $i => $line ) {
			if ( false !== strpos( $line, '-->' ) ) {
				$timing_at = $i;
				break;
			}
		}
		if ( null === $timing_at ) {
			continue; // Header, NOTE, STYLE, REGION or junk.
		}

		$times = array();
		preg_match_all( '/(?:(\d+):)?(\d{1,2}):(\d{2})[.,](\d{1,3})/', $lines[ $timing_at ], $times, PREG_SET_ORDER );
		$seconds = array();
		foreach ( $times as $t ) {
			$seconds[] = (int) $t[1] * 3600 + (int) $t[2] * 60 + (int) $t[3] + (int) str_pad( $t[4], 3, '0' ) / 1000;
		}
		$start = $seconds[0] ?? null;
		$end   = $seconds[1] ?? $start;

		$text = array();
		foreach ( array_slice( $lines, $timing_at + 1 ) as $line ) {
			$line = trim( html_entity_decode( wp_strip_all_tags( preg_replace( '/<[^>]*>/', ' ', $line ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			$line = preg_replace( '/\s+/u', ' ', $line );
			if ( '' === $line || $line === $last_line ) {
				continue;
			}
			$text[]    = $line;
			$last_line = $line;
		}
		$text = implode( ' ', $text );
		if ( '' === $text ) {
			continue;
		}

		$sentence_end = (bool) preg_match( '/[.!?]["\'”’)]*$/u', $current );
		$pause        = ( null !== $start && null !== $last_end ) ? $start - $last_end : 0;
		if ( '' !== $current && $sentence_end && ( $pause >= 2 || strlen( $current ) >= 700 ) ) {
			$paragraphs[] = $current;
			$current      = '';
		}
		$current  = '' === $current ? $text : $current . ' ' . $text;
		$last_end = $end;
	}
	if ( '' !== $current ) {
		$paragraphs[] = $current;
	}
	return implode( "\n\n", $paragraphs );
}

/**
 * Tidy a plain text transcript: one blank line between paragraphs.
 */
function nfo_sermons_plain_transcript( $text ) {
	$text = str_replace( array( "\r\n", "\r" ), "\n", preg_replace( '/^\xEF\xBB\xBF/', '', (string) $text ) );
	$text = wp_strip_all_tags( $text );
	$text = preg_replace( "/[ \t]+/", ' ', $text );
	$text = preg_replace( "/ *\n */", "\n", $text );
	return trim( preg_replace( "/\n{3,}/", "\n\n", $text ) );
}

/**
 * Work out the plain text of a sermon's transcript file and keep it on the
 * attachment. Does nothing if the file is unchanged since last time.
 *
 * @param bool $force Work it out again even if the file is unchanged.
 * @return string 'updated', 'unchanged', 'none' (no transcript file) or 'unreadable'.
 */
function nfo_sermons_sync_transcript_text( $post_id, $force = false ) {
	$id = nfo_sermons_transcript_id( $post_id );
	if ( ! $id ) {
		return 'none';
	}

	// Already done and the local file is gone (e.g. moved elsewhere): keep the text.
	$file = get_attached_file( $id );
	$hash = (string) get_post_meta( $id, 'nfo_transcript_hash', true );
	if ( ! $force && '' !== $hash && ( ! $file || ! file_exists( $file ) ) ) {
		return 'unchanged';
	}

	$raw = nfo_sermons_transcript_read_file( $id );
	if ( '' === trim( $raw ) ) {
		return 'unreadable';
	}
	$new_hash = md5( $raw );
	if ( ! $force && $new_hash === $hash ) {
		return 'unchanged';
	}

	$is_vtt = 0 === strpos( ltrim( preg_replace( '/^\xEF\xBB\xBF/', '', $raw ) ), 'WEBVTT' );
	$text   = $is_vtt ? nfo_sermons_vtt_to_text( $raw ) : nfo_sermons_plain_transcript( $raw );

	// Straight to the table: wp_update_post() would run content filters and
	// attachment hooks that have nothing to do with this.
	global $wpdb;
	$wpdb->update( $wpdb->posts, array( 'post_content' => $text ), array( 'ID' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	clean_post_cache( $id );
	update_post_meta( $id, 'nfo_transcript_hash', $new_hash );

	return 'updated';
}

/**
 * Number of words in a sermon's transcript text (for the edit screen).
 */
function nfo_sermons_transcript_word_count( $post_id ) {
	$text = nfo_sermons_transcript_text( $post_id );
	return '' === $text ? 0 : count( preg_split( '/\s+/u', trim( $text ) ) );
}

/* ------------------------------------------------------------------------
 * Display
 * --------------------------------------------------------------------- */

/**
 * The transcript as HTML: a heading (optional), then paragraphs, folded in a
 * <details> by default because a sermon transcript runs to thousands of
 * words. '' if the sermon has no transcript text.
 *
 * @param array $args heading (string), collapsed (bool), summary (string),
 *                    download (bool: link to the file), download_text (string).
 */
function nfo_sermons_transcript_html( $post_id, array $args = array() ) {
	$text = nfo_sermons_transcript_text( $post_id );
	if ( '' === $text ) {
		return '';
	}
	$args = wp_parse_args(
		$args,
		array(
			'heading'       => '',
			'collapsed'     => true,
			'summary'       => __( 'Read the transcript', 'nfo-sermons' ),
			'download'      => false,
			'download_text' => __( 'Download transcript', 'nfo-sermons' ),
			'arrow'         => true,
		)
	);

	$body = '';
	foreach ( preg_split( "/\n{2,}/", $text ) as $para ) {
		$body .= '<p>' . nl2br( esc_html( trim( $para ) ) ) . '</p>';
	}
	if ( $args['download'] ) {
		$url = nfo_sermons_transcript_url( $post_id );
		if ( '' !== $url ) {
			$body .= '<p class="nfo-transcript-download"><a href="' . esc_url( $url ) . '" download>' . esc_html( $args['download_text'] ) . '</a></p>';
		}
	}

	$html = '<div class="nfo-transcript' . ( $args['arrow'] ? '' : ' nfo-transcript-no-arrow' ) . '">';
	if ( '' !== (string) $args['heading'] ) {
		$html .= '<h2 class="nfo-transcript-heading">' . esc_html( $args['heading'] ) . '</h2>';
	}
	if ( $args['collapsed'] ) {
		$html .= '<details class="nfo-transcript-details"><summary class="nfo-transcript-summary">' . esc_html( $args['summary'] ) . '</summary><div class="nfo-transcript-text">' . $body . '</div></details>';
	} else {
		$html .= '<div class="nfo-transcript-text">' . $body . '</div>';
	}
	return $html . '</div>';
}

/**
 * [nfo_sermon_transcript] – the current sermon's transcript (single page).
 *
 *   heading=""                        heading above it (default none)
 *   collapsed="yes|no"                fold it behind "Read the transcript" (default yes)
 *   summary="Read the transcript"     the fold's label
 *   download="no|yes"                 add a link to the file
 *   arrow="yes|no"                    the fold's arrow (size/colour: CSS vars
 *                                     --nfo-arrow-size, --nfo-arrow-colour, --nfo-arrow-order 1 = after)
 *   id=""                             sermon ID; default the current one
 */
function nfo_sermons_transcript_shortcode( $atts ) {
	$atts    = shortcode_atts(
		array(
			'heading'   => '',
			'collapsed' => 'yes',
			'summary'   => __( 'Read the transcript', 'nfo-sermons' ),
			'download'  => 'no',
			'arrow'     => 'yes',
			'id'        => 0,
		),
		$atts,
		'nfo_sermon_transcript'
	);
	$post_id = (int) $atts['id'] ?: get_the_ID();
	if ( ! $post_id || NFO_SERMON_POST_TYPE !== get_post_type( $post_id ) ) {
		return '';
	}
	if ( function_exists( 'nfo_sermons_enqueue_front' ) ) {
		nfo_sermons_enqueue_front();
	}
	return nfo_sermons_transcript_html(
		$post_id,
		array(
			'heading'   => (string) $atts['heading'],
			'collapsed' => 'no' !== strtolower( (string) $atts['collapsed'] ),
			'summary'   => (string) $atts['summary'],
			'download'  => 'yes' === strtolower( (string) $atts['download'] ),
			'arrow'     => 'no' !== strtolower( (string) $atts['arrow'] ),
		)
	);
}
add_shortcode( 'nfo_sermon_transcript', 'nfo_sermons_transcript_shortcode' );

/**
 * [nfo_transcript_note] – a short note on a card when the sermon has a
 * transcript; nothing when it hasn't.
 *
 *   text="Transcript available"
 *   link="no|yes"   link to the sermon page
 */
function nfo_sermons_transcript_note_shortcode( $atts ) {
	$atts    = shortcode_atts(
		array(
			'text' => __( 'Transcript available', 'nfo-sermons' ),
			'link' => 'no',
		),
		$atts,
		'nfo_transcript_note'
	);
	$post_id = get_the_ID();
	if ( ! $post_id || NFO_SERMON_POST_TYPE !== get_post_type( $post_id ) || ! nfo_sermons_has_transcript( $post_id ) ) {
		return '';
	}
	$text = esc_html( $atts['text'] );
	if ( 'yes' === strtolower( (string) $atts['link'] ) ) {
		$text = '<a href="' . esc_url( get_permalink( $post_id ) ) . '">' . $text . '</a>';
	}
	return '<span class="nfo-transcript-note">' . $text . '</span>';
}
add_shortcode( 'nfo_transcript_note', 'nfo_sermons_transcript_note_shortcode' );

/**
 * Has the sermon a transcript? Checks the IDs only, so it is cheap on archive cards.
 */
function nfo_sermons_has_transcript( $post_id ) {
	return (int) get_post_meta( $post_id, 'nfo_sermon_transcript_id', true ) > 0
		|| '' !== (string) get_post_meta( $post_id, 'nfo_sermon_transcript_url', true );
}
