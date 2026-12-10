<?php
/**
 * Text tag for series/speaker/church/service archive templates and term
 * Loop Grids: the current term's fields.
 */

defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager;
use Elementor\Core\DynamicTags\Tag;
use Elementor\Modules\DynamicTags\Module;

class NFO_Sermons_Tag_Term_Field extends Tag {

	public function get_name() {
		return 'nfo-term-field';
	}

	public function get_title() {
		return __( 'Series / speaker / church field', 'nfo-sermons' );
	}

	public function get_group() {
		return 'nfo-sermons';
	}

	public function get_categories() {
		return array( Module::TEXT_CATEGORY );
	}

	protected function register_controls() {
		$this->add_control(
			'field',
			array(
				'label'   => __( 'Field', 'nfo-sermons' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'name'        => __( 'Name', 'nfo-sermons' ),
					'description' => __( 'Description / bio', 'nfo-sermons' ),
					'latest'      => __( 'Latest sermon date', 'nfo-sermons' ),
					'count'       => __( 'Number of sermons', 'nfo-sermons' ),
					'role'        => __( 'Speaker role', 'nfo-sermons' ),
					'churches'    => __( 'Series churches', 'nfo-sermons' ),
					'time'        => __( 'Service usual time', 'nfo-sermons' ),
				),
				'default' => 'name',
			)
		);
		$this->add_control(
			'date_format',
			array(
				'label'     => __( 'Date format', 'nfo-sermons' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => 'j F Y',
				'condition' => array( 'field' => 'latest' ),
			)
		);
	}

	public function render() {
		$term = nfo_sermons_el_current_term();
		if ( ! $term ) {
			return;
		}

		switch ( $this->get_settings( 'field' ) ) {
			case 'name':
				$value = $term->name;
				break;
			case 'description':
				$value = $term->description;
				break;
			case 'latest':
				$value = nfo_sermons_el_date( get_term_meta( $term->term_id, 'latest_sermon_date', true ), $this->get_settings( 'date_format' ) );
				break;
			case 'count':
				$value = (string) (int) $term->count;
				break;
			case 'role':
				$value = get_term_meta( $term->term_id, 'nfo_speaker_role', true );
				break;
			case 'time':
				$value = get_term_meta( $term->term_id, 'nfo_service_time', true );
				break;
			case 'churches':
				$names = array();
				foreach ( get_term_meta( $term->term_id, 'nfo_church_id' ) as $church_id ) {
					$church = get_term( (int) $church_id, 'nfo_church' );
					if ( $church && ! is_wp_error( $church ) ) {
						$names[] = $church->name;
					}
				}
				$value = implode( ', ', $names );
				break;
			default:
				$value = '';
		}

		if ( 'description' === $this->get_settings( 'field' ) ) {
			echo wp_kses_post( wpautop( $value ) );
			return;
		}
		echo nfo_sermons_el_text( $value ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in helper.
	}
}
