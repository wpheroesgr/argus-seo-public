( function () {
	'use strict';

	document.addEventListener( 'input', function ( event ) {
		var field = event.target;
		if ( field.id !== 'argus-native-custom-json-ld' ) {
			return;
		}

		var message = document.getElementById( 'argus-native-custom-json-ld-error' );
		var source = field.value.replace( /^[ \t\r\n]+|[ \t\r\n]+$/g, '' );
		var valid = true;
		if ( source !== '' ) {
			try {
				var documentValue = JSON.parse( source );
				valid = documentValue !== null && typeof documentValue === 'object';
			} catch ( error ) {
				valid = false;
			}
		}

		field.setAttribute( 'aria-invalid', valid ? 'false' : 'true' );
		message.hidden = valid;
		message.textContent = valid ? '' : message.dataset.message;
	} );
}() );
