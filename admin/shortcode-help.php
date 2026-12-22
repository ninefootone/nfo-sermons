<?php
/**
 * Settings → Shortcodes & classes: a cheatsheet of every shortcode and
 * option, helper class and Elementor query ID.
 *
 * Reference only, nothing is saved. When one is added, changed or removed,
 * change it here too: bin/check.php compares these lists with the code
 * (shortcode options and defaults, assets/front.css, the Elementor query
 * hooks) and fails the build if they differ.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Every shortcode, in the order shown.
 *
 * Each option: array( what it does, values, default, default in words ).
 * The default must equal the one in the shortcode itself. "Default in
 * words" is only for defaults that mean nothing on their own ('' or 0).
 *
 * @return array<string,array{title:string,use:string,examples:string[],groups:array}>
 */
function nfo_sermons_shortcode_help() {
	$yes_no  = 'yes | no';
	$colour  = __( 'any CSS colour', 'nfo-sermons' );
	$accent  = __( 'your accent colour', 'nfo-sermons' );
	$none    = __( 'none', 'nfo-sermons' );
	$current = __( 'the current sermon', 'nfo-sermons' );
	$post_id = __( 'Show a particular sermon instead: the number after post= in the address of its edit screen.', 'nfo-sermons' );

	return array(
		'nfo_sermon_audio'      => array(
			'title'    => __( 'Audio player', 'nfo-sermons' ),
			'use'      => __( 'On a single sermon or a sermon card. Shows nothing if the sermon has no audio.', 'nfo-sermons' ),
			'examples' => array(
				'[nfo_sermon_audio]',
				'[nfo_sermon_audio shape="rounded" time="remaining" button_bg="#406e8e" button_size="56px"]',
			),
			'groups'   => array(
				''                                       => array(
					'slot'    => array( __( 'Which of the sermon\'s audio files to play.', 'nfo-sermons' ), 'audio | audio_2 | audio_3 | audio_4', 'audio' ),
					'id'      => array( $post_id, __( 'a sermon ID', 'nfo-sermons' ), 0, $current ),
					'player'  => array( __( 'Which player to use, whatever the Audio player setting says.', 'nfo-sermons' ), 'own | wordpress', '', __( 'the Audio player setting', 'nfo-sermons' ) ),
					'preload' => array( __( 'What loads before Play is pressed. "none" is best for page speed.', 'nfo-sermons' ), 'none | metadata | auto', 'none' ),
				),
				__( 'Plugin player only', 'nfo-sermons' ) => array(
					'speed'        => array( __( 'Show the speed menu.', 'nfo-sermons' ), $yes_no, 'yes' ),
					'speeds'       => array( __( 'Speeds in the menu, 4 at the fastest. Normal speed (1) is always included.', 'nfo-sermons' ), __( 'numbers, separated by commas', 'nfo-sermons' ), '0.75,1,1.25,1.5,1.75,2' ),
					'time'         => array( __( 'Time played, time played and length, or time left.', 'nfo-sermons' ), 'elapsed | both | remaining', 'both' ),
					'shape'        => array( __( 'Shape of the play and speed buttons.', 'nfo-sermons' ), 'circle | rounded | square', '', 'circle' ),
					'button_bg'    => array( __( 'Play button background.', 'nfo-sermons' ), $colour, '', $accent ),
					'button_color' => array( __( 'Play button icon.', 'nfo-sermons' ), $colour, '', __( 'white', 'nfo-sermons' ) ),
					'button_hover' => array( __( 'Play button background when pointed at.', 'nfo-sermons' ), $colour, '', __( 'same as button_bg', 'nfo-sermons' ) ),
					'button_size'  => array( __( 'Play button size.', 'nfo-sermons' ), __( 'a CSS size, e.g. 56px', 'nfo-sermons' ), '', '48px' ),
					'progress'     => array( __( 'Played part of the seek bar.', 'nfo-sermons' ), $colour, '', $accent ),
					'track'        => array( __( 'The rest of the seek bar.', 'nfo-sermons' ), $colour, '', __( 'light grey', 'nfo-sermons' ) ),
					'handle'       => array( __( 'Fill of the seek bar\'s handle.', 'nfo-sermons' ), $colour, '', __( 'white', 'nfo-sermons' ) ),
					'time_color'   => array( __( 'Time text.', 'nfo-sermons' ), $colour, '', __( 'the surrounding text colour', 'nfo-sermons' ) ),
					'speed_color'  => array( __( 'Speed button text and outline.', 'nfo-sermons' ), $colour, '', $accent ),
					'menu_bg'      => array( __( 'Speed menu background.', 'nfo-sermons' ), $colour, '', __( 'white', 'nfo-sermons' ) ),
					'menu_active'  => array( __( 'Background of the chosen speed in the menu.', 'nfo-sermons' ), $colour, '', $accent ),
					'background'   => array( __( 'Background of the whole player.', 'nfo-sermons' ), $colour, '', $none ),
					'border'       => array( __( 'Border around the whole player.', 'nfo-sermons' ), __( 'a CSS border, e.g. 1px solid #ddd', 'nfo-sermons' ), '', $none ),
					'padding'      => array( __( 'Space inside the whole player.', 'nfo-sermons' ), __( 'a CSS size, e.g. 12px 16px', 'nfo-sermons' ), '', $none ),
				),
			),
		),
		'nfo_sermon_downloads'  => array(
			'title'    => __( 'Download links', 'nfo-sermons' ),
			'use'      => __( 'On a single sermon or a sermon card. Lists only the files the sermon has, and shows nothing if it has none.', 'nfo-sermons' ),
			'examples' => array(
				'[nfo_sermon_downloads]',
				'[nfo_sermon_downloads heading="Downloads" layout="inline" show="audio,downloads"]',
			),
			'groups'   => array(
				'' => array(
					'show'        => array( __( 'Which files, in this order: the main audio, audio 2–4, downloads 1–4.', 'nfo-sermons' ), __( 'any of audio, audio_extra, downloads', 'nfo-sermons' ), 'audio,audio_extra,downloads' ),
					'audio_label' => array( __( 'Text of the main audio link.', 'nfo-sermons' ), __( 'any text', 'nfo-sermons' ), __( 'Audio', 'nfo-sermons' ) ),
					'heading'     => array( __( 'Small label above the links.', 'nfo-sermons' ), __( 'any text', 'nfo-sermons' ), '', $none ),
					'icon'        => array( __( 'Icons by file type, a download arrow for every file, or no icons.', 'nfo-sermons' ), 'yes | arrow | no', 'yes' ),
					'layout'      => array( __( 'One link per line, or side by side.', 'nfo-sermons' ), 'list | inline', 'list' ),
					'separator'   => array( __( 'Text between links. Only with layout="inline".', 'nfo-sermons' ), __( 'any text, e.g. a comma', 'nfo-sermons' ), '', $none ),
					'id'          => array( $post_id, __( 'a sermon ID', 'nfo-sermons' ), 0, $current ),
				),
			),
		),
		'nfo_sermon_transcript' => array(
			'title'    => __( 'Transcript', 'nfo-sermons' ),
			'use'      => __( 'On a single sermon. Shows nothing if the sermon has no transcript text.', 'nfo-sermons' ),
			'examples' => array(
				'[nfo_sermon_transcript]',
				'[nfo_sermon_transcript heading="Transcript" collapsed="no" download="yes"]',
			),
			'groups'   => array(
				'' => array(
					'heading'   => array( __( 'Heading above the transcript.', 'nfo-sermons' ), __( 'any text', 'nfo-sermons' ), '', $none ),
					'collapsed' => array( __( 'Fold it away until the visitor opens it.', 'nfo-sermons' ), $yes_no, 'yes' ),
					'summary'   => array( __( 'The text visitors click to open it.', 'nfo-sermons' ), __( 'any text', 'nfo-sermons' ), __( 'Read the transcript', 'nfo-sermons' ) ),
					'arrow'     => array( __( 'Show an arrow beside that text.', 'nfo-sermons' ), $yes_no, 'yes' ),
					'download'  => array( __( 'Add a link to the transcript file.', 'nfo-sermons' ), $yes_no, 'no' ),
					'id'        => array( $post_id, __( 'a sermon ID', 'nfo-sermons' ), 0, $current ),
				),
			),
		),
		'nfo_transcript_note'   => array(
			'title'    => __( '"Transcript available" note', 'nfo-sermons' ),
			'use'      => __( 'On a sermon card. Shows nothing if the sermon has no transcript.', 'nfo-sermons' ),
			'examples' => array(
				'[nfo_transcript_note]',
				'[nfo_transcript_note text="Read the transcript" link="yes"]',
			),
			'groups'   => array(
				'' => array(
					'text' => array( __( 'The note\'s text.', 'nfo-sermons' ), __( 'any text', 'nfo-sermons' ), __( 'Transcript available', 'nfo-sermons' ) ),
					'link' => array( __( 'Link the note to the sermon\'s page.', 'nfo-sermons' ), $yes_no, 'no' ),
				),
			),
		),
		'nfo_sermon_filter'     => array(
			'title'    => __( 'Sermon filter and search', 'nfo-sermons' ),
			'use'      => __( 'Beside or above a list of sermons. A dropdown with fewer than two choices is left out.', 'nfo-sermons' ),
			'examples' => array(
				'[nfo_sermon_filter]',
				'[nfo_sermon_filter heading="Search" toggle="yes" fields="search,series,speaker"]',
				'[nfo_sermon_filter action="listing"]',
			),
			'groups'   => array(
				'' => array(
					'fields'       => array( __( 'Which fields, in this order. Church only shows if "More than one church" is on.', 'nfo-sermons' ), __( 'any of search, church, series, speaker, book', 'nfo-sermons' ), 'search,church,series,speaker,book' ),
					'action'       => array( __( 'Where the results show. "listing" is the main sermon listing. Use it on pages that don\'t list sermons themselves.', 'nfo-sermons' ), __( 'listing, or an address on this site, e.g. /talks/', 'nfo-sermons' ), '', __( 'the same page', 'nfo-sermons' ) ),
					'labels'       => array( __( 'Show a label above each field (1), or hide them (0).', 'nfo-sermons' ), '1 | 0', '1' ),
					'heading'      => array( __( 'Heading above the form. With toggle, it is also the button that opens it.', 'nfo-sermons' ), __( 'any text', 'nfo-sermons' ), '', $none ),
					'heading_tag'  => array( __( 'HTML tag of the heading.', 'nfo-sermons' ), 'h2 | h3 | h4 | h5 | h6 | p | div', 'h3' ),
					'toggle'       => array( __( 'Fold the form behind a button on small screens. "yes" means narrower than 1025px.', 'nfo-sermons' ), __( 'yes, or a width in pixels, e.g. 768', 'nfo-sermons' ), '', __( 'off', 'nfo-sermons' ) ),
					'toggle_label' => array( __( 'That button\'s text when there is no heading.', 'nfo-sermons' ), __( 'any text', 'nfo-sermons' ), __( 'Filter talks', 'nfo-sermons' ) ),
					'show_button'  => array( __( 'Always show the Filter button. Normally it is hidden, because choices apply straight away.', 'nfo-sermons' ), 'yes', '', __( 'hidden', 'nfo-sermons' ) ),
					'button'       => array( __( 'Text of the Filter button.', 'nfo-sermons' ), __( 'any text', 'nfo-sermons' ), __( 'Filter', 'nfo-sermons' ) ),
					'reset'        => array( __( 'Text of the link that clears every choice.', 'nfo-sermons' ), __( 'any text', 'nfo-sermons' ), __( 'Reset', 'nfo-sermons' ) ),
				),
			),
		),
		'nfo_series_list'       => array(
			'title'    => __( 'List of series', 'nfo-sermons' ),
			'use'      => __( 'On an ordinary page. Lists series by most recent sermon, with paging, a filter and a featured series on top.', 'nfo-sermons' ),
			'examples' => array(
				'[nfo_series_list]',
				'[nfo_series_list template="series-card" featured_template="series-featured" per_page="9"]',
				'[nfo_series_list featured="no" filter="no" columns="4"]',
			),
			'groups'   => array(
				'' => array(
					'template'           => array( __( 'Elementor loop item used for each card. A slug or title still works after copying to another site; an ID may not.', 'nfo-sermons' ), __( 'a template\'s slug, title or ID', 'nfo-sermons' ), 0, __( 'a plain card', 'nfo-sermons' ) ),
					'featured'           => array( __( 'Featured series on top. "yes" picks the series ticked as featured, or else the latest. Hidden while filtering.', 'nfo-sermons' ), __( 'yes, no or a series ID', 'nfo-sermons' ), 'yes' ),
					'featured_template'  => array( __( 'Elementor loop item for the featured series.', 'nfo-sermons' ), __( 'a template\'s slug, title or ID', 'nfo-sermons' ), 0, __( 'same as template', 'nfo-sermons' ) ),
					'per_page'           => array( __( 'Series on each page, not counting the featured one.', 'nfo-sermons' ), __( 'a number', 'nfo-sermons' ), 12 ),
					'columns'            => array( __( 'Columns on wide screens. Tablets show at most 2 and phones 1.', 'nfo-sermons' ), __( 'a number', 'nfo-sermons' ), 3 ),
					'church'             => array( __( 'Only this church\'s series, plus series that belong to every church.', 'nfo-sermons' ), __( 'a church\'s slug', 'nfo-sermons' ), '', __( 'all churches', 'nfo-sermons' ) ),
					'filter'             => array( __( 'Show the filter above the list.', 'nfo-sermons' ), $yes_no, 'yes' ),
					'filter_fields'      => array( __( 'Which filter fields to show.', 'nfo-sermons' ), __( 'any of search, book', 'nfo-sermons' ), 'search,book' ),
					'search_label'       => array( __( 'Label of the search box.', 'nfo-sermons' ), __( 'any text', 'nfo-sermons' ), __( 'Search series', 'nfo-sermons' ) ),
					'search_placeholder' => array( __( 'Hint inside the empty search box.', 'nfo-sermons' ), __( 'any text', 'nfo-sermons' ), __( 'Series title…', 'nfo-sermons' ) ),
					'book_label'         => array( __( 'Label of the Bible book dropdown.', 'nfo-sermons' ), __( 'any text', 'nfo-sermons' ), __( 'Bible book', 'nfo-sermons' ) ),
					'reset'              => array( __( 'Text of the link that clears the filter.', 'nfo-sermons' ), __( 'any text', 'nfo-sermons' ), __( 'Reset', 'nfo-sermons' ) ),
					'empty'              => array( __( 'Message when no series match.', 'nfo-sermons' ), __( 'any text', 'nfo-sermons' ), __( 'No series found.', 'nfo-sermons' ) ),
				),
			),
		),
		'nfo_series_books'      => array(
			'title'    => __( 'Bible books of a series', 'nfo-sermons' ),
			'use'      => __( 'On a series page. Shows the books chosen on the series, or nothing if none are.', 'nfo-sermons' ),
			'examples' => array(
				'[nfo_series_books]',
				'[nfo_series_books link="yes" separator=" | "]',
			),
			'groups'   => array(
				'' => array(
					'link'      => array( __( 'Link each book to its page of sermons.', 'nfo-sermons' ), $yes_no, 'no' ),
					'separator' => array( __( 'Text between books.', 'nfo-sermons' ), __( 'any text', 'nfo-sermons' ), ', ' ),
					'id'        => array( __( 'Show a particular series instead: the number after tag_ID= in the address of its edit screen.', 'nfo-sermons' ), __( 'a series ID', 'nfo-sermons' ), 0, __( 'the current series', 'nfo-sermons' ) ),
				),
			),
		),
	);
}

/**
 * The page-type helper classes in assets/front.css.
 *
 * @return array<string,string> Class => what it does.
 */
function nfo_sermons_class_help() {
	return array(
		'nfo-main-only'            => __( 'Shows only on the main sermon listing.', 'nfo-sermons' ),
		'nfo-hide-on-main'         => __( 'Hidden on the main sermon listing.', 'nfo-sermons' ),
		'nfo-church-only'          => __( 'Shows only on church pages.', 'nfo-sermons' ),
		'nfo-hide-on-church'       => __( 'Hidden on church pages.', 'nfo-sermons' ),
		'nfo-main-and-church-only' => __( 'Shows only on the main sermon listing and church pages.', 'nfo-sermons' ),
		'nfo-hide-on-series'       => __( 'Hidden on series pages, e.g. for a card\'s "Series:" line.', 'nfo-sermons' ),
		'nfo-hide-on-speaker'      => __( 'Hidden on speaker pages.', 'nfo-sermons' ),
		'nfo-hide-when-filtered'   => __( 'Hidden while a sermon filter or search is on, e.g. for the latest sermon block.', 'nfo-sermons' ),
	);
}

/**
 * The Elementor query IDs in integrations/elementor/elementor.php.
 *
 * @return array<string,string> Query ID => what it does.
 */
function nfo_sermons_query_help() {
	return array(
		'nfo_featured' => __( 'The latest sermons, as many as "Featured sermons" on the Order tab says. Ignores the filter.', 'nfo-sermons' ),
		'nfo_main'     => __( 'The full list, following the sermon filter. Leaves out the featured sermons on the pages chosen under "Featured block shows on" on the Order tab, except while filtering.', 'nfo-sermons' ),
	);
}

/**
 * A piece of code with a Copy button.
 */
function nfo_sermons_help_copy( $code ) {
	/* translators: %s: a shortcode, class or query ID */
	$label = sprintf( __( 'Copy %s', 'nfo-sermons' ), $code );
	echo '<code>' . esc_html( $code ) . '</code> <button type="button" class="button button-small nfo-sc-copy" aria-label="' . esc_attr( $label ) . '">' . esc_html__( 'Copy', 'nfo-sermons' ) . '</button>';
}

/**
 * A two-column table: code to copy, and what it does.
 *
 * @param string               $heading First column's heading.
 * @param array<string,string> $rows    Code => what it does.
 */
function nfo_sermons_help_table( $heading, array $rows ) {
	?>
	<table class="widefat striped nfo-sc-options nfo-sc-pairs">
		<thead><tr>
			<th scope="col" class="nfo-sc-code"><?php echo esc_html( $heading ); ?></th>
			<th scope="col"><?php esc_html_e( 'What it does', 'nfo-sermons' ); ?></th>
		</tr></thead>
		<tbody>
			<?php foreach ( $rows as $code => $text ) : ?>
				<tr>
					<th scope="row"><?php nfo_sermons_help_copy( $code ); ?></th>
					<td><?php echo esc_html( $text ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

/**
 * The cheatsheet itself, for the Shortcodes & classes tab.
 */
function nfo_sermons_shortcode_help_page() {
	$all = nfo_sermons_shortcode_help();
	?>
	<h2 class="title"><?php esc_html_e( 'Shortcodes', 'nfo-sermons' ); ?></h2>
	<p><?php esc_html_e( 'Paste these into an Elementor Shortcode widget or a WordPress Shortcode block. Every option is optional: leave one out to get its default. Use straight quotes (") around values.', 'nfo-sermons' ); ?></p>
	<ul class="nfo-sc-index">
		<?php foreach ( $all as $tag => $help ) : ?>
			<li><a href="#nfo-sc-<?php echo esc_attr( $tag ); ?>"><?php echo esc_html( $help['title'] ); ?></a></li>
		<?php endforeach; ?>
		<li><a href="#nfo-sc-classes"><?php esc_html_e( 'Helper classes', 'nfo-sermons' ); ?></a></li>
		<li><a href="#nfo-sc-queries"><?php esc_html_e( 'Elementor query IDs', 'nfo-sermons' ); ?></a></li>
	</ul>
	<?php foreach ( $all as $tag => $help ) : ?>
		<section class="nfo-sc" id="nfo-sc-<?php echo esc_attr( $tag ); ?>">
			<h3><?php echo esc_html( $help['title'] ); ?></h3>
			<p><?php echo esc_html( $help['use'] ); ?></p>
			<?php foreach ( $help['examples'] as $example ) : ?>
				<p class="nfo-sc-example"><?php nfo_sermons_help_copy( $example ); ?></p>
			<?php endforeach; ?>
			<table class="widefat striped nfo-sc-options">
				<thead><tr>
					<th scope="col" class="nfo-sc-name"><?php esc_html_e( 'Option', 'nfo-sermons' ); ?></th>
					<th scope="col"><?php esc_html_e( 'What it does', 'nfo-sermons' ); ?></th>
					<th scope="col" class="nfo-sc-values"><?php esc_html_e( 'Values', 'nfo-sermons' ); ?></th>
					<th scope="col" class="nfo-sc-default"><?php esc_html_e( 'Default', 'nfo-sermons' ); ?></th>
				</tr></thead>
				<?php foreach ( $help['groups'] as $group => $options ) : ?>
					<tbody>
					<?php if ( '' !== $group ) : ?>
						<tr><th scope="rowgroup" colspan="4" class="nfo-sc-group"><?php echo esc_html( $group ); ?></th></tr>
					<?php endif; ?>
					<?php foreach ( $options as $option => $def ) : ?>
						<tr>
							<th scope="row"><code><?php echo esc_html( $option ); ?></code></th>
							<td><?php echo esc_html( $def[0] ); ?></td>
							<td><?php echo esc_html( $def[1] ); ?></td>
							<td><?php echo isset( $def[3] ) ? esc_html( $def[3] ) : '<code>' . esc_html( (string) $def[2] ) . '</code>'; ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				<?php endforeach; ?>
			</table>
		</section>
	<?php endforeach; ?>
	<section class="nfo-sc" id="nfo-sc-classes">
		<h2><?php esc_html_e( 'Helper classes', 'nfo-sermons' ); ?></h2>
		<p><?php esc_html_e( 'These show or hide part of a template by page type. In Elementor, add one to any element under Advanced → CSS Classes, without a dot. They work on sermon pages (the listing, single sermons, series, speakers, churches and so on). On other pages they do nothing, unless the page has one of the shortcodes above.', 'nfo-sermons' ); ?></p>
		<?php nfo_sermons_help_table( __( 'Class', 'nfo-sermons' ), nfo_sermons_class_help() ); ?>
	</section>
	<section class="nfo-sc" id="nfo-sc-queries">
		<h2><?php esc_html_e( 'Elementor query IDs', 'nfo-sermons' ); ?></h2>
		<p><?php esc_html_e( 'With Elementor Pro, enter one of these in a Loop Grid or Posts widget under Query → Query ID. On the page of a church, series, speaker, book, service or topic, both show only that page\'s sermons.', 'nfo-sermons' ); ?></p>
		<?php nfo_sermons_help_table( __( 'Query ID', 'nfo-sermons' ), nfo_sermons_query_help() ); ?>
	</section>
	<style>
	.nfo-sc-index li{display:inline-block;margin:0 16px 4px 0}
	.nfo-sc{max-width:1100px;margin:32px 0;scroll-margin-top:48px}
	.nfo-sc-example code{display:inline-block;padding:4px 8px;overflow-wrap:anywhere;white-space:pre-wrap}
	.nfo-sc-options{table-layout:fixed}
	.nfo-sc-options td,.nfo-sc-options th{overflow-wrap:break-word}
	.nfo-sc-options code{white-space:pre-wrap}
	.nfo-sc-options tbody th{font-weight:400}
	.nfo-sc-options tbody .nfo-sc-group{font-weight:600}
	.nfo-sc-name{width:17%}.nfo-sc-values{width:25%}.nfo-sc-default{width:20%}.nfo-sc-code{width:32%}
	@media (max-width:782px){
		.nfo-sc-options,.nfo-sc-options tbody,.nfo-sc-options tr,.nfo-sc-options td,.nfo-sc-options th{display:block;width:auto}
		.nfo-sc-options thead{display:none}
		.nfo-sc-options tbody td,.nfo-sc-options tbody th{padding:4px 10px}
		.nfo-sc-options td:nth-child(3)::before{content:"<?php echo esc_attr__( 'Values', 'nfo-sermons' ); ?>: "}
		.nfo-sc-options td:nth-child(4)::before{content:"<?php echo esc_attr__( 'Default', 'nfo-sermons' ); ?>: "}
	}
	</style>
	<script>
	jQuery( function ( $ ) {
		var copied = <?php echo wp_json_encode( __( 'Copied', 'nfo-sermons' ) ); ?>;
		$( '.nfo-sc-copy' ).each( function () {
			var button = $( this ), label = button.text(), code = button.prev( 'code' )[0];
			button.on( 'click', function () {
				function done() {
					button.text( copied );
					setTimeout( function () { button.text( label ); }, 1500 );
				}
				// No clipboard access (e.g. a site without https): select it, ready for Ctrl/Cmd+C.
				function select() {
					window.getSelection().selectAllChildren( code );
				}
				if ( navigator.clipboard ) {
					navigator.clipboard.writeText( code.textContent ).then( done, select );
				} else {
					select();
				}
			} );
		} );
		// Jump links scroll without changing the address, which holds the open tab.
		$( '.nfo-sc-index a' ).on( 'click', function ( e ) {
			e.preventDefault();
			document.querySelector( this.getAttribute( 'href' ) ).scrollIntoView();
		} );
	} );
	</script>
	<?php
}
