( function () {
	'use strict';

	var config = window.taxocsieLinkClicks;
	if ( ! config || ! config.url || ! window.navigator || ! navigator.sendBeacon || ! window.Blob ) {
		return;
	}

	// Sends only the linked word and the link address. Nothing about the visitor.
	function send( link ) {
		var keyword = link.getAttribute( 'data-taxocsie-kw' );
		var url = link.getAttribute( 'href' );
		if ( ! keyword || ! url ) {
			return;
		}
		try {
			navigator.sendBeacon( config.url, new Blob( [ JSON.stringify( { keyword: keyword, url: url } ) ], { type: 'application/json' } ) );
		} catch ( error ) {
			// Counting is best effort. Never get in the way of the click.
		}
	}

	function find( event ) {
		return event.target && event.target.closest ? event.target.closest( 'a.taxocsie-auto-link[data-taxocsie-kw]' ) : null;
	}

	document.addEventListener( 'click', function ( event ) {
		var link = find( event );
		if ( link ) {
			send( link );
		}
	}, true );

	document.addEventListener( 'auxclick', function ( event ) {
		var link = 1 === event.button ? find( event ) : null;
		if ( link ) {
			send( link );
		}
	}, true );
} )();
