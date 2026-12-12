/* NFO Sermons: front-end filter. Choosing from a dropdown applies it
   straight away; empty choices are left out of the address. Without
   JavaScript the Filter button does the same job. */
( function () {
	'use strict';
	document.querySelectorAll( 'form.nfo-filter' ).forEach( function ( form ) {
		form.classList.add( 'nfo-filter-js' ); // Hides the Filter button (see show_button).
		form.addEventListener( 'submit', function () {
			form.querySelectorAll( 'select, input' ).forEach( function ( field ) {
				if ( field.name && field.value.trim() === '' ) {
					field.disabled = true; // Not sent, so no "?church=&q=" clutter.
				}
			} );
		} );
		form.querySelectorAll( 'select' ).forEach( function ( select ) {
			select.addEventListener( 'change', function () {
				if ( form.requestSubmit ) {
					form.requestSubmit();
				} else {
					form.submit();
				}
			} );
		} );
	} );
	// Coming Back to this page: fields disabled above must work again.
	window.addEventListener( 'pageshow', function () {
		document.querySelectorAll( 'form.nfo-filter [disabled]' ).forEach( function ( field ) {
			field.disabled = false;
		} );
	} );
} )();

/* Heading as an open/close button on smaller screens. */
( function () {
	'use strict';
	document.querySelectorAll( '.nfo-filter-wrap[data-below]' ).forEach( function ( wrap ) {
		var button = wrap.querySelector( '.nfo-filter-toggle' );
		if ( ! button || ! window.matchMedia ) {
			return;
		}
		var small = window.matchMedia( '(max-width: ' + ( parseInt( wrap.dataset.below, 10 ) - 1 ) + 'px)' );
		function update() {
			// On larger screens it's just a heading: not focusable, no state.
			if ( small.matches ) {
				button.removeAttribute( 'tabindex' );
				button.setAttribute( 'aria-expanded', wrap.classList.contains( 'is-open' ) ? 'true' : 'false' );
			} else {
				button.setAttribute( 'tabindex', '-1' );
				button.removeAttribute( 'aria-expanded' );
			}
		}
		button.addEventListener( 'click', function () {
			if ( ! small.matches ) {
				return;
			}
			wrap.classList.toggle( 'is-open' );
			update();
		} );
		if ( small.addEventListener ) {
			small.addEventListener( 'change', update );
		}
		update();
	} );
} )();
