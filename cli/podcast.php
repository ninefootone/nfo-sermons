<?php
/**
 * wp nfo-sermons podcast-ids <old-feed-url-or-file> [--dry-run]
 *
 * Switching from another system: copy each episode's ID (<guid>) from the
 * old podcast feed onto the matching sermon, so podcast apps don't list
 * those episodes twice. Run it on switch-over day, before the old feed
 * goes away. Episodes are matched by their audio file name (the import
 * keeps it); ChurchBuilder names also carry a 32-character code, which is
 * matched on its own if the rest of the name changed.
 */

defined( 'ABSPATH' ) || exit;

class NFO_Sermons_Podcast_Command {

	/**
	 * Copy episode IDs from an old podcast feed onto matching sermons.
	 *
	 * ## OPTIONS
	 *
	 * <feed>
	 * : The old feed's address, or a saved copy of it.
	 *
	 * [--dry-run]
	 * : Show what would change, change nothing.
	 *
	 * ## EXAMPLES
	 *
	 *     wp nfo-sermons podcast-ids "https://old.example.org/podcast.xml" --dry-run
	 */
	public function __invoke( $args, $assoc ) {
		$source = $args[0];
		$dry    = isset( $assoc['dry-run'] );

		if ( is_readable( $source ) ) {
			$body = file_get_contents( $source ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		} else {
			$response = wp_remote_get( $source, array( 'timeout' => 30 ) );
			if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
				WP_CLI::error( 'Could not fetch the feed: ' . ( is_wp_error( $response ) ? $response->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $response ) ) );
			}
			$body = wp_remote_retrieve_body( $response );
		}

		$previous = libxml_use_internal_errors( true );
		$xml      = simplexml_load_string( (string) $body, 'SimpleXMLElement', LIBXML_NONET );
		libxml_use_internal_errors( $previous );
		if ( ! $xml || ! isset( $xml->channel ) ) {
			WP_CLI::error( 'That is not an RSS feed.' );
		}

		$index = $this->audio_index();
		$rows  = array();
		$set   = 0;
		foreach ( $xml->channel->item as $item ) {
			$guid = trim( (string) $item->guid );
			$url  = isset( $item->enclosure ) ? (string) $item->enclosure['url'] : '';
			if ( '' === $guid || '' === $url ) {
				continue;
			}
			$post_id = $this->match( $url, $index );
			$current = $post_id ? (string) get_post_meta( $post_id, 'nfo_podcast_guid', true ) : '';
			if ( ! $post_id ) {
				$result = 'no matching sermon';
			} elseif ( $current === $guid ) {
				$result = 'already set';
			} else {
				$result = $dry ? 'would set' : 'set';
				if ( ! $dry ) {
					update_post_meta( $post_id, 'nfo_podcast_guid', $guid );
				}
				++$set;
			}
			$rows[] = array(
				'episode' => (string) $item->title,
				'sermon'  => $post_id ? $post_id . ' ' . get_the_title( $post_id ) : '',
				'result'  => $result,
			);
		}

		WP_CLI\Utils\format_items( 'table', $rows, array( 'episode', 'sermon', 'result' ) );
		if ( ! $dry && $set ) {
			nfo_sermons_filter_bump(); // Rebuild the cached feeds.
		}
		WP_CLI::success( sprintf( '%d of %d episodes %s.', $set, count( $rows ), $dry ? 'would be set (dry run)' : 'set' ) );
	}

	/**
	 * File name (and 32-character code, if any) → sermon ID, for every sermon's first audio.
	 */
	private function audio_index() {
		$index = array();
		$ids   = get_posts( array( 'post_type' => NFO_SERMON_POST_TYPE, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true ) );
		foreach ( $ids as $id ) {
			$names = array( nfo_sermons_audio_url( $id, 'audio' ) );
			// The name it had before Tidy file names renamed it (e.g. ChurchBuilder's).
			$attachment = (int) get_post_meta( $id, 'nfo_sermon_audio_id', true );
			if ( $attachment ) {
				$names[] = (string) get_post_meta( $attachment, 'nfo_original_file', true );
			}
			foreach ( array_filter( $names ) as $url ) {
				foreach ( $this->keys( $url ) as $key ) {
					$index[ $key ] = (int) $id;
				}
			}
		}
		return $index;
	}

	private function match( $url, array $index ) {
		foreach ( $this->keys( $url ) as $key ) {
			if ( isset( $index[ $key ] ) ) {
				return $index[ $key ];
			}
		}
		return 0;
	}

	/**
	 * @return string[] lowercase file name, plus any 32-character hex code in it.
	 */
	private function keys( $url ) {
		$name = strtolower( wp_basename( (string) wp_parse_url( (string) $url, PHP_URL_PATH ) ) );
		if ( '' === $name ) {
			return array();
		}
		$keys = array( 'name:' . $name );
		if ( preg_match( '/[0-9a-f]{32}/', $name, $m ) ) {
			$keys[] = 'code:' . $m[0];
		}
		return $keys;
	}
}

WP_CLI::add_command( 'nfo-sermons podcast-ids', 'NFO_Sermons_Podcast_Command' );
