/* NFO Sermons: front-end filter. Choosing from a dropdown applies it
   straight away; empty choices are left out of the address. Without
   JavaScript the Filter button does the same job. */
( function () {
	'use strict';
	document.querySelectorAll( 'form.nfo-filter' ).forEach( function ( form ) {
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
