/* NFO Sermons: edit screen pickers. No dependencies. */
( function () {
	'use strict';

	/* Chips: speakers, services, topics. */
	function chip( name, fieldName ) {
		var li = document.createElement( 'li' );
		li.className = 'nfo-chip';
		var label = document.createElement( 'span' );
		label.className = 'nfo-chip-name';
		label.textContent = name;
		var hidden = document.createElement( 'input' );
		hidden.type = 'hidden';
		hidden.name = fieldName;
		hidden.value = name;
		var up = document.createElement( 'button' );
		up.type = 'button';
		up.className = 'nfo-chip-up';
		up.setAttribute( 'aria-label', 'Move earlier' );
		up.textContent = '↑';
		var remove = document.createElement( 'button' );
		remove.type = 'button';
		remove.className = 'nfo-chip-remove';
		remove.setAttribute( 'aria-label', 'Remove' );
		remove.textContent = '×';
		li.append( label, hidden, up, remove );
		return li;
	}

	document.querySelectorAll( '.nfo-chips' ).forEach( function ( box ) {
		var list = box.querySelector( '.nfo-chips-list' );
		var input = box.querySelector( '.nfo-chips-input' );
		var fieldName = box.dataset.name;

		function names() {
			return Array.prototype.map.call( list.querySelectorAll( 'input[type=hidden]' ), function ( i ) {
				return i.value.toLowerCase();
			} );
		}

		function add() {
			var name = input.value.trim();
			if ( name && names().indexOf( name.toLowerCase() ) === -1 ) {
				list.appendChild( chip( name, fieldName ) );
			}
			input.value = '';
		}

		input.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Enter' ) {
				e.preventDefault(); // Don't submit the post.
				add();
			}
		} );
		// Picking a suggestion from the list adds it straight away.
		input.addEventListener( 'input', function ( e ) {
			if ( e.inputType === 'insertReplacementText' || e.inputType === undefined ) {
				var options = box.querySelectorAll( 'datalist option' );
				for ( var i = 0; i < options.length; i++ ) {
					if ( options[ i ].value === input.value ) {
						add();
						break;
					}
				}
			}
		} );
		// Don't lose a typed name if the user clicks Update without pressing Enter.
		input.addEventListener( 'blur', add );

		list.addEventListener( 'click', function ( e ) {
			var li = e.target.closest( '.nfo-chip' );
			if ( ! li ) {
				return;
			}
			if ( e.target.classList.contains( 'nfo-chip-remove' ) ) {
				li.remove();
			} else if ( e.target.classList.contains( 'nfo-chip-up' ) && li.previousElementSibling ) {
				list.insertBefore( li, li.previousElementSibling );
			}
		} );
	} );

	/* Series filtered by ticked churches. */
	var churchBox = document.querySelector( '.nfo-church-list' );
	var seriesList = document.querySelector( '.nfo-series-list' );
	var showAll = false;

	function filterSeries() {
		if ( ! churchBox || ! seriesList ) {
			return;
		}
		var ticked = Array.prototype.map.call( churchBox.querySelectorAll( 'input:checked' ), function ( i ) {
			return i.value;
		} );
		seriesList.querySelectorAll( 'li' ).forEach( function ( li ) {
			var owners = li.dataset.churches ? li.dataset.churches.split( ',' ) : [];
			var checked = li.querySelector( 'input' ).checked;
			var match = ! owners.length || ! ticked.length || owners.some( function ( id ) {
				return ticked.indexOf( id ) !== -1;
			} );
			li.hidden = ! ( showAll || checked || match );
		} );
	}

	if ( churchBox ) {
		churchBox.addEventListener( 'change', filterSeries );
		var link = document.querySelector( '.nfo-series-show-all' );
		if ( link ) {
			link.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				showAll = ! showAll;
				link.textContent = showAll ? 'Show ticked churches only' : 'Show all';
				filterSeries();
			} );
		}
		filterSeries();
	}
} )();
