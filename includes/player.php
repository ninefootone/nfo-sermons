<?php
/**
 * The plugin's own audio player: play/pause, a seek bar, time and a speed
 * menu. No volume (phones and computers have their own).
 *
 * Every colour, size and the button shape are CSS variables on .nfo-player,
 * so they can be set from the shortcode, the Elementor widget's Style tab
 * or plain CSS:
 *
 *   --nfo-player-button-bg      play button background   (accent colour)
 *   --nfo-player-button-color   play button icon         (#fff)
 *   --nfo-player-button-hover   play button hover bg     (button bg)
 *   --nfo-player-button-size    play button size         (48px)
 *   --nfo-player-radius         play button shape        (50% = circle)
 *   --nfo-player-speed-radius   speed button shape       (99px = pill)
 *   --nfo-player-track          seek bar background      (light grey)
 *   --nfo-player-progress       seek bar played part     (accent colour)
 *   --nfo-player-handle         seek handle fill         (#fff)
 *   --nfo-player-handle-border  seek handle edge         (progress colour)
 *   --nfo-player-bar-height     seek bar thickness       (6px)
 *   --nfo-player-time-color     time text                (inherit)
 *   --nfo-player-speed-bg       speed button background  (transparent)
 *   --nfo-player-speed-color    speed button text        (accent colour)
 *   --nfo-player-menu-bg        speed menu background    (#fff)
 *   --nfo-player-menu-color     speed menu text          (#1e1e1e)
 *   --nfo-player-menu-active    chosen speed background  (accent colour)
 *   --nfo-player-menu-active-color chosen speed text     (#fff)
 *   --nfo-player-bg             whole player background  (transparent)
 *   --nfo-player-border         whole player border      (none)
 *   --nfo-player-padding        whole player padding     (0)
 *   --nfo-player-gap            space between parts      (14px)
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shape keyword → CSS variables for the play and speed buttons.
 *
 * @return array<string,string>
 */
function nfo_sermons_player_shape_vars( $shape ) {
	$shapes = array(
		'circle'  => array( '50%', '99px' ),
		'rounded' => array( '10px', '10px' ),
		'square'  => array( '0', '0' ),
	);
	if ( ! isset( $shapes[ $shape ] ) ) {
		return array();
	}
	return array(
		'--nfo-player-radius'       => $shapes[ $shape ][0],
		'--nfo-player-speed-radius' => $shapes[ $shape ][1],
	);
}

/**
 * Player HTML for one audio URL.
 *
 * @param string $url  Audio file URL.
 * @param array  $opts preload, speed (bool), speeds (float[]), time (elapsed|both|remaining),
 *                     duration (seconds, if known), vars (CSS variable => value), label.
 */
function nfo_sermons_player_html( $url, array $opts = array() ) {
	$opts = array_merge(
		array(
			'preload'  => 'none',
			'speed'    => true,
			'speeds'   => array( 0.75, 1, 1.25, 1.5, 1.75, 2 ),
			'time'     => 'both',
			'duration' => 0,
			'vars'     => array(),
			'label'    => __( 'Audio player', 'nfo-sermons' ),
		),
		$opts
	);
	nfo_sermons_enqueue_player();

	$style = '';
	foreach ( $opts['vars'] as $var => $value ) {
		$value = trim( (string) $value );
		// Colours, lengths and keywords only: nothing that can close the attribute or add rules.
		if ( '' !== $value && preg_match( '/^--nfo-player-[a-z-]+$/', $var ) && preg_match( '/^[#a-zA-Z0-9.,%() -]+$/', $value ) ) {
			$style .= $var . ':' . $value . ';';
		}
	}

	$preload  = in_array( $opts['preload'], array( 'none', 'metadata', 'auto' ), true ) ? $opts['preload'] : 'none';
	$time     = in_array( $opts['time'], array( 'elapsed', 'both', 'remaining' ), true ) ? $opts['time'] : 'both';
	$duration = (int) $opts['duration'];
	$speeds   = array_values( array_filter( array_map( 'floatval', (array) $opts['speeds'] ), static fn( $s ) => $s > 0 && $s <= 4 ) );
	if ( ! in_array( 1.0, $speeds, true ) ) {
		$speeds[] = 1.0;
		sort( $speeds );
	}

	$html  = '<div class="nfo-player" role="group" aria-label="' . esc_attr( $opts['label'] ) . '" data-time="' . esc_attr( $time ) . '" data-duration="' . esc_attr( (string) $duration ) . '"' . ( $style ? ' style="' . esc_attr( $style ) . '"' : '' ) . '>';
	// Without JavaScript, the browser's own controls show instead.
	$html .= '<audio class="nfo-player-audio" controls preload="' . esc_attr( $preload ) . '" src="' . esc_url( $url ) . '"></audio>';
	$html .= '<button type="button" class="nfo-player-play" aria-label="' . esc_attr__( 'Play', 'nfo-sermons' ) . '" data-label-play="' . esc_attr__( 'Play', 'nfo-sermons' ) . '" data-label-pause="' . esc_attr__( 'Pause', 'nfo-sermons' ) . '">'
		. '<svg class="nfo-player-icon-play" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M8 5.5v13a1 1 0 0 0 1.5.86l10.5-6.5a1 1 0 0 0 0-1.72L9.5 4.64A1 1 0 0 0 8 5.5z"/></svg>'
		. '<svg class="nfo-player-icon-pause" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="6" y="5" width="4" height="14" rx="1"/><rect x="14" y="5" width="4" height="14" rx="1"/></svg>'
		. '</button>';
	$html .= '<input type="range" class="nfo-player-seek" min="0" max="1000" step="1" value="0" aria-label="' . esc_attr__( 'Seek', 'nfo-sermons' ) . '">';
	$html .= '<span class="nfo-player-time" aria-live="off">' . esc_html( nfo_sermons_player_time_text( $time, $duration ) ) . '</span>';

	if ( $opts['speed'] && count( $speeds ) > 1 ) {
		$menu_id = wp_unique_id( 'nfo-player-speeds-' );
		$html   .= '<div class="nfo-player-speed">';
		$html   .= '<button type="button" class="nfo-player-speed-button" aria-haspopup="true" aria-expanded="false" aria-controls="' . esc_attr( $menu_id ) . '" aria-label="' . esc_attr__( 'Playback speed', 'nfo-sermons' ) . '">1×</button>';
		$html   .= '<ul class="nfo-player-speed-menu" id="' . esc_attr( $menu_id ) . '" role="menu" hidden>';
		foreach ( $speeds as $speed ) {
			$label = 1.0 === $speed ? __( 'Normal', 'nfo-sermons' ) : rtrim( rtrim( number_format( $speed, 2, '.', '' ), '0' ), '.' ) . '×';
			$html .= '<li role="none"><button type="button" role="menuitemradio" aria-checked="' . ( 1.0 === $speed ? 'true' : 'false' ) . '" data-speed="' . esc_attr( (string) $speed ) . '">' . esc_html( $label ) . '</button></li>';
		}
		$html .= '</ul></div>';
	}

	return $html . '</div>';
}

/**
 * The time text before playing: the length if known.
 */
function nfo_sermons_player_time_text( $mode, $duration ) {
	$length = $duration > 0 ? nfo_sermons_player_clock( $duration ) : '';
	if ( 'both' === $mode ) {
		return '' !== $length ? '0:00 / ' . $length : '0:00';
	}
	if ( 'remaining' === $mode && '' !== $length ) {
		return '-' . $length;
	}
	return '0:00';
}

function nfo_sermons_player_clock( $seconds ) {
	$seconds = max( 0, (int) $seconds );
	$h       = intdiv( $seconds, 3600 );
	$m       = intdiv( $seconds % 3600, 60 );
	$s       = $seconds % 60;
	return $h ? sprintf( '%d:%02d:%02d', $h, $m, $s ) : sprintf( '%d:%02d', $m, $s );
}

function nfo_sermons_enqueue_player() {
	nfo_sermons_enqueue_front();
	wp_enqueue_style( 'nfo-sermons-player', plugins_url( 'assets/player.css', NFO_SERMONS_FILE ), array(), NFO_SERMONS_VERSION );
	wp_enqueue_script( 'nfo-sermons-player', plugins_url( 'assets/player.js', NFO_SERMONS_FILE ), array(), NFO_SERMONS_VERSION, true );
}
