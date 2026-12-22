<?php
/**
 * Static checks run before every build (no WordPress needed):
 *   php bin/check.php
 *
 * 1. php -l on every PHP file.
 * 2. Every nfo_sermons_* function that is called is defined somewhere.
 * 3. No nfo_sermons_* function calls itself directly (unbounded recursion,
 *    the cause of the 0.8.1 edit-screen crash).
 * 4. Every require_once'd plugin file exists.
 * 5. The Settings → Shortcodes & classes cheatsheet lists every shortcode,
 *    option (with the right default), helper class and Elementor query ID
 *    (bin/check-shortcodes.php).
 *
 * It can't catch problems that only appear inside WordPress (wrong hook
 * order, another plugin re-firing our hooks, wrong data). For those, run
 * `wp nfo-sermons selftest` on the dev site.
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

$root   = dirname( __DIR__ );
$files  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
$php    = array();
foreach ( $files as $f ) {
	if ( 'php' === $f->getExtension() && false === strpos( $f->getPathname(), '/.git/' ) ) {
		$php[] = $f->getPathname();
	}
}
sort( $php );

$errors  = array();
$defined = array();
$calls   = array();

foreach ( $php as $file ) {
	$rel = substr( $file, strlen( $root ) + 1 );
	exec( 'php -l ' . escapeshellarg( $file ) . ' 2>&1', $out, $code );
	if ( 0 !== $code ) {
		$errors[] = "$rel: syntax error: " . implode( ' ', $out );
	}
	$out = array();

	$tokens = token_get_all( file_get_contents( $file ) );
	$count  = count( $tokens );
	$depth  = 0;
	$current = null;      // Named function we're inside.
	$current_depth = -1;  // Brace depth where it started.

	for ( $i = 0; $i < $count; $i++ ) {
		$t = $tokens[ $i ];
		if ( '{' === $t || ( is_array( $t ) && in_array( $t[0], array( T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ), true ) ) ) {
			$depth++;
			continue;
		}
		if ( '}' === $t ) {
			$depth--;
			if ( null !== $current && $depth === $current_depth ) {
				$current = null;
			}
			continue;
		}
		if ( ! is_array( $t ) ) {
			continue;
		}

		// function name(
		if ( T_FUNCTION === $t[0] ) {
			$j = $i + 1;
			while ( $j < $count && is_array( $tokens[ $j ] ) && T_WHITESPACE === $tokens[ $j ][0] ) {
				$j++;
			}
			if ( is_array( $tokens[ $j ] ) && T_STRING === $tokens[ $j ][0] ) {
				$name = $tokens[ $j ][1];
				$defined[ strtolower( $name ) ] = $rel;
				if ( null === $current && 0 === strpos( $name, 'nfo_sermons_' ) ) {
					$current       = $name;
					$current_depth = $depth;
				}
				$i = $j;
			}
			continue;
		}

		// name( — a call, unless it's a method/static call or a declaration.
		if ( T_STRING === $t[0] && 0 === strpos( $t[1], 'nfo_sermons_' ) ) {
			$j = $i + 1;
			while ( $j < $count && is_array( $tokens[ $j ] ) && T_WHITESPACE === $tokens[ $j ][0] ) {
				$j++;
			}
			$k = $i - 1;
			while ( $k > 0 && is_array( $tokens[ $k ] ) && T_WHITESPACE === $tokens[ $k ][0] ) {
				$k--;
			}
			$prev_is_member = is_array( $tokens[ $k ] ) && in_array( $tokens[ $k ][0], array( T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NEW ), true );
			if ( '(' === $tokens[ $j ] && ! $prev_is_member ) {
				$calls[] = array( $t[1], $rel, $t[2] );
				if ( null !== $current && strtolower( $t[1] ) === strtolower( $current ) ) {
					$errors[] = "$rel:{$t[2]}: $current() calls itself";
				}
			}
		}

		// String callbacks: 'nfo_sermons_x' passed to add_action etc.
		if ( T_CONSTANT_ENCAPSED_STRING === $t[0] && preg_match( "/^['\"](nfo_sermons_[a-z0-9_]+)['\"]$/", $t[1], $m ) ) {
			$calls[] = array( $m[1], $rel, $t[2], true );
		}
	}

	if ( preg_match_all( "/require_once\s+NFO_SERMONS_DIR\s*\.\s*'([^']+)'/", file_get_contents( $file ), $req ) ) {
		foreach ( $req[1] as $path ) {
			if ( ! file_exists( "$root/$path" ) ) {
				$errors[] = "$rel: requires missing file $path";
			}
		}
	}
}

foreach ( $calls as $call ) {
	list( $name, $rel, $line ) = $call;
	$is_string = ! empty( $call[3] );
	if ( isset( $defined[ strtolower( $name ) ] ) ) {
		continue;
	}
	// Strings that are names of options, nonces or filters, not callbacks.
	$not_callbacks = array( 'nfo_sermons_settings', 'nfo_sermons_flush_rewrites', 'nfo_sermons_pickers', 'nfo_sermons_elementor_current_term', 'nfo_sermons_series_card_html', 'nfo_sermons_series_list_args', 'nfo_sermons_podcast_query_args', 'nfo_sermons_podcast_item', 'nfo_sermons_podcast_channel', 'nfo_sermons_podcast_cache_ttl', 'nfo_sermons_podcast_bypass_maintenance', 'nfo_sermons_podcast_rules', 'nfo_sermons_podcast_xml_text', 'nfo_sermons_podcast_xml_url', 'nfo_sermons_deleted_terms', 'nfo_sermons_filter_version', 'nfo_sermons_tidy_term_screens', 'nfo_sermons_r2_lock', 'nfo_sermons_r2_last_run', 'nfo_sermons_r2_sent', 'nfo_sermons_paths_done', 'nfo_sermons_r2_retry', 'nfo_sermons_file_name', 'nfo_sermons_file_renamed', 'nfo_sermons_loop_fix', 'nfo_sermons_legacy_speakers' );
	if ( $is_string && in_array( strtolower( $name ), $not_callbacks, true ) ) {
		continue;
	}
	$errors[] = "$rel:$line: $name() is called but never defined";
}

// In its own process, because it needs stand-ins for WordPress functions.
if ( ! $errors ) {
	exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/check-shortcodes.php' ) . ' 2>&1', $out, $code );
	if ( 0 !== $code ) {
		$errors = $out ? $out : array( 'bin/check-shortcodes.php failed' );
	}
}

if ( $errors ) {
	fwrite( STDERR, implode( "\n", array_unique( $errors ) ) . "\n" );
	fwrite( STDERR, count( array_unique( $errors ) ) . " problem(s).\n" );
	exit( 1 );
}
echo 'OK: ' . count( $php ) . ' files, ' . count( $defined ) . " functions, no problems found.\n";
