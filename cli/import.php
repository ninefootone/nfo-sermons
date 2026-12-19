<?php
/**
 * WP-CLI: wp nfo-sermons import / purge-import
 *
 * Loads the agreed import CSV (knowledge/claude/import-format-spec.md).
 * Uses only PHP and WordPress functions: nothing here starts another
 * process, because some hosts disable proc_open.
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

class NFO_Sermons_Import_Command {

	const SOURCE_META = 'nfo_import_source_id';
	const MEDIA_META  = '_nfo_import_source';
	const TERM_META   = 'nfo_imported';

	/** Taxonomy => [ lowercase name => term_id ] for terms found or created this run. */
	private $term_cache = array();

	/** Taxonomy => [ label => true ] for terms a dry run would create. */
	private $would_create = array();

	private $dry_run   = false;
	private $skip_media = false;
	private $pause      = 0;
	private $base_dir  = '';
	private $warnings  = array();

	/** Does the CSV have a transcript column? Without one, transcripts are left alone. */
	private $has_transcript = false;

	/**
	 * Import sermons from a CSV file.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Path to the CSV.
	 *
	 * [--dry-run]
	 * : Check every row and list the new speakers, series, churches, services
	 * and topics it would create. Writes nothing.
	 *
	 * [--skip-media]
	 * : Don't download audio, downloads, artwork or transcripts (quick test runs).
	 *
	 * [--base-dir=<dir>]
	 * : Folder that relative file paths in the CSV are relative to. Default: the CSV's folder.
	 *
	 * [--offset=<n>]
	 * : Skip the first n rows.
	 *
	 * [--limit=<n>]
	 * : Import at most n rows.
	 *
	 * [--redirects=<file>]
	 * : Where to write the old URL → new URL list. Default: next to the CSV, ending -redirects.csv.
	 * A run with --offset above 0 adds to the list (batches build one file); --offset=0 or none starts it afresh.
	 *
	 * [--pause=<seconds>]
	 * : Wait this long after each download, to go easy on the old site. Default 0.
	 * A failed download (other than 404) is tried twice more, after 5 s then 20 s.
	 *
	 * ## EXAMPLES
	 *
	 *     wp nfo-sermons import sermons.csv --dry-run
	 *     wp nfo-sermons import sermons.csv --limit=5
	 *     nohup wp nfo-sermons import sermons.csv > import.log 2>&1 &
	 *
	 * @when after_wp_load
	 */
	public function import( $args, $assoc ) {
		$file = $args[0];
		if ( ! is_readable( $file ) ) {
			WP_CLI::error( "Can't read $file" );
		}

		$this->dry_run    = (bool) \WP_CLI\Utils\get_flag_value( $assoc, 'dry-run', false );
		$this->skip_media = (bool) \WP_CLI\Utils\get_flag_value( $assoc, 'skip-media', false );
		$this->pause      = max( 0, (float) ( $assoc['pause'] ?? 0 ) );
		$this->base_dir   = rtrim( $assoc['base-dir'] ?? dirname( realpath( $file ) ), '/' );
		$offset           = max( 0, (int) ( $assoc['offset'] ?? 0 ) );
		$limit            = isset( $assoc['limit'] ) ? max( 0, (int) $assoc['limit'] ) : PHP_INT_MAX;
		$redirects_file   = $assoc['redirects'] ?? preg_replace( '/\.csv$/i', '', $file ) . '-redirects.csv';

		$rows = $this->read_csv( $file );
		$rows = array_slice( $rows, $offset, $limit, true );

		// Check every row first, so a bad file fails before anything is written.
		$errors = array();
		foreach ( $rows as $line => $row ) {
			foreach ( $this->validate( $row ) as $problem ) {
				$errors[] = "Line $line ({$row['source_id']}): $problem";
			}
		}
		if ( $errors ) {
			foreach ( $errors as $e ) {
				WP_CLI::warning( $e );
			}
			WP_CLI::error( count( $errors ) . ' problem(s) in the file. Nothing was imported. Fix the CSV and run again.' );
		}

		if ( ! $this->dry_run ) {
			// Our save logic runs once per sermon, at the end of its row.
			remove_action( 'save_post', 'nfo_sermons_save_post', 20 );
			wp_defer_term_counting( true );
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$created   = 0;
		$updated   = 0;
		$redirects = array();
		$progress  = \WP_CLI\Utils\make_progress_bar( $this->dry_run ? 'Checking' : 'Importing', count( $rows ) );

		foreach ( $rows as $line => $row ) {
			$existing = $this->find_sermon( $row['source_id'] );
			$existing ? $updated++ : $created++;

			if ( $this->dry_run ) {
				$this->resolve_terms( $row );
			} else {
				$post_id = $this->import_row( $row, $existing );
				if ( is_wp_error( $post_id ) ) {
					$this->warnings[] = "Line $line ({$row['source_id']}): " . $post_id->get_error_message();
				} elseif ( '' !== $row['old_url'] ) {
					$redirects[] = array( $row['old_url'], get_permalink( $post_id ) );
				}
				if ( 0 === ( $created + $updated ) % 20 ) {
					wp_cache_flush_runtime();
				}
			}
			$progress->tick();
		}
		$progress->finish();

		if ( ! $this->dry_run ) {
			wp_defer_term_counting( false );
			add_action( 'save_post', 'nfo_sermons_save_post', 20, 2 );
		}

		foreach ( $this->warnings as $w ) {
			WP_CLI::warning( $w );
		}

		if ( $this->dry_run ) {
			$labels = array( 'nfo_church' => 'Churches', 'nfo_service' => 'Services', 'nfo_speaker' => 'Speakers', 'series' => 'Series', 'nfo_tags' => 'Topics' );
			WP_CLI::log( '' );
			WP_CLI::log( 'New terms this import would create (check spellings):' );
			foreach ( $labels as $tax => $label ) {
				$names = array_keys( $this->would_create[ $tax ] ?? array() );
				sort( $names );
				WP_CLI::log( sprintf( '  %s (%d): %s', $label, count( $names ), $names ? implode( ', ', $names ) : '-' ) );
			}
			WP_CLI::log( '' );
			WP_CLI::success( "Dry run: $created sermon(s) would be created, $updated updated. Nothing was written." );
			return;
		}

		if ( $redirects ) {
			// Batches (--offset > 0) add to the list the first batch started,
			// so a run in batches ends with one complete file.
			$append = $offset > 0 && is_file( $redirects_file ) && filesize( $redirects_file ) > 0;
			$fh     = fopen( $redirects_file, $append ? 'a' : 'w' );
			if ( $fh ) {
				if ( ! $append ) {
					fputcsv( $fh, array( 'old_url', 'new_url' ) );
				}
				foreach ( $redirects as $r ) {
					fputcsv( $fh, $r );
				}
				fclose( $fh );
				WP_CLI::log( ( $append ? 'Added to redirect list: ' : 'Redirect list: ' ) . $redirects_file );
			}
		}

		WP_CLI::success( "$created sermon(s) created, $updated updated, " . count( $this->warnings ) . ' warning(s).' );
	}

	/**
	 * Delete everything a previous import created: imported sermons, their
	 * imported media, and terms the importer created that no longer have any
	 * sermons. For starting again on a dev site.
	 *
	 * ## OPTIONS
	 *
	 * [--yes]
	 * : Don't ask for confirmation.
	 *
	 * @subcommand purge-import
	 * @when after_wp_load
	 */
	public function purge_import( $args, $assoc ) {
		$sermons = get_posts(
			array(
				'post_type'      => NFO_SERMON_POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array( array( 'key' => self::SOURCE_META, 'value' => '', 'compare' => '!=' ) ),
			)
		);
		$media = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array( array( 'key' => self::MEDIA_META, 'compare' => 'EXISTS' ) ),
			)
		);

		WP_CLI::confirm( sprintf( 'Delete %d imported sermon(s) and %d imported media file(s) for good?', count( $sermons ), count( $media ) ), $assoc );

		foreach ( $sermons as $id ) {
			wp_delete_post( $id, true );
		}
		foreach ( $media as $id ) {
			wp_delete_attachment( $id, true );
		}

		$terms_deleted = 0;
		foreach ( array( 'nfo_church', 'nfo_service', 'nfo_speaker', 'series', 'nfo_tags' ) as $tax ) {
			if ( ! taxonomy_exists( $tax ) ) {
				continue;
			}
			$terms = get_terms(
				array(
					'taxonomy'   => $tax,
					'hide_empty' => false,
					'meta_query' => array( array( 'key' => self::TERM_META, 'value' => '1' ) ),
				)
			);
			foreach ( $terms as $term ) {
				wp_update_term_count_now( array( $term->term_taxonomy_id ), $tax );
				$term = get_term( $term->term_id, $tax );
				if ( 0 === (int) $term->count ) {
					wp_delete_term( $term->term_id, $tax );
					$terms_deleted++;
				}
			}
		}

		WP_CLI::success( sprintf( 'Deleted %d sermon(s), %d media file(s), %d term(s).', count( $sermons ), count( $media ), $terms_deleted ) );
	}

	/* --------------------------------------------------------------------
	 * Reading and checking
	 * ----------------------------------------------------------------- */

	/**
	 * @return array<int, array<string,string>> Keyed by CSV line number.
	 */
	private function read_csv( $file, array $required = array( 'source_id', 'date', 'title' ) ) {
		$fh     = fopen( $file, 'r' );
		$header = fgetcsv( $fh, 0, ',', '"', '' );
		if ( ! $header ) {
			WP_CLI::error( 'The CSV is empty.' );
		}
		$header[0] = preg_replace( '/^\xEF\xBB\xBF/', '', $header[0] ); // Excel's BOM.
		$header    = array_map( 'trim', $header );

		foreach ( $required as $column ) {
			if ( ! in_array( $column, $header, true ) ) {
				WP_CLI::error( "The CSV has no \"$column\" column." );
			}
		}

		// "transcript_file" is accepted as another name for "transcript".
		$this->has_transcript = (bool) array_intersect( array( 'transcript', 'transcript_file' ), $header );

		$rows = array();
		$line = 1;
		while ( false !== ( $cells = fgetcsv( $fh, 0, ',', '"', '' ) ) ) {
			$line++;
			if ( array( null ) === $cells || '' === trim( implode( '', $cells ) ) ) {
				continue; // Blank line.
			}
			$row = array();
			foreach ( $header as $i => $name ) {
				// Plain text only; decode entities once as a safety net (stops &amp;amp;).
				$row[ $name ] = trim( html_entity_decode( (string) ( $cells[ $i ] ?? '' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			}
			if ( '' === ( $row['transcript'] ?? '' ) && isset( $row['transcript_file'] ) ) {
				$row['transcript'] = $row['transcript_file'];
			}
			$rows[ $line ] = $row + $this->blank_row();
		}
		fclose( $fh );
		return $rows;
	}

	private function blank_row() {
		$columns = array( 'source_id', 'old_url', 'status', 'date', 'time', 'title', 'description', 'churches', 'service', 'speakers', 'series', 'passage', 'passage_alt', 'books', 'topics', 'video_url', 'audio', 'audio_link', 'artwork', 'exclude_podcast', 'transcript' );
		for ( $i = 2; $i <= 4; $i++ ) {
			$columns[] = "audio_$i";
			$columns[] = "audio_{$i}_label";
		}
		for ( $i = 1; $i <= 4; $i++ ) {
			$columns[] = "download_$i";
			$columns[] = "download_{$i}_label";
		}
		return array_fill_keys( $columns, '' );
	}

	private function validate( array $row ) {
		$problems = array();
		if ( '' === $row['source_id'] ) {
			$problems[] = 'source_id is empty';
		}
		if ( '' === $row['title'] ) {
			$problems[] = 'title is empty';
		}
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $row['date'] ) || '' === nfo_sermons_sanitize_value( $row['date'], 'date' ) ) {
			$problems[] = "date \"{$row['date']}\" isn't YYYY-MM-DD";
		}
		if ( '' !== $row['time'] && '' === nfo_sermons_sanitize_value( $row['time'], 'time' ) ) {
			$problems[] = "time \"{$row['time']}\" isn't HH:MM";
		}
		if ( '' !== $row['status'] && ! in_array( $row['status'], array( 'publish', 'draft' ), true ) ) {
			$problems[] = "status \"{$row['status']}\" must be publish or draft";
		}
		if ( '' !== $row['books'] ) {
			foreach ( $this->split( $row['books'] ) as $book ) {
				if ( ! nfo_sermons_parse_books( $book ) ) {
					$problems[] = "book \"$book\" isn't a Bible book";
				}
			}
		}
		return $problems;
	}

	private function split( $cell ) {
		return array_values( array_filter( array_map( 'trim', explode( '|', (string) $cell ) ), 'strlen' ) );
	}

	/* --------------------------------------------------------------------
	 * Terms
	 * ----------------------------------------------------------------- */

	/**
	 * Find or (unless dry run) create a term by name. Returns term ID, or 0
	 * in a dry run when the term would be new.
	 */
	private function term_id( $taxonomy, $name, $args = array(), $label = null ) {
		$key = strtolower( $name ) . ( isset( $args['slug'] ) ? '|' . $args['slug'] : '' );
		if ( isset( $this->term_cache[ $taxonomy ][ $key ] ) ) {
			return $this->term_cache[ $taxonomy ][ $key ];
		}

		if ( isset( $args['slug'] ) ) {
			$term = get_term_by( 'slug', $args['slug'], $taxonomy );
		} else {
			$found = get_terms( array( 'taxonomy' => $taxonomy, 'name' => $name, 'hide_empty' => false, 'number' => 1 ) );
			$term  = $found && ! is_wp_error( $found ) ? $found[0] : null;
		}

		if ( $term ) {
			return $this->term_cache[ $taxonomy ][ $key ] = (int) $term->term_id;
		}

		if ( $this->dry_run ) {
			$this->would_create[ $taxonomy ][ $label ?? $name ] = true;
			return 0;
		}

		$result = wp_insert_term( $name, $taxonomy, $args );
		if ( is_wp_error( $result ) ) {
			$this->warnings[] = "Couldn't create $taxonomy \"$name\": " . $result->get_error_message();
			return 0;
		}
		update_term_meta( $result['term_id'], self::TERM_META, '1' );
		return $this->term_cache[ $taxonomy ][ $key ] = (int) $result['term_id'];
	}

	/**
	 * A series is matched by name among series that belong to one of the
	 * row's churches, or to all churches (see includes/series.php). If there
	 * is none, a new series is created for the row's churches.
	 */
	private function series_id( $name, array $church_ids ) {
		$church_ids = array_values( array_filter( $church_ids ) );
		$found      = nfo_sermons_find_series( $name, $church_ids );
		if ( $found ) {
			return $found;
		}

		if ( $this->dry_run ) {
			$labels = array();
			foreach ( $church_ids as $cid ) {
				$c = get_term( $cid, 'nfo_church' );
				if ( $c && ! is_wp_error( $c ) ) {
					$labels[] = $c->name;
				}
			}
			$this->would_create['series'][ $labels ? "$name — " . implode( ' + ', $labels ) : $name ] = true;
			return 0;
		}

		$term_id = nfo_sermons_get_or_create_series( $name, $church_ids );
		if ( is_wp_error( $term_id ) ) {
			$this->warnings[] = "Couldn't create series \"$name\": " . $term_id->get_error_message();
			return 0;
		}
		update_term_meta( $term_id, self::TERM_META, '1' );
		return $term_id;
	}

	/**
	 * Work out (and in a real run create) every term for a row.
	 *
	 * @return array<string, int[]>
	 */
	private function resolve_terms( array $row ) {
		$terms = array( 'nfo_church' => array(), 'nfo_service' => array(), 'nfo_speaker' => array(), 'series' => array(), 'nfo_tags' => array(), 'nfo_book' => array() );

		foreach ( $this->split( $row['churches'] ) as $name ) {
			$terms['nfo_church'][] = $this->term_id( 'nfo_church', $name );
		}
		if ( '' !== $row['service'] && taxonomy_exists( 'nfo_service' ) ) {
			$terms['nfo_service'][] = $this->term_id( 'nfo_service', $row['service'] );
		}
		foreach ( $this->split( $row['speakers'] ) as $name ) {
			$terms['nfo_speaker'][] = $this->term_id( 'nfo_speaker', $name );
		}
		if ( '' !== $row['series'] ) {
			if ( $this->dry_run && in_array( 0, $terms['nfo_church'], true ) ) {
				// Church doesn't exist yet, so the series must be new too.
				$this->would_create['series'][ $row['series'] . ' — ' . $row['churches'] ] = true;
			} else {
				$terms['series'][] = $this->series_id( $row['series'], $terms['nfo_church'] );
			}
		}
		foreach ( $this->split( $row['topics'] ) as $name ) {
			$terms['nfo_tags'][] = $this->term_id( 'nfo_tags', $name );
		}
		foreach ( $this->split( $row['books'] ) as $book ) {
			foreach ( nfo_sermons_parse_books( $book ) as $name ) {
				$t = get_term_by( 'slug', sanitize_title( $name ), 'nfo_book' );
				if ( $t ) {
					$terms['nfo_book'][] = (int) $t->term_id;
				}
			}
		}

		return array_map( static fn( $ids ) => array_values( array_unique( array_filter( $ids ) ) ), $terms );
	}

	/* --------------------------------------------------------------------
	 * Writing
	 * ----------------------------------------------------------------- */

	/**
	 * Add transcripts to sermons already imported, and change nothing else.
	 *
	 * Reads the source_id and transcript (or transcript_file) columns of an
	 * import CSV and matches each row to the sermon imported from it. Every
	 * other column is ignored, so edits made since the import are kept.
	 * Sermons that already have a transcript are skipped unless --force.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Path to the CSV.
	 *
	 * [--dry-run]
	 * : Show what would be added. Writes nothing.
	 *
	 * [--force]
	 * : Replace transcripts that sermons already have.
	 *
	 * [--base-dir=<dir>]
	 * : Folder that relative file paths in the CSV are relative to. Default: the CSV's folder.
	 *
	 * [--offset=<n>]
	 * : Skip the first n rows.
	 *
	 * [--limit=<n>]
	 * : Look at most n rows.
	 *
	 * ## EXAMPLES
	 *
	 *     wp nfo-sermons transcripts sermons.csv --dry-run
	 *     wp nfo-sermons transcripts sermons.csv --limit=5
	 *     nohup wp nfo-sermons transcripts sermons.csv > transcripts.log 2>&1 &
	 *
	 * @when after_wp_load
	 */
	public function transcripts( $args, $assoc ) {
		$file = $args[0];
		if ( ! is_readable( $file ) ) {
			WP_CLI::error( "Can't read $file" );
		}
		$dry_run        = (bool) \WP_CLI\Utils\get_flag_value( $assoc, 'dry-run', false );
		$force          = (bool) \WP_CLI\Utils\get_flag_value( $assoc, 'force', false );
		$this->base_dir = rtrim( $assoc['base-dir'] ?? dirname( realpath( $file ) ), '/' );
		$offset         = max( 0, (int) ( $assoc['offset'] ?? 0 ) );
		$limit          = isset( $assoc['limit'] ) ? max( 0, (int) $assoc['limit'] ) : PHP_INT_MAX;

		$rows = $this->read_csv( $file, array( 'source_id' ) );
		if ( ! $this->has_transcript ) {
			WP_CLI::error( 'The CSV has no "transcript" or "transcript_file" column.' );
		}
		$rows = array_slice( $rows, $offset, $limit, true );

		if ( ! $dry_run ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$counts   = array( 'added' => 0, 'has_one' => 0, 'no_file' => 0, 'no_sermon' => 0, 'failed' => 0 );
		$progress = \WP_CLI\Utils\make_progress_bar( $dry_run ? 'Checking' : 'Adding transcripts', count( $rows ) );
		$n        = 0;

		foreach ( $rows as $line => $row ) {
			$progress->tick();
			if ( '' === $row['transcript'] ) {
				$counts['no_file']++;
				continue;
			}
			$post_id = '' !== $row['source_id'] ? $this->find_sermon( $row['source_id'] ) : 0;
			if ( ! $post_id ) {
				$counts['no_sermon']++;
				$this->warnings[] = "Line $line ({$row['source_id']}): no sermon was imported from this row.";
				continue;
			}
			$has_one = nfo_sermons_transcript_id( $post_id ) || '' !== (string) get_post_meta( $post_id, 'nfo_sermon_transcript_url', true );
			if ( $has_one && ! $force ) {
				$counts['has_one']++;
				continue;
			}
			if ( $dry_run ) {
				$counts['added']++;
				continue;
			}

			// The attachment title comes from the row's title; the sermon's own title if the CSV has none.
			$row['title'] = (string) get_the_title( $post_id );
			$id           = $this->media( $post_id, $row, 'transcript', $row['transcript'] );
			$url          = ( '' === $id && $this->is_url( $row['transcript'] ) ) ? $row['transcript'] : '';
			if ( '' === $id && '' === $url ) {
				$counts['failed']++; // media() has added a warning.
				continue;
			}
			nfo_sermons_update_field( $post_id, 'nfo_sermon_transcript_id', $id );
			nfo_sermons_update_field( $post_id, 'nfo_sermon_transcript_url', $url );

			// Tidy only the transcript's own file name, as a save would.
			$status = get_post_status( $post_id );
			if ( '' !== $id && '1' === nfo_sermons_setting( 'tidy_file_names' ) && in_array( $status, array( 'publish', 'future', 'private' ), true ) ) {
				$renamed = nfo_sermons_rename_attachment( (int) $id, nfo_sermons_tidy_file_name( $post_id, 'transcript' ) );
				if ( is_wp_error( $renamed ) ) {
					$this->warnings[] = "{$row['source_id']}: " . $renamed->get_error_message();
				}
			}
			if ( 'unreadable' === nfo_sermons_sync_transcript_text( $post_id, true ) ) {
				$this->warnings[] = "{$row['source_id']}: the transcript file was added but its text couldn't be read.";
			}
			$counts['added']++;

			if ( 0 === ++$n % 20 ) {
				wp_cache_flush_runtime();
			}
		}
		$progress->finish();

		foreach ( $this->warnings as $w ) {
			WP_CLI::warning( $w );
		}
		WP_CLI::success(
			sprintf(
				'%s %d. Already had one (skipped): %d. No transcript in the row: %d. No matching sermon: %d. Failed: %d.',
				$dry_run ? 'Would add' : 'Added',
				$counts['added'],
				$counts['has_one'],
				$counts['no_file'],
				$counts['no_sermon'],
				$counts['failed']
			)
		);
	}

	private function find_sermon( $source_id ) {
		$found = get_posts(
			array(
				'post_type'        => NFO_SERMON_POST_TYPE,
				'post_status'      => 'any',
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
				'meta_query'       => array( array( 'key' => self::SOURCE_META, 'value' => $source_id ) ),
			)
		);
		return $found ? (int) $found[0] : 0;
	}

	/**
	 * @return int|WP_Error
	 */
	private function import_row( array $row, $existing_id ) {
		$time = nfo_sermons_sanitize_value( $row['time'], 'time' );
		$data = array(
			'post_type'    => NFO_SERMON_POST_TYPE,
			'post_title'   => $row['title'],
			'post_excerpt' => $row['description'],
			'post_status'  => '' !== $row['status'] ? $row['status'] : 'publish',
			// Provisional; save logic sets the final date from date + time.
			'post_date'    => $row['date'] . ' ' . ( '' !== $time ? $time : NFO_SERMONS_DEFAULT_TIME ) . ':00',
		);
		if ( $existing_id ) {
			$data['ID'] = $existing_id;
		}

		$post_id = $existing_id ? wp_update_post( wp_slash( $data ), true ) : wp_insert_post( wp_slash( $data ), true );
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		// Terms.
		foreach ( $this->resolve_terms( $row ) as $taxonomy => $ids ) {
			if ( taxonomy_exists( $taxonomy ) && ( 'nfo_book' !== $taxonomy || $ids ) ) {
				wp_set_object_terms( $post_id, $ids, $taxonomy );
			}
		}

		// Every field is written, empty ones included.
		$fields = array(
			self::SOURCE_META            => $row['source_id'],
			'nfo_sermon_date'            => str_replace( '-', '', $row['date'] ),
			'nfo_sermon_time'            => $time,
			'nfo_sermon_passage'         => $row['passage'],
			'nfo_sermon_passage_alt'     => $row['passage_alt'],
			'nfo_sermon_videourl'        => $row['video_url'],
			'nfo_sermon_audiourl'        => $row['audio_link'],
			'nfo_sermon_exclude_podcast' => '' !== $row['exclude_podcast'] ? '1' : '0',
		);

		$fields['nfo_sermon_audio_id'] = $this->media( $post_id, $row, 'audio', $row['audio'] );
		if ( '' !== $row['audio'] && '' === $fields['nfo_sermon_audio_id'] && '' === $fields['nfo_sermon_audiourl'] && ! $this->skip_media ) {
			$fields['nfo_sermon_audiourl'] = $this->is_url( $row['audio'] ) ? $row['audio'] : ''; // Keep the link if the download failed.
		}

		for ( $i = 2; $i <= 4; $i++ ) {
			$id = $this->media( $post_id, $row, "audio_$i", $row[ "audio_$i" ] );
			$fields[ "nfo_sermon_audio_{$i}_id" ]    = $id;
			$fields[ "nfo_sermon_audio_{$i}_url" ]   = ( '' === $id && $this->is_url( $row[ "audio_$i" ] ) ) ? $row[ "audio_$i" ] : '';
			$fields[ "nfo_sermon_audio_{$i}_label" ] = $row[ "audio_{$i}_label" ];
		}
		for ( $i = 1; $i <= 4; $i++ ) {
			$id = $this->media( $post_id, $row, "download_$i", $row[ "download_$i" ] );
			$fields[ "nfo_sermon_download_{$i}_id" ]    = $id;
			$fields[ "nfo_sermon_download_{$i}_url" ]   = ( '' === $id && $this->is_url( $row[ "download_$i" ] ) ) ? $row[ "download_$i" ] : '';
			$fields[ "nfo_sermon_download_{$i}_label" ] = $row[ "download_{$i}_label" ];
		}

		// Transcript: only when the CSV has the column, so re-running an older
		// CSV doesn't wipe transcripts added by hand or made later.
		if ( $this->has_transcript && ! $this->skip_media ) {
			$id = $this->media( $post_id, $row, 'transcript', $row['transcript'] );
			$fields['nfo_sermon_transcript_id']  = $id;
			$fields['nfo_sermon_transcript_url'] = ( '' === $id && $this->is_url( $row['transcript'] ) ) ? $row['transcript'] : '';
		}

		foreach ( $fields as $key => $value ) {
			nfo_sermons_update_field( $post_id, $key, $value );
		}

		$artwork = $this->media( $post_id, $row, 'artwork', $row['artwork'] );
		if ( '' !== $artwork ) {
			set_post_thumbnail( $post_id, (int) $artwork );
		}

		// Books: an explicit "books" column wins over the passage auto-set.
		if ( '' !== $row['books'] ) {
			$passages = trim( $row['passage'] . ' ; ' . $row['passage_alt'], ' ;' );
			update_post_meta( $post_id, '_nfo_books_set_from', $passages );
		} else {
			delete_post_meta( $post_id, '_nfo_books_set_from' ); // Re-derive from the passage.
		}

		// Same save logic as the edit screen: post date, sort keys, books,
		// audio length, latest_sermon_date.
		nfo_sermons_save_post( $post_id, get_post( $post_id ) );

		// The files were attached after WordPress's own save_post ran, so run
		// the file steps the edit screen gets: tidy names, then the R2 queue.
		$post = get_post( $post_id );
		if ( function_exists( 'nfo_sermons_tidy_on_save' ) ) {
			nfo_sermons_tidy_on_save( $post_id, $post );
		}
		if ( function_exists( 'nfo_sermons_r2_after_save' ) ) {
			nfo_sermons_r2_after_save( $post_id, $post );
		}

		return $post_id;
	}

	private function is_url( $value ) {
		return (bool) preg_match( '#^https?://#i', (string) $value );
	}

	/**
	 * download_url() with two retries (5 s, then 20 s): old sites behind
	 * Cloudflare drop the odd download under load and serve it fine moments later.
	 */
	private function download( $source ) {
		$waits = array( 5, 20 );
		for ( $try = 0; ; $try++ ) {
			$tmp = download_url( $source, 600 );
			// download_url() uses the code http_404 for EVERY non-200 answer; the real status is in the data.
			$status = is_wp_error( $tmp ) ? (int) ( $tmp->get_error_data()['code'] ?? 0 ) : 0;
			if ( ! is_wp_error( $tmp ) || $try >= count( $waits ) || in_array( $status, array( 404, 410 ), true ) ) {
				break;
			}
			sleep( $waits[ $try ] );
		}
		if ( $this->pause > 0 ) {
			usleep( (int) ( $this->pause * 1000000 ) );
		}
		return $tmp;
	}

	/** Error code, message and HTTP status, so a blank HTTP/2 reason still says something. */
	private function describe_error( WP_Error $error ) {
		$data = $error->get_error_data();
		$msg  = trim( $error->get_error_message() );
		if ( is_array( $data ) && isset( $data['code'] ) ) {
			// e.g. "HTTP 521", not download_url()'s misleading "http_404".
			return 'HTTP ' . $data['code'] . ( '' !== $msg ? ' ' . $msg : '' );
		}
		return $error->get_error_code() . ( '' !== $msg ? ': ' . $msg : '' );
	}

	/**
	 * Get a file into the media library and return its attachment ID ("" if
	 * none). A file already imported for this sermon and column is reused,
	 * so re-runs don't download again.
	 */
	private function media( $post_id, array $row, $column, $source ) {
		if ( '' === $source || $this->skip_media ) {
			return '';
		}

		$marker = $row['source_id'] . ':' . $column . ':' . md5( $source );
		$found  = get_posts(
			array(
				'post_type'        => 'attachment',
				'post_status'      => 'any',
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'suppress_filters' => true,
				'meta_query'       => array( array( 'key' => self::MEDIA_META, 'value' => $marker ) ),
			)
		);
		if ( $found ) {
			return (string) $found[0];
		}

		if ( $this->is_url( $source ) ) {
			$tmp = $this->download( $source );
			if ( is_wp_error( $tmp ) ) {
				$this->warnings[] = "{$row['source_id']}: couldn't download $column ($source): " . $this->describe_error( $tmp );
				return '';
			}
			$name = basename( (string) wp_parse_url( $source, PHP_URL_PATH ) );
		} else {
			$path = '/' === $source[0] ? $source : $this->base_dir . '/' . $source;
			if ( ! is_readable( $path ) ) {
				$this->warnings[] = "{$row['source_id']}: $column file not found: $path";
				return '';
			}
			// media_handle_sideload moves the file, so work on a copy.
			$tmp = wp_tempnam( $path );
			copy( $path, $tmp );
			$name = basename( $path );
		}

		$file = array( 'name' => sanitize_file_name( urldecode( $name ) ), 'tmp_name' => $tmp );
		$id   = media_handle_sideload( $file, $post_id, $row['title'] );
		if ( is_wp_error( $id ) ) {
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			$this->warnings[] = "{$row['source_id']}: couldn't add $column to the media library: " . $id->get_error_message();
			return '';
		}

		update_post_meta( $id, self::MEDIA_META, $marker );
		return (string) $id;
	}
}

WP_CLI::add_command( 'nfo-sermons', 'NFO_Sermons_Import_Command' );
