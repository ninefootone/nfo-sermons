<?php
/**
 * Tidy file names for sermon files, so a download lands in someone's
 * Downloads folder as e.g. 2025-12-14-northside-evening-isaiah-9-1-7.mp3.
 *
 * A file is renamed once, the first time its sermon is saved as published
 * (or scheduled / private) with a date and title, and never again: after
 * that its address may be in podcast apps, stats and people's bookmarks.
 * Files already on R2 are never renamed here (wp nfo-sermons
 * tidy-file-names --include-sent does that deliberately).
 *
 * Attachment meta: nfo_file_tidied ('1'), nfo_original_file (the name it
 * had before, which wp nfo-sermons podcast-ids still matches on).
 */

defined( 'ABSPATH' ) || exit;

/** Sermon meta keys holding attachment IDs, with the suffix each file gets. */
function nfo_sermons_file_slots( $post_id ) {
	$slots = array( 'nfo_sermon_audio_id' => '' );
	for ( $i = 2; $i <= 4; $i++ ) {
		$label = trim( (string) get_post_meta( $post_id, "nfo_sermon_audio_{$i}_label", true ) );
		$slots[ "nfo_sermon_audio_{$i}_id" ] = '' !== $label ? $label : 'audio-' . $i;
	}
	for ( $i = 1; $i <= 4; $i++ ) {
		$slots[ "nfo_sermon_download_{$i}_id" ] = function_exists( 'nfo_sermons_download_label' ) ? nfo_sermons_download_label( $post_id, $i ) : 'download-' . $i;
	}
	$slots['nfo_sermon_transcript_id'] = 'transcript';
	return $slots;
}

/**
 * The tidy name, without extension: date, church (only when the sermon has
 * exactly one), service, title, then the slot's suffix. '' if there's no date or title.
 */
function nfo_sermons_tidy_file_name( $post_id, $suffix = '' ) {
	$ymd   = (string) get_post_meta( $post_id, 'nfo_sermon_date', true );
	$title = (string) get_the_title( $post_id );
	if ( ! preg_match( '/^(\d{4})(\d{2})(\d{2})$/', $ymd, $d ) || '' === trim( $title ) ) {
		return '';
	}
	$parts = array( "{$d[1]}-{$d[2]}-{$d[3]}" );

	if ( taxonomy_exists( 'nfo_church' ) && '1' === nfo_sermons_setting( 'multi_church' ) ) {
		$churches = wp_get_post_terms( $post_id, 'nfo_church', array( 'fields' => 'slugs' ) );
		if ( ! is_wp_error( $churches ) && 1 === count( $churches ) ) {
			$parts[] = $churches[0];
		}
	}

	// The service tells apart two talks on one day (2025-12-28-northside-evening-psalm-136).
	// "Morning Service" → morning.
	if ( taxonomy_exists( 'nfo_service' ) && '1' === nfo_sermons_setting( 'service_enabled' ) ) {
		$services = wp_get_post_terms( $post_id, 'nfo_service', array( 'fields' => 'slugs' ) );
		if ( ! is_wp_error( $services ) && $services ) {
			$parts[] = preg_replace( '/-service$/', '', $services[0] );
		}
	}

	// "Isaiah 9:1-7" → isaiah-9-1-7 (sanitize_title would drop the colon and join 9 and 1).
	$title = html_entity_decode( $title, ENT_QUOTES, 'UTF-8' );
	$title = sanitize_title( str_replace( array( ':', '.', '/', '&' ), array( '-', '-', '-', ' and ' ), $title ) );
	$parts[] = rtrim( substr( $title, 0, 60 ), '-' );

	if ( '' !== $suffix ) {
		$parts[] = sanitize_title( $suffix );
	}
	$name = implode( '-', array_filter( $parts ) );
	return (string) apply_filters( 'nfo_sermons_file_name', $name, $post_id, $suffix );
}

/**
 * Rename one attachment's file to $base (+ its extension).
 * $force: also rename a file already renamed or already on R2 (the R2 copy
 * is then sent again under the new name; the old object stays in the bucket).
 * Returns the new file name, '' if nothing changed, or WP_Error.
 */
function nfo_sermons_rename_attachment( $attachment_id, $base, $force = false ) {
	if ( '' === $base ) {
		return '';
	}
	if ( ! $force && '1' === get_post_meta( $attachment_id, 'nfo_file_tidied', true ) ) {
		return '';
	}
	$status = get_post_meta( $attachment_id, 'nfo_r2_status', true );
	if ( '1' === get_post_meta( $attachment_id, 'nfo_r2_local_removed', true ) || ( 'done' === $status && ! $force ) ) {
		return '';
	}
	$file = get_attached_file( $attachment_id );
	if ( ! $file || ! file_exists( $file ) ) {
		return '';
	}

	$dir  = dirname( $file );
	$ext  = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
	$old  = wp_basename( $file );
	$want = $base . ( '' !== $ext ? '.' . $ext : '' );
	if ( $old === $want ) {
		update_post_meta( $attachment_id, 'nfo_file_tidied', '1' );
		return '';
	}
	$new  = wp_unique_filename( $dir, $want );
	$path = trailingslashit( $dir ) . $new;
	if ( ! @rename( $file, $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		/* translators: %s: file name */
		return new WP_Error( 'nfo_rename', sprintf( __( 'Could not rename %s.', 'nfo-sermons' ), $old ) );
	}
	update_attached_file( $attachment_id, $path );
	$meta = wp_get_attachment_metadata( $attachment_id );
	if ( is_array( $meta ) && ! empty( $meta['file'] ) ) {
		$meta['file'] = _wp_relative_upload_path( $path );
		wp_update_attachment_metadata( $attachment_id, $meta );
	}
	if ( '' === (string) get_post_meta( $attachment_id, 'nfo_original_file', true ) ) {
		update_post_meta( $attachment_id, 'nfo_original_file', $old );
	}
	update_post_meta( $attachment_id, 'nfo_file_tidied', '1' );

	if ( $status ) {
		// Send it again under the new name.
		foreach ( array( 'nfo_r2_status', 'nfo_r2_key', 'nfo_r2_bytes', 'nfo_r2_attempts', 'nfo_r2_next', 'nfo_r2_error' ) as $key ) {
			delete_post_meta( $attachment_id, $key );
		}
	}
	do_action( 'nfo_sermons_file_renamed', $attachment_id, $old, $new );
	return $new;
}

/** Rename one sermon's files. Returns [ attachment ID => new name or WP_Error ]. */
function nfo_sermons_tidy_post_files( $post_id, $force = false ) {
	$done = array();
	foreach ( nfo_sermons_file_slots( $post_id ) as $key => $suffix ) {
		$attachment_id = (int) get_post_meta( $post_id, $key, true );
		if ( $attachment_id <= 0 || 'attachment' !== get_post_type( $attachment_id ) || isset( $done[ $attachment_id ] ) ) {
			continue;
		}
		$done[ $attachment_id ] = nfo_sermons_rename_attachment( $attachment_id, nfo_sermons_tidy_file_name( $post_id, $suffix ), $force );
	}
	return array_filter( $done );
}

/** On save: rename new files once the sermon is published, scheduled or private. */
function nfo_sermons_tidy_on_save( $post_id, $post ) {
	if ( NFO_SERMON_POST_TYPE !== $post->post_type || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}
	if ( '1' !== nfo_sermons_setting( 'tidy_file_names' ) || ! in_array( $post->post_status, array( 'publish', 'future', 'private' ), true ) ) {
		return;
	}
	nfo_sermons_tidy_post_files( $post_id );
}
// After the date is saved (20), before stats paths and the R2 queue (25).
add_action( 'save_post', 'nfo_sermons_tidy_on_save', 22, 2 );
