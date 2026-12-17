<?php
/**
 * Text tag: one sermon field, ready to display.
 */

defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager;
use Elementor\Core\DynamicTags\Tag;
use Elementor\Modules\DynamicTags\Module;

class NFO_Sermons_Tag_Sermon_Field extends Tag {

	public function get_name() {
		return 'nfo-sermon-field';
	}

	public function get_title() {
		return __( 'Sermon field', 'nfo-sermons' );
	}

	public function get_group() {
		return 'nfo-sermons';
	}

	public function get_categories() {
		return array( Module::TEXT_CATEGORY );
	}

	protected function register_controls() {
		$options = array(
			'date'           => __( 'Date', 'nfo-sermons' ),
			'time'           => __( 'Time', 'nfo-sermons' ),
			'passage'        => __( 'Bible passage', 'nfo-sermons' ),
			'passage_alt'    => __( 'Second passage', 'nfo-sermons' ),
			'passages'       => __( 'Both passages', 'nfo-sermons' ),
			'audio_duration' => __( 'Audio length', 'nfo-sermons' ),
			'transcript'     => __( 'Transcript available (note)', 'nfo-sermons' ),
		);
		foreach ( nfo_sermons_el_slot_options() as $slot => $label ) {
			if ( 'audio' !== $slot ) {
				/* translators: %s: slot name */
				$options[ "label_$slot" ] = sprintf( __( '%s label', 'nfo-sermons' ), $label );
			}
		}

		$this->add_control(
			'field',
			array(
				'label'   => __( 'Field', 'nfo-sermons' ),
				'type'    => Controls_Manager::SELECT,
				'options' => $options,
				'default' => 'date',
			)
		);
		$this->add_control(
			'date_format',
			array(
				'label'       => __( 'Date format', 'nfo-sermons' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => 'l j F Y',
				'description' => __( 'PHP date format. l j F Y = Sunday 6 December 2026; j M Y = 6 Dec 2026.', 'nfo-sermons' ),
				'condition'   => array( 'field' => 'date' ),
			)
		);
		$this->add_control(
			'transcript_text',
			array(
				'label'       => __( 'Text', 'nfo-sermons' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => __( 'Transcript available', 'nfo-sermons' ),
				'description' => __( 'Shown only when the sermon has a transcript, so it also works in display conditions (is not empty).', 'nfo-sermons' ),
				'condition'   => array( 'field' => 'transcript' ),
			)
		);
		$this->add_control(
			'separator',
			array(
				'label'     => __( 'Between passages', 'nfo-sermons' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => '; ',
				'condition' => array( 'field' => 'passages' ),
			)
		);
	}

	public function render() {
		$post_id = get_the_ID();
		if ( ! $post_id || NFO_SERMON_POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}
		$field = (string) $this->get_settings( 'field' ) ?: 'date'; // Default even if Elementor didn't store it.

		switch ( $field ) {
			case 'date':
				$value = nfo_sermons_el_date( get_post_meta( $post_id, 'nfo_sermon_date', true ), ( (string) $this->get_settings( 'date_format' ) ?: 'l j F Y' ) );
				break;
			case 'time':
				$value = get_post_meta( $post_id, 'nfo_sermon_resolved_time', true );
				break;
			case 'passage':
			case 'passage_alt':
				$value = get_post_meta( $post_id, 'nfo_sermon_' . $field, true );
				break;
			case 'passages':
				$value = implode(
					(string) ( $this->get_settings( 'separator' ) ?? '; ' ),
					array_filter( array( get_post_meta( $post_id, 'nfo_sermon_passage', true ), get_post_meta( $post_id, 'nfo_sermon_passage_alt', true ) ), 'strlen' )
				);
				break;
			case 'transcript':
				$value = nfo_sermons_has_transcript( $post_id ) ? ( (string) $this->get_settings( 'transcript_text' ) ?: __( 'Transcript available', 'nfo-sermons' ) ) : '';
				break;
			case 'audio_duration':
				$value = nfo_sermons_el_duration( get_post_meta( $post_id, 'nfo_sermon_audio_duration', true ) );
				break;
			default:
				$value = '';
				if ( preg_match( '/^label_download_(\d)$/', (string) $field, $m ) ) {
					// Only label a download that exists; default label as fallback.
					$keys  = nfo_sermons_el_slot_keys( 'download_' . $m[1] );
					$value = '' !== nfo_sermons_el_file_url( $post_id, $keys[0], $keys[1] ) ? nfo_sermons_download_label( $post_id, (int) $m[1] ) : '';
				} elseif ( preg_match( '/^label_(audio_\d)$/', (string) $field, $m ) ) {
					$keys  = nfo_sermons_el_slot_keys( $m[1] );
					$value = get_post_meta( $post_id, $keys[2], true );
				}
		}

		echo nfo_sermons_el_text( $value ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in helper.
	}
}
