( function () {
	'use strict';

	var form = document.querySelector( '.taxocsie-al__wizard' );
	if ( ! form ) {
		return;
	}

	var steps = Array.prototype.slice.call( form.querySelectorAll( '.taxocsie-al__step' ) );
	var buttons = Array.prototype.slice.call( form.querySelectorAll( '.taxocsie-al__stepper button' ) );
	var back = form.querySelector( '.taxocsie-al__back' );
	var next = form.querySelector( '.taxocsie-al__next' );
	var progress = form.querySelector( '.taxocsie-al__progress' );
	var summary = form.querySelector( '.taxocsie-al__summary' );
	var last = steps.length - 1;
	var current = 0;
	var nothing = form.getAttribute( 'data-nothing' ) || '-';
	var yes = form.getAttribute( 'data-yes' ) || 'Yes';
	var no = form.getAttribute( 'data-no' ) || 'No';
	var unlimited = form.getAttribute( 'data-unlimited' ) || '0';

	function labelOf( input ) {
		var span = input.parentNode.querySelector( 'span' );
		return ( span ? span.textContent : input.parentNode.textContent ).trim();
	}

	// Plain-words value of one summarised field.
	function valueOf( box ) {
		var key = box.getAttribute( 'data-sum' );
		var checked;
		var field;
		if ( 'taxonomies' === key || 'post_types' === key ) {
			checked = Array.prototype.map.call( box.querySelectorAll( 'input:checked' ), labelOf );
			return checked.length ? checked.join( ', ' ) : nothing;
		}
		if ( 'custom_rules' === key ) {
			field = box.querySelector( 'textarea' ).value.split( /\r?\n/ ).filter( function ( line ) {
				return line.trim() !== '';
			} );
			return field.length ? String( field.length ) : nothing;
		}
		field = box.querySelector( 'select' );
		if ( field ) {
			return field.options[ field.selectedIndex ].text;
		}
		field = box.querySelector( 'input[type=checkbox]' );
		if ( field ) {
			return field.checked ? yes : no;
		}
		field = box.querySelector( 'input[type=number]' );
		if ( field ) {
			return 'max_total' === key && '0' === field.value ? unlimited : field.value;
		}
		return nothing;
	}

	// One group per wizard step, each with an Edit button that jumps back to that step.
	function summaryGroup( index, html ) {
		var group = document.createElement( 'section' );
		var head = document.createElement( 'div' );
		var title = document.createElement( 'h3' );
		var edit = document.createElement( 'button' );
		var list = document.createElement( 'dl' );
		var nameEl = buttons[ index ] ? buttons[ index ].querySelector( '.taxocsie-al__stepname' ) : null;
		var name = nameEl ? nameEl.textContent.trim() : '';
		var editLabel = summary.getAttribute( 'data-edit' ) || 'Edit';

		group.className = 'taxocsie-group taxocsie-al__sum-group';
		head.className = 'taxocsie-group__head taxocsie-al__sum-head';
		title.className = 'taxocsie-group__title';
		title.textContent = ( index + 1 ) + '. ' + name;
		edit.type = 'button';
		edit.className = 'button button-small';
		edit.textContent = editLabel;
		edit.setAttribute( 'aria-label', editLabel + ': ' + name );
		edit.addEventListener( 'click', function () {
			show( index, true );
		} );
		list.className = 'taxocsie-al__sum-list';

		head.appendChild( title );
		head.appendChild( edit );
		group.appendChild( head );
		group.appendChild( list );
		html.appendChild( group );
		return { group: group, list: list };
	}

	function buildSummary() {
		var html = document.createDocumentFragment();
		var groups = {};
		Array.prototype.forEach.call( form.querySelectorAll( '[data-sum]' ), function ( box ) {
			var index = steps.indexOf( box.closest( '.taxocsie-al__step' ) );
			var dt = document.createElement( 'dt' );
			var dd = document.createElement( 'dd' );
			var value = valueOf( box );
			if ( ! groups[ index ] ) {
				groups[ index ] = summaryGroup( index, html );
			}
			dt.textContent = box.getAttribute( 'data-sum-label' );
			dd.textContent = value;
			if ( value === nothing ) {
				dd.className = 'is-empty';
				groups[ index ].group.classList.add( 'is-problem' );
			}
			groups[ index ].list.appendChild( dt );
			groups[ index ].list.appendChild( dd );
		} );
		summary.innerHTML = '';
		summary.appendChild( html );
	}

	function show( index, focus ) {
		current = Math.max( 0, Math.min( last, index ) );
		steps.forEach( function ( step, i ) {
			step.classList.toggle( 'is-current', i === current );
		} );
		buttons.forEach( function ( button, i ) {
			button.parentNode.classList.toggle( 'is-current', i === current );
			button.parentNode.classList.toggle( 'is-done', i < current );
			if ( i === current ) {
				button.setAttribute( 'aria-current', 'step' );
			} else {
				button.removeAttribute( 'aria-current' );
			}
		} );
		back.hidden = 0 === current;
		next.hidden = current === last;
		progress.textContent = ( current + 1 ) + ' / ' + ( last + 1 );
		if ( current === last ) {
			buildSummary();
		}
		if ( focus ) {
			steps[ current ].scrollIntoView( { block: 'nearest', behavior: 'smooth' } );
		}
	}

	form.classList.add( 'is-wizard' );
	show( 0, false );

	buttons.forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			show( parseInt( button.getAttribute( 'data-go' ), 10 ), true );
		} );
	} );
	back.addEventListener( 'click', function () {
		show( current - 1, true );
	} );
	next.addEventListener( 'click', function () {
		show( current + 1, true );
	} );

	// A hidden step must never block saving: jump to the step that holds the invalid field.
	form.addEventListener( 'invalid', function ( event ) {
		var index = steps.indexOf( event.target.closest( '.taxocsie-al__step' ) );
		if ( index > -1 && index !== current ) {
			show( index, false );
		}
		var more = event.target.closest( 'details' );
		if ( more ) {
			more.open = true;
		}
	}, true );

	// Enter in a text field should go to the next step, not save by accident.
	form.addEventListener( 'keydown', function ( event ) {
		if ( 'Enter' === event.key && 'INPUT' === event.target.tagName && 'checkbox' !== event.target.type && current !== last ) {
			event.preventDefault();
			show( current + 1, true );
		}
	} );
} )();

/* Term Cloud page: build the shortcode as options change, copy it, hide cloud-only options for a list. */
( function () {
	'use strict';

	var form = document.querySelector( '.taxocsie-tc__builder' );
	if ( ! form ) {
		return;
	}

	var defaults = {};
	try {
		defaults = JSON.parse( form.getAttribute( 'data-defaults' ) || '{}' );
	} catch ( e ) {}

	var code = form.querySelector( '#taxocsie-tc-code' );
	var copy = form.querySelector( '.taxocsie-tc__copy' );
	var stale = form.querySelector( '.taxocsie-tc__stale' );
	var cloudOnly = form.querySelector( '.taxocsie-tc__cloud-only' );
	var colors = form.querySelector( '.taxocsie-tc__colors' );
	var sorts = { name: [ 'name', 'ASC' ], count: [ 'count', 'DESC' ], random: [ 'name', 'RAND' ] };

	function val( name ) {
		var field = form.elements[ name ];
		if ( ! field ) {
			return '';
		}
		if ( 'checkbox' === field.type ) {
			return field.checked;
		}
		return field.value;
	}

	function build() {
		var format = val( 'format' ) === 'list' ? 'list' : 'flat';
		var sort = sorts[ val( 'sort' ) ] || sorts.name;
		var useColors = val( 'colors' );
		var atts = [
			[ 'taxonomy', val( 'taxonomy' ) ],
			[ 'format', format ],
			[ 'number', val( 'number' ) ],
			[ 'orderby', sort[ 0 ] ],
			[ 'order', sort[ 1 ] ],
			[ 'show_count', val( 'show_count' ) ? '1' : '0' ],
			[ 'smallest', val( 'smallest' ) ],
			[ 'largest', val( 'largest' ) ],
			[ 'min_color', useColors ? val( 'min_color' ) : '' ],
			[ 'max_color', useColors ? val( 'max_color' ) : '' ],
			[ 'limit_days', val( 'limit_days' ) ],
			[ 'current_post', val( 'current_post' ) ? '1' : '0' ]
		];
		var cloudKeys = [ 'smallest', 'largest', 'min_color', 'max_color' ];
		var out = '[taxocsie_term_cloud';
		atts.forEach( function ( pair ) {
			var key = pair[ 0 ];
			var value = String( pair[ 1 ] );
			if ( String( defaults[ key ] ) === value || ( 'list' === format && cloudKeys.indexOf( key ) !== -1 ) ) {
				return;
			}
			out += ' ' + key + '="' + value.replace( /"/g, '' ) + '"';
		} );
		code.value = out + ']';

		if ( cloudOnly ) {
			cloudOnly.hidden = 'list' === format;
		}
		if ( colors ) {
			colors.classList.toggle( 'is-off', ! useColors );
		}
	}

	function changed() {
		build();
		if ( stale ) {
			stale.hidden = false;
		}
	}

	form.addEventListener( 'input', changed );
	form.addEventListener( 'change', changed );

	if ( copy ) {
		copy.addEventListener( 'click', function () {
			var label = copy.textContent;
			var done = function () {
				copy.textContent = copy.getAttribute( 'data-done' ) || label;
				window.setTimeout( function () {
					copy.textContent = label;
				}, 1500 );
			};
			if ( navigator.clipboard && window.isSecureContext ) {
				navigator.clipboard.writeText( code.value ).then( done, function () {
					code.select();
				} );
			} else {
				code.select();
				try {
					document.execCommand( 'copy' );
					done();
				} catch ( e ) {}
			}
		} );
	}

	build();
} )();

/* Auto Links steps: warn before leaving a step that has unsaved changes. */
( function () {
	'use strict';

	var wrap = document.querySelector( '.taxocsie-al' );
	if ( ! wrap || ! document.querySelector( '.taxocsie-flow' ) ) {
		return;
	}

	var dirty = false;
	var message = wrap.getAttribute( 'data-unsaved' ) || 'You have unsaved changes on this step. Leave without saving?';

	Array.prototype.forEach.call( wrap.querySelectorAll( 'form[method="post"]' ), function ( form ) {
		form.addEventListener( 'input', function () {
			dirty = true;
		} );
		form.addEventListener( 'change', function () {
			dirty = true;
		} );
		form.addEventListener( 'submit', function () {
			dirty = false;
		} );
	} );

	wrap.addEventListener( 'click', function ( event ) {
		var link = event.target.closest ? event.target.closest( '.taxocsie-flow a, .taxocsie-flow-foot a' ) : null;
		if ( link && dirty && ! window.confirm( message ) ) {
			event.preventDefault();
		}
	} );
} )();
