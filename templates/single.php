<?php
/**
 * A single sermon.
 *
 * To change it for one site, copy this file to
 * wp-content/themes/<your-child-theme>/nfo-sermons/single.php.
 * An Elementor Pro Theme Builder single template replaces it entirely.
 *
 * Markup (class names are the styling hooks):
 *   main.nfo-single > article.nfo-sermon
 *     header.nfo-single-header
 *       p.nfo-card-date, h1.nfo-single-title, div.nfo-card-meta,
 *       p.nfo-card-series, p.nfo-single-passages
 *     div.nfo-single-video     (when there is a video URL)
 *     div.nfo-sermon-audio     (the player)
 *     ul.nfo-downloads         (every file it has)
 *     div.nfo-single-description
 *     div.nfo-transcript       (when it has one: folded, "Read the transcript")
 *     p.nfo-single-topics
 *     p.nfo-single-back > a    (back to the listing)
 */

defined( 'ABSPATH' ) || exit;

get_header();

while ( have_posts() ) :
	the_post();
	$nfo_id    = get_the_ID();
	$nfo_title = nfo_sermons_plain( get_the_title() );

	// Passages, unless the title already is the passage (it often is).
	$nfo_passages = array();
	foreach ( array( 'nfo_sermon_passage', 'nfo_sermon_passage_alt' ) as $nfo_key ) {
		$nfo_value = trim( (string) get_post_meta( $nfo_id, $nfo_key, true ) );
		if ( '' !== $nfo_value && 0 !== strcasecmp( $nfo_value, $nfo_title ) ) {
			$nfo_passages[] = $nfo_value;
		}
	}

	$nfo_video = trim( (string) get_post_meta( $nfo_id, 'nfo_sermon_videourl', true ) );
	$nfo_embed = '' !== $nfo_video ? wp_oembed_get( $nfo_video ) : false;
	$nfo_topics = nfo_sermons_term_links( $nfo_id, 'nfo_tags' );
	?>
	<main id="content" class="site-main nfo-single">
		<article <?php post_class( 'nfo-sermon' ); ?>>
			<header class="nfo-single-header">
				<p class="nfo-card-date"><?php echo esc_html( get_the_date() ); ?></p>
				<h1 class="nfo-single-title"><?php echo esc_html( $nfo_title ); ?></h1>
				<?php
				echo nfo_sermons_meta_line( $nfo_id ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside.
				echo nfo_sermons_series_line( $nfo_id ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside.
				?>
				<?php if ( $nfo_passages ) : ?>
					<p class="nfo-single-passages"><span class="nfo-card-label"><?php esc_html_e( 'Passage:', 'nfo-sermons' ); ?></span> <?php echo esc_html( implode( '; ', $nfo_passages ) ); ?></p>
				<?php endif; ?>
			</header>

			<?php if ( $nfo_embed ) : ?>
				<div class="nfo-single-video"><?php echo $nfo_embed; // phpcs:ignore WordPress.Security.EscapeOutput -- oEmbed HTML from WordPress. ?></div>
			<?php elseif ( '' !== $nfo_video ) : ?>
				<p class="nfo-single-video-link"><a href="<?php echo esc_url( $nfo_video ); ?>"><?php esc_html_e( 'Watch the video', 'nfo-sermons' ); ?></a></p>
			<?php endif; ?>

			<?php
			echo do_shortcode( '[nfo_sermon_audio]' );
			echo do_shortcode( '[nfo_sermon_downloads layout="inline"]' );
			?>

			<?php if ( has_excerpt() ) : ?>
				<div class="nfo-single-description"><?php echo wp_kses_post( wpautop( get_the_excerpt() ) ); ?></div>
			<?php endif; ?>

			<?php echo do_shortcode( '[nfo_sermon_transcript]' ); ?>

			<?php if ( $nfo_topics ) : ?>
				<p class="nfo-single-topics"><span class="nfo-card-label"><?php esc_html_e( 'Topics:', 'nfo-sermons' ); ?></span> <?php echo implode( ', ', $nfo_topics ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?></p>
			<?php endif; ?>

			<p class="nfo-single-back"><a href="<?php echo esc_url( get_post_type_archive_link( NFO_SERMON_POST_TYPE ) ); ?>">&larr; <?php echo esc_html( sprintf( /* translators: %s: listing title, e.g. Talks */ __( 'All %s', 'nfo-sermons' ), strtolower( nfo_sermons_listing_title() ) ) ); ?></a></p>
		</article>
	</main>
	<?php
endwhile;

get_footer();
