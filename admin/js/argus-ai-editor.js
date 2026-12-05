( function () {
	'use strict';
	document.querySelectorAll( '.argus-ai-editor' ).forEach( function ( panel ) {
		var ticket = '', task = '', busy = false, changed = false, mustReload = false;
		var status = panel.querySelector( '.argus-ai-status' );
		var preview = panel.querySelector( '.argus-ai-preview' );
		var output = panel.querySelector( '.argus-ai-result' );
		var consent = panel.querySelector( '.argus-ai-consent' );
		var copy = panel.querySelector( 'template' ).content;
		function label( key ) { return copy.querySelector( '[data-copy="' + key + '"]' ).textContent; }
		function dirty() {
			var editor = window.wp && wp.data && wp.data.select( 'core/editor' );
			return changed || ( editor && editor.isEditedPostDirty && editor.isEditedPostDirty() ) ||
				( window.tinymce && tinymce.activeEditor && tinymce.activeEditor.isDirty() );
		}
		function text( parent, tag, value ) {
			var node = document.createElement( tag ); node.textContent = value; parent.appendChild( node ); return node;
		}
		function requireReload() {
			mustReload = true;
			if ( window.wp && wp.data && wp.data.dispatch( 'core/editor' ) ) {
				wp.data.dispatch( 'core/editor' ).lockPostSaving( 'argus-ai-applied' );
			}
		}
		function showReload() {
			if ( ! output.querySelector( '.argus-ai-reload' ) ) {
				var reload = text( output, 'button', label( 'reload' ) ); reload.type = 'button'; reload.className = 'button argus-ai-reload';
				reload.addEventListener( 'click', function () { window.location.reload(); } );
			}
		}
		function request( step, extra ) {
			if ( dirty() ) { status.textContent = label( 'dirty' ); return Promise.reject( new Error( label( 'dirty' ) ) ); }
			busy = true;
			panel.querySelectorAll( 'button' ).forEach( function ( b ) { b.disabled = true; } );
			status.textContent = label( 'busy' );
			var data = new URLSearchParams( Object.assign( {
				action: 'argus_panoptes_ai_editor', nonce: panel.dataset.nonce,
				post_id: panel.dataset.postId, step: step, ticket: ticket, task: task
			}, extra || {} ) );
			return fetch( panel.dataset.url, { method: 'POST', credentials: 'same-origin', body: data } )
				.then( function ( r ) { return r.json(); } ).then( function ( r ) {
					if ( ! r.success ) { throw new Error( r.data && r.data.message || label( 'error' ) ); }
					if ( dirty() ) { throw new Error( label( 'dirty' ) ); }
					ticket = r.data.ticket; status.textContent = ''; return r.data;
				} ).catch( function ( e ) {
					ticket = ''; preview.hidden = true; output.replaceChildren(); if ( mustReload ) { showReload(); } status.textContent = e.message || label( 'error' ); throw e;
				} ).finally( function () {
					busy = false; panel.querySelectorAll( 'button' ).forEach( function ( b ) { b.disabled = b.dataset.applied === '1' || ( mustReload && ( b.hasAttribute( 'data-ai-task' ) || b.classList.contains( 'argus-ai-run' ) ) ); } );
				} );
		}
		panel.querySelectorAll( '[data-ai-task]' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				if ( busy ) { return; }
				task = button.dataset.aiTask; ticket = ''; consent.checked = false; output.replaceChildren(); preview.hidden = true;
				request( 'preview' ).then( function ( data ) {
					panel.querySelector( '.argus-ai-provider' ).textContent = data.provider + ' / ' + data.model;
					panel.querySelector( '.argus-ai-evidence' ).textContent = JSON.stringify( data.payload, null, 2 );
					preview.hidden = false; status.textContent = label( 'ready' );
				} ).catch( function () {} );
			} );
		} );
		panel.querySelector( '.argus-ai-run' ).addEventListener( 'click', function () {
			if ( busy || ! ticket ) { return; }
			if ( ! consent.checked ) { status.textContent = label( 'consent' ); return; }
			request( 'run', { consent: '1' } ).then( function ( data ) {
				preview.hidden = true; consent.checked = false; output.replaceChildren();
				var review = data.review;
				text( output, 'p', review.assessment + ' — ' + review.summary );
				text( output, 'p', data.usage.provider + ' / ' + data.usage.model + ' · ' + label( 'usage' ) + ': ' + data.usage.attempts + ( data.usage.cached ? ' · ' + label( 'cached' ) : '' ) );
				( review.issues || [] ).forEach( function ( issue ) {
					var box = text( output, 'section', '' ); text( box, 'h4', issue.priority + ' · ' + issue.rule_label );
					text( box, 'p', issue.message ); text( box, 'blockquote', issue.evidence.quote ); text( box, 'p', issue.action );
				} );
				[ 'title', 'description' ].forEach( function ( field ) {
					if ( ! review.suggestions[ field ] ) { return; }
					var box = text( output, 'section', '' ); text( box, 'h4', label( field ) );
					text( box, 'p', label( 'before' ) + ': ' + data.before[ field ] );
					text( box, 'p', label( 'after' ) + ': ' + review.suggestions[ field ] );
					text( box, 'p', review.rationale[ field ].reason ); text( box, 'blockquote', review.rationale[ field ].evidence.quote );
					if ( data.before.integration_key === 'aioseo' ) { text( box, 'p', label( 'aioseo' ) ); return; }
					var button = text( box, 'button', label( 'apply' ) ); button.type = 'button'; button.className = 'button';
					button.addEventListener( 'click', function () {
						if ( busy || ! ticket ) { return; }
						if ( dirty() ) { status.textContent = label( 'dirty' ); return; }
						// Lock before dispatch: the write may succeed even if its response is lost.
						requireReload();
						request( 'apply', { field: field } ).then( function () {
							// Reload before any further edit so classic/provider payloads cannot save stale metadata.
							button.dataset.applied = '1'; button.disabled = true;
							panel.querySelectorAll( '[data-ai-task], .argus-ai-run' ).forEach( function ( b ) { b.disabled = true; } );
							status.textContent = label( 'saved' );
							showReload();
						} ).catch( function () {} );
					} );
				} );
			} ).catch( function () {} );
		} );
		document.addEventListener( 'submit', function ( e ) {
			if ( mustReload && e.target.id === 'post' ) { e.preventDefault(); e.stopImmediatePropagation(); status.textContent = label( 'saved' ); }
		}, true );
		// Classic editor changes outside this panel invalidate the saved-page review.
		[ 'input', 'change' ].forEach( function ( event ) {
			document.addEventListener( event, function ( e ) {
				if ( e.target.closest( '#post' ) && ! panel.contains( e.target ) ) { changed = true; }
			} );
		} );
	} );
}() );
