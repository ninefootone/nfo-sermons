<?php
/**
 * Elementor widget: the current sermon's transcript, folded behind
 * "Read the transcript" by default. Shows nothing when there is none.
 */

defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Widget_Base;

class NFO_Sermons_Widget_Transcript extends Widget_Base {

	public function get_name() {
		return 'nfo-transcript';
	}

	public function get_title() {
		return __( 'Sermon transcript', 'nfo-sermons' );
	}

	public function get_icon() {
		return 'eicon-text';
	}

	public function get_categories() {
		return array( 'general' );
	}

	public function get_keywords() {
		return array( 'sermon', 'transcript', 'talk', 'text' );
	}

	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => __( 'Transcript', 'nfo-sermons' ) ) );
		$this->add_control( 'heading', array( 'label' => __( 'Heading', 'nfo-sermons' ), 'type' => Controls_Manager::TEXT, 'default' => '' ) );
		$this->add_control(
			'collapsed',
			array(
				'label'        => __( 'Folded', 'nfo-sermons' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);
		$this->add_control(
			'summary',
			array(
				'label'     => __( 'Fold label', 'nfo-sermons' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => __( 'Read the transcript', 'nfo-sermons' ),
				'condition' => array( 'collapsed' => 'yes' ),
			)
		);
		$this->add_control(
			'download',
			array(
				'label'        => __( 'Download link', 'nfo-sermons' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);
		$this->end_controls_section();

		$this->start_controls_section( 'style_text', array( 'label' => __( 'Text', 'nfo-sermons' ), 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'text_colour', array( 'label' => __( 'Colour', 'nfo-sermons' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .nfo-transcript-text' => 'color: {{VALUE}};' ) ) );
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'text_typography', 'selector' => '{{WRAPPER}} .nfo-transcript-text' ) );
		$this->end_controls_section();

		$this->start_controls_section( 'style_heading', array( 'label' => __( 'Heading and fold label', 'nfo-sermons' ), 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'heading_colour', array( 'label' => __( 'Colour', 'nfo-sermons' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .nfo-transcript-heading, {{WRAPPER}} .nfo-transcript-summary' => 'color: {{VALUE}};' ) ) );
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'heading_typography', 'selector' => '{{WRAPPER}} .nfo-transcript-heading, {{WRAPPER}} .nfo-transcript-summary' ) );
		$this->end_controls_section();

		$this->start_controls_section( 'style_arrow', array( 'label' => __( 'Arrow', 'nfo-sermons' ), 'tab' => Controls_Manager::TAB_STYLE, 'condition' => array( 'collapsed' => 'yes' ) ) );
		$this->add_control(
			'hide_arrow',
			array(
				'label'        => __( 'Hide arrow', 'nfo-sermons' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'selectors'    => array( '{{WRAPPER}} .nfo-transcript-summary::before' => 'display: none;' ),
			)
		);
		$this->add_control(
			'arrow_position',
			array(
				'label'     => __( 'Position', 'nfo-sermons' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'0' => array( 'title' => __( 'Before', 'nfo-sermons' ), 'icon' => 'eicon-h-align-left' ),
					'1' => array( 'title' => __( 'After', 'nfo-sermons' ), 'icon' => 'eicon-h-align-right' ),
				),
				'default'   => '0',
				'selectors' => array( '{{WRAPPER}} .nfo-transcript-summary' => '--nfo-arrow-order: {{VALUE}};' ),
				'condition' => array( 'hide_arrow!' => 'yes' ),
			)
		);
		$this->add_control(
			'arrow_size',
			array(
				'label'      => __( 'Size', 'nfo-sermons' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array( 'px' => array( 'min' => 4, 'max' => 40 ), 'em' => array( 'min' => 0.2, 'max' => 3, 'step' => 0.05 ) ),
				'selectors'  => array( '{{WRAPPER}} .nfo-transcript-summary' => '--nfo-arrow-size: {{SIZE}}{{UNIT}};' ),
				'condition'  => array( 'arrow' => 'yes' ),
			)
		);
		$this->add_control(
			'arrow_colour',
			array(
				'label'     => __( 'Colour', 'nfo-sermons' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .nfo-transcript-summary' => '--nfo-arrow-colour: {{VALUE}};' ),
				'condition' => array( 'hide_arrow!' => 'yes' ),
			)
		);
		$this->end_controls_section();
	}

	protected function render() {
		$post_id = get_the_ID();
		// In the editor (e.g. a single template), preview with the latest sermon that has one.
		if ( ( ! $post_id || NFO_SERMON_POST_TYPE !== get_post_type( $post_id ) ) && ( \Elementor\Plugin::instance()->editor->is_edit_mode() || \Elementor\Plugin::instance()->preview->is_preview_mode() ) ) {
			$latest  = get_posts( array( 'post_type' => NFO_SERMON_POST_TYPE, 'posts_per_page' => 1, 'fields' => 'ids', 'meta_key' => 'nfo_sermon_transcript_id', 'meta_compare' => '!=', 'meta_value' => '' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
			$post_id = $latest ? (int) $latest[0] : 0;
		}
		if ( ! $post_id || NFO_SERMON_POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}
		if ( function_exists( 'nfo_sermons_enqueue_front' ) ) {
			nfo_sermons_enqueue_front();
		}
		$collapsed = $this->get_settings( 'collapsed' );
		echo nfo_sermons_transcript_html( // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the helper.
			$post_id,
			array(
				'heading'   => (string) $this->get_settings( 'heading' ),
				// Untouched switcher: Elementor may not store the default "yes".
				'collapsed' => null === $collapsed || 'yes' === $collapsed,
				'summary'   => (string) $this->get_settings( 'summary' ) ?: __( 'Read the transcript', 'nfo-sermons' ),
				'download'  => 'yes' === $this->get_settings( 'download' ),
			)
		);
	}
}
