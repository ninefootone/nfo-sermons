/* NFO Sermons audio player. Event delegation, so players added later
   (Elementor editor, Ajax pagination) work without setup. */
( function () {
	'use strict';

	var SPEED_KEY = 'nfoPlayerSpeed';

	function clock( s ) {
		s = Math.max( 0, Math.floor( s || 0 ) );
		var h = Math.floor( s / 3600 ), m = Math.floor( ( s % 3600 ) / 60 ), sec = s % 60;
		var pad = function ( n ) { return ( n < 10 ? '0' : '' ) + n; };
		return h ? h + ':' + pad( m ) + ':' + pad( sec ) : m + ':' + pad( sec );
	}

	function savedSpeed() {
		try { return parseFloat( window.localStorage.getItem( SPEED_KEY ) ) || 1; } catch ( e ) { return 1; }
	}

	function setup( player ) {
		if ( player.nfoReady ) {
			return player;
		}
		player.nfoReady = true;
		var audio = player.querySelector( 'audio' );
		var play = player.querySelector( '.nfo-player-play' );
		var seek = player.querySelector( '.nfo-player-seek' );
		var time = player.querySelector( '.nfo-player-time' );
		var mode = player.dataset.time || 'both';
		var seeking = false;

		function length() {
			return isFinite( audio.duration ) && audio.duration > 0 ? audio.duration : parseFloat( player.dataset.duration ) || 0;
		}
		function paint() {
			var total = length();
			var pos = total ? audio.currentTime / total : 0;
			if ( ! seeking ) {
				seek.value = Math.round( pos * 1000 );
			}
			player.style.setProperty( '--nfo-player-pos', ( seek.value / 10 ) + '%' );
			if ( mode === 'remaining' && total ) {
				time.textContent = '-' + clock( total - audio.currentTime );
			} else if ( mode === 'both' && total ) {
				time.textContent = clock( audio.currentTime ) + ' / ' + clock( total );
			} else {
				time.textContent = clock( audio.currentTime );
			}
		}
		function state() {
			var playing = ! audio.paused;
			player.classList.toggle( 'is-playing', playing );
			play.setAttribute( 'aria-label', playing ? play.dataset.labelPause : play.dataset.labelPlay );
		}

		audio.addEventListener( 'timeupdate', paint );
		audio.addEventListener( 'loadedmetadata', paint );
		audio.addEventListener( 'durationchange', paint );
		audio.addEventListener( 'play', function () {
			// One player at a time.
			document.querySelectorAll( '.nfo-player audio' ).forEach( function ( other ) {
				if ( other !== audio && ! other.paused ) {
					other.pause();
				}
			} );
			state();
		} );
		audio.addEventListener( 'pause', state );
		audio.addEventListener( 'ended', state );
		audio.addEventListener( 'ratechange', function () {
			speedUi( player, audio.playbackRate );
		} );

		seek.addEventListener( 'input', function () {
			seeking = true;
			player.style.setProperty( '--nfo-player-pos', ( seek.value / 10 ) + '%' );
			var total = length();
			if ( total ) {
				time.textContent = clock( total * seek.value / 1000 ) + ( mode === 'both' ? ' / ' + clock( total ) : '' );
			}
		} );
		seek.addEventListener( 'change', function () {
			seeking = false;
			var total = length();
			if ( total ) {
				if ( audio.preload === 'none' && audio.readyState === 0 ) {
					audio.preload = 'metadata';
				}
				audio.currentTime = total * seek.value / 1000;
			}
			paint();
		} );

		var rate = savedSpeed();
		audio.playbackRate = rate;
		audio.defaultPlaybackRate = rate;
		speedUi( player, rate );
		return player;
	}

	function speedUi( player, rate ) {
		var button = player.querySelector( '.nfo-player-speed-button' );
		if ( ! button ) {
			return;
		}
		button.textContent = ( Math.round( rate * 100 ) / 100 ) + '×';
		player.querySelectorAll( '[data-speed]' ).forEach( function ( item ) {
			item.setAttribute( 'aria-checked', parseFloat( item.dataset.speed ) === rate ? 'true' : 'false' );
		} );
	}

	function closeMenus( except ) {
		document.querySelectorAll( '.nfo-player-speed-menu:not([hidden])' ).forEach( function ( menu ) {
			if ( menu !== except ) {
				menu.hidden = true;
				var b = menu.parentNode.querySelector( '.nfo-player-speed-button' );
				if ( b ) {
					b.setAttribute( 'aria-expanded', 'false' );
				}
			}
		} );
	}

	function init() {
		document.querySelectorAll( '.nfo-player' ).forEach( function ( player ) {
			player.classList.add( 'nfo-player-js' ); // Swap the browser controls for ours.
			setup( player );
		} );
	}

	document.addEventListener( 'click', function ( e ) {
		var player = e.target.closest( '.nfo-player' );
		if ( ! player ) {
			closeMenus();
			return;
		}
		setup( player );
		var audio = player.querySelector( 'audio' );

		if ( e.target.closest( '.nfo-player-play' ) ) {
			if ( audio.paused ) {
				audio.play();
			} else {
				audio.pause();
			}
			return;
		}
		var toggle = e.target.closest( '.nfo-player-speed-button' );
		if ( toggle ) {
			var menu = player.querySelector( '.nfo-player-speed-menu' );
			closeMenus( menu );
			menu.hidden = ! menu.hidden;
			toggle.setAttribute( 'aria-expanded', menu.hidden ? 'false' : 'true' );
			if ( ! menu.hidden ) {
				var checked = menu.querySelector( '[aria-checked="true"]' ) || menu.querySelector( 'button' );
				checked.focus();
			}
			return;
		}
		var item = e.target.closest( '[data-speed]' );
		if ( item ) {
			var rate = parseFloat( item.dataset.speed );
			audio.playbackRate = rate;
			audio.defaultPlaybackRate = rate;
			try { window.localStorage.setItem( SPEED_KEY, String( rate ) ); } catch ( err ) {}
			speedUi( player, rate );
			closeMenus();
			player.querySelector( '.nfo-player-speed-button' ).focus();
		}
	} );

	document.addEventListener( 'keydown', function ( e ) {
		if ( e.key === 'Escape' ) {
			var open = document.querySelector( '.nfo-player-speed-menu:not([hidden])' );
			if ( open ) {
				closeMenus();
				open.parentNode.querySelector( '.nfo-player-speed-button' ).focus();
			}
		}
	} );

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
	// Elementor editor and Loop Grid Ajax pages.
	window.addEventListener( 'elementor/frontend/init', function () {
		if ( window.elementorFrontend && elementorFrontend.hooks ) {
			elementorFrontend.hooks.addAction( 'frontend/element_ready/global', init );
		}
	} );
} )();
