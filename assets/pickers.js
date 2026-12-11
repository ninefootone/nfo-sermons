/* NFO Sermons: sermon edit screen. Uses wp.media for file buttons. */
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
	/* File buttons (media library). */
	document.querySelectorAll( '.nfo-media' ).forEach( function ( box ) {
		var hidden = box.querySelector( 'input[type=hidden]' );
		var name = box.querySelector( '.nfo-media-name' );
		var preview = box.querySelector( '.nfo-media-preview' );
		var choose = box.querySelector( '.nfo-media-choose' );
		var remove = box.querySelector( '.nfo-media-remove' );
		var frame;

		choose.addEventListener( 'click', function () {
			if ( ! window.wp || ! wp.media ) {
				return;
			}
			if ( ! frame ) {
				var options = { title: choose.textContent, multiple: false, button: { text: 'Use this file' } };
				if ( box.dataset.kind ) {
					options.library = { type: box.dataset.kind };
				}
				frame = wp.media( options );
				frame.on( 'select', function () {
					var file = frame.state().get( 'selection' ).first().toJSON();
					hidden.value = file.id;
					name.textContent = file.filename || file.title;
					name.href = file.url;
					name.hidden = false;
					if ( preview ) {
						var sizes = file.sizes || {};
						preview.src = ( sizes.medium || sizes.full || file ).url;
						preview.hidden = false;
					}
					remove.hidden = false;
					choose.textContent = 'Replace';
					box.dispatchEvent( new CustomEvent( 'nfo-media-change', { bubbles: true, detail: { chosen: true } } ) );
				} );
			}
			frame.open();
		} );

		remove.addEventListener( 'click', function () {
			hidden.value = box.dataset.empty || '';
			name.hidden = true;
			if ( preview ) {
				preview.hidden = true;
			}
			remove.hidden = true;
			choose.textContent = 'Choose file';
			box.dispatchEvent( new CustomEvent( 'nfo-media-change', { bubbles: true, detail: { chosen: false } } ) );
		} );
	} );

	/* Extra audio and download slots: "Add another" shows the next one. */
	document.querySelectorAll( '.nfo-slots' ).forEach( function ( wrap ) {
		var button = wrap.querySelector( '.nfo-slot-add' );
		function update() {
			button.hidden = ! wrap.querySelector( '.nfo-slot[hidden]' );
		}
		button.addEventListener( 'click', function () {
			var next = wrap.querySelector( '.nfo-slot[hidden]' );
			if ( next ) {
				next.hidden = false;
				var first = next.querySelector( 'input[type=text], input[type=url]' );
				if ( first ) {
					first.focus();
				}
			}
			update();
		} );
		update();
	} );
	/* File or URL: the tick box swaps between them; a chosen file hides it. */
	document.querySelectorAll( '.nfo-file-or-url' ).forEach( function ( wrap ) {
		var file = wrap.querySelector( '.nfo-fou-file' );
		var url = wrap.querySelector( '.nfo-fou-url' );
		var toggle = wrap.querySelector( '.nfo-fou-toggle' );
		var check = wrap.querySelector( '.nfo-fou-check' );
		check.addEventListener( 'change', function () {
			file.hidden = check.checked;
			url.hidden = ! check.checked;
			if ( check.checked ) {
				url.querySelector( 'input' ).focus();
			}
		} );
		wrap.addEventListener( 'nfo-media-change', function ( e ) {
			toggle.hidden = e.detail.chosen;
		} );
	} );
} )();
