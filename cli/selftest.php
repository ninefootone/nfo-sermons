<?php
/**
 * WP-CLI: wp nfo-sermons selftest
 *
 * Loads the plugin's admin and front-end pages on this site, as a logged-in
 * administrator, and reports any that fail or show WordPress's "critical
 * error" page. Run it on the dev site after uploading a new build, before
 * clicking around. Changes nothing.
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

class NFO_Sermons_Selftest_Command {

	/**
	 * Load every plugin screen and report failures.
	 *
	 * ## OPTIONS
	 *
	 * [--user=<id>]
	 * : Administrator to load admin pages as. Default: the first administrator.
	 *
	 * @when after_wp_load
	 */
	public function __invoke( $args, $assoc ) {
		$user_id = (int) ( $assoc['user'] ?? 0 );
		if ( ! $user_id ) {
			$admins  = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
			$user_id = $admins ? (int) $admins[0] : 0;
		}
		if ( ! $user_id || ! user_can( $user_id, 'manage_options' ) ) {
			WP_CLI::error( 'No administrator found. Pass --user=<id>.' );
		}

		$sermon = get_posts( array( 'post_type' => NFO_SERMON_POST_TYPE, 'post_status' => 'publish', 'posts_per_page' => 1, 'fields' => 'ids' ) );
		$sermon = $sermon ? (int) $sermon[0] : 0;

		$admin = array(
			'Sermon list'      => admin_url( 'edit.php?post_type=' . NFO_SERMON_POST_TYPE ),
			'New sermon'       => admin_url( 'post-new.php?post_type=' . NFO_SERMON_POST_TYPE ),
			'Sermon settings'  => admin_url( 'edit.php?post_type=' . NFO_SERMON_POST_TYPE . '&page=nfo-sermons-settings' ),
		);
		if ( $sermon ) {
			$admin['Edit sermon'] = admin_url( 'post.php?post=' . $sermon . '&action=edit' );
		}

		$front = array( 'Sermon listing' => get_post_type_archive_link( NFO_SERMON_POST_TYPE ) );
		if ( $front['Sermon listing'] ) {
			// Page 2 only exists once there are more talks than fit on page 1 (a new site has none).
			if ( (int) wp_count_posts( NFO_SERMON_POST_TYPE )->publish > max( 1, (int) get_option( 'posts_per_page' ) ) ) {
				$front['Listing page 2'] = trailingslashit( $front['Sermon listing'] ) . 'page/2/';
			}
			$front['Filtered listing'] = add_query_arg( array( 'q' => 'the', 'book' => 'genesis' ), $front['Sermon listing'] );
		}
		if ( $sermon ) {
			$front['Single sermon'] = get_permalink( $sermon );
		}

		foreach ( nfo_sermons_taxonomy_definitions() as $taxonomy => $def ) {
			$terms = get_terms( array( 'taxonomy' => $taxonomy, 'number' => 1, 'hide_empty' => true ) );
			// reset(), not [0]: with hide_empty, hierarchical taxonomies can return non-zero keys.
			$term = ( $terms && ! is_wp_error( $terms ) ) ? reset( $terms ) : null;
			if ( $term instanceof WP_Term ) {
				$admin[ $def[2] . ' list' ] = admin_url( 'edit-tags.php?taxonomy=' . $taxonomy . '&post_type=' . NFO_SERMON_POST_TYPE );
				$admin[ $def[1] . ' edit' ]  = admin_url( 'term.php?taxonomy=' . $taxonomy . '&tag_ID=' . $term->term_id . '&post_type=' . NFO_SERMON_POST_TYPE );
				$front[ $def[1] . ' page' ]  = get_term_link( $term );
			}
		}

		// Log in as the administrator for the admin requests.
		$expires = time() + 600;
		$cookies = array(
			new WP_Http_Cookie( array( 'name' => SECURE_AUTH_COOKIE, 'value' => wp_generate_auth_cookie( $user_id, $expires, 'secure_auth' ) ) ),
			new WP_Http_Cookie( array( 'name' => AUTH_COOKIE, 'value' => wp_generate_auth_cookie( $user_id, $expires, 'auth' ) ) ),
			new WP_Http_Cookie( array( 'name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie( $user_id, $expires, 'logged_in' ) ) ),
		);

		$failed = 0;
		$rows   = array();
		foreach ( array( 'admin' => $admin, 'front' => $front ) as $kind => $urls ) {
			foreach ( $urls as $label => $url ) {
				if ( ! $url || is_wp_error( $url ) ) {
					continue;
				}
				$problem = $this->check( add_query_arg( 'nfo_selftest', time(), $url ), 'admin' === $kind ? $cookies : array() );
				$failed += $problem ? 1 : 0;
				$rows[]  = array( 'page' => $label, 'result' => $problem ? 'FAIL: ' . $problem : 'ok', 'url' => $url );
			}
		}

		// The filter's search SQL, run directly so a database error shows.
		global $wpdb;
		$wpdb->last_error = '';
		$found            = new WP_Query( array( 'post_type' => NFO_SERMON_POST_TYPE, 'nfo_search' => 'the a', 'posts_per_page' => 5, 'fields' => 'ids' ) );
		$sql_problem      = $wpdb->last_error;
		$failed          += $sql_problem ? 1 : 0;
		$rows[]           = array( 'page' => 'Filter search query', 'result' => $sql_problem ? 'FAIL: ' . $sql_problem : 'ok (' . (int) $found->found_posts . ' matches)', 'url' => '' );

		// The series list query (all churches, then the first church), newest first.
		$churches = taxonomy_exists( 'nfo_church' ) ? get_terms( array( 'taxonomy' => 'nfo_church', 'hide_empty' => false, 'number' => 1 ) ) : array();
		foreach ( array_merge( array( null ), is_wp_error( $churches ) ? array() : $churches ) as $church ) {
			$wpdb->last_error = '';
			$list             = get_terms( nfo_sermons_series_list_args( $church, array( 'number' => 3 ) ) );
			$sql_problem      = $wpdb->last_error ?: ( is_wp_error( $list ) ? $list->get_error_message() : '' );
			$failed          += $sql_problem ? 1 : 0;
			$names            = $sql_problem ? '' : implode( ', ', array_map( static fn( $t ) => html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' ) . ' ' . get_term_meta( $t->term_id, 'latest_sermon_date', true ), $list ) );
			$rows[]           = array( 'page' => 'Series list' . ( $church ? ' (' . $church->name . ')' : '' ), 'result' => $sql_problem ? 'FAIL: ' . $sql_problem : 'ok: ' . $names, 'url' => '' );
		}

		// The series list shortcode, drawn directly.
		$wpdb->last_error = '';
		$out              = do_shortcode( '[nfo_series_list per_page="3"]' );
		$sql_problem      = $wpdb->last_error;
		$failed          += $sql_problem ? 1 : 0;
		$rows[]           = array( 'page' => 'Series list shortcode', 'result' => $sql_problem ? 'FAIL: ' . $sql_problem : 'ok (' . substr_count( $out, 'nfo-series-item' ) . ' cards)', 'url' => '' );

		// Podcast feed: built directly, then read back as XML.
		if ( function_exists( 'nfo_sermons_podcast_build' ) && nfo_sermons_podcast_enabled() ) {
			$wpdb->last_error = '';
			$feed             = nfo_sermons_podcast_build();
			$problem          = $wpdb->last_error;
			if ( ! $problem ) {
				$prev = libxml_use_internal_errors( true );
				$xml  = simplexml_load_string( $feed );
				$problem = $xml ? '' : 'not valid XML: ' . ( libxml_get_errors()[0]->message ?? '' );
				libxml_use_internal_errors( $prev );
			}
			$failed += $problem ? 1 : 0;
			$rows[]   = array( 'page' => 'Podcast feed', 'result' => $problem ? 'FAIL: ' . trim( $problem ) : 'ok (' . count( $xml->channel->item ) . ' episodes)', 'url' => nfo_sermons_podcast_url() );
		}

		// Download link on this site's address: should redirect (302) to the file.
		if ( function_exists( 'nfo_sermons_download_link' ) && 'site' === nfo_sermons_setting( 'download_links' ) ) {
			$with_audio = get_posts( array( 'post_type' => NFO_SERMON_POST_TYPE, 'post_status' => 'publish', 'posts_per_page' => 1, 'fields' => 'ids', 'meta_query' => array( array( 'key' => 'nfo_sermon_audio_id', 'value' => '0', 'compare' => '>', 'type' => 'NUMERIC' ) ) ) );
			if ( $with_audio ) {
				$link     = nfo_sermons_download_link( $with_audio[0], 'audio' );
				$response = wp_remote_head( $link, array( 'redirection' => 0, 'timeout' => 30, 'sslverify' => false ) );
				$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
				$location = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_header( $response, 'location' );
				$expected = nfo_sermons_slot_file_url( $with_audio[0], 'audio' );
				$problem  = 302 !== $code ? 'FAIL: answered ' . $code . ' (try Settings → Permalinks → Save)' : ( $location !== $expected ? 'FAIL: goes to ' . $location : '' );
				$failed  += $problem ? 1 : 0;
				$rows[]   = array( 'page' => 'Download link', 'result' => $problem ? $problem : 'ok → ' . $location, 'url' => $link );
			}
		}

		WP_CLI\Utils\format_items( 'table', $rows, array( 'page', 'result', 'url' ) );

		if ( $failed ) {
			WP_CLI::error( "$failed page(s) failed. Check wp-content/debug.log or the site admin email for the error." );
		}
		WP_CLI::success( count( $rows ) . ' pages loaded without errors.' );
	}

	/**
	 * @return string Empty if the page is fine, else what's wrong.
	 */
	private function check( $url, array $cookies ) {
		$response = wp_remote_get(
			$url,
			array(
				'cookies'     => $cookies,
				'timeout'     => 60,
				'redirection' => 3,
				'sslverify'   => false, // Loopback to ourselves; some dev certificates don't verify locally.
			)
		);
		if ( is_wp_error( $response ) ) {
			return 'request failed: ' . $response->get_error_message();
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );

		if ( false !== stripos( $body, 'critical error on this website' ) || preg_match( '/(Fatal error|Parse error)<\/b>:/i', $body ) ) {
			return 'critical error';
		}
		if ( $code >= 400 ) {
			return "HTTP $code";
		}
		if ( $cookies && false !== stripos( $body, 'id="loginform"' ) ) {
			return 'redirected to login (admin check not run)';
		}
		return '';
	}
}

WP_CLI::add_command( 'nfo-sermons selftest', 'NFO_Sermons_Selftest_Command' );
