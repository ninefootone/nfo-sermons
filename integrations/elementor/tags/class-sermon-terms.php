<?php
/**
 * Text tag: a sermon's speakers, series, churches, etc. as names or links.
 */

defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager;
use Elementor\Core\DynamicTags\Tag;
use Elementor\Modules\DynamicTags\Module;

class NFO_Sermons_Tag_Sermon_Terms extends Tag {

	public function get_name() {
		return 'nfo-sermon-terms';
	}

	public function get_title() {
		return __( 'Sermon speakers, series, churches…', 'nfo-sermons' );
	}

	public function get_group() {
		return 'nfo-sermons';
	}

	public function get_categories() {
		return array( Module::TEXT_CATEGORY );
	}

	protected function register_controls() {
		$this->add_control(
			'taxonomy',
			array(
				'label'   => __( 'Show', 'nfo-sermons' ),
				'type'    => Controls_Manager::SELECT,
				'options' => nfo_sermons_el_taxonomy_options(),
				'default' => 'nfo_speaker',
			)
		);
		$this->add_control(
			'which',
			array(
				'label'   => __( 'Which', 'nfo-sermons' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'all'   => __( 'All', 'nfo-sermons' ),
					'first' => __( 'First only (main speaker)', 'nfo-sermons' ),
				),
				'default' => 'all',
			)
		);
		$this->add_control(
			'separator',
			array(
				'label'     => __( 'Separator', 'nfo-sermons' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => ', ',
				'condition' => array( 'which' => 'all' ),
			)
		);
		$this->add_control(
			'link',
			array(
				'label'        => __( 'Link to their pages', 'nfo-sermons' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);
	}

	public function render() {
		$post_id = get_the_ID();
		if ( ! $post_id ) {
			return;
		}
		$terms = nfo_sermons_el_terms( $post_id, ( (string) $this->get_settings( 'taxonomy' ) ?: 'nfo_speaker' ) );
		if ( 'first' === $this->get_settings( 'which' ) ) {
			$terms = array_slice( $terms, 0, 1 );
		}

		$parts = array();
		foreach ( $terms as $term ) {
			$name = nfo_sermons_el_text( $term->name );
			if ( 'yes' === $this->get_settings( 'link' ) ) {
				$url = get_term_link( $term );
				if ( ! is_wp_error( $url ) ) {
					$name = '<a href="' . esc_url( $url ) . '">' . $name . '</a>';
				}
			}
			$parts[] = $name;
		}

		echo implode( esc_html( (string) ( $this->get_settings( 'separator' ) ?? ', ' ) ), $parts ); // phpcs:ignore WordPress.Security.EscapeOutput -- parts escaped above.
	}
}
