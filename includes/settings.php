<?php
/**
 * Sermons → Settings. One option, nfo_sermons_settings (an array in
 * wp_options; settings are not sermon data, so the "no serialized meta"
 * rule doesn't apply).
 */

defined( 'ABSPATH' ) || exit;

const NFO_SERMONS_OPTION = 'nfo_sermons_settings';

function nfo_sermons_setting_defaults() {
	return array(
		// URLs.
		'slug_archive'       => 'sermons',
		'slug_single'        => 'sermons',
		'slug_series'        => 'series',
		'slug_speaker'       => 'speaker',
		'slug_church'        => 'church',
		'slug_book'          => 'book',
		'slug_service'       => 'service',
		'slug_topic'         => 'topic',
		'slug_church_address' => '',     // e.g. %church%/resources/talks; '' = use the Church base.
		'legacy_paths'       => '',     // Old sermon plugin listing pages, e.g. "resources, sermons" (includes/legacy.php).
		// Features.
		'multi_church'       => '1',
		'service_enabled'    => '1',
		'show_audio_url'     => '0',
		'base_styles'        => '1',
		'audio_player'       => 'own',
		'templates'          => '1',
		'tidy_file_names'    => '1',
		'download_links'     => 'site',
		// Order.
		'series_order'       => 'ASC',  // Oldest first inside a series.
		'same_day_order'     => 'ASC',  // Earliest first on the same day.
		'featured_count'     => '1',    // Elementor query nfo_featured.
		'featured_pages'     => 'main', // Where a featured block shows: all | main_church | main.
		// Default download labels.
		'download_1_label'   => __( 'Sermon notes', 'nfo-sermons' ),
		'download_2_label'   => __( 'Service sheet', 'nfo-sermons' ),
		'download_3_label'   => __( 'Download', 'nfo-sermons' ),
		'download_4_label'   => __( 'Download', 'nfo-sermons' ),
		// Archive intro for templates.
		'archive_intro_text'  => '',
		'archive_intro_image' => '',
		'archive_title'       => '',     // '' = the post type name (Sermons).
		'archive_subtitle'    => '',     // '' = the site name.
		'featured_heading'    => __( 'Latest sermon', 'nfo-sermons' ),
		// Podcast.
		'podcast_enabled'     => '1',
		'podcast_title'       => '',     // '' = the site name.
		'podcast_description' => '',
		'podcast_author'      => '',     // '' = the site name.
		'podcast_email'       => '',
		'podcast_artwork'     => '',
		'podcast_subcategory' => 'Christianity',
		'podcast_language'    => 'en-gb',
		'podcast_limit'       => '0',    // 0 = every episode.
		'podcast_old_url'     => '',
		// Files on Cloudflare R2 (keys are wp-config constants, see includes/r2.php).
		'r2_enabled'          => '0',
		'r2_base'             => '',     // e.g. https://examplechurch.sermons.download
		'r2_scope'            => 'main', // main | audio | all
		'r2_prefix'           => '',     // Folder in the bucket, e.g. wp-content/uploads.
		'r2_remove_local'     => '0',
	);
}

/**
 * Read one setting (falls back to its default).
 */
function nfo_sermons_setting( $key ) {
	static $cache = null;
	if ( null === $cache ) {
		$cache = wp_parse_args( (array) get_option( NFO_SERMONS_OPTION, array() ), nfo_sermons_setting_defaults() );
	}
	return $cache[ $key ] ?? null;
}

/**
 * The settings, written out the same way for the page and for sanitising.
 * type: slug | path | folder | bool | order | choice | int | count | email | url | text | textarea | image
 */
function nfo_sermons_setting_fields() {
	return array(
		'urls'      => array(
			'title'  => __( 'Web addresses', 'nfo-sermons' ),
			'intro'  => __( 'Changing these changes live URLs. Old addresses then need redirects.', 'nfo-sermons' ),
			'fields' => array(
				'slug_archive' => array( 'path', __( 'Sermon listing', 'nfo-sermons' ), __( 'Can be nested, e.g. resources/talks. A normal page at the same address is hidden by the listing.', 'nfo-sermons' ) ),
				'slug_single'  => array( 'path', __( 'Single sermon', 'nfo-sermons' ), __( 'e.g. sermons gives /sermons/sermon-title/', 'nfo-sermons' ) ),
				'slug_series'  => array( 'path', __( 'Series', 'nfo-sermons' ), __( 'e.g. series, or nested under the listing: talks/series', 'nfo-sermons' ) ),
				'slug_speaker' => array( 'path', __( 'Speaker', 'nfo-sermons' ), __( 'e.g. speaker, or nested under the listing: talks/speaker', 'nfo-sermons' ) ),
				'slug_church'  => array( 'path', __( 'Church', 'nfo-sermons' ), __( 'e.g. church, or nested under the listing: talks/church', 'nfo-sermons' ) ),
				'slug_book'    => array( 'path', __( 'Bible book', 'nfo-sermons' ), __( 'e.g. book, or nested under the listing: talks/book', 'nfo-sermons' ) ),
				'slug_service' => array( 'path', __( 'Service', 'nfo-sermons' ), __( 'e.g. service, or nested under the listing: talks/service', 'nfo-sermons' ) ),
				'slug_topic'   => array( 'path', __( 'Topic', 'nfo-sermons' ), __( 'e.g. topic, or nested under the listing: talks/topic', 'nfo-sermons' ) ),
				'slug_church_address' => array( 'pattern', __( 'Church sermon page (optional)', 'nfo-sermons' ), __( 'For multi-church sites that want each church\'s sermons under its own section, e.g. %church%/resources/talks gives /arborfield/resources/talks/. %church% is the church\'s slug, which must match its page slug. Leave blank to use the Church address above.', 'nfo-sermons' ) ),
				'legacy_paths' => array( 'text', __( 'Old sermon plugin pages', 'nfo-sermons' ), __( 'Only for sites moved from the old ninefootone sermon plugin. The addresses of its old listing pages, separated by commas, e.g. resources, sermons. Old links such as resources/?series=… then go to the right series, speaker or search. Blank: off.', 'nfo-sermons' ) ),
			),
		),
		'features'  => array(
			'title'  => __( 'Features', 'nfo-sermons' ),
			'fields' => array(
				'multi_church'    => array( 'bool', __( 'More than one church', 'nfo-sermons' ), __( 'Unticked hides Churches everywhere in the admin. Existing church tags are kept.', 'nfo-sermons' ) ),
				'service_enabled' => array( 'bool', __( 'Services', 'nfo-sermons' ), __( 'Morning, Evening, Midweek… Unticked hides Services. Existing service tags are kept.', 'nfo-sermons' ) ),
				'show_audio_url'  => array( 'bool', __( 'Audio URL field', 'nfo-sermons' ), __( 'Show a field for audio hosted elsewhere, as well as the upload.', 'nfo-sermons' ) ),
				'base_styles'     => array( 'bool', __( 'Base styles', 'nfo-sermons' ), __( 'A plain starting look for the filter, audio player and built-in templates, in your Elementor primary colour. Your own CSS still wins. Unticked: no look at all, only what is needed to work.', 'nfo-sermons' ) ),
				'audio_player'    => array( 'choice', __( 'Audio player', 'nfo-sermons' ), __( 'The plugin\'s own player has play, a seek bar, time and speed, with colours and shape you can set. WordPress\'s player has a volume control but no speed.', 'nfo-sermons' ), array( 'own' => __( 'Plugin player', 'nfo-sermons' ), 'wordpress' => __( 'WordPress player', 'nfo-sermons' ) ) ),
				'tidy_file_names' => array( 'bool', __( 'Tidy file names', 'nfo-sermons' ), __( 'Renames a sermon\'s files when it is first published, e.g. 2025-12-14-northside-evening-isaiah-9-1-7.mp3, so downloads have useful names. Each file is renamed once only. Unticked: files keep the name they were uploaded with.', 'nfo-sermons' ) ),
				'download_links'  => array( 'choice', __( 'Download links', 'nfo-sermons' ), __( 'This site: download links use this site\'s address (…/talks/sermon-title/download/audio/) and pass on to the file, so the file\'s real address (e.g. on R2) isn\'t shown on the page. Downloads are still counted. The player and podcast always use the file\'s own address.', 'nfo-sermons' ), array( 'site' => __( 'This site', 'nfo-sermons' ), 'direct' => __( 'The file\'s own address', 'nfo-sermons' ) ) ),
				'templates'       => array( 'bool', __( 'Built-in templates', 'nfo-sermons' ), __( 'Plain sermon pages (listing and single) that use your theme\'s fonts and colours. An Elementor Pro Theme Builder template still replaces them wherever its conditions match. Unticked: your theme\'s own archive pages.', 'nfo-sermons' ) ),
			),
		),
		'order'     => array(
			'title'  => __( 'Order', 'nfo-sermons' ),
			'intro'  => __( 'The main sermon listing is always newest first.', 'nfo-sermons' ),
			'fields' => array(
				'series_order'   => array( 'order', __( 'Inside a series', 'nfo-sermons' ), '', array( 'ASC' => __( 'Oldest first', 'nfo-sermons' ), 'DESC' => __( 'Newest first', 'nfo-sermons' ) ) ),
				'same_day_order' => array( 'order', __( 'Sermons on the same day', 'nfo-sermons' ), __( 'Uses each sermon\'s time, or its service\'s usual time, so it works for any number of services in a day.', 'nfo-sermons' ), array( 'ASC' => __( 'Earliest first (e.g. morning, afternoon, evening)', 'nfo-sermons' ), 'DESC' => __( 'Latest first (e.g. evening, afternoon, morning)', 'nfo-sermons' ) ) ),
				'featured_count' => array( 'int', __( 'Featured sermons', 'nfo-sermons' ), __( 'How many of the latest sermons the Elementor "nfo_featured" query shows. "nfo_main" leaves them out (except while filtering).', 'nfo-sermons' ) ),
				'featured_pages' => array( 'choice', __( 'Featured block shows on', 'nfo-sermons' ), __( '"nfo_main" only leaves out the featured sermons on these pages, so nothing goes missing where the featured block is hidden. Hide the block on the other pages with the matching class: nfo-main-and-church-only or nfo-main-only.', 'nfo-sermons' ), array( 'all' => __( 'Every sermon page', 'nfo-sermons' ), 'main_church' => __( 'Main listing and church pages', 'nfo-sermons' ), 'main' => __( 'Main listing only', 'nfo-sermons' ) ) ),
			),
		),
		'podcast'   => array(
			'title'  => __( 'Podcast', 'nfo-sermons' ),
			'intro'  => sprintf(
				/* translators: 1: combined feed URL, 2: example church feed URL */
				__( 'Feed for every church: %1$s — one church: %2$s. Only each sermon\'s first audio is included. Each church\'s own feed settings are under Church feeds, below. Apple needs square artwork, 1400–3000px, and an email.', 'nfo-sermons' ),
				home_url( '/feed/podcast/' ),
				home_url( '/feed/podcast-church/{church-slug}/' )
			),
			'fields' => array(
				'podcast_enabled'     => array( 'bool', __( 'Podcast feeds', 'nfo-sermons' ), __( 'Ticked: the feeds above are live. Unticked: no podcast feeds.', 'nfo-sermons' ) ),
				'podcast_title'       => array( 'text', __( 'Podcast title', 'nfo-sermons' ), __( 'Blank: the site name.', 'nfo-sermons' ) ),
				'podcast_description' => array( 'textarea', __( 'Description', 'nfo-sermons' ) ),
				'podcast_author'      => array( 'text', __( 'Author', 'nfo-sermons' ), __( 'Shown as the podcast\'s author, e.g. the church name. Blank: the site name.', 'nfo-sermons' ) ),
				'podcast_email'       => array( 'email', __( 'Contact email', 'nfo-sermons' ), __( 'Required by Apple Podcasts to confirm ownership. In the feed, so use a role address, not a personal one.', 'nfo-sermons' ) ),
				'podcast_artwork'     => array( 'image', __( 'Artwork', 'nfo-sermons' ), __( 'Square JPEG or PNG, 1400–3000px.', 'nfo-sermons' ) ),
				'podcast_subcategory' => array( 'choice', __( 'Apple category', 'nfo-sermons' ), __( 'Under Religion & Spirituality.', 'nfo-sermons' ), array( 'Christianity' => 'Christianity', 'Religion' => 'Religion', 'Spirituality' => 'Spirituality', '' => __( 'None', 'nfo-sermons' ) ) ),
				'podcast_language'    => array( 'text', __( 'Language', 'nfo-sermons' ), __( 'e.g. en-gb', 'nfo-sermons' ) ),
				'podcast_limit'       => array( 'count', __( 'Episodes in the feed', 'nfo-sermons' ), __( 'The newest this many. 0: every episode. Very long feeds are slow for some apps; 300 is plenty.', 'nfo-sermons' ) ),
				'podcast_old_url'     => array( 'text', __( 'Old feed address', 'nfo-sermons' ), __( 'Moving from another system on this same domain? Paste its feed address and it will redirect permanently here, so subscribers move across.', 'nfo-sermons' ) ),
			),
		),
		'files'     => array(
			'title'  => __( 'Files on Cloudflare R2', 'nfo-sermons' ),
			'tab'    => __( 'Files', 'nfo-sermons' ),
			'intro'  => __( 'Optional. Sermon files still upload to this site; a background job then copies each one to R2 and checks it through the files address before its links switch over. Until then it plays from this site. The R2 keys go in wp-config.php: NFO_SERMONS_R2_ACCOUNT_ID, NFO_SERMONS_R2_ACCESS_KEY, NFO_SERMONS_R2_SECRET_KEY and NFO_SERMONS_R2_BUCKET.', 'nfo-sermons' ),
			'fields' => array(
				'r2_enabled'      => array( 'bool', __( 'Send files to R2', 'nfo-sermons' ), __( 'Ticked: new sermon files go to R2 and files already there are linked from the files address. Unticked: every link points at this site again (files with no server copy would break).', 'nfo-sermons' ) ),
				'r2_base'         => array( 'url', __( 'Files address', 'nfo-sermons' ), __( 'Where the Worker serves this church\'s bucket, e.g. https://examplechurch.sermons.download. Listening stats are sent here too.', 'nfo-sermons' ) ),
				'r2_prefix'       => array( 'folder', __( 'Folder in bucket (optional)', 'nfo-sermons' ), __( 'Blank: files go in at their uploads path, e.g. 2026/12/file.mp3. If the bucket already has files from an older offload plugin under wp-content/uploads, enter wp-content/uploads to match. Only affects files sent from now on.', 'nfo-sermons' ) ),
				'r2_scope'        => array( 'choice', __( 'Which files', 'nfo-sermons' ), __( 'Artwork and images always stay on this site.', 'nfo-sermons' ), array( 'main' => __( 'Main audio', 'nfo-sermons' ), 'audio' => __( 'All audio', 'nfo-sermons' ), 'all' => __( 'All audio and downloads', 'nfo-sermons' ) ) ),
				'r2_remove_local' => array( 'bool', __( 'Remove server copies', 'nfo-sermons' ), __( 'Ticked: once a file is checked on R2, its copy on this server is deleted (the Media Library entry stays). Leave unticked until the site has run on R2 for a few weeks.', 'nfo-sermons' ) ),
			),
		),
		'downloads' => array(
			'title'  => __( 'Default download labels', 'nfo-sermons' ),
			'tab'    => __( 'Downloads', 'nfo-sermons' ),
			'intro'  => __( 'Used when a download on a sermon has no label of its own.', 'nfo-sermons' ),
			'fields' => array(
				'download_1_label' => array( 'text', __( 'Download 1', 'nfo-sermons' ) ),
				'download_2_label' => array( 'text', __( 'Download 2', 'nfo-sermons' ) ),
				'download_3_label' => array( 'text', __( 'Download 3', 'nfo-sermons' ) ),
				'download_4_label' => array( 'text', __( 'Download 4', 'nfo-sermons' ) ),
			),
		),
		'archive'   => array(
			'title'  => __( 'Sermon listing intro', 'nfo-sermons' ),
			'tab'    => __( 'Listing', 'nfo-sermons' ),
			'intro'  => __( 'Optional text and image for the top of the sermon listing. Templates choose whether to show them.', 'nfo-sermons' ),
			'fields' => array(
				'archive_intro_text'  => array( 'textarea', __( 'Intro text', 'nfo-sermons' ) ),
				'archive_intro_image' => array( 'image', __( 'Intro image', 'nfo-sermons' ) ),
				'archive_title'       => array( 'text', __( 'Listing title', 'nfo-sermons' ), __( 'Built-in templates: the big heading on the main listing and church pages, e.g. Talks. Blank: Sermons.', 'nfo-sermons' ) ),
				'archive_subtitle'    => array( 'text', __( 'Listing subtitle', 'nfo-sermons' ), __( 'Built-in templates: the line under the title on the main listing. Blank: the site name. Church pages show the church name.', 'nfo-sermons' ) ),
				'featured_heading'    => array( 'text', __( 'Latest sermon heading', 'nfo-sermons' ), __( 'Built-in templates: the label above the latest sermon, e.g. Latest talk. Blank: no label.', 'nfo-sermons' ) ),
			),
		),
	);
}

function nfo_sermons_sanitize_settings( $input ) {
	$input    = (array) $input;
	$clean    = array();
	$defaults = nfo_sermons_setting_defaults();

	foreach ( nfo_sermons_setting_fields() as $section ) {
		foreach ( $section['fields'] as $key => $def ) {
			$value = isset( $input[ $key ] ) ? wp_unslash( $input[ $key ] ) : '';
			switch ( $def[0] ) {
				case 'path':
					$parts = array_filter( array_map( 'sanitize_title', explode( '/', (string) $value ) ) );
					$value = $parts ? implode( '/', $parts ) : $defaults[ $key ];
					break;
				case 'pattern':
					$value = trim( (string) $value, " /\t" );
					if ( '' !== $value ) {
						$parts = array();
						foreach ( explode( '/', $value ) as $part ) {
							$part = '%church%' === $part ? $part : sanitize_title( $part );
							if ( '' !== $part ) {
								$parts[] = $part;
							}
						}
						$value = implode( '/', $parts );
						if ( 1 !== substr_count( $value, '%church%' ) ) {
							add_settings_error( NFO_SERMONS_OPTION, $key, __( 'The church sermon page needs %church% in it exactly once; it has been cleared.', 'nfo-sermons' ) );
							$value = '';
						}
					}
					break;
				case 'slug':
					$value = sanitize_title( (string) $value );
					$value = '' !== $value ? $value : $defaults[ $key ];
					break;
				case 'bool':
					$value = $value ? '1' : '0';
					break;
				case 'order':
					$value = 'DESC' === $value ? 'DESC' : 'ASC';
					break;
				case 'choice':
					$value = array_key_exists( (string) $value, $def[3] ) ? (string) $value : $defaults[ $key ];
					break;
				case 'int':
					$value = (string) min( 20, max( 0, (int) $value ) );
					break;
				case 'count':
					$value = (string) min( 5000, max( 0, (int) $value ) );
					break;
				case 'email':
					$value = sanitize_email( (string) $value );
					break;
				case 'folder':
					$parts = array_filter( array_map( 'sanitize_file_name', explode( '/', trim( (string) $value, " /\t" ) ) ) );
					$value = implode( '/', $parts );
					break;
				case 'url':
					$value = untrailingslashit( esc_url_raw( trim( (string) $value ), array( 'https' ) ) );
					break;
				case 'image':
					$value = ctype_digit( (string) $value ) ? (string) $value : '';
					break;
				case 'textarea':
					$value = sanitize_textarea_field( (string) $value );
					break;
				default:
					$value = sanitize_text_field( (string) $value );
			}
			$clean[ $key ] = $value;
		}
	}

	// Two taxonomies can't share a base.
	$seen = array();
	foreach ( array( 'slug_series', 'slug_speaker', 'slug_church', 'slug_book', 'slug_service', 'slug_topic' ) as $key ) {
		if ( isset( $seen[ $clean[ $key ] ] ) ) {
			add_settings_error( NFO_SERMONS_OPTION, $key, sprintf( /* translators: %s: slug */ __( 'Two taxonomies were set to "%s"; the second has been put back to its default.', 'nfo-sermons' ), $clean[ $key ] ) );
			$clean[ $key ] = $defaults[ $key ];
		}
		$seen[ $clean[ $key ] ] = true;
	}

	return $clean;
}

function nfo_sermons_register_settings() {
	register_setting(
		'nfo_sermons',
		NFO_SERMONS_OPTION,
		array(
			'type'              => 'object',
			'sanitize_callback' => 'nfo_sermons_sanitize_settings',
			'default'           => nfo_sermons_setting_defaults(),
		)
	);
}
add_action( 'admin_init', 'nfo_sermons_register_settings' );

/**
 * New slugs need new rewrite rules. They can't be rebuilt in the request
 * that saves the settings: the post type was registered with the old slugs
 * at the start of it, and deleting the stored rules isn't enough because
 * other plugins (Yoast, Elementor) rebuild them later in the same request,
 * with the old slugs. So set a flag and flush on the next request, after
 * everything has registered with the new slugs.
 */
function nfo_sermons_settings_saved( $old, $new ) {
	foreach ( (array) $new as $key => $value ) {
		if ( ( 0 === strpos( $key, 'slug_' ) || in_array( $key, array( 'multi_church', 'service_enabled' ), true ) ) && ( $old[ $key ] ?? null ) !== $value ) {
			update_option( 'nfo_sermons_flush_rewrites', '1', true );
			return;
		}
	}
}
add_action( 'update_option_' . NFO_SERMONS_OPTION, 'nfo_sermons_settings_saved', 10, 2 );
add_action( 'add_option_' . NFO_SERMONS_OPTION, static fn() => update_option( 'nfo_sermons_flush_rewrites', '1', true ) );

function nfo_sermons_maybe_flush_rewrites() {
	if ( get_option( 'nfo_sermons_flush_rewrites' ) ) {
		delete_option( 'nfo_sermons_flush_rewrites' );
		flush_rewrite_rules( false );
	}
}
add_action( 'init', 'nfo_sermons_maybe_flush_rewrites', 999 );

function nfo_sermons_settings_menu() {
	add_submenu_page(
		'edit.php?post_type=' . NFO_SERMON_POST_TYPE,
		__( 'Sermon settings', 'nfo-sermons' ),
		__( 'Settings', 'nfo-sermons' ),
		'manage_options',
		'nfo-sermons-settings',
		'nfo_sermons_settings_page'
	);
}
add_action( 'admin_menu', 'nfo_sermons_settings_menu' );

/**
 * Pages whose address the sermon URLs would hide or clash with.
 *
 * @return string[] Messages.
 */
function nfo_sermons_slug_clashes() {
	$messages = array();
	$checks   = array( nfo_sermons_setting( 'slug_archive' ) => __( 'Sermon listing', 'nfo-sermons' ) );
	foreach ( array( 'series', 'speaker', 'church', 'book', 'service', 'topic' ) as $t ) {
		$checks[ nfo_sermons_setting( 'slug_' . $t ) ] ??= ucfirst( $t );
	}
	$pattern = (string) nfo_sermons_setting( 'slug_church_address' );
	if ( '' !== $pattern && taxonomy_exists( 'nfo_church' ) ) {
		$churches = get_terms( array( 'taxonomy' => 'nfo_church', 'hide_empty' => false ) );
		foreach ( is_wp_error( $churches ) ? array() : $churches as $church ) {
			$checks[ str_replace( '%church%', $church->slug, $pattern ) ] ??= $church->name;
		}
	}
	foreach ( $checks as $path => $label ) {
		$page = get_page_by_path( $path );
		if ( $page && 'trash' !== $page->post_status ) {
			$messages[] = sprintf(
				/* translators: 1: setting label, 2: URL path, 3: page title */
				__( '%1$s uses /%2$s/, and so does the page "%3$s". Visitors will see the sermons, not the page.', 'nfo-sermons' ),
				$label,
				$path,
				get_the_title( $page )
			);
		}
	}
	return $messages;
}

function nfo_sermons_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	wp_enqueue_media();
	$name = NFO_SERMONS_OPTION;
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Sermon settings', 'nfo-sermons' ); ?></h1>
		<?php settings_errors( NFO_SERMONS_OPTION ); ?>
		<?php foreach ( nfo_sermons_slug_clashes() as $message ) : ?>
			<div class="notice notice-warning"><p><?php echo esc_html( $message ); ?></p></div>
		<?php endforeach; ?>
		<nav class="nav-tab-wrapper nfo-settings-tabs" aria-label="<?php esc_attr_e( 'Settings sections', 'nfo-sermons' ); ?>">
			<?php foreach ( nfo_sermons_setting_fields() as $section_key => $section ) : ?>
				<a href="#<?php echo esc_attr( $section_key ); ?>" class="nav-tab" data-tab="<?php echo esc_attr( $section_key ); ?>"><?php echo esc_html( $section['tab'] ?? $section['title'] ); ?></a>
			<?php endforeach; ?>
			<a href="#shortcodes" class="nav-tab" data-tab="shortcodes"><?php esc_html_e( 'Shortcodes & classes', 'nfo-sermons' ); ?></a>
		</nav>
		<?php // novalidate: a field in a hidden tab can't show the browser's error, so the server checks instead. ?>
		<form method="post" action="options.php" novalidate>
			<?php settings_fields( 'nfo_sermons' ); ?>
			<?php foreach ( nfo_sermons_setting_fields() as $section_key => $section ) : ?>
				<div class="nfo-settings-tab" id="nfo-tab-<?php echo esc_attr( $section_key ); ?>" data-tab="<?php echo esc_attr( $section_key ); ?>">
				<h2 class="title"><?php echo esc_html( $section['title'] ); ?></h2>
				<?php if ( ! empty( $section['intro'] ) ) : ?>
					<p><?php echo esc_html( $section['intro'] ); ?></p>
				<?php endif; ?>
				<table class="form-table" role="presentation">
					<?php
					foreach ( $section['fields'] as $key => $def ) :
						$type  = $def[0];
						$value = (string) nfo_sermons_setting( $key );
						$id    = 'nfo-' . $key;
						$field = sprintf( '%s[%s]', $name, $key );
						?>
						<tr>
							<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $def[1] ); ?></label></th>
							<td>
								<?php if ( 'path' === $type || 'slug' === $type || 'pattern' === $type ) : ?>
									<code><?php echo esc_html( trailingslashit( home_url() ) ); ?></code><input type="text" class="regular-text code" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $field ); ?>" value="<?php echo esc_attr( $value ); ?>">
								<?php elseif ( 'bool' === $type ) : ?>
									<input type="hidden" name="<?php echo esc_attr( $field ); ?>" value="0">
									<label><input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $field ); ?>" value="1" <?php checked( $value, '1' ); ?>> <?php esc_html_e( 'On', 'nfo-sermons' ); ?></label>
								<?php elseif ( 'order' === $type || 'choice' === $type ) : ?>
									<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $field ); ?>">
										<?php foreach ( $def[3] as $opt => $label ) : ?>
											<option value="<?php echo esc_attr( $opt ); ?>" <?php selected( $value, $opt ); ?>><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</select>
								<?php elseif ( 'int' === $type ) : ?>
									<input type="number" min="0" max="20" class="small-text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $field ); ?>" value="<?php echo esc_attr( $value ); ?>">
								<?php elseif ( 'count' === $type ) : ?>
									<input type="number" min="0" max="5000" class="small-text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $field ); ?>" value="<?php echo esc_attr( $value ); ?>">
								<?php elseif ( 'url' === $type ) : ?>
									<input type="url" class="regular-text code" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $field ); ?>" value="<?php echo esc_attr( $value ); ?>" placeholder="https://">
								<?php elseif ( 'email' === $type ) : ?>
									<input type="email" class="regular-text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $field ); ?>" value="<?php echo esc_attr( $value ); ?>">
								<?php elseif ( 'textarea' === $type ) : ?>
									<textarea class="large-text" rows="4" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $field ); ?>"><?php echo esc_textarea( $value ); ?></textarea>
								<?php elseif ( 'image' === $type ) : ?>
									<div class="nfo-image-field">
										<input type="hidden" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $field ); ?>" value="<?php echo esc_attr( $value ); ?>">
										<div class="nfo-image-preview"><?php echo $value ? wp_get_attachment_image( (int) $value, 'medium' ) : ''; ?></div>
										<button type="button" class="button nfo-image-choose"><?php esc_html_e( 'Choose image', 'nfo-sermons' ); ?></button>
										<button type="button" class="button-link nfo-image-remove"><?php esc_html_e( 'Remove', 'nfo-sermons' ); ?></button>
									</div>
								<?php else : ?>
									<input type="text" class="regular-text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $field ); ?>" value="<?php echo esc_attr( $value ); ?>">
								<?php endif; ?>
								<?php if ( ! empty( $def[2] ) ) : ?>
									<p class="description"><?php echo esc_html( $def[2] ); ?></p>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>
				<?php
				if ( 'podcast' === $section_key && function_exists( 'nfo_sermons_podcast_church_settings' ) ) {
					nfo_sermons_podcast_church_settings();
				}
				if ( 'files' === $section_key && function_exists( 'nfo_sermons_r2_status_box' ) ) {
					nfo_sermons_r2_status_box();
				}
				?>
				</div>
			<?php endforeach; ?>
			<?php submit_button(); ?>
		</form>
		<?php // Outside the form: a reference, with nothing to save. ?>
		<div class="nfo-settings-tab" id="nfo-tab-shortcodes" data-tab="shortcodes" data-no-save><?php nfo_sermons_shortcode_help_page(); ?></div>
	</div>
	<style>.nfo-settings-tabs{margin-bottom:8px}.js .nfo-settings-tab{display:none}.js .nfo-settings-tab.is-active{display:block}</style>
	<script>
	jQuery( function ( $ ) {
		// Tabs: every field stays in the one form, so Save keeps all of them.
		// The last tab is remembered, so saving brings you back to it.
		var tabs = $( '.nfo-settings-tab' ), links = $( '.nfo-settings-tabs .nav-tab' );
		function show( key ) {
			if ( ! tabs.filter( '[data-tab="' + key + '"]' ).length ) {
				key = tabs.first().data( 'tab' );
			}
			tabs.removeClass( 'is-active' ).filter( '[data-tab="' + key + '"]' ).addClass( 'is-active' );
			tabs.closest( 'form' ).toggle( ! tabs.filter( '.is-active' ).is( '[data-no-save]' ) );
			links.removeClass( 'nav-tab-active' ).removeAttr( 'aria-current' ).filter( '[data-tab="' + key + '"]' ).addClass( 'nav-tab-active' ).attr( 'aria-current', 'page' );
			try { window.sessionStorage.setItem( 'nfoSettingsTab', key ); } catch ( e ) {}
		}
		links.on( 'click', function ( e ) {
			e.preventDefault();
			show( $( this ).data( 'tab' ) );
			history.replaceState( null, '', '#' + $( this ).data( 'tab' ) );
		} );
		var start = window.location.hash.replace( '#', '' );
		if ( ! start ) {
			try { start = window.sessionStorage.getItem( 'nfoSettingsTab' ) || ''; } catch ( e ) {}
		}
		show( start );

		$( '.nfo-image-field' ).each( function () {
			var box = $( this ), input = box.find( 'input' ), preview = box.find( '.nfo-image-preview' ), frame;
			box.on( 'click', '.nfo-image-choose', function () {
				frame = frame || wp.media( { library: { type: 'image' }, multiple: false } );
				frame.off( 'select' ).on( 'select', function () {
					var img = frame.state().get( 'selection' ).first().toJSON();
					input.val( img.id );
					preview.html( $( '<img>' ).attr( 'src', ( img.sizes && img.sizes.medium ? img.sizes.medium : img ).url ).css( 'max-width', '300px' ) );
				} );
				frame.open();
			} );
			box.on( 'click', '.nfo-image-remove', function () {
				input.val( '' );
				preview.empty();
			} );
		} );
	} );
	</script>
	<?php
}

/**
 * The label to show for download slot $i on a sermon: its own label, or
 * the site default for that slot.
 */
function nfo_sermons_download_label( $post_id, $i ) {
	$label = get_post_meta( $post_id, "nfo_sermon_download_{$i}_label", true );
	if ( '' !== $label ) {
		return $label;
	}
	$label = (string) nfo_sermons_setting( "download_{$i}_label" );
	return '' !== $label ? $label : __( 'Download', 'nfo-sermons' ); // Never an empty link.
}
