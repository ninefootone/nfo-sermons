<?php
/**
 * Front-end stylesheets.
 *
 * - assets/front.css: always, on sermon pages and wherever a plugin
 *   shortcode is used. Page-type helper classes and what the filter needs
 *   to work.
 * - assets/front-theme.css: a plain starting look for the filter and the
 *   audio player, switchable in Settings → Base styles. Weightless where it
 *   can be, so a site's own CSS wins.
 */

defined( 'ABSPATH' ) || exit;

function nfo_sermons_enqueue_front() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	wp_enqueue_style( 'nfo-sermons-front', plugins_url( 'assets/front.css', NFO_SERMONS_FILE ), array(), NFO_SERMONS_VERSION );
	if ( '1' !== nfo_sermons_setting( 'base_styles' ) ) {
		return;
	}
	wp_enqueue_style( 'nfo-sermons-theme', plugins_url( 'assets/front-theme.css', NFO_SERMONS_FILE ), array( 'nfo-sermons-front' ), NFO_SERMONS_VERSION );

	// Player icons in the accent colour: WordPress's icon image as a stencil.
	// Its address comes from WordPress, so it is right on any install.
	$svg  = esc_url( includes_url( 'js/mediaelement/mejs-controls.svg' ) );
	$css  = ".nfo-sermon-audio .mejs-controls .mejs-button>button{background:var(--nfo-accent,var(--e-global-color-primary,#406e8e));-webkit-mask:url({$svg}) no-repeat;mask:url({$svg}) no-repeat}";
	foreach ( array( 'play' => '0 0', 'pause' => '-20px 0', 'replay' => '-160px 0', 'mute' => '-60px 0', 'unmute' => '-40px 0' ) as $state => $pos ) {
		$css .= ".nfo-sermon-audio .mejs-controls .mejs-{$state}>button{-webkit-mask-position:{$pos};mask-position:{$pos}}";
	}
	wp_add_inline_style( 'nfo-sermons-theme', $css );
}

add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( is_post_type_archive( NFO_SERMON_POST_TYPE ) || is_singular( NFO_SERMON_POST_TYPE ) || is_tax( array_keys( nfo_sermons_taxonomy_definitions() ) ) ) {
			nfo_sermons_enqueue_front();
		}
	}
);
