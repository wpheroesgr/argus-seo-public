( function () {
	'use strict';

	// The block editor cancels meta box submits, so the apply buttons need a handler there.
	var config = window.argusSeoMetaPanel || {};

	function showNote( button, text ) {
		var note = button.parentElement.querySelector( '.argus-seo-metabox-action-note' );

		if ( ! note ) {
			note = document.createElement( 'p' );
			note.className = 'argus-seo-metabox-action-note';
			note.setAttribute( 'role', 'status' );
			button.parentElement.appendChild( note );
		}

		note.textContent = text || '';
	}

	function syncProviderStore( integration, field, value ) {
		var data = window.wp && window.wp.data;
		var store;

		if ( ! data || ! data.dispatch ) {
			return;
		}

		try {
			if ( 'yoast' === integration ) {
				store = data.dispatch( 'yoast-seo/editor' );

				if ( store && store.updateData ) {
					store.updateData( 'title' === field ? { title: value } : { description: value } );
				}
			} else if ( 'rank_math' === integration ) {
				store = data.dispatch( 'rank-math' );

				if ( store && 'title' === field && store.updateTitle ) {
					store.updateTitle( value );
				} else if ( store && 'description' === field && store.updateDescription ) {
					store.updateDescription( value );
				}
			}
		} catch ( error ) {
			// The saved value is already stored; the note asks for a reload.
		}
	}

	function applyThroughServer( button, field ) {
		var body = new URLSearchParams();

		body.set( 'action', config.action || '' );
		body.set( 'nonce', config.nonce || '' );
		body.set( 'post_id', button.getAttribute( 'data-post-id' ) || '' );
		body.set( 'field', field );
		button.disabled = true;

		window.fetch( window.ajaxurl, { method: 'POST', body: body, credentials: 'same-origin' } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( result ) {
				var current;

				if ( ! result || ! result.success ) {
					throw new Error( result && result.data && result.data.message ? result.data.message : config.error );
				}

				current = button.closest( '.argus-seo-metabox-card' ).querySelector( '.argus-seo-metabox-current-value' );

				if ( current ) {
					current.textContent = result.data.value;
				}

				syncProviderStore( result.data.integration, field, result.data.value );
				showNote( button, config.applied );
			} )
			.catch( function ( error ) {
				button.disabled = false;
				showNote( button, error && error.message ? error.message : config.error );
			} );
	}

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest ? event.target.closest( 'button[name="argus_panoptes_apply_action"]' ) : null;
		var field;
		var input;

		if ( ! button ) {
			return;
		}

		event.preventDefault();
		field = button.value;
		input = document.getElementById( 'argus-panoptes-seo-' + field );

		if ( ! input ) {
			applyThroughServer( button, field );
			return;
		}

		input.value = button.getAttribute( 'data-suggestion' ) || '';
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		input.focus();
		showNote( button, config.filled );
	} );
}() );
