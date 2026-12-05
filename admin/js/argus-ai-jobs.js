( function () {
	'use strict';
	document.querySelectorAll( '.argus-ai-jobs' ).forEach( function ( panel ) {
		var id = panel.dataset.active, ticket = '', busy = false, timer;
		var output = panel.querySelector( '.argus-ai-job-results' );
		var status = panel.querySelector( '.argus-ai-job-status' );
		var consent = panel.querySelector( '.argus-ai-job-consent' );
		var copy = panel.querySelector( 'template' ).content;
		function label( k ) { return copy.querySelector( '[data-copy="' + k + '"]' ).textContent; }
		function text( parent, tag, value ) { var node = document.createElement( tag ); node.textContent = value; parent.appendChild( node ); return node; }
		function invalidate() { ticket = ''; consent.checked = false; panel.querySelector( '[data-job-step="create"]' ).disabled = true; }
		panel.querySelectorAll( '.argus-ai-job-page, .argus-ai-job-budget, .argus-ai-job-retry' ).forEach( function ( input ) { input.addEventListener( 'change', invalidate ); } );
		function render( data ) {
			id = data.id;
			var expanded = new Set( Array.from( output.querySelectorAll( 'details[open]' ) ).map( function ( node ) { return node.dataset.itemId; } ) );
			output.replaceChildren();
			[ 'pause', 'resume', 'cancel', 'tick' ].forEach( function ( step ) {
				var allowed = step === 'resume' ? data.status === 'paused' : step === 'cancel' ? [ 'queued', 'running', 'paused' ].includes( data.status ) : [ 'queued', 'running' ].includes( data.status );
				panel.querySelector( '[data-job-step="' + step + '"]' ).disabled = ! allowed;
			} );
			status.textContent = data.status + ( data.reason ? ' · ' + data.reason : '' ) + ' · ' + label( 'progress' ) + ': ' + data.cursor + '/' + data.items.length + ' · ' + label( 'attempts' ) + ': ' + data.attempts + '/' + data.budget;
			data.items.forEach( function ( item ) {
				var box = text( output, 'details', '' ); text( box, 'summary', ( item.title || '#' + item.id ) + ' · ' + item.state + ( item.reason ? ' · ' + item.reason : '' ) );
				box.dataset.itemId = String( item.id ); box.open = expanded.has( String( item.id ) );
				if ( ! item.review ) { return; }
				if ( item.edit_url ) { var link = text( box, 'a', label( 'editor' ) ); link.href = item.edit_url; }
				text( box, 'p', item.review.provider + ' / ' + item.review.model + ' · ' + item.review.summary );
				( item.review.issues || [] ).forEach( function ( issue ) { text( box, 'p', issue.priority + ' · ' + issue.rule_label + ': ' + issue.message ); text( box, 'blockquote', issue.evidence.quote ); text( box, 'p', issue.action ); } );
				[ 'title', 'description' ].forEach( function ( field ) { if ( item.review.suggestions[ field ] ) { text( box, 'p', item.review.suggestions[ field ] ); text( box, 'p', item.review.rationale[ field ].reason ); text( box, 'blockquote', item.review.rationale[ field ].evidence.quote ); } } );
			} );
			clearTimeout( timer );
			if ( data.status === 'queued' || data.status === 'running' ) { timer = setTimeout( function poll() { if ( busy ) { timer = setTimeout( poll, 1000 ); return; } request( 'status' ).catch( function () { timer = setTimeout( poll, 10000 ); } ); }, 5000 ); }
		}
		function request( step ) {
			busy = true;
			var fields = { action: 'argus_panoptes_ai_jobs', nonce: panel.dataset.nonce, step: step, id: id, ticket: ticket, consent: consent.checked ? '1' : '0' };
			if ( step === 'preview' ) {
				invalidate();
				fields.ids = Array.from( panel.querySelectorAll( '.argus-ai-job-page:checked' ) ).map( function ( input ) { return input.value; } ).join( ',' );
				fields.budget = panel.querySelector( '.argus-ai-job-budget' ).value;
				fields.retries = panel.querySelector( '.argus-ai-job-retry' ).checked ? '1' : '0';
			}
			if ( step === 'preview' || step === 'create' ) { panel.querySelectorAll( '.argus-ai-job-page, .argus-ai-job-budget, .argus-ai-job-retry, .argus-ai-job-report' ).forEach( function ( input ) { input.disabled = true; } ); }
			return fetch( panel.dataset.url, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams( fields ) } ).then( function ( r ) { return r.json(); } ).then( function ( r ) {
				if ( ! r.success ) { throw new Error( r.data && r.data.message || label( 'error' ) ); }
				if ( step === 'preview' ) {
					ticket = r.data.ticket; consent.checked = false;
					panel.querySelector( '.argus-ai-job-preview' ).textContent = r.data.provider + ' / ' + r.data.model + ' · ' + label( 'pages' ) + ': ' + r.data.pages + ' · ' + label( 'attempts' ) + ': ' + r.data.budget + ' · ' + label( 'retries' ) + ': ' + r.data.retries;
					panel.querySelector( '[data-job-step="create"]' ).disabled = false;
				} else { render( r.data ); if ( step === 'create' || step === 'resume' ) { invalidate(); } }
			} ).catch( function ( error ) { status.textContent = error.message || label( 'error' ); throw error; } ).finally( function () { busy = false; panel.querySelectorAll( '.argus-ai-job-page, .argus-ai-job-budget, .argus-ai-job-retry, .argus-ai-job-report' ).forEach( function ( input ) { input.disabled = false; } ); } );
		}
		panel.querySelectorAll( '[data-job-step]' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				if ( busy ) { return; }
				var step = button.dataset.jobStep;
				if ( ( step === 'create' || step === 'resume' ) && ! consent.checked ) { status.textContent = label( 'consent' ); return; }
				request( step ).catch( function () {} );
			} );
		} );
		panel.querySelector( '.argus-ai-job-report' ).addEventListener( 'change', function ( e ) { if ( e.target.value && ! busy ) { id = e.target.value; request( 'status' ).catch( function () {} ); } } );
		if ( id ) { request( 'status' ).catch( function () {} ); }
	} );
}() );
