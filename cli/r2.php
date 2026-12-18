<?php
/**
 * wp nfo-sermons r2-offload [--dry-run] [--limit=<n>] [--sermon=<id>] [--retry-failed] [--remove-local]
 *
 * Sends existing sermon files to R2 now, one after another, with the same
 * copy-and-check as the background job. Needs the wp-config keys and the
 * files address; "Send files to R2" may still be off, so a whole site can be
 * copied first and its links switched in one go by ticking it afterwards.
 */

defined( 'ABSPATH' ) || exit;

class NFO_Sermons_R2_Command {

	/**
	 * Send sermon files to R2.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : List what would be sent, send nothing.
	 *
	 * [--limit=<n>]
	 * : Send at most this many files.
	 *
	 * [--sermon=<id>]
	 * : Only this sermon's files.
	 *
	 * [--retry-failed]
	 * : Include files that failed in the background job.
	 *
	 * [--remove-local]
	 * : Delete each server copy as soon as its R2 copy is checked, then also
	 * clear any other file already on R2 that still has a server copy. For
	 * imports bigger than the hosting quota: import a batch, run this, repeat.
	 * Needs "Send files to R2" ticked, so links never point at a deleted file.
	 *
	 * ## EXAMPLES
	 *
	 *     wp nfo-sermons r2-offload --dry-run
	 *     wp nfo-sermons r2-offload --limit=5
	 *     wp nfo-sermons r2-offload
	 *     wp nfo-sermons r2-offload --remove-local
	 */
	public function __invoke( $args, $assoc ) {
		$dry   = ! empty( $assoc['dry-run'] );
		$limit = isset( $assoc['limit'] ) ? max( 0, (int) $assoc['limit'] ) : 0;
		$retry = ! empty( $assoc['retry-failed'] );
		$purge = ! empty( $assoc['remove-local'] );

		$missing = nfo_sermons_r2_missing_constants();
		if ( $missing ) {
			WP_CLI::error( 'Missing in wp-config.php: ' . implode( ', ', $missing ) );
		}
		if ( '' === nfo_sermons_r2_base() ) {
			WP_CLI::error( 'Set the files address first (Talks → Settings → Files).' );
		}
		if ( $purge && '1' !== nfo_sermons_setting( 'r2_enabled' ) ) {
			WP_CLI::error( '--remove-local needs "Send files to R2" ticked (Talks → Settings → Files), or links would point at deleted files.' );
		}
		if ( '1' !== nfo_sermons_setting( 'r2_enabled' ) ) {
			WP_CLI::warning( '"Send files to R2" is off: files will be copied and checked, and their links switch when you tick it.' );
		}

		// Fill in stats paths on any sermon that hasn't been saved since 0.14.
		foreach ( get_posts( array( 'post_type' => NFO_SERMON_POST_TYPE, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 'suppress_filters' => true ) ) as $post_id ) {
			nfo_sermons_sync_paths( $post_id );
		}

		$todo    = array();
		$skipped = array( 'done' => 0, 'failed' => 0, 'no file' => 0 );
		foreach ( nfo_sermons_r2_all_attachments( isset( $assoc['sermon'] ) ? (int) $assoc['sermon'] : 0 ) as $attachment_id ) {
			$status = get_post_meta( $attachment_id, 'nfo_r2_status', true );
			$file   = get_attached_file( $attachment_id );
			if ( 'done' === $status ) {
				$skipped['done']++;
			} elseif ( 'failed' === $status && ! $retry ) {
				$skipped['failed']++;
			} elseif ( ! $file || ! file_exists( $file ) ) {
				$skipped['no file']++;
			} else {
				$todo[] = $attachment_id;
			}
		}
		if ( $limit ) {
			$todo = array_slice( $todo, 0, $limit );
		}

		WP_CLI::log( sprintf( 'Bucket %s, files address %s', NFO_SERMONS_R2_BUCKET, nfo_sermons_r2_base() ) );
		WP_CLI::log( sprintf( 'To send: %d. Already on R2: %d. Failed before (use --retry-failed): %d. No server copy: %d.', count( $todo ), $skipped['done'], $skipped['failed'], $skipped['no file'] ) );

		$sent  = 0;
		$fails = 0;
		$bytes = 0;
		foreach ( $todo as $n => $attachment_id ) {
			$file = get_attached_file( $attachment_id );
			$size = filesize( $file );
			$key  = nfo_sermons_r2_key( $attachment_id );
			$line = sprintf( '[%d/%d] %s (%s)', $n + 1, count( $todo ), $key, size_format( $size, 1 ) );
			if ( $dry ) {
				WP_CLI::log( $line . ' → ' . nfo_sermons_r2_url( $key ) );
				continue;
			}
			$result = nfo_sermons_r2_send( $attachment_id );
			if ( true === $result ) {
				$sent++;
				$bytes += $size;
				if ( $purge ) {
					$removed = nfo_sermons_r2_remove_local( $attachment_id );
					$line   .= true === $removed ? ' (server copy removed)' : ' (server copy KEPT: ' . $removed->get_error_message() . ')';
				}
				WP_CLI::log( $line . ' OK' );
			} else {
				$fails++;
				nfo_sermons_r2_failed_try( $attachment_id, $result );
				WP_CLI::warning( $line . ' ' . $result->get_error_message() );
				if ( 1 === $fails && 0 === $sent && in_array( $result->get_error_code(), array( 'nfo_r2_put', 'nfo_r2_check' ), true ) ) {
					WP_CLI::error( 'Stopping after the first file failed; fix that and run again.' );
				}
			}
		}

		if ( $dry ) {
			WP_CLI::success( 'Dry run, nothing sent.' );
			return;
		}
		$message = sprintf( 'Sent %d file(s), %s. Failed: %d.', $sent, size_format( $bytes, 1 ), $fails );
		if ( $purge ) {
			// Files the background job sent meanwhile (e.g. during an import).
			$cleared = 0;
			$kept    = 0;
			foreach ( nfo_sermons_r2_done_with_local( -1 ) as $attachment_id ) {
				$file = get_attached_file( $attachment_id );
				if ( ! $file || ! file_exists( $file ) ) {
					update_post_meta( $attachment_id, 'nfo_r2_local_removed', '1' );
					continue;
				}
				$removed = nfo_sermons_r2_remove_local( $attachment_id );
				if ( true === $removed ) {
					$cleared++;
				} else {
					$kept++;
					WP_CLI::warning( sprintf( 'Server copy kept for attachment %d: %s', $attachment_id, $removed->get_error_message() ) );
				}
			}
			$message .= sprintf( ' Other server copies removed: %d. Kept (R2 check failed): %d.', $cleared, $kept );
		}
		$fails ? WP_CLI::warning( $message ) : WP_CLI::success( $message );
	}
}

WP_CLI::add_command( 'nfo-sermons r2-offload', 'NFO_Sermons_R2_Command' );
