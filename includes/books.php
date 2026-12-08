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
