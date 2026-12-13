<?php
/**
 * Sermon listing: the main listing and church, series, speaker, book,
 * service and topic pages.
 *
 * To change it for one site, copy this file to
 * wp-content/themes/<your-child-theme>/nfo-sermons/archive.php
 * (and parts/sermon-card.php to nfo-sermons/parts/ for the cards).
 * An Elementor Pro Theme Builder archive template replaces it entirely.
 *
 * Markup (class names are the styling hooks):
 *   main.nfo-archive
 *     header.nfo-archive-header > h1.nfo-archive-title + p.nfo-archive-subtitle
 *     div.nfo-archive-description (term description, when there is one)
 *     div.nfo-archive-layout
 *       aside.nfo-archive-sidebar  (the filter)
 *       div.nfo-archive-main
 *         section.nfo-featured > p.nfo-featured-heading + article.nfo-card
 *         div.nfo-list > article.nfo-card …
 *         nav.nfo-pagination
 */

defined( 'ABSPATH' ) || exit;

$nfo_heading  = nfo_sermons_archive_heading();
$nfo_term     = nfo_sermons_filter_context()['term'];
$nfo_featured = nfo_sermons_template_featured_query();
$nfo_list     = nfo_sermons_template_list_query();
$nfo_featured_heading = trim( (string) nfo_sermons_setting( 'featured_heading' ) );

get_header();
?>
<main id="content" class="site-main nfo-archive">
	<header class="nfo-archive-header">
		<h1 class="nfo-archive-title"><?php echo esc_html( $nfo_heading['title'] ); ?></h1>
		<?php if ( '' !== $nfo_heading['subtitle'] ) : ?>
			<p class="nfo-archive-subtitle"><?php echo esc_html( $nfo_heading['subtitle'] ); ?></p>
		<?php endif; ?>
	</header>

	<?php if ( $nfo_term && '' !== trim( $nfo_term->description ) ) : ?>
		<div class="nfo-archive-description"><?php echo wp_kses_post( wpautop( $nfo_term->description ) ); ?></div>
	<?php endif; ?>

	<div class="nfo-archive-layout">
		<aside class="nfo-archive-sidebar">
			<?php echo do_shortcode( '[nfo_sermon_filter heading="' . esc_attr__( 'Search', 'nfo-sermons' ) . '" toggle="yes" labels="0"]' ); ?>
		</aside>

		<div class="nfo-archive-main">
			<?php if ( $nfo_featured && $nfo_featured->have_posts() ) : ?>
				<section class="nfo-featured">
					<?php if ( '' !== $nfo_featured_heading ) : ?>
						<p class="nfo-featured-heading"><?php echo esc_html( $nfo_featured_heading ); ?></p>
					<?php endif; ?>
					<?php
					while ( $nfo_featured->have_posts() ) {
						$nfo_featured->the_post();
						nfo_sermons_template_part( 'sermon-card', array( 'nfo_heading_tag' => 'h2', 'nfo_page_term' => $nfo_term ) );
					}
					wp_reset_postdata();
					?>
				</section>
			<?php endif; ?>

			<?php if ( $nfo_list->have_posts() ) : ?>
				<div class="nfo-list">
					<?php
					while ( $nfo_list->have_posts() ) {
						$nfo_list->the_post();
						nfo_sermons_template_part( 'sermon-card', array( 'nfo_heading_tag' => 'h2', 'nfo_page_term' => $nfo_term ) );
					}
					wp_reset_postdata();
					?>
				</div>
				<?php echo nfo_sermons_template_pagination( $nfo_list ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from paginate_links. ?>
			<?php elseif ( ! $nfo_featured || ! $nfo_featured->have_posts() ) : ?>
				<p class="nfo-empty">
					<?php
					if ( nfo_sermons_filter_active() ) {
						echo esc_html__( 'Nothing matches that search.', 'nfo-sermons' ) . ' <a href="' . esc_url( nfo_sermons_filter_context()['url'] ) . '">' . esc_html__( 'Show everything', 'nfo-sermons' ) . '</a>';
					} else {
						echo esc_html( get_post_type_object( NFO_SERMON_POST_TYPE )->labels->not_found );
					}
					?>
				</p>
			<?php endif; ?>
		</div>
	</div>
</main>
<?php
get_footer();
