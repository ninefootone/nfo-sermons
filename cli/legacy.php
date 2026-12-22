<?php
/**
 * WP-CLI: wp nfo-sermons legacy-convert
 *
 * Converts sermons made with the old ninefootone sermon plugin (1.4.x) in
 * place: same posts, same IDs and addresses, same series, same media files.
 * Run it once, straight after switching the old plugin off and this one on,
 * before anyone edits a sermon. Always run --dry-run first.
 *
 * What it writes on each sermon (old fields are left in the database, so
 * nothing is lost and a database restore is the way back):
 *   date            Unix timestamp → Ymd (same key, new format)
 *   time            only when two sermons share a day: the old post time,
 *                   so they stay in order; otherwise the service's usual time
 *   speakers        free text → Speaker terms (via the speaker list)
 *   service         free text → Service term (via the service list)
 *   audio 1-4       old audio fields, gaps closed up (a sermon with only a
 *                   second audio gets it as its main audio)
 *   downloads 1-4   service sheet, notes, documents 1-5, first four used
 *   video URL       kept, or taken from an old embed code
 *   Bible book      from the passage (as on save), else the old book number
 *   podcast ID      m_<post ID>, the old feed's episode ID, so podcast
 *                   apps don't download every episode again
 * Its files are marked as already tidied, so they are never renamed: their
 * addresses are in podcast apps and people's links.
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

class NFO_Sermons_Legacy_Command {

	/** Old download fields, in the order they fill new download slots, with their old label option. */
	const DOWNLOADS = array(
		'nfo_sermon_servicesheet_file' => array( 'nfosermons_label_servicesheet', 'Service sheet' ),
		'nfo_sermon_servicesheeturl'   => array( 'nfosermons_label_servicesheet', 'Service sheet' ),
		'nfo_sermon_notes_file'        => array( 'nfosermons_label_notes', 'Notes' ),
		'nfo_additional_file1'         => array( 'nfosermons_label_doc1', 'Document' ),
		'nfo_additional_file2'         => array( 'nfosermons_label_doc2', 'Document' ),
		'nfo_additional_file3'         => array( 'nfosermons_label_doc3', 'Document' ),
		'nfo_additional_file4'         => array( 'nfosermons_label_doc4', 'Document' ),
		'nfo_additional_file5'         => array( 'nfosermons_label_doc5', 'Document' ),
	);

	private $dry      = true;
	private $speakers = array(); // old name → [new names]
	private $services = array(); // old name → [ 'name' => …, 'time' => … ]
	private $created  = array(); // "taxonomy|name" => true (dry run: would create)
	private $warnings = array();

	/**
	 * Convert old-plugin sermons to nfo-sermons, in place.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Show what would change and write nothing. Do this first.
	 *
	 * [--maps=<folder>]
	 * : Folder with legacy-speakers.csv and legacy-services.csv (made by
	 * --write-maps, edited by you). Default: the current folder.
	 *
	 * [--write-maps]
	 * : Write legacy-speakers.csv and legacy-services.csv to the maps folder,
	 * filled with every old spelling and a suggestion, then stop. Edit the
	 * "new" column (several speakers: separate with |) and the usual time
	 * (HH:MM) of each service, then run again.
	 *
	 * [--ids=<ids>]
	 * : Only these post IDs, comma separated (for a first test).
	 *
	 * [--force]
	 * : Convert sermons again even if already converted. Careful: the date is
	 * then read in the new format already, which is fine, but hand edits to
	 * speakers, services and files made since are overwritten.
	 *
	 * ## EXAMPLES
	 *
	 *     wp nfo-sermons legacy-convert --write-maps --maps=$HOME/cjc
	 *     wp nfo-sermons legacy-convert --dry-run --maps=$HOME/cjc
	 *     wp nfo-sermons legacy-convert --maps=$HOME/cjc
	 *
	 * @when after_wp_load
	 */
	public function __invoke( $args, $assoc ) {
		if ( function_exists( 'can_user_download_sermon' ) || function_exists( 'nfo_get_searchform' ) ) {
			WP_CLI::error( 'The old sermon plugin is still active. Deactivate it first (never use Delete: its uninstall routine is unknown).' );
		}

		$this->dry = (bool) \WP_CLI\Utils\get_flag_value( $assoc, 'dry-run', false );
		$maps      = rtrim( (string) ( $assoc['maps'] ?? getcwd() ), '/' );
		$force     = (bool) \WP_CLI\Utils\get_flag_value( $assoc, 'force', false );

		$ids = $this->legacy_ids( $assoc['ids'] ?? '', $force );

		if ( \WP_CLI\Utils\get_flag_value( $assoc, 'write-maps', false ) ) {
			$this->write_maps( $ids, $maps );
			return;
		}
		$this->read_maps( $maps );

		if ( ! $ids ) {
			WP_CLI::success( 'No old-plugin sermons left to convert.' );
			$this->suggest_settings();
			return;
		}
		WP_CLI::log( sprintf( '%s %d sermon(s).', $this->dry ? 'DRY RUN, nothing written. Would convert' : 'Converting', count( $ids ) ) );

		// Days with more than one sermon keep their old times, so they stay in order.
		$per_day = array();
		foreach ( $ids as $id ) {
			$ymd = $this->old_date( $id );
			if ( '' !== $ymd && 'publish' === get_post_status( $id ) ) {
				$per_day[ $ymd ] = ( $per_day[ $ymd ] ?? 0 ) + 1;
			}
		}

		if ( ! $this->dry ) {
			// Our own save logic runs once per sermon below; stop the hooked
			// copies (and the file renamer) from running on the way.
			remove_action( 'save_post', 'nfo_sermons_save_post', 20 );
			remove_action( 'save_post', 'nfo_sermons_tidy_on_save', 22 );
		}

		$done = 0;
		foreach ( $ids as $id ) {
			$lines = $this->convert_one( (int) $id, $per_day );
			WP_CLI::log( '' );
			WP_CLI::log( sprintf( '#%d %s [%s]', $id, html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ) ?: '(no title)', get_post_status( $id ) ) );
			foreach ( $lines as $line ) {
				WP_CLI::log( '   ' . $line );
			}
			$done++;
		}

		if ( ! $this->dry ) {
			add_action( 'save_post', 'nfo_sermons_save_post', 20, 2 );
			add_action( 'save_post', 'nfo_sermons_tidy_on_save', 22, 2 );
			update_option( 'nfo_sermons_filter_version', (string) microtime( true ), false ); // Fresh filter lists and podcast feed.
		}

		if ( $this->created ) {
			WP_CLI::log( '' );
			WP_CLI::log( ( $this->dry ? 'Would create: ' : 'Created: ' ) . implode( ', ', array_keys( $this->created ) ) );
		}
		if ( $this->warnings ) {
			WP_CLI::log( '' );
			WP_CLI::warning( count( $this->warnings ) . ' thing(s) to look at:' );
			foreach ( $this->warnings as $w ) {
				WP_CLI::log( '   ' . $w );
			}
		}
		$this->suggest_settings();
		WP_CLI::success( $this->dry ? "Dry run: $done sermon(s) checked, nothing written." : "$done sermon(s) converted. Old fields are still in the database." );
	}

	/* ------------------------------------------------------------------ */

	/** Sermons that still hold old-plugin data. */
	private function legacy_ids( $only, $force ) {
		global $wpdb;
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
				 WHERE p.post_type = %s AND p.post_status NOT IN ('auto-draft','inherit','trash')
				 AND pm.meta_key IN ('nfo_sermon_speaker','nfo_sermon_service','nfo_sermon_audio_file','nfo_sermon_servicesheet_file','nfo_biblebook_biblebook')
				 ORDER BY p.ID",
				NFO_SERMON_POST_TYPE
			)
		);
		// Undated drafts may have no old fields at all; take any sermon whose date is a timestamp too.
		$ids = array_merge(
			$ids,
			$wpdb->get_col(
				$wpdb->prepare(
					"SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
					 WHERE p.post_type = %s AND p.post_status NOT IN ('auto-draft','inherit','trash') AND pm.meta_key = 'nfo_sermon_date' AND pm.meta_value REGEXP '^[0-9]{9,10}$'",
					NFO_SERMON_POST_TYPE
				)
			)
		);
		$ids = array_map( 'intval', array_unique( $ids ) );
		sort( $ids );
		if ( '' !== trim( (string) $only ) ) {
			$ids = array_values( array_intersect( $ids, array_map( 'intval', explode( ',', $only ) ) ) );
		}
		if ( ! $force ) {
			$ids = array_values(
				array_filter(
					$ids,
					static function ( $id ) {
						return '1' !== get_post_meta( $id, '_nfo_legacy_converted', true );
					}
				)
			);
		}
		return $ids;
	}

	private function decode( $s ) {
		$s = (string) $s;
		for ( $i = 0; $i < 5; $i++ ) {
			$d = html_entity_decode( $s, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			if ( $d === $s ) {
				break;
			}
			$s = $d;
		}
		return trim( $s );
	}

	/** Old date (timestamp or text) as Ymd, '' if none. */
	private function old_date( $id ) {
		$raw = trim( (string) get_post_meta( $id, 'nfo_sermon_date', true ) );
		if ( '' === $raw ) {
			return '';
		}
		if ( preg_match( '/^\d{8}$/', $raw ) ) {
			return $raw; // Already Ymd (converted, or typed in the new screen).
		}
		if ( ctype_digit( $raw ) ) {
			return wp_date( 'Ymd', (int) $raw );
		}
		$ts = strtotime( $raw );
		return $ts ? gmdate( 'Ymd', $ts ) : '';
	}

	/* ---------------------------- maps ---------------------------- */

	/** Suggested speakers for an old name: split "A and B" / "A & B". */
	private function speaker_names( $old ) {
		if ( isset( $this->speakers[ $old ] ) ) {
			return $this->speakers[ $old ];
		}
		return array_values( array_filter( array_map( 'trim', preg_split( '/\s+(?:and|&)\s+/i', $old ) ) ) );
	}

	private function write_maps( array $ids, $dir ) {
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			WP_CLI::error( "Can't create $dir" );
		}
		$sp = array();
		$sv = array();
		foreach ( $ids as $id ) {
			$s = $this->decode( get_post_meta( $id, 'nfo_sermon_speaker', true ) );
			$v = $this->decode( get_post_meta( $id, 'nfo_sermon_service', true ) );
			if ( '' !== $s ) {
				$sp[ $s ] = ( $sp[ $s ] ?? 0 ) + 1;
			}
			if ( '' !== $v ) {
				$sv[ $v ] = ( $sv[ $v ] ?? 0 ) + 1;
			}
		}
		arsort( $sp );
		arsort( $sv );
		foreach ( array( 'speakers', 'services' ) as $which ) {
			$file = "$dir/legacy-$which.csv";
			if ( file_exists( $file ) ) {
				WP_CLI::warning( "$file already exists; not overwritten." );
				continue;
			}
			$fh = fopen( $file, 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( 'speakers' === $which ) {
				fputcsv( $fh, array( 'old', 'new', 'sermons' ) );
				foreach ( $sp as $old => $n ) {
					fputcsv( $fh, array( $old, implode( ' | ', $this->speaker_names( $old ) ), $n ) );
				}
			} else {
				fputcsv( $fh, array( 'old', 'new', 'time', 'sermons' ) );
				foreach ( $sv as $old => $n ) {
					fputcsv( $fh, array( $old, $old, '', $n ) );
				}
			}
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			WP_CLI::log( "Wrote $file" );
		}
		WP_CLI::success( 'Edit the "new" column (and service times), then run with --dry-run.' );
	}

	private function read_maps( $dir ) {
		foreach ( array( 'speakers', 'services' ) as $which ) {
			$file = "$dir/legacy-$which.csv";
			if ( ! is_readable( $file ) ) {
				WP_CLI::log( "No $file: using the old names as they are" . ( 'speakers' === $which ? ' (split on "and" / "&").' : '.' ) );
				continue;
			}
			$fh   = fopen( $file, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$head = array_map( 'strtolower', array_map( 'trim', (array) fgetcsv( $fh ) ) );
			while ( ( $row = fgetcsv( $fh ) ) !== false ) {
				$row = array_combine( $head, array_pad( array_slice( $row, 0, count( $head ) ), count( $head ), '' ) );
				$old = $this->decode( $row['old'] ?? '' );
				if ( '' === $old ) {
					continue;
				}
				$new = trim( (string) ( $row['new'] ?? '' ) );
				if ( 'speakers' === $which ) {
					$this->speakers[ $old ] = array_values( array_filter( array_map( 'trim', explode( '|', $new ) ) ) );
				} else {
					$this->services[ $old ] = array(
						'name' => $new,
						'time' => nfo_sermons_sanitize_value( $row['time'] ?? '', 'time' ),
					);
				}
			}
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			WP_CLI::log( "Read $file" );
		}
	}

	/* ---------------------------- terms ---------------------------- */

	/** Term ID by name, creating it (not in a dry run). 0 in a dry run if new. */
	private function term( $taxonomy, $name ) {
		$name = trim( $name );
		if ( '' === $name || ! taxonomy_exists( $taxonomy ) ) {
			return 0;
		}
		$term = get_term_by( 'name', $name, $taxonomy );
		if ( ! $term ) {
			$term = get_term_by( 'slug', sanitize_title( $name ), $taxonomy );
		}
		if ( $term ) {
			return (int) $term->term_id;
		}
		$this->created[ "$taxonomy: $name" ] = true;
		if ( $this->dry ) {
			return 0;
		}
		$made = wp_insert_term( $name, $taxonomy );
		if ( is_wp_error( $made ) ) {
			$this->warnings[] = "Could not create $taxonomy \"$name\": " . $made->get_error_message();
			return 0;
		}
		return (int) $made['term_id'];
	}

	/* ---------------------------- files ---------------------------- */

	/** Attachment ID for an old file URL (and stored ID), else 0. */
	private function attachment( $url, $stored_id = 0 ) {
		$stored_id = (int) $stored_id;
		if ( $stored_id && 'attachment' === get_post_type( $stored_id ) ) {
			return $stored_id;
		}
		$url = $this->fix_url( $url );
		if ( '' === $url ) {
			return 0;
		}
		$id = attachment_url_to_postid( $url );
		if ( ! $id ) {
			// Same file on another address of this site (e.g. live URL inside a staging copy).
			$up = wp_get_upload_dir();
			if ( preg_match( '~/wp-content/uploads/(.+)$~', (string) wp_parse_url( $url, PHP_URL_PATH ), $m ) ) {
				$id = attachment_url_to_postid( $up['baseurl'] . '/' . $m[1] );
			}
		}
		return (int) $id;
	}

	/** The old plugin sometimes stored the site address twice. */
	private function fix_url( $url ) {
		$url = trim( (string) $url );
		if ( preg_match( '~^https?://[^/]+(https?://.*)$~i', $url, $m ) ) {
			$url = $m[1];
		}
		return $url;
	}

	/** A YouTube/Vimeo embed address → its normal page address. */
	private function video_from_embed( $html ) {
		if ( ! preg_match( '~src=["\']([^"\']+)~i', (string) $html, $m ) ) {
			return '';
		}
		$src = html_entity_decode( $m[1] );
		if ( 0 === strpos( $src, '//' ) ) {
			$src = 'https:' . $src;
		}
		if ( preg_match( '~youtube(?:-nocookie)?\.com/embed/([A-Za-z0-9_-]{6,})~', $src, $y ) ) {
			return 'https://youtu.be/' . $y[1];
		}
		if ( preg_match( '~player\.vimeo\.com/video/(\d+)~', $src, $v ) ) {
			return 'https://vimeo.com/' . $v[1];
		}
		return $src;
	}

	/* ---------------------------- one sermon ---------------------------- */

	private function set( $id, $key, $value, array &$lines, $label = '', $show = null ) {
		$value = (string) $value;
		$now   = (string) get_post_meta( $id, $key, true );
		if ( $now === $value ) {
			return;
		}
		if ( '' !== $label ) {
			$show    = null === $show ? ( '' === $value ? '(blank)' : $value ) : $show;
			$lines[] = $label . ': ' . $show . ( '' !== $now ? "   (was $now)" : '' );
		}
		if ( ! $this->dry ) {
			nfo_sermons_update_field( $id, $key, $value );
		}
	}

	private function convert_one( $id, array $per_day ) {
		$lines = array();
		$post  = get_post( $id );
		$title = $this->decode( $post->post_title );

		if ( '' === $title ) {
			$this->warnings[] = "#$id has no title.";
		}

		// Date (and, on shared days, time).
		$raw = (string) get_post_meta( $id, 'nfo_sermon_date', true );
		$ymd = $this->old_date( $id );
		if ( '' !== $raw && '' === $ymd ) {
			$this->warnings[] = "#$id date \"$raw\" not understood: left for the post date.";
		}
		if ( '' === $ymd && 'publish' === $post->post_status ) {
			$this->warnings[] = "#$id is published with no date: it will take its post date.";
		}
		$this->set( $id, 'nfo_sermon_date', $ymd, $lines, 'Date' );
		if ( '' !== $ymd && ( $per_day[ $ymd ] ?? 0 ) > 1 ) {
			$this->set( $id, 'nfo_sermon_time', mysql2date( 'H:i', $post->post_date, false ), $lines, 'Time (shares its day)' );
		}

		// Passages: only undo old double escaping.
		foreach ( array( 'nfo_sermon_passage', 'nfo_sermon_passage_alt' ) as $key ) {
			$old = (string) get_post_meta( $id, $key, true );
			if ( '' !== $old && $this->decode( $old ) !== $old ) {
				$this->set( $id, $key, $this->decode( $old ), $lines, 'Passage' );
			}
		}

		// Speakers.
		$old_sp = $this->decode( get_post_meta( $id, 'nfo_sermon_speaker', true ) );
		if ( '' !== $old_sp && taxonomy_exists( 'nfo_speaker' ) ) {
			$names = $this->speaker_names( $old_sp );
			$terms = array_filter( array_map( function ( $n ) { return $this->term( 'nfo_speaker', $n ); }, $names ) );
			$lines[] = 'Speaker: ' . implode( ' + ', $names ) . ( array( $old_sp ) !== $names ? "   (was \"$old_sp\")" : '' );
			if ( ! $this->dry && $terms ) {
				wp_set_object_terms( $id, array_values( $terms ), 'nfo_speaker' );
				$map                            = (array) get_option( 'nfo_sermons_legacy_speakers', array() );
				$map[ sanitize_title( $old_sp ) ] = (int) reset( $terms );
				update_option( 'nfo_sermons_legacy_speakers', $map, false );
			}
		} elseif ( 'publish' === $post->post_status ) {
			$this->warnings[] = "#$id has no speaker.";
		}

		// Service.
		$old_sv = $this->decode( get_post_meta( $id, 'nfo_sermon_service', true ) );
		if ( '' !== $old_sv && taxonomy_exists( 'nfo_service' ) ) {
			$map  = $this->services[ $old_sv ] ?? array( 'name' => $old_sv, 'time' => '' );
			$name = '' !== $map['name'] ? $map['name'] : $old_sv;
			$tid  = $this->term( 'nfo_service', $name );
			$lines[] = 'Service: ' . $name . ( $name !== $old_sv ? "   (was \"$old_sv\")" : '' );
			if ( ! $this->dry && $tid ) {
				wp_set_object_terms( $id, array( $tid ), 'nfo_service' );
				if ( '' !== $map['time'] && '' === (string) get_term_meta( $tid, 'nfo_service_time', true ) ) {
					update_term_meta( $tid, 'nfo_service_time', $map['time'] );
				}
			}
		} elseif ( '' !== $old_sv ) {
			$this->warnings[] = "#$id service \"$old_sv\" dropped: Services are switched off in Settings.";
		}

		// Audio: old slots in order, gaps closed up.
		$audio = array();
		$keys  = array();
		foreach ( array_keys( (array) get_post_meta( $id ) ) as $key ) {
			if ( preg_match( '/^nfo_sermon_audio_file(?:__(\d+))?$/', $key, $m ) ) {
				$keys[ (int) ( $m[1] ?? 1 ) ] = $key;
			}
		}
		ksort( $keys );
		foreach ( $keys as $key ) {
			$url = $this->fix_url( get_post_meta( $id, $key, true ) );
			if ( '' === $url ) {
				continue;
			}
			$aid     = $this->attachment( $url, get_post_meta( $id, str_replace( 'audio_file', 'audio_file_id', $key ), true ) );
			$audio[] = array( 'id' => $aid, 'url' => $aid ? '' : $url, 'from' => $key );
		}
		if ( count( $audio ) > 4 ) {
			$this->warnings[] = "#$id has " . count( $audio ) . ' audio files; only the first 4 are kept.';
		}
		$extra_label = (string) get_option( 'nfosermons_label_extraaudio', '' );
		for ( $slot = 1; $slot <= 4; $slot++ ) {
			$a      = $audio[ $slot - 1 ] ?? null;
			$id_key = 1 === $slot ? 'nfo_sermon_audio_id' : "nfo_sermon_audio_{$slot}_id";
			$url_k  = 1 === $slot ? 'nfo_sermon_audiourl' : "nfo_sermon_audio_{$slot}_url";
			if ( ! $a ) {
				continue;
			}
			$label = "Audio $slot" . ( "nfo_sermon_audio_file" !== $a['from'] && 1 === $slot ? ' (moved up from ' . $a['from'] . ')' : '' );
			if ( $a['id'] ) {
				$this->set( $id, $id_key, (string) $a['id'], $lines, $label, 'file #' . $a['id'] . ' ' . wp_basename( (string) get_attached_file( $a['id'] ) ) );
				$ext = strtolower( pathinfo( (string) get_attached_file( $a['id'] ), PATHINFO_EXTENSION ) );
				if ( in_array( $ext, array( 'wav', 'aif', 'aiff', 'flac' ), true ) ) {
					$this->warnings[] = "#$id audio $slot is a .$ext file: replace it with an MP3 before it goes in the podcast or to R2.";
				}
				if ( ! $this->dry ) {
					update_post_meta( $a['id'], 'nfo_file_tidied', '1' ); // Never rename: old links point at it.
				}
			} else {
				// Old external audio links stay links; old nfo_sermon_audiourl (same key) is kept as it is.
				if ( 1 !== $slot || '' === (string) get_post_meta( $id, 'nfo_sermon_audiourl', true ) ) {
					$this->set( $id, $url_k, $a['url'], $lines, $label . ' URL' );
				}
				if ( false !== strpos( $a['url'], wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
					$this->warnings[] = "#$id audio $slot is on this site but not in the media library: " . $a['url'];
				}
			}
			if ( $slot > 1 && '' !== $extra_label ) {
				$this->set( $id, "nfo_sermon_audio_{$slot}_label", $extra_label, $lines );
			}
		}

		// Downloads: first four of the old fields, in the old order.
		$slot = 1;
		foreach ( self::DOWNLOADS as $key => $label_def ) {
			$url = $this->fix_url( get_post_meta( $id, $key, true ) );
			if ( '' === $url ) {
				continue;
			}
			if ( $slot > 4 ) {
				$this->warnings[] = "#$id: $key not kept (only 4 downloads): $url";
				continue;
			}
			$aid   = $this->attachment( $url );
			$label = (string) get_option( $label_def[0], '' );
			$label = '' !== $label ? $label : $label_def[1];
			if ( $aid ) {
				$this->set( $id, "nfo_sermon_download_{$slot}_id", (string) $aid, $lines, "Download $slot \"$label\"", 'file #' . $aid . ' ' . wp_basename( (string) get_attached_file( $aid ) ) );
				if ( ! $this->dry ) {
					update_post_meta( $aid, 'nfo_file_tidied', '1' );
				}
			} else {
				$this->set( $id, "nfo_sermon_download_{$slot}_url", $url, $lines, "Download $slot \"$label\" URL" );
			}
			$this->set( $id, "nfo_sermon_download_{$slot}_label", $label, $lines );
			$slot++;
		}

		// Video.
		if ( '' === trim( (string) get_post_meta( $id, 'nfo_sermon_videourl', true ) ) ) {
			$from_embed = $this->video_from_embed( get_post_meta( $id, 'nfo_sermon_video', true ) );
			if ( '' !== $from_embed ) {
				$this->set( $id, 'nfo_sermon_videourl', $from_embed, $lines, 'Video (from embed code)' );
			}
		}

		// Podcast episode ID from the old feed.
		if ( '' === (string) get_post_meta( $id, 'nfo_podcast_guid', true ) ) {
			$this->set( $id, 'nfo_podcast_guid', 'm_' . $id, $lines, 'Podcast episode ID' );
		}

		if ( '' !== (string) get_post_meta( $id, 'nfo_sermon_protect', true ) && ! in_array( (string) get_post_meta( $id, 'nfo_sermon_protect', true ), array( '0', 'off', '' ), true ) ) {
			$this->warnings[] = "#$id was a protected download; it is public now.";
		}

		if ( $this->dry ) {
			return $lines;
		}

		// The plugin's own save: every field row, post date from date + time,
		// Bible books from the passage, audio length/size, term dates.
		nfo_sermons_save_post( $id, get_post( $id ) );
		// File paths for Sermon Stats (normally set on save_post, which isn't fired here).
		if ( function_exists( 'nfo_sermons_sync_paths' ) ) {
			nfo_sermons_sync_paths( $id );
		}

		// No passage the book parser knows: use the old book number.
		$old_book = (int) get_post_meta( $id, 'nfo_biblebook_biblebook', true );
		if ( $old_book && taxonomy_exists( 'nfo_book' ) && ! wp_get_object_terms( $id, 'nfo_book', array( 'fields' => 'ids' ) ) && function_exists( 'nfo_sermons_legacy_book' ) ) {
			$book = nfo_sermons_legacy_book( (string) $old_book );
			if ( $book ) {
				wp_set_object_terms( $id, array( (int) $book->term_id ), 'nfo_book' );
				$lines[] = 'Bible book (old number): ' . $book->name;
			}
		}
		update_post_meta( $id, '_nfo_legacy_converted', '1' );
		clean_post_cache( $id );
		return $lines;
	}

	/* ---------------------------- series + settings ---------------------------- */

	/** Old series images (term_image) → Series image, then settings to check. */
	private function suggest_settings() {
		if ( taxonomy_exists( 'series' ) ) {
			foreach ( get_terms( array( 'taxonomy' => 'series', 'hide_empty' => false ) ) as $term ) {
				$old = (string) get_term_meta( $term->term_id, 'term_image', true );
				if ( '' === $old || '' !== (string) get_term_meta( $term->term_id, 'nfo_series_image', true ) ) {
					continue;
				}
				$aid = ctype_digit( $old ) ? (int) $old : $this->attachment( $old );
				if ( $aid ) {
					if ( ! $this->dry ) {
						update_term_meta( $term->term_id, 'nfo_series_image', (string) $aid );
					}
					WP_CLI::log( sprintf( '%s series image for "%s" (#%d).', $this->dry ? 'Would set' : 'Set', $term->name, $aid ) );
				} else {
					$this->warnings[] = "Series \"{$term->name}\": old image $old not found in the media library.";
				}
			}
		}

		WP_CLI::log( '' );
		WP_CLI::log( 'Settings to check (Sermons → Settings):' );
		$slug = trim( (string) get_option( 'nfosermons_slug', 'sermons' ), '/' );
		WP_CLI::log( sprintf( '  Single sermon address: "%s" (old plugin used "%s")%s', nfo_sermons_setting( 'slug_single' ), $slug, nfo_sermons_setting( 'slug_single' ) === $slug ? ' OK' : '  <- CHANGE, or every sermon address changes' ) );

		global $wpdb;
		$pages = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND post_content LIKE '%[sermons%'" );
		$paths = array();
		foreach ( $pages as $page ) {
			$paths[] = trim( (string) wp_parse_url( get_permalink( $page ), PHP_URL_PATH ), '/' );
		}
		$paths[] = $slug;
		WP_CLI::log( sprintf( '  Old sermon plugin pages: "%s" (suggested: %s)', nfo_sermons_setting( 'legacy_paths' ), implode( ', ', array_unique( $paths ) ) ) );
		WP_CLI::log( sprintf( '  Several churches: %s (a one-church site usually wants this off)', '1' === nfo_sermons_setting( 'multi_church' ) ? 'on' : 'off' ) );

		$upload = wp_get_upload_dir();
		if ( file_exists( $upload['basedir'] . '/podcast.xml' ) ) {
			WP_CLI::log( '  Podcast: the old feed is the file ' . $upload['baseurl'] . '/podcast.xml. The server hands that file out' );
			WP_CLI::log( '    itself, so rename it (e.g. podcast-old.xml) and put /wp-content/uploads/podcast.xml in "Old feed address".' );
		}
		WP_CLI::log( sprintf( '  Podcast contact email: "%s" (must be a real, read inbox)', nfo_sermons_setting( 'podcast_email' ) ) );

		$dyn = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type = %s AND pm.meta_key = 'dyncontel_elementor_templates' AND pm.meta_value NOT IN ('', '0')", NFO_SERMON_POST_TYPE ) );
		if ( $dyn ) {
			WP_CLI::log( "  Dynamic.ooo: $dyn sermon(s) choose their own Elementor template, which can override the new single template." );
		}
	}
}

WP_CLI::add_command( 'nfo-sermons legacy-convert', 'NFO_Sermons_Legacy_Command' );
