<?php
/**
 * Compares the Settings → Shortcodes cheatsheet (admin/shortcode-help.php)
 * with the shortcodes themselves. Run by bin/check.php.
 *
 * Loads the files that register shortcodes with stand-ins for the few
 * WordPress functions they need, then calls each shortcode as far as its
 * shortcode_atts(), which says exactly what it accepts and its defaults.
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

define( 'ABSPATH', __DIR__ );
define( 'NFO_SERMON_POST_TYPE', 'nfo_sermon' ); // Used in a hook name as the files load.

class NFO_Check_Atts extends Exception {
	public $pairs;
	public $tag;
	public function __construct( $pairs, $tag ) {
		parent::__construct();
		$this->pairs = $pairs;
		$this->tag   = $tag;
	}
}

$shortcodes = array();
function add_shortcode( $tag, $callback ) {
	$GLOBALS['shortcodes'][ $tag ] = $callback;
}
function shortcode_atts( $pairs, $atts, $tag = '' ) {
	throw new NFO_Check_Atts( $pairs, $tag );
}
function __( $text ) {
	return $text;
}
function add_action() {}
function add_filter() {}

$root   = dirname( __DIR__ );
$errors = array();
$files  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
foreach ( $files as $f ) {
	$path = $f->getPathname();
	if ( 'php' === $f->getExtension() && ! preg_match( '#/(\.git|bin|lib)/#', substr( $path, strlen( $root ) ) ) && preg_match( '/^\s*add_shortcode\(/m', file_get_contents( $path ) ) ) {
		require_once $path;
	}
}
require_once $root . '/admin/shortcode-help.php';

$help = nfo_sermons_shortcode_help();
foreach ( array_diff_key( $help, $shortcodes ) as $tag => $unused ) {
	$errors[] = "Cheatsheet: [$tag] is listed but isn't a shortcode";
}
foreach ( $shortcodes as $tag => $callback ) {
	if ( ! isset( $help[ $tag ] ) ) {
		$errors[] = "Cheatsheet: [$tag] is missing";
		continue;
	}
	$pairs = null;
	try {
		$callback( array() );
	} catch ( NFO_Check_Atts $e ) {
		$pairs = $e->pairs;
		if ( $e->tag !== $tag ) {
			$errors[] = "[$tag] passes \"{$e->tag}\" to shortcode_atts()";
		}
	}
	if ( null === $pairs ) {
		$errors[] = "[$tag] never calls shortcode_atts()";
		continue;
	}

	$listed = array_merge( ...array_values( $help[ $tag ]['groups'] ) );
	foreach ( array_diff_key( $pairs, $listed ) as $name => $unused ) {
		$errors[] = "Cheatsheet: [$tag] option \"$name\" is missing";
	}
	foreach ( $listed as $name => $def ) {
		if ( ! array_key_exists( $name, $pairs ) ) {
			$errors[] = "Cheatsheet: [$tag] has no option \"$name\"";
		} elseif ( $pairs[ $name ] !== $def[2] ) {
			$errors[] = "Cheatsheet: [$tag] option \"$name\" defaults to " . var_export( $pairs[ $name ], true ) . ', not ' . var_export( $def[2], true );
		} elseif ( in_array( $def[2], array( '', 0 ), true ) && ! isset( $def[3] ) ) {
			$errors[] = "Cheatsheet: [$tag] option \"$name\" needs its default in words";
		}
	}
	foreach ( $help[ $tag ]['examples'] as $example ) {
		preg_match( '/^\[(\w+)((?: \w+="[^"]*")*)\]$/', $example, $m );
		preg_match_all( '/ (\w+)=/', $m[2] ?? '', $used );
		if ( ( $m[1] ?? '' ) !== $tag || array_diff( $used[1], array_keys( $pairs ) ) ) {
			$errors[] = "Cheatsheet: bad example $example";
		}
	}
}

if ( $errors ) {
	echo implode( "\n", $errors ) . "\n";
	exit( 1 );
}
