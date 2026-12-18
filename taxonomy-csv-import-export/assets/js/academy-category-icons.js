( function () {
	'use strict';

	var data = window.taxocsieAcademyIcons || {};
	var icons = data.icons || {};
	var SELECTOR = '.academy-category-title-stack';

	function decorate( stack ) {
		if ( stack.getAttribute( 'data-taxocsie-icon' ) ) {
			return;
		}
		var idNode = stack.querySelector( '.academy-table-title__category-id' );
		var match = idNode ? idNode.textContent.match( /(\d+)\s*$/ ) : null;
		var title = stack.querySelector( '.academy-table-title p' );
		if ( ! match || ! title ) {
			return;
		}
		stack.setAttribute( 'data-taxocsie-icon', '1' );
		var cls = icons[ match[ 1 ] ];
		if ( ! cls ) {
			return;
		}
		var glyph = document.createElement( 'span' );
		glyph.className = cls;
		glyph.setAttribute( 'aria-hidden', 'true' );
		glyph.style.marginRight = '6px';
		title.insertBefore( glyph, title.firstChild );
	}

	function run() {
		document.querySelectorAll( SELECTOR + ':not([data-taxocsie-icon])' ).forEach( decorate );
	}

	// The category table is rendered by React and redrawn on paging, searching and sorting.
	var timer = null;
	new MutationObserver( function () {
		window.clearTimeout( timer );
		timer = window.setTimeout( run, 50 );
	} ).observe( document.body, { childList: true, subtree: true } );
	run();
}() );
