/* Close the Argus diagnostics menu on outside click or Escape. */
( function() {
	'use strict';
	document.addEventListener( 'click', function( event ) {
		document.querySelectorAll( '.argus-appbar__menu[open]' ).forEach( function( menu ) {
			if ( ! menu.contains( event.target ) ) {
				menu.removeAttribute( 'open' );
			}
		} );
	} );
	document.addEventListener( 'keydown', function( event ) {
		if ( 'Escape' !== event.key ) {
			return;
		}
		document.querySelectorAll( '.argus-appbar__menu[open]' ).forEach( function( menu ) {
			menu.removeAttribute( 'open' );
			const summary = menu.querySelector( 'summary' );
			if ( summary ) {
				summary.focus();
			}
		} );
	} );
}() );

/* Copy each column heading onto its cells, so stacked small-screen tables keep their labels. */
( function() {
	'use strict';
	document.addEventListener( 'DOMContentLoaded', function() {
		document.querySelectorAll( '.wrap.argus-seo-dashboard table:not(.form-table)' ).forEach( function( table ) {
			const headings = Array.from( table.querySelectorAll( 'thead th' ) ).map( function( th ) {
				return th.textContent.trim();
			} );
			if ( ! headings.length ) {
				return;
			}
			table.querySelectorAll( 'tbody tr' ).forEach( function( row ) {
				Array.from( row.children ).forEach( function( cell, index ) {
					const label = headings[ index ] || '';
					if ( label && 'TD' === cell.tagName && ! cell.hasAttribute( 'data-label' ) ) {
						cell.setAttribute( 'data-label', label );
					}
				} );
			} );
		} );
	} );
}() );
