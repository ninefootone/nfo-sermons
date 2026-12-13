<?php
/**
 * One sermon in a list (inside the loop).
 *
 * Variables: $nfo_heading_tag (h2/h3), $nfo_page_term (the page's term or
 * null: its own church pill is left out on a church page).
 *
 * Markup:
 *   article.nfo-card(.has-artwork)
 *     a.nfo-card-artwork > img            (only with sermon artwork)
 *     div.nfo-card-head
 *       p.nfo-card-date
 *       h2/h3.nfo-card-title > a
 *       div.nfo-card-meta > a.nfo-pill.nfo-card-church + span.nfo-card-speaker > a + span.nfo-card-service > a
 *       p.nfo-card-series > span.nfo-card-label + a   (not on a series page)
 *     div.nfo-sermon-audio                (the player, when there is audio)
 *     ul.nfo-downloads                    (only files it has)
 */

defined( 'ABSPATH' ) || exit;

$nfo_id    = get_the_ID();
$nfo_tag   = $nfo_heading_tag ?? 'h2';
$nfo_tag   = in_array( $nfo_tag, array( 'h2', 'h3', 'h4' ), true ) ? $nfo_tag : 'h2';
$nfo_page  = $nfo_page_term ?? null;
$nfo_art   = has_post_thumbnail( $nfo_id );
$nfo_url   = get_permalink( $nfo_id );

?>
<article class="nfo-card<?php echo $nfo_art ? ' has-artwork' : ''; ?>">
	<?php if ( $nfo_art ) : ?>
		<a class="nfo-card-artwork" href="<?php echo esc_url( $nfo_url ); ?>" tabindex="-1" aria-hidden="true">
			<?php echo get_the_post_thumbnail( $nfo_id, 'thumbnail', array( 'alt' => '' ) ); ?>
		</a>
	<?php endif; ?>
	<div class="nfo-card-head">
		<p class="nfo-card-date"><?php echo esc_html( get_the_date( '', $nfo_id ) ); ?></p>
		<<?php echo $nfo_tag; // phpcs:ignore WordPress.Security.EscapeOutput -- whitelisted. ?> class="nfo-card-title"><a href="<?php echo esc_url( $nfo_url ); ?>"><?php echo esc_html( nfo_sermons_plain( get_the_title( $nfo_id ) ) ); ?></a></<?php echo $nfo_tag; // phpcs:ignore WordPress.Security.EscapeOutput ?>>
		<?php
		echo nfo_sermons_meta_line( $nfo_id, $nfo_page ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside.
		echo nfo_sermons_series_line( $nfo_id, $nfo_page ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside.
		?>
	</div>
	<?php
	echo do_shortcode( '[nfo_sermon_audio]' );
	echo do_shortcode( '[nfo_sermon_downloads layout="inline"]' );
	?>
</article>
