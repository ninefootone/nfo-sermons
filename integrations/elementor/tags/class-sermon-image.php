<?php
/**
 * Image tag: sermon artwork with series image as fallback, a series image,
 * a speaker photo, or the image of the archive / loop term being shown.
 */

defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager;
use Elementor\Core\DynamicTags\Data_Tag;
use Elementor\Modules\DynamicTags\Module;

class NFO_Sermons_Tag_Sermon_Image extends Data_Tag {

	public function get_name() {
		return 'nfo-sermon-image';
	}

	public function get_title() {
		return __( 'Sermon image', 'nfo-sermons' );
	}

	public function get_group() {
		return 'nfo-sermons';
	}

	public function get_categories() {
		return array( Module::IMAGE_CATEGORY );
	}

	protected function register_controls() {
		$this->add_control(
			'source',
			array(
				'label'   => __( 'Image', 'nfo-sermons' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'artwork'       => __( 'Sermon artwork, else series image', 'nfo-sermons' ),
					'series'        => __( 'Series image', 'nfo-sermons' ),
					'series_plain'  => __( 'Series background (no text)', 'nfo-sermons' ),
					'speaker'       => __( 'Main speaker photo', 'nfo-sermons' ),
					'current_term'  => __( 'This series / speaker (archive or term loop)', 'nfo-sermons' ),
					'current_term_plain' => __( 'This series: background (no text)', 'nfo-sermons' ),
				),
				'default' => 'artwork',
			)
		);
		$this->add_control(
			'fallback',
			array(
				'label' => __( 'Fallback', 'nfo-sermons' ),
				'type'  => Controls_Manager::MEDIA,
			)
		);
	}

	private function term_image( $term, $plain = false ) {
		if ( ! $term instanceof WP_Term ) {
			return 0;
		}
		if ( $plain ) {
			// No fallback to the titled graphic: as a background it would
			// show the title twice. Use the tag's Fallback instead.
			return 'series' === $term->taxonomy ? (int) get_term_meta( $term->term_id, 'nfo_series_image_plain', true ) : 0;
		}
		$key = 'nfo_speaker' === $term->taxonomy ? 'nfo_speaker_photo' : 'nfo_series_image';
		return (int) get_term_meta( $term->term_id, $key, true );
	}

	public function get_value( array $options = array() ) {
		$post_id = get_the_ID();
		$source  = ( (string) $this->get_settings( 'source' ) ?: 'artwork' );
		$id      = 0;

		if ( 'current_term' === $source || 'current_term_plain' === $source ) {
			$id = $this->term_image( nfo_sermons_el_current_term(), 'current_term_plain' === $source );
		} elseif ( $post_id ) {
			if ( 'artwork' === $source ) {
				$id = (int) get_post_thumbnail_id( $post_id );
			}
			if ( ! $id && in_array( $source, array( 'artwork', 'series' ), true ) ) {
				$series = nfo_sermons_el_terms( $post_id, 'series' );
				$id     = $series ? $this->term_image( $series[0] ) : 0;
			}
			if ( 'series_plain' === $source ) {
				$series = nfo_sermons_el_terms( $post_id, 'series' );
				$id     = $series ? $this->term_image( $series[0], true ) : 0;
			}
			if ( 'speaker' === $source ) {
				$speakers = nfo_sermons_el_terms( $post_id, 'nfo_speaker' );
				$id       = $speakers ? $this->term_image( $speakers[0] ) : 0;
			}
		}

		if ( $id ) {
			$url = wp_get_attachment_image_url( $id, 'full' );
			if ( $url ) {
				return array( 'id' => $id, 'url' => $url );
			}
		}

		$fallback = $this->get_settings( 'fallback' );
		return ! empty( $fallback['url'] ) ? $fallback : array( 'id' => '', 'url' => '' );
	}
}
