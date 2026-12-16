<?php
/**
 * The single list of every field the plugin stores.
 *
 * meta.php registers these with WordPress, the ACF field groups (step 6)
 * are built from them, and the importer (step 8) writes them. Keeping one
 * list stops the three drifting apart.
 *
 * Each field: meta key => [
 *   'type'  => text | textarea | url | date | time | id | bool | int,
 *   'label' => admin label,
 *   'auto'  => true if the plugin calculates it on save (not shown for editing),
 * ]
 * The ACF field key is always 'field_' . meta key (see nfo_sermons_acf_key()).
 */

defined( 'ABSPATH' ) || exit;

/**
 * Post meta on nfo_sermon.
 *
 * @return array<string, array>
 */
function nfo_sermons_post_fields() {
	$fields = array(
		'nfo_sermon_date'        => array( 'type' => 'date', 'label' => __( 'Sermon date', 'nfo-sermons' ) ),
		'nfo_sermon_time'        => array( 'type' => 'time', 'label' => __( 'Time (optional)', 'nfo-sermons' ) ),
		'nfo_sermon_passage'     => array( 'type' => 'text', 'label' => __( 'Bible passage', 'nfo-sermons' ) ),
		'nfo_sermon_passage_alt' => array( 'type' => 'text', 'label' => __( 'Second passage', 'nfo-sermons' ) ),
		'nfo_sermon_videourl'    => array( 'type' => 'url', 'label' => __( 'Video URL', 'nfo-sermons' ) ),
		'nfo_sermon_audio_id'    => array( 'type' => 'id', 'label' => __( 'Audio file', 'nfo-sermons' ) ),
		'nfo_sermon_audiourl'    => array( 'type' => 'url', 'label' => __( 'Audio URL', 'nfo-sermons' ) ),
	);

	// Extra audio slots 2-4 (slot 1 is the main audio above).
	for ( $i = 2; $i <= 4; $i++ ) {
		/* translators: %d: slot number */
		$fields[ "nfo_sermon_audio_{$i}_id" ]    = array( 'type' => 'id', 'label' => sprintf( __( 'Audio %d file', 'nfo-sermons' ), $i ) );
		/* translators: %d: slot number */
		$fields[ "nfo_sermon_audio_{$i}_url" ]   = array( 'type' => 'url', 'label' => sprintf( __( 'Audio %d URL', 'nfo-sermons' ), $i ) );
		/* translators: %d: slot number */
		$fields[ "nfo_sermon_audio_{$i}_label" ] = array( 'type' => 'text', 'label' => sprintf( __( 'Audio %d label', 'nfo-sermons' ), $i ) );
	}

	// Download slots 1-4.
	for ( $i = 1; $i <= 4; $i++ ) {
		/* translators: %d: slot number */
		$fields[ "nfo_sermon_download_{$i}_id" ]    = array( 'type' => 'id', 'label' => sprintf( __( 'Download %d file', 'nfo-sermons' ), $i ) );
		/* translators: %d: slot number */
		$fields[ "nfo_sermon_download_{$i}_url" ]   = array( 'type' => 'url', 'label' => sprintf( __( 'Download %d URL', 'nfo-sermons' ), $i ) );
		/* translators: %d: slot number */
		$fields[ "nfo_sermon_download_{$i}_label" ] = array( 'type' => 'text', 'label' => sprintf( __( 'Download %d label', 'nfo-sermons' ), $i ) );
	}

	$fields += array(
		// Transcript: a .vtt (timed) or .txt file, or a URL (includes/transcripts.php).
		'nfo_sermon_transcript_id'   => array( 'type' => 'id', 'label' => __( 'Transcript file', 'nfo-sermons' ) ),
		'nfo_sermon_transcript_url'  => array( 'type' => 'url', 'label' => __( 'Transcript URL', 'nfo-sermons' ) ),

		'nfo_sermon_exclude_podcast' => array( 'type' => 'bool', 'label' => __( 'Leave out of the podcast', 'nfo-sermons' ) ),

		// Calculated on save (step 3).
		'nfo_sermon_audio_duration'  => array( 'type' => 'int', 'label' => __( 'Audio length (seconds)', 'nfo-sermons' ), 'auto' => true ),
		'nfo_sermon_audio_bytes'     => array( 'type' => 'int', 'label' => __( 'Audio size (bytes)', 'nfo-sermons' ), 'auto' => true ),
		// Uploads path of each audio slot (or its URL), for the Sermon Stats plugin.
		'nfo_sermon_audio_path'      => array( 'type' => 'text', 'label' => __( 'Audio path', 'nfo-sermons' ), 'auto' => true ),
		'nfo_sermon_audio_2_path'    => array( 'type' => 'text', 'label' => __( 'Audio 2 path', 'nfo-sermons' ), 'auto' => true ),
		'nfo_sermon_audio_3_path'    => array( 'type' => 'text', 'label' => __( 'Audio 3 path', 'nfo-sermons' ), 'auto' => true ),
		'nfo_sermon_audio_4_path'    => array( 'type' => 'text', 'label' => __( 'Audio 4 path', 'nfo-sermons' ), 'auto' => true ),
		'nfo_sermon_day'             => array( 'type' => 'date', 'label' => __( 'Sort day', 'nfo-sermons' ), 'auto' => true ),
		'nfo_sermon_resolved_time'   => array( 'type' => 'time', 'label' => __( 'Sort time', 'nfo-sermons' ), 'auto' => true ),

		// Set by the importer so a re-run updates instead of duplicating.
		'nfo_import_source_id'       => array( 'type' => 'text', 'label' => __( 'Import source ID', 'nfo-sermons' ), 'auto' => true ),
		// Episode ID kept from an old podcast feed (wp nfo-sermons podcast-ids).
		'nfo_podcast_guid'           => array( 'type' => 'text', 'label' => __( 'Podcast episode ID', 'nfo-sermons' ), 'auto' => true ),
	);

	return $fields;
}

/**
 * Term meta, per taxonomy.
 *
 * 'multiple' => true means one meta row per value (never a serialized array).
 *
 * @return array<string, array<string, array>>
 */
function nfo_sermons_term_fields() {
	$latest = array( 'type' => 'date', 'label' => __( 'Latest sermon date', 'nfo-sermons' ), 'auto' => true );

	return array(
		'series'      => array(
			'nfo_church_id'      => array( 'type' => 'id', 'label' => __( 'Churches', 'nfo-sermons' ), 'multiple' => true ),
			'nfo_series_image'   => array( 'type' => 'id', 'label' => __( 'Series image', 'nfo-sermons' ) ),
			'nfo_series_image_plain' => array( 'type' => 'id', 'label' => __( 'Background image (no text)', 'nfo-sermons' ) ),
			'nfo_series_book_id' => array( 'type' => 'id', 'label' => __( 'Bible books', 'nfo-sermons' ), 'multiple' => true ),
			'nfo_series_featured' => array( 'type' => 'bool', 'label' => __( 'Feature on the series list', 'nfo-sermons' ) ),
			'latest_sermon_date' => $latest,
		),
		'nfo_speaker' => array(
			'nfo_speaker_photo'  => array( 'type' => 'id', 'label' => __( 'Photo', 'nfo-sermons' ) ),
			'nfo_speaker_role'   => array( 'type' => 'text', 'label' => __( 'Role', 'nfo-sermons' ) ),
			'latest_sermon_date' => $latest,
		),
		'nfo_church'  => array(
			'nfo_church_archived' => array( 'type' => 'bool', 'label' => __( 'Archived', 'nfo-sermons' ) ),
			'nfo_podcast_title'       => array( 'type' => 'text', 'label' => __( 'Podcast title', 'nfo-sermons' ) ),
			'nfo_podcast_description' => array( 'type' => 'text', 'label' => __( 'Podcast description', 'nfo-sermons' ) ),
			'nfo_podcast_artwork'     => array( 'type' => 'id', 'label' => __( 'Podcast artwork', 'nfo-sermons' ) ),
			'nfo_podcast_author'      => array( 'type' => 'text', 'label' => __( 'Podcast author', 'nfo-sermons' ) ),
			'nfo_podcast_email'       => array( 'type' => 'text', 'label' => __( 'Podcast contact email', 'nfo-sermons' ) ),
			'nfo_podcast_language'    => array( 'type' => 'text', 'label' => __( 'Podcast language', 'nfo-sermons' ) ),
			'latest_sermon_date'  => $latest,
		),
		'nfo_book'    => array(
			'nfo_book_number' => array( 'type' => 'int', 'label' => __( 'Book number', 'nfo-sermons' ), 'auto' => true ),
		),
		'nfo_service' => array(
			'nfo_service_time' => array( 'type' => 'time', 'label' => __( 'Usual time', 'nfo-sermons' ) ),
		),
	);
}

/**
 * ACF field key for a meta key. Written alongside each value as the
 * "_{meta key}" reference so ACF and Elementor know which field it is,
 * whether or not ACF is active when the value is written.
 */
function nfo_sermons_acf_key( $meta_key ) {
	return 'field_' . $meta_key;
}
