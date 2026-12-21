<?php
/**
 * What happens when a sermon is saved, trashed or deleted.
 *
 * - Every registered field gets a meta row ("" if empty), with ACF's
 *   "_{key}" reference, so Elementor's "is empty" works on every sermon.
 * - Post date = sermon date + time (sermon time → service usual time → 12:00),
 *   so lists sort by when the sermon was preached. A future date makes the
 *   sermon "Scheduled".
 * - Sort keys nfo_sermon_day / nfo_sermon_resolved_time.
 * - Bible books set from the passages when the passage text changes.
 * - Audio length and size from the audio attachment.
 * - latest_sermon_date on the sermon's series, speakers and churches.
 *
 * Runs on save_post at priority 20, after ACF has saved its fields (10).
 */

defined( 'ABSPATH' ) || exit;

const NFO_SERMONS_DEFAULT_TIME = '12:00';

/**
 * Taxonomies whose terms carry latest_sermon_date.
 */
function nfo_sermons_dated_taxonomies() {
	return array( 'series', 'nfo_speaker', 'nfo_church' );
}

/**
 * Write a field value plus ACF's reference key, whether or not ACF is active.
 * This is what the importer (step 8) uses too.
 */
function nfo_sermons_update_field( $post_id, $meta_key, $value ) {
	update_post_meta( $post_id, $meta_key, $value );
	update_post_meta( $post_id, '_' . $meta_key, nfo_sermons_acf_key( $meta_key ) );
}

function nfo_sermons_save_post( $post_id, $post ) {
	if ( NFO_SERMON_POST_TYPE !== $post->post_type || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || 'auto-draft' === $post->post_status ) {
		return;
	}

	// 1. Every field has a row.
	foreach ( nfo_sermons_post_fields() as $key => $field ) {
		if ( ! metadata_exists( 'post', $post_id, $key ) ) {
			nfo_sermons_update_field( $post_id, $key, '' );
		}
	}

	// 2. Sermon date. If it was never set (no ACF yet, or a bad value),
	// take it from the post date so the sort keys are never empty.
	$date = get_post_meta( $post_id, 'nfo_sermon_date', true );
	// The old ninefootone sermon plugin used the same key for a Unix
	// timestamp. Read as Ymd it would wreck the post date, so convert it
	// (a sermon saved before `wp nfo-sermons legacy-convert` has run).
	if ( preg_match( '/^\d{9,10}$/', (string) $date ) ) {
		$date = wp_date( 'Ymd', (int) $date );
		nfo_sermons_update_field( $post_id, 'nfo_sermon_date', $date );
	}
	if ( '' === $date ) {
		$date = get_post_time( 'Ymd', false, $post );
		nfo_sermons_update_field( $post_id, 'nfo_sermon_date', $date );
	}

	// 3. Time: sermon time → first service with a usual time → 12:00.
	$time = get_post_meta( $post_id, 'nfo_sermon_time', true );
	if ( '' === $time && taxonomy_exists( 'nfo_service' ) ) {
		foreach ( wp_get_post_terms( $post_id, 'nfo_service', array( 'fields' => 'ids' ) ) as $term_id ) {
			$usual = get_term_meta( $term_id, 'nfo_service_time', true );
			if ( '' !== $usual ) {
				$time = $usual;
				break;
			}
		}
	}
	if ( '' === $time ) {
		$time = NFO_SERMONS_DEFAULT_TIME;
	}

	update_post_meta( $post_id, 'nfo_sermon_day', $date );
	update_post_meta( $post_id, 'nfo_sermon_resolved_time', $time );

	// 4. Post date = sermon date + time.
	nfo_sermons_sync_post_date( $post, $date, $time );

	// 5. Bible books from the passages.
	nfo_sermons_sync_books( $post_id );

	// 6. Audio length and size.
	nfo_sermons_sync_audio_info( $post_id );

	// 7. latest_sermon_date on this sermon's terms.
	nfo_sermons_refresh_post_terms( $post_id );

	// 8. Plain text of the transcript file (only when the file is new or changed).
	nfo_sermons_sync_transcript_text( $post_id );
}
// Generic save_post, not save_post_nfo_sermon: the typed hook fires before
// save_post, so it would run before ACF has saved the fields.
add_action( 'save_post', 'nfo_sermons_save_post', 20, 2 );

/**
 * Set post_date to the sermon date and time. wp_update_post() then makes a
 * future date "Scheduled" and a past one "Published" for us.
 */
function nfo_sermons_sync_post_date( WP_Post $post, $ymd, $time ) {
	$wanted = sprintf( '%s-%s-%s %s:00', substr( $ymd, 0, 4 ), substr( $ymd, 4, 2 ), substr( $ymd, 6, 2 ), $time );

	if ( $post->post_date === $wanted ) {
		return;
	}

	$data = array(
		'ID'            => $post->ID,
		'post_date'     => $wanted,
		'post_date_gmt' => get_gmt_from_date( $wanted ),
		'edit_date'     => true,
	);

	// Published ↔ Scheduled follows the date. Drafts stay drafts.
	if ( in_array( $post->post_status, array( 'publish', 'future' ), true ) ) {
		$data['post_status'] = strtotime( $data['post_date_gmt'] . ' UTC' ) > time() ? 'future' : 'publish';
	}

	// Don't run this handler again for our own update; put it back only if
	// it was attached (the importer detaches it while it works).
	$attached = has_action( 'save_post', 'nfo_sermons_save_post' );
	remove_action( 'save_post', 'nfo_sermons_save_post', 20 );
	wp_update_post( wp_slash( $data ) );
	if ( false !== $attached ) {
		add_action( 'save_post', 'nfo_sermons_save_post', 20, 2 );
	}
}

/**
 * Set Bible books from the passage fields, but only when the passage text
 * has changed since books were last set from it. Books the editor picked by
 * hand are left alone until the passage is edited again.
 */
function nfo_sermons_sync_books( $post_id ) {
	$passages = trim( get_post_meta( $post_id, 'nfo_sermon_passage', true ) . ' ; ' . get_post_meta( $post_id, 'nfo_sermon_passage_alt', true ), ' ;' );

	if ( get_post_meta( $post_id, '_nfo_books_set_from', true ) === $passages ) {
		return;
	}
	update_post_meta( $post_id, '_nfo_books_set_from', $passages );

	$names = nfo_sermons_parse_books( $passages );
	if ( ! $names ) {
		return; // Nothing recognised: keep whatever is ticked.
	}

	$term_ids = array();
	foreach ( $names as $name ) {
		$term = get_term_by( 'slug', sanitize_title( $name ), 'nfo_book' );
		if ( $term ) {
			$term_ids[] = (int) $term->term_id;
		}
	}
	if ( $term_ids ) {
		wp_set_object_terms( $post_id, $term_ids, 'nfo_book' );
	}
}

/**
 * Audio length (seconds) and size (bytes) for the podcast feed, from the
 * main audio attachment. WordPress reads the length when the file is uploaded.
 */
function nfo_sermons_sync_audio_info( $post_id ) {
	$attachment_id = (int) get_post_meta( $post_id, 'nfo_sermon_audio_id', true );
	$seconds       = '';
	$bytes         = '';

	if ( $attachment_id ) {
		$meta = wp_get_attachment_metadata( $attachment_id );
		if ( ! empty( $meta['length'] ) ) {
			$seconds = (string) (int) $meta['length'];
		}
		if ( ! empty( $meta['filesize'] ) ) {
			$bytes = (string) (int) $meta['filesize'];
		} else {
			$file = get_attached_file( $attachment_id );
			if ( $file && file_exists( $file ) ) {
				$bytes = (string) filesize( $file );
			} else {
				// Only on R2 now: the size recorded when it was sent.
				$bytes = (string) get_post_meta( $attachment_id, 'nfo_r2_bytes', true );
			}
		}
	}

	nfo_sermons_update_field( $post_id, 'nfo_sermon_audio_duration', $seconds );
	nfo_sermons_update_field( $post_id, 'nfo_sermon_audio_bytes', $bytes );
}

/* ------------------------------------------------------------------------
 * latest_sermon_date
 * --------------------------------------------------------------------- */

/**
 * Recalculate latest_sermon_date for one term: the date of its newest
 * published sermon, or "" if it has none.
 */
function nfo_sermons_refresh_term_date( $term_id, $taxonomy ) {
	$latest = get_posts(
		array(
			'post_type'        => NFO_SERMON_POST_TYPE,
			'post_status'      => 'publish',
			'posts_per_page'   => 1,
			'orderby'          => 'date',
			'order'            => 'DESC',
			'fields'           => 'ids',
			'no_found_rows'    => true,
			'suppress_filters' => true,
			'tax_query'        => array(
				array(
					'taxonomy'         => $taxonomy,
					'terms'            => (int) $term_id,
					'include_children' => false,
				),
			),
		)
	);

	$date = $latest ? get_post_meta( $latest[0], 'nfo_sermon_day', true ) : '';
	update_term_meta( $term_id, 'latest_sermon_date', $date );
}

function nfo_sermons_refresh_post_terms( $post_id ) {
	foreach ( nfo_sermons_dated_taxonomies() as $taxonomy ) {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			continue;
		}
		foreach ( wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) ) as $term_id ) {
			nfo_sermons_refresh_term_date( $term_id, $taxonomy );
		}
	}
}

/**
 * A term was taken off a sermon: its date may now be older.
 */
function nfo_sermons_terms_changed( $object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids ) {
	if ( NFO_SERMON_POST_TYPE !== get_post_type( $object_id ) || ! in_array( $taxonomy, nfo_sermons_dated_taxonomies(), true ) ) {
		return;
	}
	foreach ( array_diff( $old_tt_ids, $tt_ids ) as $removed_tt_id ) {
		$term = get_term_by( 'term_taxonomy_id', (int) $removed_tt_id, $taxonomy );
		if ( $term ) {
			nfo_sermons_refresh_term_date( $term->term_id, $taxonomy );
		}
	}
}
add_action( 'set_object_terms', 'nfo_sermons_terms_changed', 10, 6 );

/**
 * Published → trash/draft, Scheduled → Published on the day, untrash, etc.
 */
function nfo_sermons_status_changed( $new_status, $old_status, $post ) {
	if ( $new_status !== $old_status && NFO_SERMON_POST_TYPE === $post->post_type ) {
		nfo_sermons_refresh_post_terms( $post->ID );
	}
}
add_action( 'transition_post_status', 'nfo_sermons_status_changed', 10, 3 );

/**
 * Permanent delete: note the terms before they are removed, refresh after.
 */
function nfo_sermons_before_delete( $post_id, $post ) {
	if ( NFO_SERMON_POST_TYPE !== $post->post_type ) {
		return;
	}
	$GLOBALS['nfo_sermons_deleted_terms'][ $post_id ] = array();
	foreach ( nfo_sermons_dated_taxonomies() as $taxonomy ) {
		if ( taxonomy_exists( $taxonomy ) ) {
			$GLOBALS['nfo_sermons_deleted_terms'][ $post_id ][ $taxonomy ] = wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) );
		}
	}
}
add_action( 'before_delete_post', 'nfo_sermons_before_delete', 10, 2 );

function nfo_sermons_after_delete( $post_id ) {
	if ( empty( $GLOBALS['nfo_sermons_deleted_terms'][ $post_id ] ) ) {
		return;
	}
	foreach ( $GLOBALS['nfo_sermons_deleted_terms'][ $post_id ] as $taxonomy => $term_ids ) {
		foreach ( $term_ids as $term_id ) {
			nfo_sermons_refresh_term_date( $term_id, $taxonomy );
		}
	}
	unset( $GLOBALS['nfo_sermons_deleted_terms'][ $post_id ] );
}
add_action( 'deleted_post', 'nfo_sermons_after_delete' );
