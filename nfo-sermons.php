<?php
/**
 * Plugin Name:       NFO Sermons
 * Plugin URI:        https://github.com/ninefootone/nfo-sermons
 * Description:       Sermons, series, speakers and churches. Works without ACF or Elementor.
 * Version:           0.18.1
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Author:            ninefootone
 * Author URI:        https://ninefootone.co.uk
 * Text Domain:       nfo-sermons
 */

defined( 'ABSPATH' ) || exit;

define( 'NFO_SERMONS_VERSION', '0.18.1' );
define( 'NFO_SERMONS_FILE', __FILE__ );
define( 'NFO_SERMONS_DIR', plugin_dir_path( __FILE__ ) );

// Updates from GitHub releases (Plugin Update Checker v5.5, same vendored copy
// as nfo-sermon-stats). The release zip's folder must be nfo-sermons/.
// The repository is private, so each site needs NFO_GITHUB_TOKEN in
// wp-config.php: a fine-grained token with read-only Contents access to
// ninefootone/nfo-sermons only. Never put it in this repo.
if ( file_exists( NFO_SERMONS_DIR . 'lib/plugin-update-checker/plugin-update-checker.php' ) ) {
	require_once NFO_SERMONS_DIR . 'lib/plugin-update-checker/plugin-update-checker.php';
	$nfo_sermons_updates = \YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
		'https://github.com/ninefootone/nfo-sermons',
		__FILE__,
		'nfo-sermons'
	);
	$nfo_sermons_updates->getVcsApi()->enableReleaseAssets();
	if ( defined( 'NFO_GITHUB_TOKEN' ) && NFO_GITHUB_TOKEN ) {
		$nfo_sermons_updates->setAuthentication( NFO_GITHUB_TOKEN );
	}
	unset( $nfo_sermons_updates );
}

// Installed from GitHub's "Code → Download ZIP" (folder nfo-sermons-main or
// similar)? Updates match on the folder name, so say so on the admin screens.
if ( 'nfo-sermons' !== basename( __DIR__ ) ) {
	add_action(
		'admin_notices',
		static function () {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			echo '<div class="notice notice-error"><p>' . esc_html(
				sprintf(
					/* translators: %s: current folder name */
					__( 'NFO Sermons is installed in the folder "%s", so it will never update itself. Install nfo-sermons.zip from the latest GitHub release (under Assets), activate that copy, then remove this one. Sermons and settings are kept.', 'nfo-sermons' ),
					basename( __DIR__ )
				)
			) . '</p></div>';
		}
	);
}

require_once NFO_SERMONS_DIR . 'includes/settings.php';
require_once NFO_SERMONS_DIR . 'includes/post-type.php';
require_once NFO_SERMONS_DIR . 'includes/taxonomies.php';
require_once NFO_SERMONS_DIR . 'includes/books.php';
require_once NFO_SERMONS_DIR . 'includes/series.php';
require_once NFO_SERMONS_DIR . 'includes/series-list.php';
require_once NFO_SERMONS_DIR . 'includes/fields.php';
require_once NFO_SERMONS_DIR . 'includes/meta.php';
require_once NFO_SERMONS_DIR . 'includes/save.php';
require_once NFO_SERMONS_DIR . 'includes/query.php';
require_once NFO_SERMONS_DIR . 'includes/church-address.php';
require_once NFO_SERMONS_DIR . 'includes/player.php';
require_once NFO_SERMONS_DIR . 'includes/podcast.php';
require_once NFO_SERMONS_DIR . 'includes/transcripts.php';
require_once NFO_SERMONS_DIR . 'includes/file-names.php';
require_once NFO_SERMONS_DIR . 'includes/download-links.php';
require_once NFO_SERMONS_DIR . 'includes/legacy.php';
require_once NFO_SERMONS_DIR . 'includes/r2.php';
require_once NFO_SERMONS_DIR . 'includes/shortcodes.php';
require_once NFO_SERMONS_DIR . 'includes/filter.php';
require_once NFO_SERMONS_DIR . 'includes/featured.php';
require_once NFO_SERMONS_DIR . 'includes/templates.php';
require_once NFO_SERMONS_DIR . 'includes/front-assets.php';
require_once NFO_SERMONS_DIR . 'acf/field-groups.php';

if ( is_admin() ) {
	require_once NFO_SERMONS_DIR . 'admin/pickers.php';
	require_once NFO_SERMONS_DIR . 'admin/edit-screen.php';
	require_once NFO_SERMONS_DIR . 'admin/term-screens.php';
	require_once NFO_SERMONS_DIR . 'admin/loop-grids.php';
	require_once NFO_SERMONS_DIR . 'admin/shortcode-help.php';
}

/**
 * Elementor Pro extras (query IDs, dynamic tags). Only with Elementor Pro.
 */
function nfo_sermons_load_integrations() {
	if ( defined( 'ELEMENTOR_PRO_VERSION' ) ) {
		require_once NFO_SERMONS_DIR . 'integrations/elementor/elementor.php';
	}
}
add_action( 'plugins_loaded', 'nfo_sermons_load_integrations', 20 );

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once NFO_SERMONS_DIR . 'cli/import.php';
	require_once NFO_SERMONS_DIR . 'cli/selftest.php';
	require_once NFO_SERMONS_DIR . 'cli/podcast.php';
	require_once NFO_SERMONS_DIR . 'cli/r2.php';
	require_once NFO_SERMONS_DIR . 'cli/file-names.php';
	require_once NFO_SERMONS_DIR . 'cli/legacy.php';
}

/**
 * Without ACF everything works, including the sermon edit screen, but the
 * extra fields on series, speakers, churches and services can't be edited.
 */
function nfo_sermons_acf_notice() {
	if ( class_exists( 'ACF' ) || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>' . esc_html__( 'NFO Sermons: Advanced Custom Fields Pro is not active, so series images, speaker photos and roles, archived churches and service times can\'t be edited. Sermons themselves are not affected.', 'nfo-sermons' ) . '</p></div>';
}
add_action( 'admin_notices', 'nfo_sermons_acf_notice' );

/**
 * Activation: register everything, seed the 66 books, then flush rewrites
 * so /sermons/ and the taxonomy URLs work straight away.
 */
function nfo_sermons_activate() {
	nfo_sermons_register_post_type();
	nfo_sermons_register_taxonomies();
	nfo_sermons_seed_books();
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'nfo_sermons_activate' );

function nfo_sermons_deactivate() {
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'nfo_sermons_deactivate' );
