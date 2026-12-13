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
 *       div.nfo-card-meta > span.nfo-pill.nfo-card-church + span.nfo-card-speaker + span.nfo-card-service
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

$nfo_churches = '1' === nfo_sermons_setting( 'multi_church' ) && ! ( $nfo_page && 'nfo_church' === $nfo_page->taxonomy ) ? nfo_sermons_term_names( $nfo_id, 'nfo_church' ) : array();
$nfo_speakers = nfo_sermons_term_names( $nfo_id, 'nfo_speaker' );
$nfo_services = '1' === nfo_sermons_setting( 'service_enabled' ) ? nfo_sermons_term_names( $nfo_id, 'nfo_service' ) : array();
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
		<?php if ( $nfo_churches || $nfo_speakers || $nfo_services ) : ?>
			<div class="nfo-card-meta">
				<?php foreach ( $nfo_churches as $nfo_name ) : ?>
					<span class="nfo-pill nfo-card-church"><?php echo esc_html( $nfo_name ); ?></span>
				<?php endforeach; ?>
				<?php if ( $nfo_speakers ) : ?>
					<span class="nfo-card-speaker"><?php echo esc_html( implode( ', ', $nfo_speakers ) ); ?></span>
				<?php endif; ?>
				<?php if ( $nfo_services ) : ?>
					<span class="nfo-card-service"><?php echo esc_html( implode( ', ', $nfo_services ) ); ?></span>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</div>
	<?php
	echo do_shortcode( '[nfo_sermon_audio]' );
	echo do_shortcode( '[nfo_sermon_downloads layout="inline"]' );
	?>
</article>
