<?php
/**
 * Tidier edit screens for series, speakers, churches, Bible books,
 * services and topics.
 *
 * Other plugins (Yoast, WP Grid Builder, Dynamic.ooo…) add their own fields
 * to every term screen. Here only these show, in this order:
 *   Name, Slug, the plugin's own fields (churches, image, photo, role,
 *   archived, usual time), Description.
 * Everything else is hidden on screen only: it still saves and works, and
 * Yoast's site-wide settings for these archives still apply.
 *
 * To show the other fields again on a site:
 *   add_filter( 'nfo_sermons_tidy_term_screens', '__return_false' );
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_enqueue_scripts',
	static function ( $hook ) {
		if ( ! in_array( $hook, array( 'edit-tags.php', 'term.php' ), true ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! array_key_exists( (string) $screen->taxonomy, nfo_sermons_taxonomy_definitions() ) ) {
			return;
		}
		if ( ! apply_filters( 'nfo_sermons_tidy_term_screens', true, $screen->taxonomy ) ) {
			return;
		}
		wp_enqueue_script( 'nfo-sermons-term-screens', plugins_url( 'assets/term-screens.js', NFO_SERMONS_FILE ), array(), NFO_SERMONS_VERSION, true );
	}
);
