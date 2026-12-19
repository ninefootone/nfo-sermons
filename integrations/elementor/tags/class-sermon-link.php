<?php
/**
 * URL tag: audio, download and video links, and links to a sermon's
 * series/speaker/church pages. Returns URLs, never attachment IDs.
 */

defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager;
use Elementor\Core\DynamicTags\Data_Tag;
use Elementor\Modules\DynamicTags\Module;

class NFO_Sermons_Tag_Sermon_Link extends Data_Tag {

	public function get_name() {
		return 'nfo-sermon-link';
	}

	public function get_title() {
		return __( 'Sermon link', 'nfo-sermons' );
	}

	public function get_group() {
		return 'nfo-sermons';
	}

	public function get_categories() {
		return array( Module::URL_CATEGORY );
	}

	protected function register_controls() {
		$options = nfo_sermons_el_slot_options();
		$options['video'] = __( 'Video', 'nfo-sermons' );
		$options['permalink_video'] = __( 'Talk page, video section (#video)', 'nfo-sermons' );
		foreach ( nfo_sermons_el_taxonomy_options() as $tax => $label ) {
			/* translators: %s: taxonomy name, e.g. Series */
			$options[ "term_$tax" ] = sprintf( __( '%s page (first)', 'nfo-sermons' ), $label );
		}

		$options['current_term'] = __( 'This series / speaker page (archive or series list)', 'nfo-sermons' );

		$this->add_control(
			'source',
			array(
				'label'   => __( 'Link to', 'nfo-sermons' ),
				'type'    => Controls_Manager::SELECT,
				'options' => $options,
				'default' => 'audio',
			)
		);
	}

	public function get_value( array $options = array() ) {
		$source = ( (string) $this->get_settings( 'source' ) ?: 'audio' );
		if ( 'current_term' === $source ) {
			$term = nfo_sermons_el_current_term();
			$url  = $term ? get_term_link( $term ) : '';
			return ( ! $url || is_wp_error( $url ) ) ? '' : esc_url( $url );
		}
		$post_id = get_the_ID();
		if ( ! $post_id ) {
			return '';
		}
		$source = ( (string) $this->get_settings( 'source' ) ?: 'audio' );

		// The talk's own page, jumping to the element whose CSS ID is "video".
		if ( 'permalink_video' === $source ) {
			$url = get_permalink( $post_id );
			return $url ? esc_url( $url . '#video' ) : '';
		}
		if ( 'video' === $source ) {
			return esc_url( get_post_meta( $post_id, 'nfo_sermon_videourl', true ) );
		}
		if ( 0 === strpos( $source, 'term_' ) ) {
			$terms = nfo_sermons_el_terms( $post_id, substr( $source, 5 ) );
			$url   = $terms ? get_term_link( $terms[0] ) : '';
			return is_wp_error( $url ) ? '' : esc_url( $url );
		}

		if ( function_exists( 'nfo_sermons_download_link' ) && nfo_sermons_download_slot( $source ) ) {
			return esc_url( nfo_sermons_download_link( $post_id, $source ) );
		}
		$keys = nfo_sermons_el_slot_keys( $source );
		return $keys[0] ? esc_url( nfo_sermons_el_file_url( $post_id, $keys[0], $keys[1] ) ) : '';
	}
}
