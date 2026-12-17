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
					'page_title'  => __( 'Page title (listing title on the main page)', 'nfo-sermons' ),
					'page_type'   => __( 'Page type (Speaker, Series, Bible Book…)', 'nfo-sermons' ),
					'description' => __( 'Description / bio', 'nfo-sermons' ),
					'latest'      => __( 'Latest sermon date', 'nfo-sermons' ),
					'count'       => __( 'Number of sermons', 'nfo-sermons' ),
					'role'        => __( 'Speaker role', 'nfo-sermons' ),
					'churches'    => __( 'Series churches', 'nfo-sermons' ),
					'books'       => __( 'Series Bible books', 'nfo-sermons' ),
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
		$this->add_control(
			'books_link',
			array(
				'label'        => __( 'Link to each book', 'nfo-sermons' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'condition'    => array( 'field' => 'books' ),
			)
		);
		$this->add_control(
			'books_separator',
			array(
				'label'     => __( 'Separator', 'nfo-sermons' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => ', ',
				'condition' => array( 'field' => 'books' ),
			)
		);
	}

	public function render() {
		$term = nfo_sermons_el_current_term();
		// Default even if Elementor didn't store it (it may not for an
		// untouched dropdown): an empty field gave blank output.
		$field = (string) $this->get_settings( 'field' ) ?: 'name';
		// ?nfo_debug=1, admins only: what the tag sees, as an HTML comment.
		if ( isset( $_GET['nfo_debug'] ) && current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			printf( '<!-- nfo-term-field: field=%s stored=%s term=%s queried=%s -->', esc_html( $field ), esc_html( var_export( $this->get_settings( 'field' ), true ) ), esc_html( $term ? $term->taxonomy . ':' . $term->slug : 'none' ), esc_html( is_object( get_queried_object() ) ? get_class( get_queried_object() ) : 'none' ) );
		}
		// Page title / page type: about the page itself, so they work on the
		// main listing too (no term there). Elementor's Archive Title says
		// "Archives" there; these don't.
		if ( 'page_title' === $field || 'page_type' === $field ) {
			$page = nfo_sermons_filter_context()['term'];
			if ( 'page_title' === $field ) {
				$value = $page ? $page->name : nfo_sermons_listing_title();
			} else {
				$defs  = nfo_sermons_taxonomy_definitions();
				$value = $page ? ( $defs[ $page->taxonomy ][1] ?? '' ) : '';
			}
			echo nfo_sermons_el_text( $value ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in helper.
			return;
		}
		if ( ! $term ) {
			return;
		}
		switch ( $field ) {
			case 'name':
				$value = $term->name;
				break;
			case 'description':
				$value = $term->description;
				break;
			case 'latest':
				$value = nfo_sermons_el_date( get_term_meta( $term->term_id, 'latest_sermon_date', true ), ( (string) $this->get_settings( 'date_format' ) ?: 'j F Y' ) );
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
			case 'books':
				// Set by hand on the series screen; nothing when empty.
				$separator = $this->get_settings( 'books_separator' );
				echo nfo_sermons_series_books_html( $term->term_id, 'yes' === $this->get_settings( 'books_link' ), null === $separator ? ', ' : (string) $separator ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in helper.
				return;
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

		if ( 'description' === $field ) {
			echo wp_kses_post( wpautop( $value ) );
			return;
		}
		echo nfo_sermons_el_text( $value ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in helper.
	}
}
