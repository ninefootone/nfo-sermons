/* NFO Sermons: show only the sermon plugin's fields on its term screens,
   with its own fields straight after Name and Slug. Hidden, not removed:
   other plugins' fields still save. */
( function () {
	'use strict';

	var KEEP = [ 'term-name-wrap', 'term-slug-wrap', 'term-description-wrap', 'acf-field', 'nfo-term-field' ];
	var OURS = '.acf-field, .nfo-term-field';

	function keep( el ) {
		return KEEP.some( function ( c ) {
			return el.classList.contains( c );
		} );
	}

	function tidy( form, rowSelector ) {
		if ( ! form ) {
			return;
		}
		var slug = form.querySelector( '.term-slug-wrap' );
		if ( ! slug ) {
			return;
		}

		// 1. Our fields straight after Slug, in their own order.
		var anchor = slug;
		form.querySelectorAll( OURS ).forEach( function ( field ) {
			// Rows of a table move into the main table; ACF's term screen
			// puts its rows in a second table under a "Details" heading.
			if ( field.tagName === 'TR' && slug.tagName !== 'TR' ) {
				return;
			}
			anchor.after( field );
			anchor = field;
		} );

		// 2. Hide every other field row.
		form.querySelectorAll( rowSelector ).forEach( function ( row ) {
			if ( ! keep( row ) && ! row.closest( OURS ) ) {
				row.style.display = 'none';
			}
		} );

		// 3. Hide boxes other plugins add below the fields (Yoast and the
		// like), and tables/headings left empty by the move.
		Array.prototype.forEach.call( form.children, function ( child ) {
			if ( keep( child ) || child.matches( 'input, .edit-tag-actions, p.submit, .submit' ) || child.contains( slug ) ) {
				return;
			}
			if ( child.querySelector( OURS ) || child.matches( OURS ) ) {
				return;
			}
			child.style.display = 'none';
		} );
	}

	tidy( document.getElementById( 'edittag' ), 'tr.form-field, tr' );
	tidy( document.getElementById( 'addtag' ), '.form-field' );

	// Yoast's term box can sit outside the form on some versions.
	document.querySelectorAll( '.wpseo-taxonomy-metabox-postbox, #wpseo_meta' ).forEach( function ( box ) {
		box.style.display = 'none';
	} );
} )();
