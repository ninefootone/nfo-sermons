<?php
/**
 * Optional per-church sermon address for multi-church sites:
 * Settings → "Church sermon page", e.g. %church%/resources/talks, makes
 * /arborfield/resources/talks/ the Arborfield church archive itself.
 * One URL per church: links, canonical and sitemap use it, and the plain
 * church-base address 301s to it.
 */

defined( 'ABSPATH' ) || exit;

function nfo_sermons_church_pattern() {
	return taxonomy_exists( 'nfo_church' ) ? (string) nfo_sermons_setting( 'slug_church_address' ) : '';
}

function nfo_sermons_church_rewrite_rules() {
	$pattern = nfo_sermons_church_pattern();
	if ( '' === $pattern ) {
		return;
	}
	$regex = str_replace( preg_quote( '%church%', '#' ), '([^/]+)', preg_quote( $pattern, '#' ) );
	// 'top' so these win over page URLs; they only match this exact shape.
	add_rewrite_rule( '^' . $regex . '/page/?([0-9]{1,})/?$', 'index.php?nfo_church=$matches[1]&paged=$matches[2]', 'top' );
	add_rewrite_rule( '^' . $regex . '/?$', 'index.php?nfo_church=$matches[1]', 'top' );
}
add_action( 'init', 'nfo_sermons_church_rewrite_rules', 2 );

function nfo_sermons_church_term_link( $url, $term, $taxonomy ) {
	$pattern = nfo_sermons_church_pattern();
	if ( 'nfo_church' !== $taxonomy || '' === $pattern ) {
		return $url;
	}
	return home_url( user_trailingslashit( str_replace( '%church%', $term->slug, $pattern ) ) );
}
add_filter( 'term_link', 'nfo_sermons_church_term_link', 10, 3 );

/**
 * /church/arborfield/ (or the nested church base) → the church's own
 * address, so there is only ever one URL listing a church's sermons.
 */
function nfo_sermons_church_redirect() {
	if ( '' === nfo_sermons_church_pattern() || ! is_tax( 'nfo_church' ) ) {
		return;
	}
	global $wp;
	$term     = get_queried_object();
	$wanted   = trim( str_replace( '%church%', $term->slug, nfo_sermons_church_pattern() ), '/' );
	$current  = trim( preg_replace( '#/page/\d+$#', '', (string) $wp->request ), '/' );
	if ( $current !== $wanted ) {
		$paged = (int) get_query_var( 'paged' );
		$url   = get_term_link( $term );
		if ( $paged > 1 ) {
			$url = trailingslashit( $url ) . user_trailingslashit( 'page/' . $paged );
		}
		wp_safe_redirect( $url, 301 );
		exit;
	}
}
add_action( 'template_redirect', 'nfo_sermons_church_redirect' );
