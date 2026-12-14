<?php
/**
 * Elementor widget: the plugin's audio player for the current sermon, with
 * every colour, size and the button shape in the Style tab. Works in single
 * templates and Loop Items.
 */

defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Typography;
use Elementor\Widget_Base;

class NFO_Sermons_Widget_Audio_Player extends Widget_Base {

	public function get_name() {
		return 'nfo-audio-player';
	}

	public function get_title() {
		return __( 'Sermon audio player', 'nfo-sermons' );
	}

	public function get_icon() {
		return 'eicon-headphones';
	}

	public function get_categories() {
		return array( 'general' );
	}

	public function get_keywords() {
		return array( 'sermon', 'audio', 'player', 'talk', 'podcast' );
	}

	public function get_style_depends() {
		return array( 'nfo-sermons-player' );
	}

	public function get_script_depends() {
		return array( 'nfo-sermons-player' );
	}

	/** Colour control that sets one CSS variable. */
	private function colour( $id, $label, $var, $selector = '{{WRAPPER}} .nfo-player' ) {
		$this->add_control(
			$id,
			array(
				'label'     => $label,
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $selector => $var . ': {{VALUE}};' ),
			)
		);
	}

	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => __( 'Player', 'nfo-sermons' ) ) );
		$this->add_control(
			'slot',
			array(
				'label'   => __( 'Audio', 'nfo-sermons' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'audio'   => __( 'Main audio', 'nfo-sermons' ),
					'audio_2' => __( 'Audio 2', 'nfo-sermons' ),
					'audio_3' => __( 'Audio 3', 'nfo-sermons' ),
					'audio_4' => __( 'Audio 4', 'nfo-sermons' ),
				),
				'default' => 'audio',
			)
		);
		$this->add_control(
			'time',
			array(
				'label'   => __( 'Time', 'nfo-sermons' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'both'      => __( 'Played / length', 'nfo-sermons' ),
					'elapsed'   => __( 'Played', 'nfo-sermons' ),
					'remaining' => __( 'Time left', 'nfo-sermons' ),
				),
				'default' => 'both',
			)
		);
		$this->add_control(
			'speed',
			array(
				'label'        => __( 'Speed button', 'nfo-sermons' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);
		$this->add_control(
			'speeds',
			array(
				'label'     => __( 'Speeds', 'nfo-sermons' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => '0.75,1,1.25,1.5,1.75,2',
				'condition' => array( 'speed' => 'yes' ),
			)
		);
		$this->add_control(
			'preload',
			array(
				'label'       => __( 'Preload', 'nfo-sermons' ),
				'type'        => Controls_Manager::SELECT,
				'options'     => array(
					'none'     => __( 'Nothing until Play (fastest page)', 'nfo-sermons' ),
					'metadata' => __( 'Length only', 'nfo-sermons' ),
				),
				'default'     => 'none',
			)
		);
		$this->end_controls_section();

		// Style: play button.
		$this->start_controls_section( 'style_button', array( 'label' => __( 'Play button', 'nfo-sermons' ), 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->add_control(
			'shape',
			array(
				'label'     => __( 'Shape', 'nfo-sermons' ),
				'type'      => Controls_Manager::SELECT,
				'options'   => array(
					''        => __( 'Circle', 'nfo-sermons' ),
					'rounded' => __( 'Rounded square', 'nfo-sermons' ),
					'square'  => __( 'Square', 'nfo-sermons' ),
				),
				'default'   => '',
				'selectors_dictionary' => array(
					''        => '--nfo-player-radius: 50%; --nfo-player-speed-radius: 99px;',
					'rounded' => '--nfo-player-radius: 10px; --nfo-player-speed-radius: 10px;',
					'square'  => '--nfo-player-radius: 0; --nfo-player-speed-radius: 0;',
				),
				'selectors' => array( '{{WRAPPER}} .nfo-player' => '{{VALUE}}' ),
			)
		);
		$this->add_responsive_control(
			'button_size',
			array(
				'label'      => __( 'Size', 'nfo-sermons' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 28, 'max' => 96 ) ),
				'selectors'  => array( '{{WRAPPER}} .nfo-player' => '--nfo-player-button-size: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_control(
			'button_radius',
			array(
				'label'      => __( 'Corner radius (overrides shape)', 'nfo-sermons' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 50 ), '%' => array( 'min' => 0, 'max' => 50 ) ),
				'selectors'  => array( '{{WRAPPER}} .nfo-player' => '--nfo-player-radius: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->colour( 'button_bg', __( 'Background', 'nfo-sermons' ), '--nfo-player-button-bg' );
		$this->colour( 'button_color', __( 'Icon', 'nfo-sermons' ), '--nfo-player-button-color' );
		$this->colour( 'button_hover', __( 'Hover background', 'nfo-sermons' ), '--nfo-player-button-hover' );
		$this->end_controls_section();

		// Style: seek bar.
		$this->start_controls_section( 'style_bar', array( 'label' => __( 'Seek bar', 'nfo-sermons' ), 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->colour( 'progress', __( 'Played part', 'nfo-sermons' ), '--nfo-player-progress' );
		$this->colour( 'track', __( 'Track', 'nfo-sermons' ), '--nfo-player-track' );
		$this->colour( 'handle', __( 'Handle', 'nfo-sermons' ), '--nfo-player-handle' );
		$this->colour( 'handle_border', __( 'Handle edge', 'nfo-sermons' ), '--nfo-player-handle-border' );
		$this->add_control(
			'bar_height',
			array(
				'label'      => __( 'Thickness', 'nfo-sermons' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 2, 'max' => 16 ) ),
				'selectors'  => array( '{{WRAPPER}} .nfo-player' => '--nfo-player-bar-height: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->end_controls_section();

		// Style: time.
		$this->start_controls_section( 'style_time', array( 'label' => __( 'Time', 'nfo-sermons' ), 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->colour( 'time_color', __( 'Colour', 'nfo-sermons' ), '--nfo-player-time-color' );
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'time_typography', 'selector' => '{{WRAPPER}} .nfo-player-time' ) );
		$this->end_controls_section();

		// Style: speed.
		$this->start_controls_section( 'style_speed', array( 'label' => __( 'Speed button and menu', 'nfo-sermons' ), 'tab' => Controls_Manager::TAB_STYLE, 'condition' => array( 'speed' => 'yes' ) ) );
		$this->colour( 'speed_color', __( 'Button text and edge', 'nfo-sermons' ), '--nfo-player-speed-color' );
		$this->colour( 'speed_bg', __( 'Button background', 'nfo-sermons' ), '--nfo-player-speed-bg' );
		$this->colour( 'menu_bg', __( 'Menu background', 'nfo-sermons' ), '--nfo-player-menu-bg' );
		$this->colour( 'menu_color', __( 'Menu text', 'nfo-sermons' ), '--nfo-player-menu-color' );
		$this->colour( 'menu_active', __( 'Chosen speed background', 'nfo-sermons' ), '--nfo-player-menu-active' );
		$this->colour( 'menu_active_color', __( 'Chosen speed text', 'nfo-sermons' ), '--nfo-player-menu-active-color' );
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'speed_typography', 'selector' => '{{WRAPPER}} .nfo-player-speed-button, {{WRAPPER}} .nfo-player-speed-menu button' ) );
		$this->end_controls_section();

		// Style: container.
		$this->start_controls_section( 'style_box', array( 'label' => __( 'Container', 'nfo-sermons' ), 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->colour( 'box_bg', __( 'Background', 'nfo-sermons' ), '--nfo-player-bg' );
		$this->add_group_control( Group_Control_Border::get_type(), array( 'name' => 'box_border', 'selector' => '{{WRAPPER}} .nfo-player' ) );
		$this->add_control(
			'box_radius',
			array(
				'label'      => __( 'Border radius', 'nfo-sermons' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array( '{{WRAPPER}} .nfo-player' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'box_padding',
			array(
				'label'      => __( 'Padding', 'nfo-sermons' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .nfo-player' => '--nfo-player-padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'gap',
			array(
				'label'      => __( 'Space between parts', 'nfo-sermons' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'selectors'  => array( '{{WRAPPER}} .nfo-player' => '--nfo-player-gap: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->end_controls_section();
	}

	protected function render() {
		$post_id = get_the_ID();
		// In the editor (e.g. a single template), preview with the latest sermon.
		if ( ( ! $post_id || NFO_SERMON_POST_TYPE !== get_post_type( $post_id ) ) && ( \Elementor\Plugin::instance()->editor->is_edit_mode() || \Elementor\Plugin::instance()->preview->is_preview_mode() ) ) {
			$latest  = get_posts( array( 'post_type' => NFO_SERMON_POST_TYPE, 'posts_per_page' => 1, 'fields' => 'ids', 'meta_key' => 'nfo_sermon_audio_id', 'meta_compare' => '!=', 'meta_value' => '' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
			$post_id = $latest ? (int) $latest[0] : 0;
		}
		if ( ! $post_id || NFO_SERMON_POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}
		$slot = (string) $this->get_settings( 'slot' ) ?: 'audio';
		$url  = nfo_sermons_audio_url( $post_id, $slot );
		if ( '' === $url ) {
			return;
		}
		$speed = $this->get_settings( 'speed' );
		echo nfo_sermons_player_html( // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the helper.
			$url,
			array(
				'preload'  => (string) $this->get_settings( 'preload' ) ?: 'none',
				// Untouched switcher: Elementor may not store the default "yes".
				'speed'    => null === $speed || 'yes' === $speed,
				'speeds'   => array_map( 'trim', explode( ',', (string) $this->get_settings( 'speeds' ) ?: '0.75,1,1.25,1.5,1.75,2' ) ),
				'time'     => (string) $this->get_settings( 'time' ) ?: 'both',
				'duration' => 'audio' === $slot ? (int) get_post_meta( $post_id, 'nfo_sermon_audio_duration', true ) : 0,
			)
		);
	}
}
