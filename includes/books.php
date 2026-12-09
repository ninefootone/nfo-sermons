<?php
/**
 * The 66 books of the Bible, seeded as nfo_book terms with a book number
 * (term meta nfo_book_number, 1-66) so lists can be ordered canonically.
 * Passage parsing for the auto-set comes in step 3.
 */

defined( 'ABSPATH' ) || exit;

/**
 * @return string[] Book names in canonical order (index + 1 = book number).
 */
function nfo_sermons_books() {
	return array(
		'Genesis', 'Exodus', 'Leviticus', 'Numbers', 'Deuteronomy', 'Joshua', 'Judges', 'Ruth',
		'1 Samuel', '2 Samuel', '1 Kings', '2 Kings', '1 Chronicles', '2 Chronicles', 'Ezra',
		'Nehemiah', 'Esther', 'Job', 'Psalms', 'Proverbs', 'Ecclesiastes', 'Song of Songs',
		'Isaiah', 'Jeremiah', 'Lamentations', 'Ezekiel', 'Daniel', 'Hosea', 'Joel', 'Amos',
		'Obadiah', 'Jonah', 'Micah', 'Nahum', 'Habakkuk', 'Zephaniah', 'Haggai', 'Zechariah',
		'Malachi',
		'Matthew', 'Mark', 'Luke', 'John', 'Acts', 'Romans', '1 Corinthians', '2 Corinthians',
		'Galatians', 'Ephesians', 'Philippians', 'Colossians', '1 Thessalonians',
		'2 Thessalonians', '1 Timothy', '2 Timothy', 'Titus', 'Philemon', 'Hebrews', 'James',
		'1 Peter', '2 Peter', '1 John', '2 John', '3 John', 'Jude', 'Revelation',
	);
}

/**
 * Create any missing book terms and set their book number.
 * Safe to run more than once: existing terms are matched by slug and left
 * as they are apart from the number.
 */
function nfo_sermons_seed_books() {
	if ( ! taxonomy_exists( 'nfo_book' ) ) {
		return;
	}

	foreach ( nfo_sermons_books() as $index => $name ) {
		$slug = sanitize_title( $name );
		$term = get_term_by( 'slug', $slug, 'nfo_book' );

		if ( ! $term ) {
			$result = wp_insert_term( $name, 'nfo_book', array( 'slug' => $slug ) );
			if ( is_wp_error( $result ) ) {
				continue;
			}
			$term_id = (int) $result['term_id'];
		} else {
			$term_id = (int) $term->term_id;
		}

		update_term_meta( $term_id, 'nfo_book_number', (string) ( $index + 1 ) );
	}
}

/**
 * Other spellings and abbreviations, mapped to the book name above.
 * Matching ignores case and a trailing full stop ("Matt." = "Matt").
 * Numbered books are written here without their number; the number
 * (1, 2, 3, I, II, III, First, Second, Third) is matched separately.
 */
function nfo_sermons_book_aliases() {
	return array(
		'Genesis'         => array( 'Gen', 'Gn' ),
		'Exodus'          => array( 'Exod', 'Exo', 'Ex' ),
		'Leviticus'       => array( 'Lev', 'Lv' ),
		'Numbers'         => array( 'Num', 'Nm' ),
		'Deuteronomy'     => array( 'Deut', 'Dt' ),
		'Joshua'          => array( 'Josh' ),
		'Judges'          => array( 'Judg', 'Jdg' ),
		'Samuel'          => array( 'Sam', 'Sm' ),
		'Kings'           => array( 'Kgs', 'Kin' ),
		'Chronicles'      => array( 'Chron', 'Chr' ),
		'Nehemiah'        => array( 'Neh' ),
		'Esther'          => array( 'Esth', 'Est' ),
		'Psalms'          => array( 'Psalm', 'Pss', 'Psa', 'Ps' ),
		'Proverbs'        => array( 'Prov', 'Prv' ),
		'Ecclesiastes'    => array( 'Eccles', 'Eccl', 'Ecc', 'Qoheleth' ),
		'Song of Songs'   => array( 'Song of Solomon', 'Song', 'Canticles', 'SoS' ),
		'Isaiah'          => array( 'Isa' ),
		'Jeremiah'        => array( 'Jer' ),
		'Lamentations'    => array( 'Lam' ),
		'Ezekiel'         => array( 'Ezek', 'Eze' ),
		'Daniel'          => array( 'Dan' ),
		'Hosea'           => array( 'Hos' ),
		'Obadiah'         => array( 'Obad', 'Ob' ),
		'Jonah'           => array( 'Jon' ),
		'Micah'           => array( 'Mic' ),
		'Nahum'           => array( 'Nah' ),
		'Habakkuk'        => array( 'Hab' ),
		'Zephaniah'       => array( 'Zeph' ),
		'Haggai'          => array( 'Hag' ),
		'Zechariah'       => array( 'Zech' ),
		'Malachi'         => array( 'Mal' ),
		'Matthew'         => array( 'Matt', 'Mt' ),
		'Mark'            => array( 'Mk' ),
		'Luke'            => array( 'Lk' ),
		'John'            => array( 'Jn', 'Jhn' ),
		'Romans'          => array( 'Rom' ),
		'Corinthians'     => array( 'Cor' ),
		'Galatians'       => array( 'Gal' ),
		'Ephesians'       => array( 'Eph' ),
		'Philippians'     => array( 'Phil', 'Php' ),
		'Colossians'      => array( 'Col' ),
		'Thessalonians'   => array( 'Thess', 'Thes' ),
		'Timothy'         => array( 'Tim' ),
		'Titus'           => array( 'Tit' ),
		'Philemon'        => array( 'Philem', 'Phlm' ),
		'Hebrews'         => array( 'Heb' ),
		'James'           => array( 'Jas' ),
		'Peter'           => array( 'Pet', 'Pt' ),
		'Jude'            => array(),
		'Revelation'      => array( 'Revelations', 'Rev' ),
	);
}

/**
 * Find every Bible book named in a passage string.
 *
 * "Genesis 2:18-25; Matthew 19:1-12"     → Genesis, Matthew
 * "Jeremiah 21:1-10 & 23:1-8"            → Jeremiah (the "& 23" stays in Jeremiah)
 * "Zechariah 12:10-13:1, John 19:28-42"  → Zechariah, John
 * "1 John 4", "I Cor 13", "Matt 26"      → 1 John, 1 Corinthians, Matthew
 *
 * A word only counts as a book when a chapter number follows it, or when
 * it is the whole string, so "Mark" in "Mark my words" or "Job" in prose
 * is ignored.
 *
 * @param string $text
 * @return string[] Book names as in nfo_sermons_books(), in canonical order, no duplicates.
 */
function nfo_sermons_parse_books( $text ) {
	$text = trim( html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' ) );
	if ( '' === $text ) {
		return array();
	}

	static $lookup = null;
	static $pattern = null;
	if ( null === $lookup ) {
		$lookup = array(); // lowercase name/alias => base name (without number).
		foreach ( nfo_sermons_books() as $book ) {
			$base                       = preg_replace( '/^[123] /', '', $book );
			$lookup[ strtolower( $base ) ] = $base;
		}
		foreach ( nfo_sermons_book_aliases() as $base => $aliases ) {
			$lookup[ strtolower( $base ) ] = $base;
			foreach ( $aliases as $alias ) {
				$lookup[ strtolower( $alias ) ] = $base;
			}
		}
		// Longest first so "Song of Solomon" wins over "Song", "Psalms" over "Ps".
		$names = array_keys( $lookup );
		usort( $names, static fn( $a, $b ) => strlen( $b ) - strlen( $a ) );
		$names   = array_map( static fn( $n ) => str_replace( ' ', '\s+', preg_quote( $n, '/' ) ), $names );
		$pattern = '/(?<![\w])(?:(1|2|3|i{1,3}|first|second|third)\s*)?(' . implode( '|', $names ) . ')\.?(?=\s*\d|\s*$)/i';
	}

	if ( ! preg_match_all( $pattern, $text, $matches, PREG_SET_ORDER ) ) {
		return array();
	}

	$numbers = array( 'i' => 1, 'ii' => 2, 'iii' => 3, 'first' => 1, 'second' => 2, 'third' => 3 );
	$valid   = array_flip( nfo_sermons_books() );
	$found   = array();

	foreach ( $matches as $m ) {
		$base   = $lookup[ strtolower( preg_replace( '/\s+/', ' ', $m[2] ) ) ];
		$prefix = strtolower( $m[1] ?? '' );
		$number = $prefix ? ( $numbers[ $prefix ] ?? (int) $prefix ) : 0;
		$name   = $number ? $number . ' ' . $base : $base;

		if ( isset( $valid[ $name ] ) ) {
			$found[ $valid[ $name ] ] = $name;
		} elseif ( $number && isset( $valid[ $base ] ) ) {
			// e.g. "2 Mark" is nonsense, but keep the book rather than lose it.
			$found[ $valid[ $base ] ] = $base;
		}
	}

	ksort( $found );
	return array_values( $found );
}
