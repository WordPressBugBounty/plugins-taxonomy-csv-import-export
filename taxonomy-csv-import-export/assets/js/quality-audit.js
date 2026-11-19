/**
 * Quality Audit page: instant filters on the shared table, and Ignore without a page reload.
 *
 * Rows carry their own data (data-severity, data-check, data-ignored, data-search, ...). A row that
 * does not match gets data-taxocsie-filtered="1"; the shared table (ajax.js) leaves those rows out of
 * its total and pages when it receives "taxocsie-table-refresh".
 */
( function ( $ ) {
	'use strict';

	var cfg = window.taxocsieAudit || {};
	var i18n = cfg.i18n || {};

	// Functions as replacements, so a term name such as "$&" is never read as a replacement pattern.
	function fmt( text, a, b ) {
		return String( text || '' )
			.replace( '%1$s', function () {
				return a;
			} )
			.replace( '%2$s', function () {
				return b;
			} )
			.replace( '%s', function () {
				return a;
			} );
	}

	$( function () {
		$( '[data-qa-scanbar] select[name="taxonomy"]' ).on( 'change', function () {
			this.form.submit();
		} );
		$( '.taxocsie-qa-filterable' ).each( function () {
			init( $( this ) );
		} );
	} );

	function init( $root ) {
		var kind = $root.attr( 'data-qa-root' );
		var $table = $root.find( 'table.taxocsie-qa-table' ).first();
		var $rows = function () {
			return $table.children( 'tbody' ).children( 'tr' );
		};
		var $search = $root.find( '[data-qa-search]' );
		var $result = $root.find( '[data-qa-result]' );
		var $nomatch = $root.find( '[data-qa-nomatch]' );
		var $wrap = $root.find( '.taxocsie-qa__tablewrap' );
		var $reset = $root.find( '.taxocsie-qa__filters [data-qa-reset]' );
		var $statusLine = $root.find( '[data-qa-status-line]' );
		var defaults = { q: '', sev: '', check: '', source: '', status: 'open', risk: false };
		var state = $.extend( {}, defaults );

		// Start from the address, so a filtered view can be reloaded or shared.
		var params = new URLSearchParams( window.location.search );
		state.q = ( params.get( 'q' ) || '' ).toLowerCase();
		state.sev = params.get( 'sev' ) || '';
		state.check = params.get( 'check' ) || '';
		state.source = params.get( 'source' ) || '';
		state.status = params.get( 'status' ) || 'open';
		state.risk = '1' === params.get( 'risk' );
		if ( -1 === [ 'open', 'ignored', 'all' ].indexOf( state.status ) ) {
			state.status = 'open';
		}

		function syncControls() {
			$search.val( state.q );
			$root.find( '[data-qa-select="check"]' ).val( state.check );
			$root.find( '[data-qa-select="source"]' ).val( state.source );
			$root.find( '[data-qa-status]' ).each( function () {
				this.checked = this.value === state.status;
			} );
			$root.find( '[data-qa-toggle="risk"]' ).prop( 'checked', state.risk );
		}

		function matches( tr ) {
			var d = tr.dataset;
			if ( state.q && -1 === ( d.search || '' ).indexOf( state.q ) ) {
				return false;
			}
			if ( 'audit' === kind ) {
				if ( state.sev && d.severity !== state.sev ) {
					return false;
				}
				if ( state.check && d.check !== state.check ) {
					return false;
				}
				if ( 'open' === state.status && '1' === d.ignored ) {
					return false;
				}
				if ( 'ignored' === state.status && '1' !== d.ignored ) {
					return false;
				}
			} else {
				if ( state.source && d.source !== state.source ) {
					return false;
				}
				if ( state.risk && '1' !== d.risk ) {
					return false;
				}
			}
			return true;
		}

		function isFiltered() {
			return !! ( state.q || state.sev || state.check || state.source || state.risk || ( 'audit' === kind && 'open' !== state.status ) );
		}

		function writeUrl() {
			var url = new URL( window.location.href );
			var set = function ( key, value ) {
				if ( value ) {
					url.searchParams.set( key, value );
				} else {
					url.searchParams.delete( key );
				}
			};
			set( 'q', state.q );
			set( 'sev', state.sev );
			set( 'check', state.check );
			set( 'source', state.source );
			set( 'status', 'open' === state.status ? '' : state.status );
			set( 'risk', state.risk ? '1' : '' );
			url.searchParams.delete( 'paged' );
			window.history.replaceState( null, '', url.toString() );
		}

		function apply() {
			var shown = 0;
			var all = $rows();
			all.each( function () {
				if ( matches( this ) ) {
					shown++;
					this.removeAttribute( 'data-taxocsie-filtered' );
				} else {
					this.setAttribute( 'data-taxocsie-filtered', '1' );
				}
			} );
			$table.trigger( 'taxocsie-table-refresh' );

			$wrap.prop( 'hidden', 0 === shown );
			$nomatch.prop( 'hidden', 0 !== shown );
			$reset.prop( 'hidden', ! isFiltered() );
			$root.find( '[data-qa-sev]' ).each( function () {
				$( this ).attr( 'aria-pressed', $( this ).attr( 'data-qa-sev' ) === state.sev ? 'true' : 'false' );
			} );
			$result.text( isFiltered() ? fmt( i18n.showing, shown, all.length ) : '' );
			writeUrl();
		}

		function resetAll() {
			state = $.extend( {}, defaults );
			syncControls();
			apply();
			$search.trigger( 'focus' );
		}

		// ---- Controls ----
		var timer = null;
		$search.on( 'input', function () {
			var value = $.trim( $( this ).val() ).toLowerCase();
			window.clearTimeout( timer );
			timer = window.setTimeout( function () {
				state.q = value;
				apply();
			}, 120 );
		} ).on( 'keydown', function ( event ) {
			if ( 'Escape' === event.key && $( this ).val() ) {
				$( this ).val( '' );
				state.q = '';
				apply();
			}
		} );
		$root.on( 'change', '[data-qa-select="check"]', function () {
			state.check = $( this ).val();
			apply();
		} ).on( 'change', '[data-qa-select="source"]', function () {
			state.source = $( this ).val();
			apply();
		} ).on( 'change', '[data-qa-status]', function () {
			state.status = this.value;
			apply();
		} ).on( 'change', '[data-qa-toggle="risk"]', function () {
			state.risk = this.checked;
			apply();
		} ).on( 'click', '[data-qa-sev]', function () {
			var sev = $( this ).attr( 'data-qa-sev' );
			state.sev = sev && state.sev !== sev ? sev : '';
			apply();
		} ).on( 'click', '[data-qa-reset]', resetAll );

		// ---- Ignore without a reload (audit only) ----
		function bump( $el, delta ) {
			if ( ! $el.length ) {
				return;
			}
			var n = Math.max( 0, ( parseInt( $el.attr( 'data-count' ), 10 ) || 0 ) + delta );
			$el.attr( 'data-count', n );
			if ( $el.is( 'option' ) ) {
				$el.text( ( $el.attr( 'data-label' ) || '' ) + ' (' + n + ')' );
			} else {
				$el.text( n.toLocaleString() );
			}
		}

		function setRowIgnored( $tr, ignore ) {
			var severity = $tr.attr( 'data-severity' );
			var check = $tr.attr( 'data-check' );
			var wasIgnored = '1' === $tr.attr( 'data-ignored' );
			if ( wasIgnored === ignore ) {
				return;
			}
			$tr.attr( 'data-ignored', ignore ? '1' : '0' ).toggleClass( 'is-ignored', ignore );
			$tr.find( '[name="mode"]' ).val( ignore ? 'restore' : 'ignore' );
			$tr.find( '[data-qa-ignore-btn]' ).text( ignore ? i18n.unignore : i18n.ignore );
			var delta = ignore ? -1 : 1;
			bump( $root.find( '[data-qa-count="all"]' ), delta );
			bump( $root.find( '[data-qa-count="' + severity + '"]' ), delta );
			bump( $root.find( '[data-qa-select="check"] option[value="' + check + '"]' ), delta );
			var $ignoredCount = $root.find( 'b[data-qa-count="ignored"]' );
			$ignoredCount.text( ( parseInt( $ignoredCount.text(), 10 ) || 0 ) - delta );
		}

		function say( message, undo ) {
			$statusLine.empty().append( $( '<span></span>' ).text( message ) );
			if ( undo ) {
				$statusLine.append( ' ', $( '<button type="button" class="button-link"></button>' ).text( i18n.undo ).on( 'click', undo ) );
			}
			$statusLine.trigger( 'focus' );
		}

		function save( $tr, ignore ) {
			$tr.addClass( 'is-saving' );
			return $.post( cfg.ajaxUrl, {
				action: cfg.action,
				nonce: cfg.nonce,
				issue_key: $tr.attr( 'data-key' ),
				mode: ignore ? 'ignore' : 'restore'
			} ).done( function () {
				setRowIgnored( $tr, ignore );
				apply();
				var name = $tr.attr( 'data-term' ) || '';
				say( fmt( ignore ? i18n.ignored : i18n.restored, name ), function () {
					save( $tr, ! ignore );
					$statusLine.empty();
				} );
			} ).fail( function () {
				say( i18n.failed );
			} ).always( function () {
				$tr.removeClass( 'is-saving' );
			} );
		}

		$root.on( 'submit', '[data-qa-ignore-form]', function ( event ) {
			if ( ! cfg.ajaxUrl ) {
				return; // No script data: let the normal form post happen.
			}
			event.preventDefault();
			var $tr = $( this ).closest( 'tr' );
			save( $tr, '1' !== $tr.attr( 'data-ignored' ) );
		} );

		syncControls();
		apply();
	}
}( jQuery ) );
