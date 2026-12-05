( function () {
	function applySuggestion( button ) {
		var targetId = button.getAttribute( 'data-target' );
		var value = button.getAttribute( 'data-value' ) || '';
		var target = targetId ? document.getElementById( targetId ) : null;

		if ( ! target ) {
			return;
		}

		target.value = value;
		target.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		target.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		target.focus();
	}

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '.argus-seo-term-apply-button' );

		if ( ! button ) {
			return;
		}

		event.preventDefault();
		applySuggestion( button );
	} );
}() );
