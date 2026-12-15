<?php
/**
 * Optional: sermon files on Cloudflare R2.
 *
 * Files upload to WordPress as normal. A background job copies each one to
 * the church's R2 bucket (S3 API), checks it through the files address
 * (e.g. https://examplechurch.sermons.download, the sermon-downloads Worker), and only
 * then switches wp_get_attachment_url() to that address. Players, download
 * links and the podcast all follow, and every play or download is counted by
 * the Worker. Until the check passes, the file is served from WordPress.
 *
 * Keys live only in wp-config.php:
 *   NFO_SERMONS_R2_ACCOUNT_ID, NFO_SERMONS_R2_ACCESS_KEY,
 *   NFO_SERMONS_R2_SECRET_KEY, NFO_SERMONS_R2_BUCKET
 *   NFO_SERMONS_R2_ENDPOINT (optional, e.g. an EU bucket's
 *   https://<account>.eu.r2.cloudflarestorage.com)
 *
 * Attachment meta: nfo_r2_status (queued | done | failed), nfo_r2_key,
 * nfo_r2_bytes, nfo_r2_attempts, nfo_r2_next (unix time), nfo_r2_error,
 * nfo_r2_local_removed.
 *
 * Also here, R2 or not: nfo_sermon_audio_path (+ _N_path) on each sermon,
 * the file's uploads path, which the Sermon Stats plugin uses to put titles
 * on its figures.
 */

defined( 'ABSPATH' ) || exit;

const NFO_SERMONS_R2_HOOK  = 'nfo_sermons_r2_run';
const NFO_SERMONS_R2_LOCK  = 'nfo_sermons_r2_lock';
const NFO_SERMONS_R2_TRIES = array( 300, 3600, 21600 ); // Waits before each retry; then failed.

/* ------------------------------------------------------------------------
 * State
 * --------------------------------------------------------------------- */

/** The wp-config constants that are missing (names only, never values). */
function nfo_sermons_r2_missing_constants() {
	$missing = array();
	foreach ( array( 'NFO_SERMONS_R2_ACCOUNT_ID', 'NFO_SERMONS_R2_ACCESS_KEY', 'NFO_SERMONS_R2_SECRET_KEY', 'NFO_SERMONS_R2_BUCKET' ) as $name ) {
		if ( ! defined( $name ) || '' === (string) constant( $name ) ) {
			$missing[] = $name;
		}
	}
	return $missing;
}

/**
 * A common mix-up: R2 shows a 40-character "Token value" beside the
 * 32-character Access Key ID and 64-character Secret Access Key. Returns a
 * message, or '' if the lengths look right.
 */
function nfo_sermons_r2_key_problem() {
	if ( nfo_sermons_r2_missing_constants() ) {
		return '';
	}
	if ( 32 !== strlen( trim( NFO_SERMONS_R2_ACCESS_KEY ) ) ) {
		/* translators: %d: length */
		return sprintf( __( 'NFO_SERMONS_R2_ACCESS_KEY is %d characters; R2\'s Access Key ID is 32. Check it isn\'t the "Token value".', 'nfo-sermons' ), strlen( trim( NFO_SERMONS_R2_ACCESS_KEY ) ) );
	}
	if ( 64 !== strlen( trim( NFO_SERMONS_R2_SECRET_KEY ) ) ) {
		/* translators: %d: length */
		return sprintf( __( 'NFO_SERMONS_R2_SECRET_KEY is %d characters; R2\'s Secret Access Key is 64.', 'nfo-sermons' ), strlen( trim( NFO_SERMONS_R2_SECRET_KEY ) ) );
	}
	return '';
}

/** Keys and bucket are set, so files can be sent. */
function nfo_sermons_r2_configured() {
	return ! nfo_sermons_r2_missing_constants();
}

/** The files address, no trailing slash ('' = not set). */
function nfo_sermons_r2_base() {
	return untrailingslashit( (string) nfo_sermons_setting( 'r2_base' ) );
}

/** Links point at R2 for files that are there. Needs no keys. */
function nfo_sermons_r2_serving() {
	return '1' === nfo_sermons_setting( 'r2_enabled' ) && '' !== nfo_sermons_r2_base();
}

/** New files are queued and the cron job runs. */
function nfo_sermons_r2_active() {
	return nfo_sermons_r2_serving() && nfo_sermons_r2_configured();
}

/** The sermon meta keys (attachment IDs) whose files go to R2. */
function nfo_sermons_r2_slot_keys() {
	$keys  = array( 'nfo_sermon_audio_id' );
	$scope = nfo_sermons_setting( 'r2_scope' );
	if ( 'audio' === $scope || 'all' === $scope ) {
		for ( $i = 2; $i <= 4; $i++ ) {
			$keys[] = "nfo_sermon_audio_{$i}_id";
		}
	}
	if ( 'all' === $scope ) {
		for ( $i = 1; $i <= 4; $i++ ) {
			$keys[] = "nfo_sermon_download_{$i}_id";
		}
	}
	return $keys;
}

/** Attachment IDs of one sermon that should be on R2. */
function nfo_sermons_r2_post_attachments( $post_id ) {
	$ids = array();
	foreach ( nfo_sermons_r2_slot_keys() as $key ) {
		$id = (int) get_post_meta( $post_id, $key, true );
		if ( $id > 0 && 'attachment' === get_post_type( $id ) ) {
			$ids[] = $id;
		}
	}
	return array_values( array_unique( $ids ) );
}

/** The file's path under wp-content/uploads, e.g. 2026/12/Northside-am.mp3. */
function nfo_sermons_upload_path( $attachment_id ) {
	$raw  = (string) get_post_meta( $attachment_id, '_wp_attached_file', true );
	$path = ltrim( $raw, '/' );
	if ( '' !== $path && preg_match( '#^([a-z]:)?[/\\\\]#i', $raw ) ) {
		// An absolute path (file outside uploads): keep only the file name.
		$path = basename( $path );
	}
	return $path;
}

/**
 * The object key: the "Folder in bucket" setting (e.g. wp-content/uploads,
 * to match files an older offload plugin put there), then the uploads path.
 */
function nfo_sermons_r2_key( $attachment_id ) {
	$path   = nfo_sermons_upload_path( $attachment_id );
	$prefix = trim( (string) nfo_sermons_setting( 'r2_prefix' ), '/' );
	$key    = ( '' !== $prefix && '' !== $path ) ? $prefix . '/' . $path : $path;
	return (string) apply_filters( 'nfo_sermons_r2_key', $key, $attachment_id );
}

/** Public address of an object: each path part encoded (a + must not reach the Worker as a space). */
function nfo_sermons_r2_url( $key ) {
	return nfo_sermons_r2_base() . '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $key ) ) );
}

/* ------------------------------------------------------------------------
 * Links
 * --------------------------------------------------------------------- */

function nfo_sermons_r2_attachment_url( $url, $attachment_id ) {
	if ( ! nfo_sermons_r2_serving() || 'done' !== get_post_meta( $attachment_id, 'nfo_r2_status', true ) ) {
		return $url;
	}
	$key = (string) get_post_meta( $attachment_id, 'nfo_r2_key', true );
	return '' !== $key ? nfo_sermons_r2_url( $key ) : $url;
}
add_filter( 'wp_get_attachment_url', 'nfo_sermons_r2_attachment_url', 20, 2 );

/* ------------------------------------------------------------------------
 * Queue
 * --------------------------------------------------------------------- */

/**
 * Mark an attachment to be sent. Files already done or with no local copy
 * are left alone. Returns true if it was queued.
 */
function nfo_sermons_r2_queue_attachment( $attachment_id, $force = false ) {
	$status = get_post_meta( $attachment_id, 'nfo_r2_status', true );
	if ( 'done' === $status || ( 'failed' === $status && ! $force ) ) {
		return false;
	}
	$file = get_attached_file( $attachment_id );
	if ( ! $file || ! file_exists( $file ) ) {
		// No server copy: perhaps an older offload plugin moved it to the bucket already.
		nfo_sermons_r2_adopt( $attachment_id );
		return false;
	}
	update_post_meta( $attachment_id, 'nfo_r2_status', 'queued' );
	update_post_meta( $attachment_id, 'nfo_r2_next', (string) time() );
	if ( $force || 'queued' !== $status ) {
		update_post_meta( $attachment_id, 'nfo_r2_attempts', '0' );
		delete_post_meta( $attachment_id, 'nfo_r2_error' );
	}
	return true;
}

/** Run the job in about a minute (cron's own 5-minute sweep is the fallback). */
function nfo_sermons_r2_schedule_soon() {
	if ( ! wp_next_scheduled( NFO_SERMONS_R2_HOOK, array( 'soon' ) ) ) {
		wp_schedule_single_event( time() + 60, NFO_SERMONS_R2_HOOK, array( 'soon' ) );
	}
}

/** After a sermon is saved: its paths for the stats, and its files into the queue. */
function nfo_sermons_r2_after_save( $post_id, $post ) {
	if ( NFO_SERMON_POST_TYPE !== $post->post_type || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || 'auto-draft' === $post->post_status ) {
		return;
	}
	nfo_sermons_sync_paths( $post_id );

	if ( ! nfo_sermons_r2_active() ) {
		return;
	}
	$queued = false;
	foreach ( nfo_sermons_r2_post_attachments( $post_id ) as $attachment_id ) {
		$queued = nfo_sermons_r2_queue_attachment( $attachment_id ) || $queued;
	}
	if ( $queued ) {
		nfo_sermons_r2_schedule_soon();
	}
}
// After nfo_sermons_save_post (20), which stores the audio length and size from the local file.
add_action( 'save_post', 'nfo_sermons_r2_after_save', 25, 2 );

/** Queue every file of every sermon. Returns how many were queued. */
function nfo_sermons_r2_queue_all() {
	$count = 0;
	foreach ( nfo_sermons_r2_all_attachments() as $attachment_id ) {
		$before = get_post_meta( $attachment_id, 'nfo_r2_status', true );
		if ( nfo_sermons_r2_queue_attachment( $attachment_id ) ) {
			$count++;
		} elseif ( 'done' !== $before && 'done' === get_post_meta( $attachment_id, 'nfo_r2_status', true ) ) {
			$count++; // Already in the bucket: linked, nothing to send.
		}
	}
	if ( $count ) {
		nfo_sermons_r2_schedule_soon();
	}
	return $count;
}

/** Attachment IDs used by any sermon, in the slots chosen in settings. */
function nfo_sermons_r2_all_attachments( $post_id = 0 ) {
	global $wpdb;
	$keys = nfo_sermons_r2_slot_keys();
	$in   = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
	$sql  = "SELECT DISTINCT CAST(m.meta_value AS UNSIGNED) FROM {$wpdb->postmeta} m
		JOIN {$wpdb->posts} p ON p.ID = m.post_id
		WHERE p.post_type = %s AND p.post_status NOT IN ('auto-draft', 'trash') AND m.meta_key IN ($in) AND m.meta_value REGEXP '^[0-9]+$'";
	$args = array_merge( array( NFO_SERMON_POST_TYPE ), $keys );
	if ( $post_id ) {
		$sql   .= ' AND p.ID = %d';
		$args[] = (int) $post_id;
	}
	$ids = $wpdb->get_col( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	return array_values( array_filter( array_map( 'intval', $ids ) ) );
}

/* ------------------------------------------------------------------------
 * Cron
 * --------------------------------------------------------------------- */

function nfo_sermons_r2_cron_schedules( $schedules ) {
	$schedules['nfo_five_minutes'] = array(
		'interval' => 300,
		'display'  => __( 'Every 5 minutes', 'nfo-sermons' ),
	);
	return $schedules;
}
add_filter( 'cron_schedules', 'nfo_sermons_r2_cron_schedules' );

/** Keep the 5-minute sweep scheduled only while R2 is on. */
function nfo_sermons_r2_keep_schedule() {
	$next = wp_next_scheduled( NFO_SERMONS_R2_HOOK );
	if ( nfo_sermons_r2_active() && ! $next ) {
		wp_schedule_event( time() + 60, 'nfo_five_minutes', NFO_SERMONS_R2_HOOK );
	} elseif ( ! nfo_sermons_r2_active() && $next ) {
		wp_clear_scheduled_hook( NFO_SERMONS_R2_HOOK );
	}
}
add_action( 'init', 'nfo_sermons_r2_keep_schedule', 20 );

function nfo_sermons_r2_cron() {
	if ( nfo_sermons_r2_active() ) {
		nfo_sermons_r2_run( 20 );
	}
}
add_action( NFO_SERMONS_R2_HOOK, 'nfo_sermons_r2_cron' );

/**
 * Send queued files until the time budget (seconds) is used; a new file is
 * only started inside the budget. Also removes local copies of files already
 * on R2 when that setting is on. Returns counts.
 */
function nfo_sermons_r2_run( $budget = 20 ) {
	$counts = array( 'done' => 0, 'failed' => 0, 'removed' => 0 );
	if ( get_transient( NFO_SERMONS_R2_LOCK ) ) {
		return $counts;
	}
	set_transient( NFO_SERMONS_R2_LOCK, '1', 15 * MINUTE_IN_SECONDS );
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}
	$start = microtime( true );

	$due = get_posts(
		array(
			'post_type'        => 'attachment',
			'post_status'      => 'any',
			'posts_per_page'   => 50,
			'fields'           => 'ids',
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'suppress_filters' => true,
			'no_found_rows'    => true,
			'meta_query'       => array(
				array( 'key' => 'nfo_r2_status', 'value' => 'queued' ),
				array( 'key' => 'nfo_r2_next', 'value' => time(), 'compare' => '<=', 'type' => 'NUMERIC' ),
			),
		)
	);
	foreach ( $due as $attachment_id ) {
		if ( microtime( true ) - $start > $budget ) {
			break;
		}
		$result = nfo_sermons_r2_send( $attachment_id );
		if ( true === $result ) {
			$counts['done']++;
		} else {
			nfo_sermons_r2_failed_try( $attachment_id, $result );
			$counts['failed']++;
		}
	}

	if ( '1' === nfo_sermons_setting( 'r2_remove_local' ) ) {
		foreach ( nfo_sermons_r2_done_with_local( 20 ) as $attachment_id ) {
			if ( microtime( true ) - $start > $budget ) {
				break;
			}
			if ( true === nfo_sermons_r2_remove_local( $attachment_id ) ) {
				$counts['removed']++;
			}
		}
	}

	update_option( 'nfo_sermons_r2_last_run', (string) time(), false );
	delete_transient( NFO_SERMONS_R2_LOCK );
	return $counts;
}

/** Count a failed try: retry later, or give up after the last wait. */
function nfo_sermons_r2_failed_try( $attachment_id, $error ) {
	$message  = is_wp_error( $error ) ? $error->get_error_message() : __( 'Unknown error', 'nfo-sermons' );
	$attempts = (int) get_post_meta( $attachment_id, 'nfo_r2_attempts', true ) + 1;
	update_post_meta( $attachment_id, 'nfo_r2_attempts', (string) $attempts );
	update_post_meta( $attachment_id, 'nfo_r2_error', $message );
	if ( $attempts > count( NFO_SERMONS_R2_TRIES ) ) {
		update_post_meta( $attachment_id, 'nfo_r2_status', 'failed' );
		delete_post_meta( $attachment_id, 'nfo_r2_next' );
	} else {
		update_post_meta( $attachment_id, 'nfo_r2_next', (string) ( time() + NFO_SERMONS_R2_TRIES[ $attempts - 1 ] ) );
	}
}

/* ------------------------------------------------------------------------
 * Sending one file
 * --------------------------------------------------------------------- */

/**
 * Copy one attachment to R2, check it through the files address, then mark
 * it done (links switch). Returns true or WP_Error. Changes nothing on failure.
 */
function nfo_sermons_r2_send( $attachment_id ) {
	if ( ! nfo_sermons_r2_configured() ) {
		return new WP_Error( 'nfo_r2_config', __( 'R2 keys are missing from wp-config.php.', 'nfo-sermons' ) );
	}
	$problem = nfo_sermons_r2_key_problem();
	if ( '' !== $problem ) {
		return new WP_Error( 'nfo_r2_put', $problem );
	}
	if ( '' === nfo_sermons_r2_base() ) {
		return new WP_Error( 'nfo_r2_base', __( 'The files address is not set.', 'nfo-sermons' ) );
	}
	$file = get_attached_file( $attachment_id );
	if ( ! $file || ! file_exists( $file ) ) {
		return new WP_Error( 'nfo_r2_missing', __( 'The file is not on the server.', 'nfo-sermons' ) );
	}
	$key = nfo_sermons_r2_key( $attachment_id );
	if ( '' === $key ) {
		return new WP_Error( 'nfo_r2_key', __( 'The file has no path.', 'nfo-sermons' ) );
	}
	$size = filesize( $file );
	$type = get_post_mime_type( $attachment_id );
	if ( ! $type ) {
		$check = wp_check_filetype( $file );
		$type  = $check['type'] ? $check['type'] : 'application/octet-stream';
	}

	$put = nfo_sermons_r2_put( $file, $key, $type, $size );
	if ( is_wp_error( $put ) ) {
		return $put;
	}
	$check = nfo_sermons_r2_check( $key, $size );
	if ( is_wp_error( $check ) ) {
		return $check;
	}

	// Keep the size where the sermon save can find it once the local file is gone.
	$meta = wp_get_attachment_metadata( $attachment_id );
	if ( is_array( $meta ) && empty( $meta['filesize'] ) ) {
		$meta['filesize'] = $size;
		wp_update_attachment_metadata( $attachment_id, $meta );
	}
	update_post_meta( $attachment_id, 'nfo_r2_key', $key );
	update_post_meta( $attachment_id, 'nfo_r2_bytes', (string) $size );
	update_post_meta( $attachment_id, 'nfo_r2_status', 'done' );
	delete_post_meta( $attachment_id, 'nfo_r2_next' );
	delete_post_meta( $attachment_id, 'nfo_r2_error' );
	delete_post_meta( $attachment_id, 'nfo_r2_attempts' );
	nfo_sermons_filter_bump(); // Podcast and other caches pick up the new address.
	do_action( 'nfo_sermons_r2_sent', $attachment_id, $key );
	return true;
}

/** HEAD through the files address: the Worker must serve it, at the same size. */
function nfo_sermons_r2_check( $key, $size ) {
	$response = wp_remote_head(
		nfo_sermons_r2_url( $key ),
		array(
			'timeout'     => 15,
			'redirection' => 0,
			'user-agent'  => 'nfo-sermons/' . NFO_SERMONS_VERSION . ' (R2 check)',
		)
	);
	if ( is_wp_error( $response ) ) {
		/* translators: %s: error message */
		return new WP_Error( 'nfo_r2_check', sprintf( __( 'Sent, but the files address could not be reached: %s', 'nfo-sermons' ), $response->get_error_message() ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	if ( 200 !== $code ) {
		/* translators: 1: HTTP status, 2: files address */
		return new WP_Error( 'nfo_r2_check', sprintf( __( 'Sent, but %2$s answered %1$d. Check the Worker has this bucket bound for that address.', 'nfo-sermons' ), $code, nfo_sermons_r2_base() ) );
	}
	$length = (int) wp_remote_retrieve_header( $response, 'content-length' );
	if ( $length !== (int) $size ) {
		/* translators: 1: bytes on R2, 2: bytes on the server */
		return new WP_Error( 'nfo_r2_check', sprintf( __( 'Sent, but R2 has %1$d bytes and the server has %2$d.', 'nfo-sermons' ), $length, $size ) );
	}
	return true;
}

/** The S3 endpoint, no trailing slash. */
function nfo_sermons_r2_endpoint() {
	if ( defined( 'NFO_SERMONS_R2_ENDPOINT' ) && '' !== (string) NFO_SERMONS_R2_ENDPOINT ) {
		return untrailingslashit( (string) NFO_SERMONS_R2_ENDPOINT );
	}
	return 'https://' . trim( NFO_SERMONS_R2_ACCOUNT_ID ) . '.r2.cloudflarestorage.com';
}

/**
 * PUT a file to the bucket with AWS Signature V4 (unsigned payload), streamed
 * from disk with PHP's curl so large files never sit in memory.
 */
function nfo_sermons_r2_put( $file, $key, $type, $size ) {
	if ( ! function_exists( 'curl_init' ) ) {
		return new WP_Error( 'nfo_r2_curl', __( 'PHP curl is not available on this server.', 'nfo-sermons' ) );
	}
	$endpoint = nfo_sermons_r2_endpoint();
	$host     = (string) wp_parse_url( $endpoint, PHP_URL_HOST );
	$path     = '/' . rawurlencode( trim( NFO_SERMONS_R2_BUCKET ) ) . '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $key ) ) );
	$headers  = nfo_sermons_r2_sign( 'PUT', $host, $path, array( 'content-type' => $type ) );

	$handle = fopen( $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( ! $handle ) {
		return new WP_Error( 'nfo_r2_read', __( 'The file could not be read.', 'nfo-sermons' ) );
	}
	$lines = array( 'Expect:' );
	foreach ( $headers as $name => $value ) {
		$lines[] = $name . ': ' . $value;
	}
	$ch = curl_init( $endpoint . $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	curl_setopt_array( // phpcs:ignore WordPress.WP.AlternativeFunctions
		$ch,
		array(
			CURLOPT_UPLOAD         => true,
			CURLOPT_INFILE         => $handle,
			CURLOPT_INFILESIZE     => $size,
			CURLOPT_HTTPHEADER     => $lines,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 15,
			CURLOPT_TIMEOUT        => 600,
			CURLOPT_CAINFO         => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
		)
	);
	$body  = curl_exec( $ch ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	$code  = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	$error = curl_error( $ch ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	curl_close( $ch ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions

	if ( false === $body ) {
		/* translators: %s: curl error */
		return new WP_Error( 'nfo_r2_put', sprintf( __( 'Could not reach R2: %s', 'nfo-sermons' ), $error ) );
	}
	if ( $code < 200 || $code > 299 ) {
		$reason = preg_match( '#<Code>([^<]+)</Code>#', (string) $body, $m ) ? $m[1] : '';
		if ( preg_match( '#<Message>([^<]+)</Message>#', (string) $body, $m ) ) {
			$reason .= ': ' . $m[1];
		}
		$hint   = in_array( $code, array( 401, 403 ), true ) ? __( 'Check the keys and that the token can write to this bucket.', 'nfo-sermons' ) : '';
		/* translators: 1: HTTP status, 2: R2 error code, 3: hint */
		return new WP_Error( 'nfo_r2_put', trim( sprintf( __( 'R2 refused the file (%1$d %2$s). %3$s', 'nfo-sermons' ), $code, $reason, $hint ) ) );
	}
	return true;
}

/**
 * Signed headers for an S3 request to R2 (AWS Signature V4, region "auto").
 * $extra: more headers to sign, lower-case names.
 */
function nfo_sermons_r2_sign( $method, $host, $path, array $extra = array(), $query = '', $time = null ) {
	$time    = null === $time ? time() : $time;
	$amzdate = gmdate( 'Ymd\THis\Z', $time );
	$day     = gmdate( 'Ymd', $time );
	$scope   = $day . '/auto/s3/aws4_request';

	$headers = array_merge(
		$extra,
		array(
			'host'                 => $host,
			'x-amz-content-sha256' => 'UNSIGNED-PAYLOAD',
			'x-amz-date'           => $amzdate,
		)
	);
	ksort( $headers );
	$canonical_headers = '';
	foreach ( $headers as $name => $value ) {
		$canonical_headers .= $name . ':' . trim( $value ) . "\n";
	}
	$signed = implode( ';', array_keys( $headers ) );

	$request = implode( "\n", array( $method, $path, $query, $canonical_headers, $signed, 'UNSIGNED-PAYLOAD' ) );
	$to_sign = implode( "\n", array( 'AWS4-HMAC-SHA256', $amzdate, $scope, hash( 'sha256', $request ) ) );

	$k = hash_hmac( 'sha256', $day, 'AWS4' . trim( NFO_SERMONS_R2_SECRET_KEY ), true );
	$k = hash_hmac( 'sha256', 'auto', $k, true );
	$k = hash_hmac( 'sha256', 's3', $k, true );
	$k = hash_hmac( 'sha256', 'aws4_request', $k, true );

	$headers['authorization'] = sprintf(
		'AWS4-HMAC-SHA256 Credential=%s/%s, SignedHeaders=%s, Signature=%s',
		trim( NFO_SERMONS_R2_ACCESS_KEY ),
		$scope,
		$signed,
		hash_hmac( 'sha256', $to_sign, $k )
	);
	unset( $headers['host'] ); // curl sends Host itself.
	return $headers;
}

/**
 * A file with no server copy that is already in the bucket (e.g. moved there
 * by WP Offload Media for the old sermons plugin): link to it as it is.
 * Tries WP Offload Media's own record of the key first, then this plugin's
 * key (Folder in bucket + uploads path). Returns true if adopted.
 */
function nfo_sermons_r2_adopt( $attachment_id ) {
	if ( '' === nfo_sermons_r2_base() || 'done' === get_post_meta( $attachment_id, 'nfo_r2_status', true ) ) {
		return false;
	}
	$keys = array();
	global $wpdb;
	$table = $wpdb->prefix . 'as3cf_items';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$path = $wpdb->get_var( $wpdb->prepare( "SELECT path FROM {$table} WHERE source_id = %d AND source_type = 'media-library' ORDER BY id DESC LIMIT 1", $attachment_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $path ) {
			$keys[] = ltrim( (string) $path, '/' );
		}
	}
	$keys[] = nfo_sermons_r2_key( $attachment_id );
	$keys[] = 'wp-content/uploads/' . nfo_sermons_upload_path( $attachment_id );

	foreach ( array_unique( array_filter( $keys ) ) as $key ) {
		$response = wp_remote_head( nfo_sermons_r2_url( $key ), array( 'timeout' => 10, 'redirection' => 0 ) );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			continue;
		}
		$bytes = (int) wp_remote_retrieve_header( $response, 'content-length' );
		update_post_meta( $attachment_id, 'nfo_r2_key', $key );
		update_post_meta( $attachment_id, 'nfo_r2_bytes', (string) $bytes );
		update_post_meta( $attachment_id, 'nfo_r2_status', 'done' );
		update_post_meta( $attachment_id, 'nfo_r2_local_removed', '1' );
		update_post_meta( $attachment_id, 'nfo_file_tidied', '1' ); // Its address is already out there.
		foreach ( array( 'nfo_r2_next', 'nfo_r2_error', 'nfo_r2_attempts' ) as $meta ) {
			delete_post_meta( $attachment_id, $meta );
		}
		nfo_sermons_filter_bump();
		return true;
	}
	return false;
}

/* ------------------------------------------------------------------------
 * Local copies
 * --------------------------------------------------------------------- */

/** Files on R2 whose local copy is still on the server. */
function nfo_sermons_r2_done_with_local( $limit = 20 ) {
	$ids = get_posts(
		array(
			'post_type'        => 'attachment',
			'post_status'      => 'any',
			'posts_per_page'   => $limit,
			'fields'           => 'ids',
			'suppress_filters' => true,
			'no_found_rows'    => true,
			'meta_query'       => array(
				array( 'key' => 'nfo_r2_status', 'value' => 'done' ),
				array( 'key' => 'nfo_r2_local_removed', 'compare' => 'NOT EXISTS' ),
			),
		)
	);
	return array_map( 'intval', $ids );
}

/** Delete the server copy of a file that is on R2, after checking R2 still has it. */
function nfo_sermons_r2_remove_local( $attachment_id ) {
	$file = get_attached_file( $attachment_id );
	if ( ! $file || ! file_exists( $file ) ) {
		update_post_meta( $attachment_id, 'nfo_r2_local_removed', '1' );
		return true;
	}
	$check = nfo_sermons_r2_check( (string) get_post_meta( $attachment_id, 'nfo_r2_key', true ), filesize( $file ) );
	if ( is_wp_error( $check ) ) {
		return $check;
	}
	wp_delete_file( $file );
	if ( file_exists( $file ) ) {
		return new WP_Error( 'nfo_r2_delete', __( 'The server copy could not be deleted.', 'nfo-sermons' ) );
	}
	update_post_meta( $attachment_id, 'nfo_r2_local_removed', '1' );
	return true;
}

/* ------------------------------------------------------------------------
 * File paths for Sermon Stats (R2 or not)
 * --------------------------------------------------------------------- */

/** Uploads path (e.g. 2026/12/Northside-am.mp3) of each audio slot, or its URL. */
function nfo_sermons_sync_paths( $post_id ) {
	$slots = array( '' => 'nfo_sermon_audio_id' );
	for ( $i = 2; $i <= 4; $i++ ) {
		$slots[ "_{$i}" ] = "nfo_sermon_audio_{$i}_id";
	}
	foreach ( $slots as $suffix => $id_key ) {
		$attachment = (int) get_post_meta( $post_id, $id_key, true );
		if ( $attachment ) {
			$path = nfo_sermons_upload_path( $attachment );
		} else {
			$path = (string) get_post_meta( $post_id, '' === $suffix ? 'nfo_sermon_audiourl' : "nfo_sermon_audio{$suffix}_url", true );
		}
		nfo_sermons_update_field( $post_id, "nfo_sermon_audio{$suffix}_path", $path );
	}
}

/** Tell Sermon Stats where this plugin keeps file paths. */
function nfo_sermons_stats_sources( $sources ) {
	$sources   = (array) $sources;
	$sources[] = array( 'post_type' => NFO_SERMON_POST_TYPE, 'meta_key' => 'nfo_sermon_audio_path' ); // phpcs:ignore WordPress.DB.SlowDBQuery
	for ( $i = 2; $i <= 4; $i++ ) {
		$sources[] = array( 'post_type' => NFO_SERMON_POST_TYPE, 'meta_key' => "nfo_sermon_audio_{$i}_path" ); // phpcs:ignore WordPress.DB.SlowDBQuery
	}
	return $sources;
}
add_filter( 'nfo_sermon_stats_sources', 'nfo_sermons_stats_sources' );

/** Sermon Stats sends listening time to the Worker on the files address. */
function nfo_sermons_stats_listen_endpoint( $url ) {
	if ( '' === (string) $url && nfo_sermons_r2_serving() ) {
		return nfo_sermons_r2_base() . '/_listen';
	}
	return $url;
}
add_filter( 'nfo_sermon_stats_listen_endpoint', 'nfo_sermons_stats_listen_endpoint' );

/** Fill in paths on existing sermons, 200 per admin page load, once. */
function nfo_sermons_backfill_paths() {
	if ( '1' === get_option( 'nfo_sermons_paths_done' ) || wp_doing_ajax() ) {
		return;
	}
	$ids = get_posts(
		array(
			'post_type'        => NFO_SERMON_POST_TYPE,
			'post_status'      => 'any',
			'posts_per_page'   => 200,
			'fields'           => 'ids',
			'suppress_filters' => true,
			'no_found_rows'    => true,
			'meta_query'       => array(
				array( 'key' => 'nfo_sermon_audio_path', 'compare' => 'NOT EXISTS' ),
			),
		)
	);
	foreach ( $ids as $post_id ) {
		nfo_sermons_sync_paths( $post_id );
	}
	if ( count( $ids ) < 200 ) {
		update_option( 'nfo_sermons_paths_done', '1', false );
	}
}
add_action( 'admin_init', 'nfo_sermons_backfill_paths' );

/* ------------------------------------------------------------------------
 * Admin: status, buttons, list column, notice
 * --------------------------------------------------------------------- */

/** Attachment counts by R2 status, plus files only on R2. */
function nfo_sermons_r2_counts() {
	global $wpdb;
	$rows   = $wpdb->get_results( "SELECT meta_value AS s, COUNT(*) AS n FROM {$wpdb->postmeta} WHERE meta_key = 'nfo_r2_status' GROUP BY meta_value", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$counts = array( 'queued' => 0, 'done' => 0, 'failed' => 0 );
	foreach ( (array) $rows as $row ) {
		$counts[ $row['s'] ] = (int) $row['n'];
	}
	$counts['only_r2'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = 'nfo_r2_local_removed'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return $counts;
}

/** Status box under the Files settings. */
function nfo_sermons_r2_status_box() {
	$missing = nfo_sermons_r2_missing_constants();
	$counts  = nfo_sermons_r2_counts();
	$last    = (int) get_option( 'nfo_sermons_r2_last_run' );
	$next    = wp_next_scheduled( NFO_SERMONS_R2_HOOK );
	echo '<h2 class="title">' . esc_html__( 'Status', 'nfo-sermons' ) . '</h2>';
	echo '<table class="form-table" role="presentation"><tbody>';

	echo '<tr><th scope="row">' . esc_html__( 'Keys in wp-config.php', 'nfo-sermons' ) . '</th><td>';
	if ( $missing ) {
		/* translators: %s: constant names */
		echo '<span style="color:#b32d2e">' . esc_html( sprintf( __( 'Missing: %s', 'nfo-sermons' ), implode( ', ', $missing ) ) ) . '</span>';
	} else {
		/* translators: %s: bucket name */
		echo esc_html( sprintf( __( 'Set. Bucket: %s', 'nfo-sermons' ), NFO_SERMONS_R2_BUCKET ) );
		$problem = nfo_sermons_r2_key_problem();
		if ( '' !== $problem ) {
			echo '<p style="color:#b32d2e">' . esc_html( $problem ) . '</p>';
		}
	}
	echo '</td></tr>';

	echo '<tr><th scope="row">' . esc_html__( 'Files', 'nfo-sermons' ) . '</th><td>';
	/* translators: 1: on R2, 2: waiting, 3: failed */
	echo esc_html( sprintf( __( '%1$d on R2, %2$d waiting, %3$d failed', 'nfo-sermons' ), $counts['done'], $counts['queued'], $counts['failed'] ) );
	if ( $counts['only_r2'] ) {
		/* translators: %d: number of files */
		echo '<p class="description">' . esc_html( sprintf( _n( '%d file is only on R2 (no server copy). Turning R2 off would break its links.', '%d files are only on R2 (no server copy). Turning R2 off would break their links.', $counts['only_r2'], 'nfo-sermons' ), $counts['only_r2'] ) ) . '</p>';
	}
	echo '</td></tr>';

	echo '<tr><th scope="row">' . esc_html__( 'Background job', 'nfo-sermons' ) . '</th><td>';
	echo esc_html( $last ? sprintf( /* translators: %s: time ago */ __( 'Last ran %s ago.', 'nfo-sermons' ), human_time_diff( $last ) ) : __( 'Not run yet.', 'nfo-sermons' ) );
	if ( $next ) {
		echo ' ' . esc_html( sprintf( /* translators: %s: time */ __( 'Next run in %s.', 'nfo-sermons' ), human_time_diff( time(), max( time(), $next ) ) ) );
	}
	echo '<p class="description">' . esc_html__( 'Runs through WordPress cron, so the site needs a real cron job calling wp-cron.php.', 'nfo-sermons' ) . '</p>';
	echo '</td></tr>';

	if ( nfo_sermons_r2_active() ) {
		$queue_url = wp_nonce_url( admin_url( 'admin-post.php?action=nfo_sermons_r2_queue_all' ), 'nfo_sermons_r2_queue_all' );
		$retry_url = wp_nonce_url( admin_url( 'admin-post.php?action=nfo_sermons_r2_retry' ), 'nfo_sermons_r2_retry' );
		echo '<tr><th scope="row">' . esc_html__( 'Actions', 'nfo-sermons' ) . '</th><td>';
		echo '<a class="button" href="' . esc_url( $queue_url ) . '">' . esc_html__( 'Send all existing files', 'nfo-sermons' ) . '</a> ';
		if ( $counts['failed'] ) {
			echo '<a class="button" href="' . esc_url( $retry_url ) . '">' . esc_html__( 'Retry failed files', 'nfo-sermons' ) . '</a>';
		}
		echo '<p class="description">' . esc_html__( 'Existing files go a few at a time in the background. For many files, wp nfo-sermons r2-offload in the terminal is faster.', 'nfo-sermons' ) . '</p>';
		echo '</td></tr>';
	}
	echo '</tbody></table>';
}

function nfo_sermons_r2_action_queue_all() {
	if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'nfo_sermons_r2_queue_all' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'nfo-sermons' ) );
	}
	$count = nfo_sermons_r2_active() ? nfo_sermons_r2_queue_all() : 0;
	wp_safe_redirect( add_query_arg( 'nfo_r2_queued', $count, admin_url( 'edit.php?post_type=' . NFO_SERMON_POST_TYPE . '&page=nfo-sermons-settings#files' ) ) );
	exit;
}
add_action( 'admin_post_nfo_sermons_r2_queue_all', 'nfo_sermons_r2_action_queue_all' );

function nfo_sermons_r2_action_retry() {
	if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'nfo_sermons_r2_retry' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'nfo-sermons' ) );
	}
	$count = 0;
	$ids   = get_posts(
		array(
			'post_type'        => 'attachment',
			'post_status'      => 'any',
			'posts_per_page'   => -1,
			'fields'           => 'ids',
			'suppress_filters' => true,
			'meta_query'       => array( array( 'key' => 'nfo_r2_status', 'value' => 'failed' ) ),
		)
	);
	foreach ( $ids as $attachment_id ) {
		if ( nfo_sermons_r2_queue_attachment( $attachment_id, true ) ) {
			$count++;
		}
	}
	if ( $count ) {
		nfo_sermons_r2_schedule_soon();
	}
	wp_safe_redirect( add_query_arg( 'nfo_r2_queued', $count, admin_url( 'edit.php?post_type=' . NFO_SERMON_POST_TYPE . '&page=nfo-sermons-settings#files' ) ) );
	exit;
}
add_action( 'admin_post_nfo_sermons_r2_retry', 'nfo_sermons_r2_action_retry' );

/** Notices: files queued by a button, and failed files. */
function nfo_sermons_r2_notices() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$screen = get_current_screen();
	if ( ! $screen || NFO_SERMON_POST_TYPE !== $screen->post_type ) {
		return;
	}
	if ( isset( $_GET['nfo_r2_queued'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		$n = (int) $_GET['nfo_r2_queued']; // phpcs:ignore WordPress.Security.NonceVerification
		/* translators: %d: number of files */
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( '%d file queued for R2 (or found there already).', '%d files queued for R2 (or found there already).', $n, 'nfo-sermons' ), $n ) ) . '</p></div>';
	}
	if ( ! nfo_sermons_r2_active() ) {
		return;
	}
	$counts = nfo_sermons_r2_counts();
	if ( $counts['failed'] ) {
		$url = admin_url( 'edit.php?post_type=' . NFO_SERMON_POST_TYPE . '&page=nfo-sermons-settings#files' );
		/* translators: %d: number of files */
		echo '<div class="notice notice-warning"><p>' . esc_html( sprintf( _n( '%d sermon file could not be sent to R2. It is still served from this site.', '%d sermon files could not be sent to R2. They are still served from this site.', $counts['failed'], 'nfo-sermons' ), $counts['failed'] ) ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'See Files settings', 'nfo-sermons' ) . '</a></p></div>';
	}
}
add_action( 'admin_notices', 'nfo_sermons_r2_notices' );

function nfo_sermons_r2_columns( $columns ) {
	if ( nfo_sermons_r2_serving() ) {
		$columns['nfo_r2'] = __( 'R2', 'nfo-sermons' );
	}
	return $columns;
}
add_filter( 'manage_' . NFO_SERMON_POST_TYPE . '_posts_columns', 'nfo_sermons_r2_columns', 20 );

function nfo_sermons_r2_column( $column, $post_id ) {
	if ( 'nfo_r2' !== $column ) {
		return;
	}
	$attachment = (int) get_post_meta( $post_id, 'nfo_sermon_audio_id', true );
	if ( ! $attachment ) {
		echo '<span aria-hidden="true">—</span>';
		return;
	}
	$status = get_post_meta( $attachment, 'nfo_r2_status', true );
	$labels = array(
		'done'   => __( 'On R2', 'nfo-sermons' ),
		'queued' => __( 'Waiting', 'nfo-sermons' ),
		'failed' => __( 'Failed', 'nfo-sermons' ),
	);
	$label = $labels[ $status ] ?? __( 'This site', 'nfo-sermons' );
	$error = (string) get_post_meta( $attachment, 'nfo_r2_error', true );
	$style = 'failed' === $status ? ' style="color:#b32d2e"' : '';
	echo '<span' . $style . ( '' !== $error ? ' title="' . esc_attr( $error ) . '"' : '' ) . '>' . esc_html( $label ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
}
add_action( 'manage_' . NFO_SERMON_POST_TYPE . '_posts_custom_column', 'nfo_sermons_r2_column', 10, 2 );
