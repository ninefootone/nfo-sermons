<?php
/**
 * wp nfo-sermons tidy-file-names [--dry-run] [--include-sent] [--sermon=<id>]
 *
 * Renames existing sermon files to the tidy pattern (date-church-title),
 * the same as Tidy file names does for new sermons.
 */

defined( 'ABSPATH' ) || exit;

class NFO_Sermons_File_Names_Command {

	/**
	 * Rename sermon files to date-church-title.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Show the new names, rename nothing.
	 *
	 * [--include-sent]
	 * : Also rename files already on R2. They are sent again under the new name;
	 * the old copies stay in the bucket until you delete them.
	 *
	 * [--sermon=<id>]
	 * : Only this sermon's files.
	 *
	 * ## EXAMPLES
	 *
	 *     wp nfo-sermons tidy-file-names --dry-run
	 *     wp nfo-sermons tidy-file-names --include-sent
	 */
	public function __invoke( $args, $assoc ) {
		$dry   = ! empty( $assoc['dry-run'] );
		$force = ! empty( $assoc['include-sent'] );
		$ids   = isset( $assoc['sermon'] ) ? array( (int) $assoc['sermon'] ) : get_posts(
			array(
				'post_type'        => NFO_SERMON_POST_TYPE,
				'post_status'      => array( 'publish', 'future', 'private' ),
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'orderby'          => 'date',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);

		$renamed = 0;
		$skipped = 0;
		$errors  = 0;
		$old_r2  = array();
		$planned = array();
		$n       = 0;
		foreach ( $ids as $post_id ) {
			foreach ( nfo_sermons_file_slots( $post_id ) as $key => $suffix ) {
				$attachment_id = (int) get_post_meta( $post_id, $key, true );
				if ( $attachment_id <= 0 || 'attachment' !== get_post_type( $attachment_id ) ) {
					continue;
				}
				$file = get_attached_file( $attachment_id );
				$base = nfo_sermons_tidy_file_name( $post_id, $suffix );
				$sent = 'done' === get_post_meta( $attachment_id, 'nfo_r2_status', true );
				if ( '' === $base || ! $file || ! file_exists( $file ) || ( $sent && ! $force ) ) {
					$skipped++;
					continue;
				}
				$old = wp_basename( $file );
				if ( $dry ) {
					$ext = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
					$n   = 0;
					// Names already taken in the folder (or earlier in this run) get -1, -2…
					$want = $base . ( $ext ? '.' . $ext : '' );
					$new  = $want === $old ? $old : wp_unique_filename( dirname( $file ), $want );
					while ( isset( $planned[ dirname( $file ) . '/' . $new ] ) ) {
						$new = preg_replace( '/(?:-(\d+))?(\.[a-z0-9]+)?$/', '-' . ( ++$n ) . '$2', $want, 1 );
					}
					$planned[ dirname( $file ) . '/' . $new ] = true;
					WP_CLI::log( sprintf( '%s → %s', $old, $new ) );
					continue;
				}
				$old_key = $sent ? (string) get_post_meta( $attachment_id, 'nfo_r2_key', true ) : '';
				$result  = nfo_sermons_rename_attachment( $attachment_id, $base, true );
				if ( is_wp_error( $result ) ) {
					$errors++;
					WP_CLI::warning( $result->get_error_message() );
				} elseif ( '' !== $result ) {
					$renamed++;
					WP_CLI::log( sprintf( '%s → %s', $old, $result ) );
					if ( '' !== $old_key ) {
						$old_r2[] = $old_key;
					}
				}
			}
			if ( ! $dry ) {
				nfo_sermons_sync_paths( $post_id );
			}
		}

		if ( $dry ) {
			WP_CLI::success( 'Dry run, nothing renamed.' );
			return;
		}
		nfo_sermons_filter_bump();
		if ( $old_r2 ) {
			WP_CLI::log( 'These old copies are still in the bucket; delete them in the Cloudflare dashboard:' );
			foreach ( $old_r2 as $key ) {
				WP_CLI::log( '  ' . $key );
			}
			WP_CLI::log( 'Their new names are sent with: wp nfo-sermons r2-offload' );
		}
		WP_CLI::success( sprintf( 'Renamed %d file(s). Skipped %d. Errors: %d.', $renamed, $skipped, $errors ) );
	}
}

WP_CLI::add_command( 'nfo-sermons tidy-file-names', 'NFO_Sermons_File_Names_Command' );
